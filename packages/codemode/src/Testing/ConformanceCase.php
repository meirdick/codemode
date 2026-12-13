<?php

declare(strict_types=1);

namespace CodeMode\Testing;

use Closure;
use CodeMode\Contracts\CodeRunner;
use CodeMode\ErrorType;
use CodeMode\Json;
use CodeMode\Limits;
use CodeMode\RunInputs;
use CodeMode\RunResult;
use Throwable;

/**
 * One conformance case (SPEC.md section 16). check() runs it on a runner
 * and returns one line for each mismatch; an empty list is a pass.
 *
 * Expectations that are null are not checked. Json is compared with ===.
 */
final class ConformanceCase
{
    /**
     * @param  array<string, Closure(array<string, mixed>): mixed>  $tools  listed in definitions()
     * @param  array<string, Closure(array<string, mixed>): mixed>  $hiddenTools  callable on the bridge, not listed
     * @param  string|null  $expectJson  the exact RunResult::$json
     * @param  string|null  $expectMessage  the exact error message
     * @param  string|null  $expectMessagePrefix  the start of the error message
     * @param  list<string>|null  $expectLogs
     * @param  list<string>|null  $expectJournal  the calls the bridge saw, as "name {json arguments}"
     * @param  int|null  $expectBridgeCalls  how many calls the bridge saw
     * @param  int|float|null  $maxDurationMs  RunResult::$durationMs is at most this
     * @param  class-string<Throwable>|null  $expectThrows  run() throws this; no RunResult
     * @param  bool  $acceptUnsupported  an unsupported error passes in place of the value (rule 16.4)
     * @param  (Closure(RunResult, FakeBridge): list<string>)|null  $check  more checks; returns failure lines
     * @param  ConformanceCase|null  $next  a second run on the same runner object
     * @param  bool  $nextUsesInputs  the second run gets RunResult::$inputs of this run
     * @param  bool  $nextSameJson  the second run gives the json of this run
     * @param  string  $handWritten  the expectations that the reference cannot give (rule 16.6); '' for none
     */
    public function __construct(
        public string $name,
        public string $source,
        public array $tools = [],
        public array $hiddenTools = [],
        public ?Limits $limits = null,
        public ?RunInputs $inputs = null,
        public bool $expectOk = true,
        public ?string $expectJson = null,
        public ?bool $expectNoValue = null,
        public ?ErrorType $expectError = null,
        public ?string $expectMessage = null,
        public ?string $expectMessagePrefix = null,
        public ?int $expectToolCalls = null,
        public ?array $expectLogs = null,
        public ?array $expectJournal = null,
        public ?int $expectBridgeCalls = null,
        public int|float|null $maxDurationMs = null,
        public ?string $expectThrows = null,
        public bool $acceptUnsupported = false,
        public ?Closure $check = null,
        public ?ConformanceCase $next = null,
        public bool $nextUsesInputs = false,
        public bool $nextSameJson = false,
        public string $handWritten = '',
    ) {}

    public function bridge(): FakeBridge
    {
        return new FakeBridge($this->tools, $this->hiddenTools);
    }

    /**
     * Run the case on a runner and compare. A Closure is called once to make
     * the runner; a case with a second run uses the same runner object.
     *
     * @param  CodeRunner|Closure(): CodeRunner  $runner
     * @return list<string> one line for each mismatch; empty when the case passes
     */
    public function check(CodeRunner|Closure $runner): array
    {
        $runner = $runner instanceof Closure ? $runner() : $runner;

        [$failures, $result] = $this->runOnce($runner, $this->inputs, null);

        if ($this->next === null || $result === null) {
            return $failures;
        }

        $inputs = $this->nextUsesInputs ? $result->inputs : $this->next->inputs;
        [$second] = $this->next->runOnce($runner, $inputs, $this->nextSameJson ? $result->json : null);

        return [...$failures, ...array_map(fn (string $line): string => "run 2: {$line}", $second)];
    }

