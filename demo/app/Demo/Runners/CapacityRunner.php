<?php

declare(strict_types=1);

namespace App\Demo\Runners;

use CodeMode\Contracts\CodeRunner;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Limits;
use CodeMode\RunInputs;
use CodeMode\RunnerFault;
use CodeMode\RunResult;

/**
 * Demo tooling, for codemode:failures only. No runner of this project gives
 * `capacity` on demand: the Cloudflare runner gives it past the daily cap of
 * the Worker or when the platform refuses a start. This runner shows the
 * answer of that row.
 */
final class CapacityRunner implements CodeRunner
{
    public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null, mixed $input = null): RunResult
    {
        throw new RunnerUnavailable('demo-capacity', RunnerFault::Capacity, 'the demo runner refuses every run (codemode:failures).');
    }
}
