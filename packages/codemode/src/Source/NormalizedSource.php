<?php

declare(strict_types=1);

namespace CodeMode\Source;

/**
 * A source after SourceNormalizer, with the number of lines it removed in
 * front. The host adds $lineOffset to RunError::$line (rule 14.15).
 */
final readonly class NormalizedSource
{
    public function __construct(
        public string $source,
        public int $lineOffset = 0,
        public bool $fenceRemoved = false,
    ) {}
}
