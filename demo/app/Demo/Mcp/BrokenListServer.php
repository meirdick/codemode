<?php

declare(strict_types=1);

namespace App\Demo\Mcp;

use App\Demo\Mcp\Tools\Wait;
use App\Demo\Mcp\Tools\WaitAgain;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;

/** Demo tooling: two tools with one name, so the tool list of a run throws. */
#[Name('Broken List Server')]
class BrokenListServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => [Wait::class, WaitAgain::class],
    ];
}
