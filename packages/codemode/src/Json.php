<?php

declare(strict_types=1);

namespace CodeMode;

use Exception;
use InvalidArgumentException;
use JsonException;
use ReflectionProperty;
use stdClass;

/**
 * JSON at the bridge (SPEC.md section 5).
 *
 * In PHP a JSON object is an associative array, except two kinds, which are
 * stdClass: an empty object, and an object whose keys are "0", "1", ... in
 * order. A JSON array is a list. So {} and [] stay apart, and a list-keyed
 * object does not turn into an array.
 */
final class Json
{
    /** Rule 5.5: hosts decode with the default depth. */
    public const DEPTH = 512;

    /** Flags of encode(): the text is for the engine, not for people. */
    public const ENCODE_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    private function __construct() {}

    /**
     * Decode the arguments of one tool call (rule 5.2). The top level is
     * always an array, also for {} (an empty array) and for {"0": ...}.
     *
     * @return array<string, mixed>
     *
     * @throws JsonException for text that is not JSON
     * @throws InvalidArgumentException for JSON that is not an object
     */
    public static function decodeArguments(string $json): array
    {
        [$decoded, $marker] = self::decodeObjects($json);

        if (! $decoded instanceof stdClass) {
            throw new InvalidArgumentException('Tool arguments must be a JSON object, got '.get_debug_type($decoded).'.');
        }

        $arguments = [];

        foreach (get_object_vars($decoded) as $key => $value) {
            $arguments[$key] = self::shape($value);
        }

        return $marker === null ? $arguments : self::restore($arguments, $marker);
    }

    /**
     * Decode a value: a run result (rule 5.4) or a text tool result
     * (rule 14.21). A big integer decodes to a float, as JSON.parse does.
     *
     * @throws JsonException for text that is not JSON
     */
    public static function decodeValue(string $json): mixed
    {
        [$decoded, $marker] = self::decodeObjects($json);
        $value = self::shape($decoded);

        return $marker === null ? $value : self::restore($value, $marker);
    }

    /**
     * Encode a bridge value for the engine (rule 5.3): a list is an array,
     * [] is an empty array, any other array and stdClass are objects.
     *
     * The engine checks the depth (rule 5.5), so a value of 501 levels or
     * more ends the run with limit and does not throw from run(). This
     * method first walks the value without recursion. A value deeper than
     * 500 levels gives an array text of 501 levels, which the engine refuses
     * the same way. So json_encode() never recurses past 500 levels: on PHP
     * 8.2, which has no stack guard, a deep value would crash the process.
     *
     * The exception for a value that is not JSON data has no arguments in
     * its trace. With zend.exception_ignore_args=0 (the PHP default) a trace
     * keeps the arguments of each frame, so it would keep a deep tool result
     * alive, and PHP would crash when the host frees the exception. A caller
     * frees the value with HostValue::release().
     *
     * @throws InvalidArgumentException for a value that is not JSON data
     *                                  (rule 5.3): NAN, INF, a resource, an object other than stdClass,
     *                                  a cycle of objects
     */
    public static function encode(mixed $value): string
    {
        $problem = self::deeperThanMax($value);
        if ($problem === true) {
            return str_repeat('[', Profile::MAX_DEPTH + 1).str_repeat(']', Profile::MAX_DEPTH + 1);
        }
        if (is_string($problem)) {
            throw self::notJsonData($problem);
        }

        try {
            return json_encode($value, self::ENCODE_FLAGS, self::DEPTH);
        } catch (JsonException $e) {
            // The walk passed, so the value nests at most 500 levels.
            throw self::notJsonData($e->getMessage().'.');
        }
    }

    /**
     * True when the text is valid JSON. Works on PHP 8.2 (no json_validate()).
     */
    public static function isValid(string $text): bool
    {
        try {
            // As arrays: an object key that starts with U+0000 is valid JSON.
            json_decode($text, true, self::DEPTH, JSON_THROW_ON_ERROR);

            return true;
        } catch (JsonException) {
            return false;
        }
    }

    /**
     * True when the object keys are "0", "1", ... in order (also for no key).
     *
     * @param  array<int|string, mixed>  $properties
     */
    public static function isListKeyed(array $properties): bool
    {
        return array_is_list($properties);
    }

