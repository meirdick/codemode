<?php

declare(strict_types=1);

use CodeMode\Laravel\Description;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\Tests\Fixtures\BootingServer;
use CodeMode\Mcp\Tests\Fixtures\BothKeysServer;
use CodeMode\Mcp\Tests\Fixtures\ClashingServer;
use CodeMode\Mcp\Tests\Fixtures\DeleteCustomer;
use CodeMode\Mcp\Tests\Fixtures\ManualServer;
use CodeMode\Mcp\Tests\Fixtures\MixedServer;
use CodeMode\Mcp\Tests\Fixtures\PagedServer;
use CodeMode\Mcp\Tests\Fixtures\Ping;
use CodeMode\Mcp\Tests\Fixtures\PlainServer;
use CodeMode\Mcp\Tests\Fixtures\RewriteInBootServer;
use CodeMode\Mcp\Tests\Fixtures\SearchOnlyServer;
use CodeMode\Mcp\Tools\ExecuteCode;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Workbench\App\Mcp\Servers\ShopServer;
use Workbench\App\Mcp\Tools\Shop\GetCustomer;
use Workbench\App\Mcp\Tools\Shop\GetOrder;

/*
 * SPEC.md rules 14.8, 14.34, 14.35 and 14.36: which meta-tools a server
 * lists, and which tools each one covers. Real JSON-RPC requests over HTTP.
 */

beforeEach(function (): void {
    Mcp::web('/mcp/both', BothKeysServer::class);
    Mcp::web('/mcp/search-only', SearchOnlyServer::class);
    Mcp::web('/mcp/plain', PlainServer::class);
    Mcp::web('/mcp/mixed', MixedServer::class);
    Mcp::web('/mcp/paged', PagedServer::class);
});

function listNames(string $uri, array $params = []): array
{
    return array_column(mcp($uri, 'tools/list', $params)->assertOk()->json('result.tools'), 'name');
}

function searchNames(string $uri): array
{
    $text = mcp($uri, 'tools/call', ['name' => 'search_tools', 'arguments' => ['query' => '', 'limit' => 50]])->assertOk()->json('result.content.0.text');

    return array_column(json_decode($text, true)['tools'], 'name');
}

function executeTools(string $uri, string $name, array $arguments): array
{
    $message = rpc(mcp($uri, 'tools/call', ['name' => 'execute_tools', 'arguments' => ['calls' => [['name' => $name, 'arguments' => $arguments]]]])->assertOk());

    return json_decode($message['result']['content'][0]['text'], true);
}

function executeCode(string $uri, string $code): array
{
    return httpAnswer(mcp($uri, 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => $code]])->assertOk());
}

it('gives the three meta-tools for the CodeMode key alone (14.34)', function (): void {
    expect(listNames('/mcp/shop'))->toBe(['search_tools', 'execute_tools', 'execute_code'])
        ->and(searchNames('/mcp/shop'))->toHaveCount(17)
        ->and(executeTools('/mcp/shop', 'get_customer', ['customer_id' => 12])['results'][0]['structuredContent']['name'])->toBe('Ben Becker')
        ->and(executeCode('/mcp/shop', 'return (await tools.get_customer({ customer_id: 12 })).name;'))
        ->toBe(['ok' => true, 'result' => 'Ben Becker', 'logs' => [], 'toolCalls' => 1]);
});

it('covers both lists with search_tools and execute_tools and only the CodeMode list with execute_code (14.35)', function (): void {
    expect(listNames('/mcp/both'))->toBe(['search_tools', 'execute_tools', 'execute_code'])
        ->and(searchNames('/mcp/both'))->toBe(['get_customer', 'get_order', 'delete_customer'])
        ->and(executeTools('/mcp/both', 'delete_customer', ['customer_id' => 5]))
        ->toBe(['ok' => true, 'results' => [['name' => 'delete_customer', 'content' => [['type' => 'text', 'text' => 'Customer 5 deleted.']], 'isError' => false]]]);

    $answer = executeCode('/mcp/both', 'return await tools.delete_customer({ customer_id: 5 });');

    expect($answer['ok'])->toBeFalse()
        ->and($answer['error']['type'])->toBe('runtime')
        ->and($answer['error']['message'])->toStartWith('TypeError: tools.delete_customer is not a function')
        ->and($answer['toolCalls'])->toBe(0)
        ->and(executeCode('/mcp/both', 'return Object.keys(tools);')['result'])->toBe(['get_customer', 'get_order']);

    $description = collect(mcp('/mcp/both', 'tools/list')->json('result.tools'))->firstWhere('name', 'execute_code')['description'];

    expect($description)->toContain('get_customer(input: {', 'get_order(input: {', Description::NAME_RULE)
        ->not->toContain('delete_customer');
});

