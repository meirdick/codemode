<?php

declare(strict_types=1);

namespace CodeMode\Contracts;

/**
 * A runner that keeps a connection or a process between runs. The host
 * calls close() when it drops the runner (SPEC.md rule 14.12).
 */
interface Closeable
{
    public function close(): void;
}
