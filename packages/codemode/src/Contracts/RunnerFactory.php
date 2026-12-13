<?php

declare(strict_types=1);

namespace CodeMode\Contracts;

/**
 * Builds a runner from its config block (SPEC.md rules 12.13, 14.6, 14.9).
 * A factory is built with `new` and no argument.
 */
interface RunnerFactory
{
    /**
     * @param  array<string, mixed>  $config  the runner block, with driver and start_timeout_ms
     *
     * @throws \InvalidArgumentException for a bad value or an unknown key of the block
     */
    public function make(array $config): CodeRunner;
}