it('gives no execute_code to a server with the trait and no CodeMode key (14.35)', function (): void {
    expect(listNames('/mcp/search-only'))->toBe(['search_tools', 'execute_tools'])
        ->and(listNames('/mcp/plain'))->toBe(['ping', 'pong'])
        ->and(listNames('/mcp/shop-catalog'))->toBe(['search_tools', 'execute_tools']);

    expect(mcp('/mcp/search-only', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return 1;']])->json('error.message'))
        ->toBe('Tool [execute_code] not found.');
});

it('keeps plain tools beside the keys in their place, and lists a tool of both lists once', function (): void {
    expect(listNames('/mcp/mixed'))->toBe(['ping', 'search_tools', 'execute_tools', 'execute_code', 'pong'])
        ->and(searchNames('/mcp/mixed'))->toBe(['get_order', 'get_customer', 'delete_customer'])
        ->and(mcp('/mcp/mixed', 'tools/call', ['name' => 'ping', 'arguments' => []])->json('result.content.0.text'))->toBe('pong')
        ->and(executeCode('/mcp/mixed', 'return Object.keys(tools);')['result'])->toBe(['get_order', 'get_customer'])
        ->and(executeCode('/mcp/mixed', 'return (await tools.get_order({ order_id: 1001 })).number;')['result'])->toBe('SO-1001')
        ->and(executeCode('/mcp/mixed', 'return [typeof tools.ping, typeof tools.pong, typeof tools.search_tools, typeof tools.execute_tools, typeof tools.execute_code, typeof tools.delete_customer];')['result'])
        ->toBe(['undefined', 'undefined', 'undefined', 'undefined', 'undefined', 'undefined']);
});

it('pages tools/list with execute_code in it', function (): void {
    $first = mcp('/mcp/paged', 'tools/list')->assertOk();

    expect(array_column($first->json('result.tools'), 'name'))->toBe(['ping', 'search_tools']);

    $second = mcp('/mcp/paged', 'tools/list', ['cursor' => $first->json('result.nextCursor')])->assertOk();

    expect(array_column($second->json('result.tools'), 'name'))->toBe(['execute_tools', 'execute_code']);

    $third = mcp('/mcp/paged', 'tools/list', ['cursor' => $second->json('result.nextCursor')])->assertOk();

    expect(array_column($third->json('result.tools'), 'name'))->toBe(['pong'])
        ->and($third->json('result.nextCursor'))->toBeNull()
        ->and(listNames('/mcp/paged', ['per_page' => 50]))->toBe(['ping', 'search_tools', 'execute_tools', 'execute_code', 'pong']);
});

it('treats CodeMode::class as ToolSearch::class when code mode is off, and builds no runner (14.8)', function (): void {
    config(['codemode.enabled' => false]);
    $runner = Runner::fake(1);

    expect(listNames('/mcp/both'))->toBe(['search_tools', 'execute_tools'])
        ->and(searchNames('/mcp/both'))->toBe(['get_customer', 'get_order', 'delete_customer'])
        ->and(executeTools('/mcp/both', 'get_order', ['order_id' => 1001])['ok'])->toBeTrue();

    expect(mcp('/mcp/both', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return 1;']])->json('error.message'))
        ->toBe('Tool [execute_code] not found.');

    $runner->assertNothingRan();

    expect(Runner::kept())->toBe([]);
});

it('answers the off text from an ExecuteCode listed by hand when code mode is off', function (): void {
    config(['codemode.enabled' => false]);
    $runner = Runner::fake(1);

    $response = ManualServer::tool(ExecuteCode::class, ['code' => 'return 1;']);

    expect(answerText($response))->toBe('Code mode is off on this server.')
        ->and(listed(ManualServer::tools())['execute_code']['description'])->toBe('Code mode is off on this server.');

    $response->assertHasErrors();
    $runner->assertNothingRan();
});

it('refuses an ExecuteCode listed by hand while code mode is on: it has no tools, and the server lists no execute_tools (14.26, 14.28)', function (): void {
    config(['codemode.default' => 'workerd']);
    $runner = Runner::fake(1);

    expect(fn () => ManualServer::tools())->toThrow(LogicException::class, ExecuteCode::NO_CATALOG);

    Exceptions::fake();

    $response = ManualServer::tool(ExecuteCode::class, ['code' => 'return 1;']);

    $response->assertHasErrors();
    expect(answerText($response))->not->toContain('execute_tools')->not->toContain('"ok"');
    Exceptions::assertReported(fn (LogicException $e): bool => $e->getMessage() === ExecuteCode::NO_CATALOG);
    $runner->assertNothingRan();
});

it('makes the ExecuteCode of the test helpers without a catalog, and the server object runs the call', function (): void {
    expect((new ExecuteCode)->name())->toBe('execute_code')
        ->and(answer(ShopServer::tool(ExecuteCode::class, ['code' => 'return 1;']))['result'])->toBe(1);
});

it('lists the tools that boot() adds', function (): void {
    expect(answer(BootingServer::tool(ExecuteCode::class, ['code' => 'return Object.keys(tools);']))['result'])
        ->toBe(['get_order', 'get_customer']);
});

it('works without the trait when boot() calls CodeMode::rewrite()', function (): void {
    expect(names(RewriteInBootServer::tools()))->toBe(['search_tools', 'execute_tools', 'execute_code'])
        ->and(answer(RewriteInBootServer::tool(ExecuteCode::class, ['code' => 'return (await tools.get_customer({ customer_id: 1 })).id;']))['result'])->toBe(1);
});

it('refuses a plain tool named execute_code beside the CodeMode key', function (): void {
    ClashingServer::tools();
})->throws(InvalidArgumentException::class, 'Duplicate server tool name [execute_code].');

it('rewrites the key once and keeps every other entry', function (): void {
    $tools = [Ping::class, CodeMode::class => [GetOrder::class], ToolSearch::class => [DeleteCustomer::class, GetOrder::class]];
    $once = CodeMode::rewrite($tools);

    expect(array_keys($once))->toBe([0, ToolSearch::class, 1])
        ->and($once[0])->toBe(Ping::class)
        ->and($once[ToolSearch::class])->toBe([GetOrder::class, DeleteCustomer::class])
        ->and($once[1])->toBeInstanceOf(ExecuteCode::class)
        ->and(CodeMode::rewrite($once))->toBe($once)
        ->and(CodeMode::rewrite([ToolSearch::class => [GetOrder::class]]))->toBe([ToolSearch::class => [GetOrder::class]]);
});

it('refuses a CodeMode entry that is not a list of tools', function (array $tools, string $message): void {
    expect(fn () => CodeMode::rewrite($tools))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'not an array' => [[CodeMode::class => GetOrder::class], 'The CodeMode::class entry must contain an array of tools.'],
    'not a tool' => [[CodeMode::class => [stdClass::class]], 'CodeMode::class entries must be tool instances or tool class names.'],
    'ToolSearch not an array' => [[CodeMode::class => [GetOrder::class], ToolSearch::class => GetCustomer::class], 'The ToolSearch::class entry must contain an array of tools.'],
]);

it('registers ExecuteCode for the test helpers of laravel/mcp', function (): void {
    ShopServer::tools()->assertRegistered(ExecuteCode::class);
    SearchOnlyServer::tools()->assertNotRegistered(ExecuteCode::class);
});
