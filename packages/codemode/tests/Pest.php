<?php

declare(strict_types=1);

use CodeMode\RunInputs;
use CodeMode\RunResult;
use CodeMode\NoCoreDump;

// No test child may leave a core: a core can hold tool results (README, "No core dumps").
NoCoreDump::apply();

/** A resolved RunInputs for value class tests. */
function inputs(): RunInputs
{
    return new RunInputs(1_765_411_200_000, 42);
}

/**
 * Run the reference harness on the command line with the conformance fakes.
 *
 * @param  list<string>  $options
 * @return array{status: int, outcome: array<string, mixed>|null, stderr: string}
 */
function reference(string $source, array $options = [], ?array $env = null): array
{
    $dir = dirname(__DIR__).'/reference';
    $command = ['node', "{$dir}/run-node.mjs", '-', '--tools', "{$dir}/fakes/conformance.mjs", ...$options];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    fwrite($pipes[0], $source);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);

    return ['status' => $status, 'outcome' => json_decode((string) $stdout, true), 'stderr' => (string) $stderr];
}

/** A successful RunResult with this json. */
function okResult(string $json, bool $noValue = false, array $logs = [], int $toolCalls = 0): RunResult
{
    return RunResult::success($json, inputs(), $noValue, $logs, $toolCalls);
}
