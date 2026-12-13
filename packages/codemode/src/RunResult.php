<?php

declare(strict_types=1);

namespace CodeMode;

use InvalidArgumentException;
use JsonException;

/**
 * The outcome of one run (SPEC.md rules 2.4 to 2.8).
 */
final readonly class RunResult
{
    /** Reserved keys of $stats (rule 2.8). */
    public const STATS_KEYS = ['startMs', 'memoryPeakBytes', 'dynamicWorkers'];

    /**
     * $json decoded by Json::decodeValue() (rule 2.5). Null for a failed run.
     */
    public mixed $value;

    public float $durationMs;

    /**
     * @param  string|null  $json  the exact JSON text of the result; "null" for no value; null for a failed run
     * @param  RunInputs  $inputs  the values the run used, both set (rule 2.7)
     * @param  bool  $noValue  true only when the result is undefined (rule 2.6)
     * @param  list<string>  $logs
     * @param  int  $toolCalls  the count of rule 4.7
     * @param  array<string, int|float>  $stats  only keys that the runner measures (rule 2.8)
     *
     * @throws InvalidArgumentException when the fields do not agree with rules 2.5 to 2.8
     */
    public function __construct(
        public bool $ok,
        public ?string $json,
        public ?RunError $error,
        public RunInputs $inputs,
        public bool $noValue = false,
        public array $logs = [],
        public int $toolCalls = 0,
        int|float $durationMs = 0.0,
        public array $stats = [],
    ) {
        if ($ok && ($json === null || $error !== null)) {
            throw new InvalidArgumentException('A RunResult with ok true has a json text and no error.');
        }

        if (! $ok && ($json !== null || $error === null || $noValue)) {
            throw new InvalidArgumentException('A RunResult with ok false has an error, json null and noValue false.');
        }

        if ($noValue && $json !== 'null') {
            throw new InvalidArgumentException('A RunResult with noValue true has the json text "null".');
        }

        if (! $inputs->isResolved()) {
            throw new InvalidArgumentException('RunResult inputs must have nowMs and seed set (rule 2.7). Use RunInputs::resolve().');
        }

        if ($toolCalls < 0 || $durationMs < 0) {
            throw new InvalidArgumentException('RunResult toolCalls and durationMs must be 0 or more.');
        }

        if (! array_is_list($logs) || array_filter($logs, fn (mixed $line): bool => ! is_string($line)) !== []) {
            throw new InvalidArgumentException('RunResult logs must be a list of strings.');
        }

        foreach ($stats as $key => $number) {
            if (! is_string($key) || (! is_int($number) && ! is_float($number))) {
                throw new InvalidArgumentException('RunResult stats must map names to numbers, got '.get_debug_type($number)." for [{$key}].");
            }
        }

        $this->durationMs = (float) $durationMs;

        try {
            $this->value = $json === null ? null : Json::decodeValue($json);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('RunResult json must be JSON text: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * A run that returned a value. $json is "null" when $noValue is true.
     *
     * @param  list<string>  $logs
     * @param  array<string, int|float>  $stats
     */
    public static function success(string $json, RunInputs $inputs, bool $noValue = false, array $logs = [], int $toolCalls = 0, int|float $durationMs = 0.0, array $stats = []): self
    {
        return new self(true, $json, null, $inputs, $noValue, $logs, $toolCalls, $durationMs, $stats);
    }

    /**
     * A run that failed with a program error.
     *
     * @param  list<string>  $logs
     * @param  array<string, int|float>  $stats
     */
    public static function failure(RunError $error, RunInputs $inputs, array $logs = [], int $toolCalls = 0, int|float $durationMs = 0.0, array $stats = []): self
    {
        return new self(false, null, $error, $inputs, false, $logs, $toolCalls, $durationMs, $stats);
    }
}
