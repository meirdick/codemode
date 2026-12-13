<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Facades\Mcp;
use Workbench\App\Mcp\Servers\ShopCatalogServer;
use Workbench\App\Mcp\Servers\ShopDirectServer;
use Workbench\App\Mcp\Servers\ShopServer;
use Workbench\App\Shop\ShopData;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ShopData::class);
    }

    public function boot(): void
    {
        Mcp::web('/mcp/shop', ShopServer::class);
        Mcp::web('/mcp/shop-catalog', ShopCatalogServer::class);
        Mcp::web('/mcp/shop-direct', ShopDirectServer::class);
        Mcp::web('/mcp/shop-private', ShopServer::class)->middleware('auth');
    }
}
