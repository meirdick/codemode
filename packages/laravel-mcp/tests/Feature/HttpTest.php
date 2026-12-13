<?php

declare(strict_types=1);

use CodeMode\Mcp\Tests\Fixtures\AccountServer;
use Illuminate\Auth\GenericUser;
use Laravel\Mcp\Facades\Mcp;

/*
 * A client session over HTTP: initialize, tools/list, then tools/call of
 * search_tools, execute_tools and execute_code, as real JSON-RPC requests.
 */

beforeEach(function (): void {
    Mcp::web('/mcp/account', AccountServer::class)->middleware('auth');
});

it('answers a 2025-11-25 session: initialize, tools/list and the three meta-tools', function (): void {
    $headers = ['Accept' => 'application/json, text/event-stream'];

    $this->postJson('/mcp/shop', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
        'protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1'],
    ]], $headers)
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-11-25')
        ->assertJsonPath('result.serverInfo.name', 'Shop Server')
        ->assertJsonPath('result.capabilities.tools.listChanged', false);

    $headers['MCP-Protocol-Version'] = '2025-11-25';

    $tools = $this->postJson('/mcp/shop', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $headers)->assertOk()->json('result.tools');

    expect(array_column($tools, 'name'))->toBe(['search_tools', 'execute_tools', 'execute_code'])
        ->and($tools[2]['inputSchema'])->toEqual([
            'type' => 'object',
            'properties' => ['code' => ['type' => 'string', 'description' => 'The program: JavaScript, the body of an async function. End it with return <answer>.']],
            'required' => ['code'],
        ])
        ->and($tools[2]['annotations'])->toBe(['title' => 'Execute Code', 'openWorldHint' => true])
        ->and(strlen($tools[2]['description']))->toBeLessThanOrEqual(16384);

    $search = rpc($this->postJson('/mcp/shop', ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => [
        'name' => 'search_tools', 'arguments' => ['query' => 'refund'],
    ]], $headers)->assertOk());

    expect(array_column(json_decode($search['result']['content'][0]['text'], true)['tools'], 'name'))->toContain('create_refund', 'list_refunds');

    $execute = rpc($this->postJson('/mcp/shop', ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => [
        'name' => 'execute_tools', 'arguments' => ['calls' => [['name' => 'get_customer', 'arguments' => ['customer_id' => 12]]]],
    ]], $headers)->assertOk());

    expect(json_decode($execute['result']['content'][0]['text'], true)['results'][0]['structuredContent']['name'])->toBe('Ben Becker');

    $code = $this->postJson('/mcp/shop', ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => [
        'name' => 'execute_code', 'arguments' => ['code' => "const c = await tools.get_customer({ customer_id: 12 });\nconst o = await tools.list_orders({ customer_id: 12, limit: 50 });\nreturn { name: c.name, orders: o.data.length };"],
    ]], $headers)->assertOk()->assertHeader('Content-Type', 'application/json');

    expect($code->json('result.isError'))->toBeFalse()
        ->and($code->json('result.content.0.text'))->toBe('{"ok":true,"result":{"name":"Ben Becker","orders":12},"logs":[],"toolCalls":2}');
});

it('answers a 2026-07-28 session with server/discover', function (): void {
    mcp('/mcp/shop', 'server/discover')
        ->assertOk()
        ->assertJsonPath('result._meta', ['io.modelcontextprotocol/serverInfo' => ['name' => 'Shop Server', 'version' => '0.0.1']]);

    $call = mcp('/mcp/shop', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return 6 * 7;']])->assertOk();

    expect($call->json('result.content.0.text'))->toBe('{"ok":true,"result":42,"logs":[],"toolCalls":0}')
        ->and($call->json('result.isError'))->toBeFalse();
});

it('sends a failed run with isError true', function (): void {
    $call = mcp('/mcp/shop', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return await tools.get_order({ order_id: 9 });']])->assertOk();

    expect($call->json('result.isError'))->toBeTrue()
        ->and(httpAnswer($call)['error']['type'])->toBe('tool');
});

it('streams the notifications of the tools before the answer', function (): void {
    $this->actingAs(new GenericUser(['id' => 7, 'name' => 'Ada', 'is_admin' => false]));

    $response = mcp('/mcp/account', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return await tools.steps({});']])->assertOk();
    $messages = rpcMessages($response);

    expect($messages[0]['method'])->toBe('notifications/message')
        ->and($messages[0]['params'])->toBe(['level' => 'info', 'data' => 'step one'])
        ->and($messages[1]['result']['content'][0]['text'])->toBe('{"ok":true,"result":"done","logs":[],"toolCalls":1}');
});

it('applies the middleware of the route to execute_code and gives each user their tools', function (): void {
    mcp('/mcp/account', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return 1;']])->assertUnauthorized();

    $this->actingAs(new GenericUser(['id' => 7, 'name' => 'Ada', 'is_admin' => false]));

    $call = mcp('/mcp/account', 'tools/call', ['name' => 'execute_code', 'arguments' => [
        'code' => "const me = await tools.who_am_i({});\nlet report = null;\ntry { report = await tools.admin_report({}); } catch (e) { report = e.name; }\nreturn { me: me.name, report };",
    ]])->assertOk();

    expect(httpAnswer($call)['result'])->toBe(['me' => 'Ada', 'report' => 'TypeError']);

    $this->actingAs(new GenericUser(['id' => 1, 'name' => 'Grace', 'is_admin' => true]));

    $call = mcp('/mcp/account', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return [(await tools.who_am_i({})).name, await tools.admin_report({})];']])->assertOk();

    expect(httpAnswer($call)['result'])->toBe(['Grace', ['revenue' => 100]]);
});
