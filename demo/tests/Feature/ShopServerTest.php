<?php

use App\Mcp\Servers\ShopServer;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Mcp\Tools\ExecuteCode;

/**
 * How an app tests a server in code mode: Runner::fake() for the runner,
 * a real run on the interpreter, and the clock pinned with Carbon.
 */
it('runs a program on a fake runner', function (): void {
    $runner = Runner::fake(['total' => 3]);

    ShopServer::tool(ExecuteCode::class, ['code' => 'return 1;'])
        ->assertOk()
        ->assertSee('{"ok":true,"result":{"total":3},"logs":[],"toolCalls":0}');

    $runner->assertRan('return 1;');
    $runner->assertRanTimes(1);
});

it('calls a real tool from a fake run', function (): void {
    Runner::fake(fn (string $source, ToolBridge $bridge) => $bridge->call('get_order', ['order_id' => 1137])['status']);

    ShopServer::tool(ExecuteCode::class, ['code' => 'x'])->assertSee('"result":"delivered"');
});

it('runs a real program on the interpreter runner', function (): void {
    config(['codemode.default' => 'interpreter']);

    ShopServer::tool(ExecuteCode::class, ['code' => '```js
const page = await tools.list_orders({ status: "pending", limit: 3 });
return page.data.map((o) => o.number);
```'])->assertSee('{"ok":true,"result":["SO-1191","SO-1142","SO-1122"],"logs":[],"toolCalls":1}');
});

it('pins the program clock and the seed with Carbon (rule 14.13)', function (string $runner): void {
    config(['codemode.default' => $runner]);
    $this->travelTo('2026-12-01T00:00:00Z');

    ShopServer::tool(ExecuteCode::class, ['code' => 'return [Date.now(), new Date().toISOString(), Math.random()];'])
        ->assertSee('"result":[1796083200000,"2026-12-01T00:00:00.000Z",0.00006295018829405308]', false);
})->with(['interpreter', 'process']);

it('gives a real clock without Carbon test time', function (): void {
    config(['codemode.default' => 'interpreter']);

    $before = (int) floor(microtime(true) * 1000);
    $now = executeCode('return Date.now();')->envelope()->result;

    expect($now)->toBeGreaterThanOrEqual($before)->toBeLessThan($before + 60000);
});
