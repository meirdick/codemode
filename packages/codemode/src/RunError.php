<?php

declare(strict_types=1);

namespace CodeMode;

use InvalidArgumentException;

/**
 * A program error (SPEC.md section 7).
 */
final readonly class RunError
{
    /** Rule 7.8. */
    public const MAX_MESSAGE_BYTES = 4096;

    public string $message;

    /**
     * The message is cut to 4096 bytes on a UTF-8 character boundary (rule 7.8).
     *
     * @param  int|null  $line  1-based, in the source that the runner received (rule 3.7)
     * @param  int|null  $column  1-based
     *
     * @throws InvalidArgumentException for a line or column below 1
     */
    public function __construct(
        public ErrorType $type,
        string $message,
        public ?int $line = null,
        public ?int $column = null,
    ) {
        if (($line !== null && $line < 1) || ($column !== null && $column < 1)) {
            throw new InvalidArgumentException('RunError line and column are 1-based.');
        }

        $this->message = self::cut($message);
    }

    /**
     * Cut a text to at most $bytes bytes, on a UTF-8 character boundary.
     */
    public static function cut(string $text, int $bytes = self::MAX_MESSAGE_BYTES): string
    {
        if (strlen($text) <= $bytes) {
            return $text;
        }

        $end = $bytes;

        // Step back over continuation bytes (10xxxxxx) to the start of the cut character.
        while ($end > 0 && (ord($text[$end]) & 0xC0) === 0x80) {
            $end--;
        }

        return substr($text, 0, $end);
    }

    /**
     * The same error with the line moved by $offset (rule 14.15: the host
     * adds the line offset of a removed fence).
     */
    public function withLineOffset(int $offset): self
    {
        return $this->line === null || $offset === 0
            ? $this
            : new self($this->type, $this->message, $this->line + $offset, $this->column);
    }
}
