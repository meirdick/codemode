<?php

declare(strict_types=1);

namespace App\Providers;

use App\Demo\Runners\CapacityRunner;
use App\Demo\Runners\StopRunner;
use App\Demo\Tooling;
use CodeMode\Interpreter\InterpreterRunnerFactory;
use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\Events\RunnerFailed;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Testing\ReferenceRunner;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Demo tooling only: not part of what an app needs for code mode.
 *
 * With DEMO_TOOLING=true (never in production) it adds three runner names
 * for the demo commands: `reference` (the node reference harness of the contract,
 * for codemode:matrix), and `demo-capacity` and `demo-stop` (two answers
 * that no real runner gives on demand, for codemode:failures).
 */
class DemoToolingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (Tooling::enabled()) {
            Runner::extend('reference', fn (): ReferenceRunner => new ReferenceRunner((string) config('demo.node')));
            Runner::extend('demo-capacity', fn (): CapacityRunner => new CapacityRunner);
            Runner::extend('demo-stop', fn (): StopRunner => new StopRunner((new InterpreterRunnerFactory)->make([])));
        }

        $log = config('demo.run_log');

        if (is_string($log) && $log !== '') {
            // One JSON line per run, for the HTTP passes of the demo commands:
            // the MCP answer does not carry the runner name or its stats.
            $write = fn (array $line) => file_put_contents($log, json_encode($line, JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND | LOCK_EX);

            Event::listen(ProgramExecuted::class, fn (ProgramExecuted $e) => $write([
                'runner' => $e->runner,
                'ok' => $e->result->ok,
                'error' => $e->result->error?->type->value,
                'toolCalls' => $e->result->toolCalls,
                'durationMs' => $e->result->durationMs,
                'stats' => $e->result->stats,
            ]));
            Event::listen(RunnerFailed::class, fn (RunnerFailed $e) => $write(['runner' => $e->runner, 'fault' => $e->reason->value]));
        }
    }
}
