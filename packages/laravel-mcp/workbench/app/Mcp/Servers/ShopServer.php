<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Servers;

use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;

/**
 * The 17 shop tools with search_tools, execute_tools and execute_code.
 */
#[Name('Shop Server')]
#[Instructions('Admin tools of an online shop. Money is in integer cents. Today is 2026-12-01.')]
class ShopServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => ShopTools::ALL,
    ];
}
