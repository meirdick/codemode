<?php

declare(strict_types=1);

namespace App\Demo\Mcp;

use App\Demo\Mcp\Tools\Flaky;
use App\Demo\Mcp\Tools\Wait;
use App\Mcp\Tools\Shop\GetOrder;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;

/** Demo tooling: the server of codemode:failures. */
#[Name('Faults Server')]
class FaultsServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => [GetOrder::class, Wait::class, Flaky::class],
    ];
}
