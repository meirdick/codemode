<?php

declare(strict_types=1);

namespace CodeMode;

use InvalidArgumentException;

/**
 * The caps of one run (SPEC.md rules 2.4, 8.1). The contract has no step cap.
 */
final readonly class Limits
{
    /** Config keys of fromArray(), mapped to the constructor arguments. */
    public const KEYS = [
        'timeout_ms' => 'timeoutMs',
        'max_tool_calls' => 'maxToolCalls',
        'max_output_bytes' => 'maxOutputBytes',
        'max_memory_bytes' => 'maxMemoryBytes',
    ];

    /**
     * @throws InvalidArgumentException when a value is below 1, or timeoutMs is below 100
     */
    public function __construct(
        public int $timeoutMs = 10_000,
        public int $maxToolCalls = 50,
        public int $maxOutputBytes = 65_536,
        public int $maxMemoryBytes = 67_108_864,
    ) {
        foreach (['maxToolCalls' => $maxToolCalls, 'maxOutputBytes' => $maxOutputBytes, 'maxMemoryBytes' => $maxMemoryBytes] as $name => $value) {
            if ($value < 1) {
                throw new InvalidArgumentException("Limits {$name} must be 1 or more, got {$value}.");
            }
        }

        if ($timeoutMs < 100) {
            throw new InvalidArgumentException("Limits timeoutMs must be 100 or more, got {$timeoutMs}.");
        }
    }

    /**
     * Read timeout_ms, max_tool_calls, max_output_bytes and max_memory_bytes.
     * A value is an int or a string of digits. A missing key keeps its
     * default. Other keys (for example max_source_bytes) are not read.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException for a value that is not an int or a string of digits
     */
    public static function fromArray(array $config): self
    {
        $arguments = [];

        foreach (self::KEYS as $key => $argument) {
            if (! array_key_exists($key, $config)) {
                continue;
            }

            $value = $config[$key];

            if (is_string($value) && $value !== '' && ctype_digit($value) && strlen(ltrim($value, '0')) <= 18) {
                $value = (int) $value;
            }

            if (! is_int($value)) {
                throw new InvalidArgumentException("Limits {$key} must be an integer or a string of digits, got ".get_debug_type($config[$key]).'.');
            }

            $arguments[$argument] = $value;
        }

        try {
            return new self(...$arguments);
        } catch (InvalidArgumentException $e) {
            $message = str_replace(array_values(self::KEYS), array_keys(self::KEYS), $e->getMessage());

            throw new InvalidArgumentException($message, 0, $e);
        }
    }
}
