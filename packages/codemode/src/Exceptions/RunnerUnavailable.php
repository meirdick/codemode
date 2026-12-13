<?php

declare(strict_types=1);

namespace CodeMode\Exceptions;

use CodeMode\RunnerFault;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * A fault of the runner itself (SPEC.md section 11). Never a RunResult.
 * The message names the runner and the reason; the previous exception is
 * the cause. The message is for the log, not for the model (rule 11.5).
 */
class RunnerUnavailable extends RuntimeException
{
    /**
     * @param  string  $runner  the driver name, for example "process"
     * @param  string  $detail  what failed, for the log
     * @param  int  $toolCalls  the count of rule 4.7; 0 before the program started
     */
    public function __construct(
        public readonly string $runner,
        public readonly RunnerFault $reason,
        string $detail = '',
        public readonly int $toolCalls = 0,
        ?Throwable $previous = null,
    ) {
        if ($toolCalls < 0) {
            throw new InvalidArgumentException('RunnerUnavailable toolCalls must be 0 or more.');
        }

        $message = "The {$runner} runner is unavailable ({$reason->value})".($detail === '' ? '.' : ": {$detail}");

        parent::__construct($message, 0, $previous);
    }
}
