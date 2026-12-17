<?php

declare(strict_types=1);

namespace CodeMode;

use InvalidArgumentException;

/**
 * The record a program reads as `input` (SPEC.md rule 9.5).
 *
 * Null is JSON null. A value that is not JSON data throws from run().
 * A value nested more than 500 levels is a limit result, not a throw.
 */
final class ProgramInput
{
    public const LIMIT = 'Depth limit exceeded: a value can nest at most 500 levels.';

    private function __construct() {}

    /**
     * The JSON text of the record. The engines parse this text.
     *
     * @throws InvalidArgumentException when the value is not JSON data
     */
    public static function encode(mixed $input): string
    {
        return Json::encode($input);
    }

    /** True when encode() replaced a too-deep value with a 501-level array. */
    public static function tooDeep(string $json): bool
    {
        $mark = str_repeat('[', Profile::MAX_DEPTH + 1);

        return str_starts_with($json, $mark);
    }

    public static function limit(RunInputs $inputs): RunResult
    {
        return RunResult::failure(new RunError(ErrorType::Limit, self::LIMIT), $inputs);
    }
}
