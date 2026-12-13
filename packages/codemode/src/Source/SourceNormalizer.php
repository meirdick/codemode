<?php

declare(strict_types=1);

namespace CodeMode\Source;

/**
 * Removes one Markdown fence around the whole source and reports the line
 * offset (SPEC.md rule 14.15). It makes no other change (rule 14.17) and
 * has no JavaScript parser.
 *
 * A fence is three backticks with an optional js, javascript or ts tag (in
 * any case) on the first line, and three backticks on the last line.
 * Whitespace around the fence is removed with it.
 */
final class SourceNormalizer
{
    private const FENCE = '/\A\s*```[ \t]*(?:js|javascript|ts)?[ \t]*\r?\n(.*?)\r?\n?[ \t]*```\s*\z/si';

    public function normalize(string $source): NormalizedSource
    {
        if (preg_match(self::FENCE, $source, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return new NormalizedSource($source);
        }

        [$body, $offset] = $matches[1];

        return new NormalizedSource($body, substr_count($source, "\n", 0, $offset), true);
    }
}
