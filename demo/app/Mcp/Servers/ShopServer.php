<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\Shop;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\ToolSearch;

/**
 * The shop server, in code mode.
 *
 * tools/list gives search_tools, execute_tools and execute_code.
 * - execute_code: a program can call the read tools under CodeMode::class.
 * - search_tools and execute_tools: all 17 tools. The two tools that change
 *   data are only there: a program cannot call them in a loop.
 */
#[Name('Shop Server')]
#[Instructions('Admin tools of an online shop. Money is in integer cents. Today is 2026-12-01.')]
class ShopServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => ShopTools::READ,
        ToolSearch::class => [Shop\CreateRefund::class, Shop\UpdateOrderStatus::class],
    ];
}
