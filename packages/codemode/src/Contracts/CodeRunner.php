<?php

declare(strict_types=1);

namespace CodeMode\Contracts;

use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Limits;
use CodeMode\RunInputs;
use CodeMode\RunResult;

interface CodeRunner
{
    /**
     * Run one program. A fault in the program returns a failed RunResult.
     *
     * @throws RunnerUnavailable when the runner itself cannot run (section 11)
     * @throws RunAborted when the bridge stops the run (rule 4.8)
     * @throws \Throwable any other Throwable from the bridge, as it is (rule 4.8)
     */
    public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null, mixed $input = null): RunResult;
}
