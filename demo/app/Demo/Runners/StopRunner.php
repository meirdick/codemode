<?php

declare(strict_types=1);

namespace App\Demo\Runners;

use CodeMode\Contracts\CodeRunner;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Exceptions\RunAborted;
use CodeMode\Limits;
use CodeMode\RunInputs;
use CodeMode\RunResult;

/**
 * Demo tooling, for codemode:failures only. laravel/mcp has no cancel path,
 * so no tool can stop a run (rule 14.23). This runner runs the program on a
 * real runner and stops it at its second tool call, as a host cancel would:
 * the bridge throws RunAborted and the runner throws it from run().
 */
final class StopRunner implements CodeRunner
{
    public function __construct(private readonly CodeRunner $runner) {}

    public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null, mixed $input = null): RunResult
    {
        $stopping = new class($bridge) implements ToolBridge
        {
            private int $calls = 0;

            public function __construct(private readonly ToolBridge $bridge) {}

            public function definitions(): array
            {
                return $this->bridge->definitions();
            }

            public function call(string $name, array $arguments): mixed
            {
                if (++$this->calls === 2) {
                    throw new RunAborted;
                }

                return $this->bridge->call($name, $arguments);
            }
        };

        return $this->runner->run($source, $stopping, $limits, $inputs);
    }
}
