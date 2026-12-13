<?php

declare(strict_types=1);

namespace CodeMode;

use InvalidArgumentException;

/**
 * The clock and the seed of one run (SPEC.md rules 2.4, section 9).
 * Null means: the runner chooses (rule 9.3).
 */
final readonly class RunInputs
{
    public const MAX_SEED = 4_294_967_295;

    /**
     * @param  int|null  $nowMs  the program clock in milliseconds since 1970-01-01T00:00:00Z
     * @param  int|null  $seed  the Math.random() seed, 0 to 4294967295
     *
     * @throws InvalidArgumentException for a seed outside 0 to 4294967295
     */
    public function __construct(
        public ?int $nowMs = null,
        public ?int $seed = null,
    ) {
        if ($seed !== null && ($seed < 0 || $seed > self::MAX_SEED)) {
            throw new InvalidArgumentException("RunInputs seed must be 0 to 4294967295, got {$seed}.");
        }
    }

    /**
     * Rule 9.3: replace a null nowMs with the host clock in milliseconds and
     * a null seed with random_int(1, 4294967295). Every runner calls this
     * on its PHP side before the program starts and sends both values.
     */
    public function resolve(): self
    {
        if ($this->isResolved()) {
            return $this;
        }

        return new self(
            $this->nowMs ?? (int) floor(microtime(true) * 1000),
            $this->seed ?? random_int(1, self::MAX_SEED),
        );
    }

    public function isResolved(): bool
    {
        return $this->nowMs !== null && $this->seed !== null;
    }
}
