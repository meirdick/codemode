<?php

use App\Demo\Http\ActAsCorpusAdmin;
use App\Demo\Mcp\BrokenListServer;
use App\Demo\Mcp\CorpusShopServer;
use App\Demo\Mcp\FaultsServer;
use App\Demo\Tooling;
use App\Mcp\Servers\ShopServer;
use Laravel\Mcp\Facades\Mcp;

// The shop server for signed-in staff (Sanctum token). A program runs as the
// user of the request. Tools that the user may not see are not in the
// execute_code description, and a program cannot call them.
Mcp::web('/mcp/shop/staff', ShopServer::class)->middleware('auth:sanctum');

// Demo tooling, only with DEMO_TOOLING=true and never in production. An app
// does not need these routes.
if (Tooling::enabled()) {
    // The corpus route: all 17 tools under CodeMode::class, as a synthetic
    // admin with no sign-in, so the corpus programs see every tool, as under
    // node. Requests from loopback only.
    Mcp::web('/mcp/corpus', CorpusShopServer::class)->middleware(ActAsCorpusAdmin::class);

    // The servers of codemode:failures.
    Mcp::web('/mcp/faults', FaultsServer::class);
    Mcp::web('/mcp/faults/broken', BrokenListServer::class);
}
