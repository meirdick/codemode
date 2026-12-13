<?php

declare(strict_types=1);

namespace Workbench\App\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\ToolSearch;

#[Name('Shop Server')]
#[Instructions('Admin tools of an online shop. Money is in integer cents. Today is 2026-12-01.')]
class ShopCatalogServer extends Server
{
    protected array $tools = [
        ToolSearch::class => ShopTools::ALL,
    ];
}
