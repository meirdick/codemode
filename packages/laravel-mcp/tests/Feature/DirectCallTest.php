<?php

declare(strict_types=1);

use CodeMode\Mcp\Tests\Fixtures\AccountServer;
use CodeMode\Mcp\Tests\Fixtures\DirectAlsoServer;
use CodeMode\Mcp\Tests\Fixtures\HyphenServer;
use Laravel\Mcp\Facades\Mcp;
use Workbench\App\Mcp\Servers\ShopServer;

/*
 * Q10: models call the names of the execute_code signatures as direct MCP
 * tools. The description says that they exist only inside a program, and a
 * direct call of such a name gets a text that says where to call it.
 */

beforeEach(function (): void {
    Mcp::web('/mcp/direct-also', DirectAlsoServer::class);
    Mcp::web('/mcp/hyphen', HyphenServer::class);
    Mcp::web('/mcp/account-open', AccountServer::class);
});

function directCallError(string $uri, string $name): array
{
    return rpc(mcp($uri, 'tools/call', ['name' => $name, 'arguments' => (object) []]))['error'] ?? [];
}

it('says in the description that the tools exist only inside a program', function (): void {
    expect(listed(ShopServer::tools())['execute_code']['description'])
        ->toContain('- The tools below exist only inside a program. You cannot call them directly.');
});

it('names the scope tools that the server also lists directly', function (): void {
    expect(names(DirectAlsoServer::tools()))->toBe(['get_order', 'search_tools', 'execute_tools', 'execute_code'])
        ->and(listed(DirectAlsoServer::tools())['execute_code']['description'])
        ->toContain('- The tools below exist only inside a program. You cannot call them directly, except get_order.');

    expect(rpc(mcp('/mcp/direct-also', 'tools/call', ['name' => 'get_order', 'arguments' => ['order_id' => 1001]]))['result']['isError'] ?? null)->toBeFalse();
});

it('answers a direct call of a scope tool with the place to call it', function (): void {
    expect(directCallError('/mcp/shop', 'get_order'))->toBe([
        'code' => -32602,
        'message' => 'Tool [get_order] not found. get_order is not a listed tool. Call it in execute_code as tools.get_order(...). Or run it with execute_tools.',
    ]);
});

it('answers a direct call of a tool that only execute_tools runs', function (): void {
    expect(directCallError('/mcp/direct-also', 'delete_customer')['message'])
        ->toBe('Tool [delete_customer] not found. delete_customer is not a listed tool. Run it with execute_tools.');
});

it('gives the program name and the MCP name when they differ', function (): void {
    expect(directCallError('/mcp/hyphen', 'get-report')['message'])
        ->toBe('Tool [get-report] not found. get-report is not a listed tool. Call it in execute_code as tools.get_report(...). Or run it with execute_tools.')
        ->and(directCallError('/mcp/hyphen', 'get_report')['message'])
        ->toBe('Tool [get_report] not found. get_report is not a listed tool. Call it in execute_code as tools.get_report(...). Or run get-report with execute_tools.');
});

it('keeps the laravel/mcp text for an unknown name and for a tool that the request may not see', function (): void {
    expect(directCallError('/mcp/shop', 'nope'))->toBe(['code' => -32602, 'message' => 'Tool [nope] not found.'])
        ->and(directCallError('/mcp/account-open', 'admin_report')['message'])->toBe('Tool [admin_report] not found.');
});

it('keeps the laravel/mcp text with code mode off', function (): void {
    config(['codemode.enabled' => false]);

    expect(directCallError('/mcp/shop', 'get_order')['message'])->toBe('Tool [get_order] not found.');
});
