<?php

declare(strict_types=1);

namespace App\Demo;

use RuntimeException;

/**
 * Demo tooling switch. The demo routes (/mcp/corpus, /mcp/faults*), the
 * demo runner names and the demo commands exist only with DEMO_TOOLING=true,
 * and never in production. /mcp/corpus acts as an admin with no sign-in, so
 * it must not be on by default.
 */
final class Tooling
{
    public static function enabled(): bool
    {
        return config('demo.tooling') === true && ! app()->isProduction();
    }

    /** For the demo commands. */
    public static function require(): void
    {
        if (! self::enabled()) {
            throw new RuntimeException('Demo tooling is off. Set DEMO_TOOLING=true in .env (never in production): the demo commands need the routes /mcp/corpus and /mcp/faults and the demo runner names.');
        }
    }
}
