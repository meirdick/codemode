<?php

declare(strict_types=1);

namespace CodeMode;

/**
 * Reads a boolean setting of a config file (SPEC.md rule 14.6).
 *
 * Laravel's env() gives true and false for the lines X=true and X=false, but
 * it gives the strings "1" and "0" for X=1 and X=0. A host and a runner
 * factory read each boolean setting with this class, so that X=0 is off.
 */
final class BooleanSetting
{
    /** The values that mean on. */
    public const TRUE = [true, 1, '1', 'true'];

    /** The values that mean off. */
    public const FALSE = [false, 0, '0', 'false'];

    private function __construct() {}

    /**
     * True for true, 1, "1" and "true". False for false, 0, "0" and "false".
     * Null for each other value (null, "", "yes", 2, ...): the caller makes
     * that a config fault. A key that can be "not set" checks for null first.
     */
    public static function tryFrom(mixed $value): ?bool
    {
        return match (true) {
            in_array($value, self::TRUE, true) => true,
            in_array($value, self::FALSE, true) => false,
            default => null,
        };
    }
}
