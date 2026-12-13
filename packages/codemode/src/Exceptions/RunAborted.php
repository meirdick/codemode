<?php

declare(strict_types=1);

namespace CodeMode\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A bridge throws this to stop a run, for example on a user stop. The runner
 * stops the program, sends no more calls and throws the same object again
 * from run(). The program cannot catch it (SPEC.md rules 2.10, 4.8).
 */
class RunAborted extends RuntimeException
{
    public function __construct(string $message = 'The run was stopped.', ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
