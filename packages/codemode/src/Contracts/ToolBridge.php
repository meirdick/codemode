<?php

declare(strict_types=1);

namespace CodeMode\Contracts;

use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\ToolDefinition;

interface ToolBridge
{
    /**
     * The tools a program can call in this run.
     *
     * @return list<ToolDefinition>
     */
    public function definitions(): array;

    /**
     * Run one tool in the host. The arguments have the shape of rule 5.2
     * (Json::decodeArguments()). The result is null, bool, int, float,
     * string, an array or stdClass (rule 5.3).
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolCallFailed the program sees a rejected promise
     * @throws RunAborted the runner stops the run and throws it again from run()
     */
    public function call(string $name, array $arguments): mixed;
}
