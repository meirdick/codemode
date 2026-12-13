<?php

declare(strict_types=1);

use CodeMode\Mcp\Tests\Fixtures\ClosedServer;
use CodeMode\Mcp\Tests\Fixtures\ReadOnlyServer;
use CodeMode\Mcp\Tests\Fixtures\SafeWriteServer;
use CodeMode\Mcp\Tools\ExecuteCode;
use Workbench\App\Mcp\Servers\ShopServer;

/*
 * Q7: the annotations of execute_code come from the tools in scope (SPEC.md
 * rule 14.36a). Q6: the calls-that-ran hint asks not to repeat calls that
 * change data only when a tool in scope can change data (rule 14.27).
 */

function executeCodeAnnotations(string $server): array
{
    return listed($server::tools())['execute_code']['annotations'];
}

it('marks execute_code read-only when every tool in scope is read-only', function (): void {
    // DeleteCustomer is only under ToolSearch::class: it is not in scope.
    expect(executeCodeAnnotations(ReadOnlyServer::class))->toBe(['title' => 'Execute Code', 'readOnlyHint' => true, 'openWorldHint' => true])
        ->and(executeCodeAnnotations(ClosedServer::class))->toBe(['title' => 'Execute Code', 'readOnlyHint' => true, 'openWorldHint' => false]);
});

it('marks execute_code not destructive when no tool in scope that writes is destructive', function (): void {
    expect(executeCodeAnnotations(SafeWriteServer::class))->toBe(['title' => 'Execute Code', 'destructiveHint' => false, 'openWorldHint' => false]);
});

it('keeps the MCP defaults for a scope with tools that say nothing', function (): void {
    expect(executeCodeAnnotations(ShopServer::class))->toBe(['title' => 'Execute Code', 'openWorldHint' => true]);
});

it('asks not to repeat calls that change data only when a tool in scope can change data', function (): void {
    $source = 'await tools.closed_reader({}); throw new Error("stop");';

    expect(answer(ReadOnlyServer::tool(ExecuteCode::class, ['code' => $source]))['error']['message'])
        ->toBe('Error: stop. These tool calls ran: closed_reader (1).')
        ->and(answer(SafeWriteServer::tool(ExecuteCode::class, ['code' => $source]))['error']['message'])
        ->toBe('Error: stop. These tool calls ran: closed_reader (1). Do not repeat calls that change data.');
});