    /**
     * Compare one RunResult with the expectations of this case. Without a
     * bridge, the checks of the bridge are skipped.
     *
     * @return list<string>
     */
    public function failures(RunResult $result, ?FakeBridge $bridge = null, ?string $sameJson = null): array
    {
        $failures = [];
        $error = $result->error;
        $detail = $error === null ? '' : " ({$error->type->value}: {$error->message})";

        if ($this->inputs?->nowMs !== null && $result->inputs->nowMs !== $this->inputs->nowMs) {
            $failures[] = "inputs: expected nowMs {$this->inputs->nowMs}, got {$result->inputs->nowMs}";
        }

        if ($this->inputs?->seed !== null && $result->inputs->seed !== $this->inputs->seed) {
            $failures[] = "inputs: expected seed {$this->inputs->seed}, got {$result->inputs->seed}";
        }

        if ($this->acceptUnsupported && $error?->type === ErrorType::Unsupported) {
            return $failures;
        }

        if ($result->ok !== $this->expectOk) {
            $failures[] = 'ok: expected '.var_export($this->expectOk, true).', got '.var_export($result->ok, true).$detail;
        }

        if ($this->expectJson !== null && $result->json !== $this->expectJson) {
            $failures[] = "json: expected {$this->expectJson}, got ".($result->json ?? 'null').$detail;
        }

        if ($sameJson !== null && $result->json !== $sameJson) {
            $failures[] = "json: expected the json of run 1, {$sameJson}, got ".($result->json ?? 'null').$detail;
        }

        if ($this->expectNoValue !== null && $result->noValue !== $this->expectNoValue) {
            $failures[] = 'noValue: expected '.var_export($this->expectNoValue, true).', got '.var_export($result->noValue, true);
        }

        if ($this->expectError !== null && $error?->type !== $this->expectError) {
            $failures[] = "error: expected {$this->expectError->value}, got ".($error === null ? 'none' : $error->type->value.": {$error->message}");
        }

        if ($this->expectMessage !== null && $error?->message !== $this->expectMessage) {
            $failures[] = "message: expected {$this->expectMessage}, got ".($error?->message ?? 'none');
        }

        if ($this->expectMessagePrefix !== null && ! str_starts_with($error?->message ?? '', $this->expectMessagePrefix)) {
            $failures[] = "message: expected a start of {$this->expectMessagePrefix}, got ".($error?->message ?? 'none');
        }

        if ($this->expectToolCalls !== null && $result->toolCalls !== $this->expectToolCalls) {
            $failures[] = "toolCalls: expected {$this->expectToolCalls}, got {$result->toolCalls}";
        }

        if ($this->expectLogs !== null && $result->logs !== $this->expectLogs) {
            $failures[] = 'logs: expected '.self::show($this->expectLogs).', got '.self::show($result->logs);
        }

        if ($this->maxDurationMs !== null && $result->durationMs > $this->maxDurationMs) {
            $failures[] = "durationMs: expected at most {$this->maxDurationMs}, got {$result->durationMs}";
        }

        if ($bridge !== null) {
            array_push($failures, ...$this->bridgeFailures($bridge));

            if ($this->check !== null) {
                array_push($failures, ...($this->check)($result, $bridge));
            }
        }

        return $failures;
    }

    /**
     * The calls the bridge saw, as "name {json arguments}".
     *
     * @return list<string>
     */
    public static function journal(FakeBridge $bridge): array
    {
        return array_map(
            fn (array $call): string => $call['name'].' '.Json::encode((object) $call['arguments']),
            $bridge->calls,
        );
    }

    /**
     * @return array{0: list<string>, 1: RunResult|null}
     */
    private function runOnce(CodeRunner $runner, ?RunInputs $inputs, ?string $sameJson): array
    {
        $bridge = $this->bridge();

        try {
            $result = $runner->run($this->source, $bridge, $this->limits, $inputs);
        } catch (Throwable $e) {
            if ($this->expectThrows !== null && $e instanceof $this->expectThrows) {
                return [$this->bridgeFailures($bridge), null];
            }

            return [['run() threw '.$e::class.': '.$e->getMessage()], null];
        }

        if ($this->expectThrows !== null) {
            $error = $result->error === null ? 'ok' : "{$result->error->type->value}: {$result->error->message}";

            return [["run() returned ({$error}), expected it to throw {$this->expectThrows}"], $result];
        }

        $case = $inputs === $this->inputs ? $this : $this->withInputs($inputs);

        return [$case->failures($result, $bridge, $sameJson), $result];
    }

    /**
     * @return list<string>
     */
    private function bridgeFailures(FakeBridge $bridge): array
    {
        $failures = [];

        if ($this->expectBridgeCalls !== null && count($bridge->calls) !== $this->expectBridgeCalls) {
            $failures[] = "bridge: expected {$this->expectBridgeCalls} calls, saw ".count($bridge->calls).' '.self::show($bridge->names());
        }

        if ($this->expectJournal !== null && self::journal($bridge) !== $this->expectJournal) {
            $failures[] = 'journal: expected '.self::show($this->expectJournal).', got '.self::show(self::journal($bridge));
        }

        return $failures;
    }

    private function withInputs(?RunInputs $inputs): self
    {
        $case = clone $this;
        $case->inputs = $inputs;

        return $case;
    }

    /**
     * @param  list<string>  $lines
     */
    private static function show(array $lines): string
    {
        $text = (string) json_encode($lines, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return strlen($text) > 600 ? substr($text, 0, 600).'...' : $text;
    }
}
