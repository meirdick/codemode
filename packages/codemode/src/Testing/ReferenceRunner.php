<?php

declare(strict_types=1);

namespace CodeMode\Testing;

use CodeMode\Contracts\CodeRunner;
use CodeMode\Contracts\ToolBridge;
use CodeMode\ErrorType;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\HostValue;
use CodeMode\Json;
use CodeMode\Limits;
use CodeMode\NoCoreDump;
use CodeMode\ProgramInput;
use CodeMode\RunError;
use CodeMode\RunInputs;
use CodeMode\RunnerFault;
use CodeMode\RunResult;
use CodeMode\ToolDefinition;
use JsonException;
use Throwable;

/**
 * The reference harness (reference/run-node.mjs) as a CodeRunner. Tool calls
 * go over stdin and stdout to the bridge of the run, so every conformance
 * case runs on the reference with its FakeBridge. It needs node 26.13 on
 * the PATH (or the $node path). For tests and CI, not for production.
 */
final class ReferenceRunner implements CodeRunner
{
    public function __construct(
        private string $node = 'node',
        private ?string $script = null,
    ) {}

    public static function script(): string
    {
        return dirname(__DIR__, 2).'/reference/run-node.mjs';
    }

    public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null, mixed $input = null): RunResult
    {
        $limits ??= new Limits;
        $inputs = ($inputs ?? new RunInputs)->resolve();
        $inputJson = ProgramInput::encode($input);
        if (ProgramInput::tooDeep($inputJson)) {
            return ProgramInput::limit($inputs);
        }
        $names = array_map(fn (ToolDefinition $tool): string => $tool->name, $bridge->definitions());

        $program = tempnam(sys_get_temp_dir(), 'codemode-reference-');
        $errors = tempnam(sys_get_temp_dir(), 'codemode-reference-');

        if ($program === false || $errors === false) {
            throw new RunnerUnavailable('reference', RunnerFault::Misconfigured, 'cannot write a temporary file.');
        }
        file_put_contents($program, $source);
        $inputFile = tempnam(sys_get_temp_dir(), 'codemode-input-');
        if ($inputFile === false) {
            throw new RunnerUnavailable('reference', RunnerFault::Misconfigured, 'cannot write a temporary file.');
        }
        file_put_contents($inputFile, $inputJson);

        $command = [
            $this->node, $this->script ?? self::script(), $program, '--bridge', 'stdio', '--tool-names', implode(',', $names),
            '--timeout-ms', (string) $limits->timeoutMs, '--max-tool-calls', (string) $limits->maxToolCalls,
            '--max-output-bytes', (string) $limits->maxOutputBytes, '--max-memory-bytes', (string) $limits->maxMemoryBytes,
            '--now-ms', (string) $inputs->nowMs, '--seed', (string) $inputs->seed,
            '--input-file', $inputFile,
        ];

        $env = array_filter(getenv(), fn (string $key): bool => ! str_starts_with($key, 'LC_'), ARRAY_FILTER_USE_KEY);
        $env['TZ'] = 'UTC';
        $env['LANG'] = 'en_US.UTF-8';

        // A core limit of 1 byte: a crash of node leaves no copy of the tool results (README, "No core dumps").
        $process = @proc_open(NoCoreDump::command($command), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $errors, 'w']], $pipes, null, $env);

        if (! is_resource($process)) {
            @unlink($program);
            @unlink($errors);
            @unlink($inputFile);

            throw new RunnerUnavailable('reference', RunnerFault::NotInstalled, "cannot start {$this->node}.");
        }

        $outcome = null;

        try {
            while (($line = fgets($pipes[1])) !== false) {
                try {
                    // As arrays: an object key that starts with U+0000 is valid JSON (Json::decodeValue()).
                    $message = json_decode($line, true, 1024, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new RunnerUnavailable('reference', RunnerFault::Lost, 'the harness wrote a line that is not JSON: '.substr($line, 0, 200), 0, $e);
                }

                if (! is_array($message)) {
                    continue;
                }

                if (($message['type'] ?? null) === 'outcome') {
                    $outcome = $message;

                    break;
                }

                if (($message['type'] ?? null) !== 'call') {
                    continue;
                }

                $name = (string) $message['name'];
                $arguments = Json::decodeArguments($this->argumentsText($line, $name));

                $value = null;
                try {
                    // Json::encode() throws InvalidArgumentException for a value that is not JSON data (rule 5.3).
                    $value = $bridge->call($name, $arguments);
                    $answer = ['ok' => true, 'json' => Json::encode($value)];
                } catch (ToolCallFailed $e) {
                    $answer = ['ok' => false, 'message' => $e->getMessage()];
                } finally {
                    // PHP would free a deeply nested result recursively and overflow the C stack.
                    HostValue::release($value);
                }

                @fwrite($pipes[0], json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
            }
        } catch (Throwable $e) {
            // Rule 4.8: RunAborted or another Throwable from the bridge stops the run and is thrown again.
            @fwrite($pipes[0], "{\"abort\":true}\n");
            proc_terminate($process);
            $this->close($process, $pipes, $program, $errors, $inputFile);

            throw $e;
        }

        $stderr = trim((string) @file_get_contents($errors));
        $status = $this->close($process, $pipes, $program, $errors, $inputFile);

        if (! is_array($outcome)) {
            $reason = match (true) {
                $status === 127 => RunnerFault::NotInstalled,
                str_starts_with($stderr, 'run-node:') && ! str_contains($stderr, 'harness fault') => RunnerFault::Misconfigured,
                default => RunnerFault::Lost,
            };

            throw new RunnerUnavailable('reference', $reason, $stderr === '' ? "exit status {$status}" : $stderr);
        }

        return $this->result($outcome, $inputs);
    }

    /**
     * The JSON text of the arguments of a call line. The harness writes
     * {"type":"call","name":"<name>","arguments":<JSON>}; a tool name needs
     * no escape (rule 4.9). The text goes to Json::decodeArguments(), so {}
     * and [] stay apart.
     */
    private function argumentsText(string $line, string $name): string
    {
        $prefix = '{"type":"call","name":"'.$name.'","arguments":';
        $line = rtrim($line, "\r\n");

        if (! str_starts_with($line, $prefix) || ! str_ends_with($line, '}')) {
            throw new RunnerUnavailable('reference', RunnerFault::Lost, 'the harness wrote a call line of another form: '.substr($line, 0, 200));
        }

        return substr($line, strlen($prefix), -1);
    }

    /**
     * @param  array<string, mixed>  $outcome
     */
    private function result(array $outcome, RunInputs $inputs): RunResult
    {
        $inputs = new RunInputs((int) $outcome['inputs']['nowMs'], (int) $outcome['inputs']['seed']);
        $logs = array_map('strval', $outcome['logs']);
        $toolCalls = (int) $outcome['toolCalls'];
        $durationMs = (float) $outcome['durationMs'];

        if ($outcome['ok'] === true) {
            return RunResult::success((string) $outcome['json'], $inputs, (bool) $outcome['noValue'], $logs, $toolCalls, $durationMs);
        }

        $error = new RunError(
            ErrorType::from((string) $outcome['error']['type']),
            (string) $outcome['error']['message'],
            isset($outcome['error']['line']) ? (int) $outcome['error']['line'] : null,
            isset($outcome['error']['column']) ? (int) $outcome['error']['column'] : null,
        );

        return RunResult::failure($error, $inputs, $logs, $toolCalls, $durationMs);
    }

    /**
     * @param  resource  $process
     * @param  array<int, resource>  $pipes
     */
    private function close($process, array $pipes, string $program, string $errors, string $inputFile): int
    {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        $status = proc_close($process);
        @unlink($program);
        @unlink($errors);
        @unlink($inputFile);

        return $status;
    }
}