    private static function shape(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::shape(...), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $properties = get_object_vars($value);

        if (self::isListKeyed($properties)) {
            // Empty or list-keyed: stays an object, with shaped values.
            $object = new stdClass;

            foreach ($properties as $key => $item) {
                $object->{$key} = self::shape($item);
            }

            return $object;
        }

        $array = [];

        foreach ($properties as $key => $item) {
            $array[$key] = self::shape($item);
        }

        return $array;
    }

    /**
     * json_decode() to objects. PHP refuses an object key that starts with
     * U+0000 as a stdClass property. Such an object is never empty or
     * list-keyed, so shape() makes it an array. For that case the text is
     * decoded again with each \u0000 escape replaced by a marker, which
     * restore() turns back into U+0000.
     *
     * @return array{mixed, ?string} the value and the marker, or null
     *
     * @throws JsonException
     */
    private static function decodeObjects(string $json): array
    {
        try {
            return [json_decode($json, false, self::DEPTH, JSON_THROW_ON_ERROR), null];
        } catch (JsonException $e) {
            if ($e->getCode() !== JSON_ERROR_INVALID_PROPERTY_NAME) {
                throw $e;
            }
        }

        do {
            $marker = "\u{F8FF}nul".bin2hex(random_bytes(8))."\u{F8FF}";
        } while (str_contains($json, $marker));

        // A \u0000 escape after an even number of backslashes (not an escaped backslash).
        $text = (string) preg_replace('/(?<!\\\\)((?:\\\\\\\\)*)\\\\u0000/', '${1}'.$marker, $json);

        return [json_decode($text, false, self::DEPTH, JSON_THROW_ON_ERROR), $marker];
    }

    /**
     * Turn the marker of decodeObjects() back into U+0000, in keys and strings.
     */
    private static function restore(mixed $value, string $marker): mixed
    {
        if (is_string($value)) {
            return str_replace($marker, "\0", $value);
        }

        if ($value instanceof stdClass) {
            $object = new stdClass;

            foreach (get_object_vars($value) as $key => $item) {
                $object->{$key} = self::restore($item, $marker);
            }

            return $object;
        }

        if (! is_array($value)) {
            return $value;
        }

        $array = [];

        foreach ($value as $key => $item) {
            $array[is_string($key) ? str_replace($marker, "\0", $key) : $key] = self::restore($item, $marker);
        }

        return $array;
    }

    /**
     * The exception for a value that is not JSON data (rule 5.3), with no
     * arguments in its trace (see encode()).
     */
    private static function notJsonData(string $detail): InvalidArgumentException
    {
        $e = new InvalidArgumentException('The value is not JSON data (rule 5.3): '.$detail);
        $trace = new ReflectionProperty(Exception::class, 'trace');
        $trace->setValue($e, array_map(static fn (array $frame): array => array_diff_key($frame, ['args' => true]), $e->getTrace()));

        return $e;
    }

    /**
     * True when the value nests deeper than Profile::MAX_DEPTH. A walk with
     * an explicit stack, so a deep value never uses the C stack. It also
     * checks that the value is JSON data (rule 5.3): for a value that is not,
     * it returns the reason. It does not throw, so no trace keeps the value.
     */
    private static function deeperThanMax(mixed $value): bool|string
    {
        // Each entry: [value, depth of the value's container]. An entry of
        // [null, -1, id] leaves the object with that id (cycle check).
        $stack = [[$value, 0, null]];
        $path = [];

        while ($stack !== []) {
            [$item, $depth, $leave] = array_pop($stack);

            if ($leave !== null) {
                unset($path[$leave]);

                continue;
            }

            if ($item === null || is_bool($item) || is_int($item) || is_string($item)) {
                continue;
            }

            if (is_float($item)) {
                if (! is_finite($item)) {
                    return (is_nan($item) ? 'NAN' : 'INF').' has no JSON form.';
                }

                continue;
            }

            if ($depth + 1 > Profile::MAX_DEPTH && (is_array($item) || $item instanceof stdClass)) {
                return true;
            }

            if (is_array($item)) {
                foreach ($item as $child) {
                    $stack[] = [$child, $depth + 1, null];
                }

                continue;
            }

            if ($item instanceof stdClass) {
                $id = spl_object_id($item);

                if (isset($path[$id])) {
                    return 'it holds a cycle of objects.';
                }

                $path[$id] = true;
                $stack[] = [null, -1, $id];

                foreach (get_object_vars($item) as $child) {
                    $stack[] = [$child, $depth + 1, null];
                }

                continue;
            }

            return 'got '.get_debug_type($item).'. A bridge returns null, bool, int, float, string, array or stdClass.';
        }

        return false;
    }
}
