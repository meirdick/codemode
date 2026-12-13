<?php

declare(strict_types=1);

namespace App\Demo\Mcp;

use App\Mcp\Servers\ShopTools;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;

/**
 * Demo tooling. The corpus server: all 17 shop tools under CodeMode::class,
 * as the reference harness has them, so that the corpus programs (some call
 * create_refund) run as they ran under node. An app does not need it.
 */
#[Name('Shop Server')]
#[Instructions('Admin tools of an online shop. Money is in integer cents. Today is 2026-12-01.')]
class CorpusShopServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        CodeMode::class => ShopTools::ALL,
    ];
}
