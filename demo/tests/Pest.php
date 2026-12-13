<?php

use App\Demo\McpCall;
use App\Shop\ShopData;
use CodeMode\Laravel\Events\ProgramExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

// No test child may leave a core: a core can hold tool results (packages/codemode/README.md).
CodeMode\NoCoreDump::apply();

pest()->extend(TestCase::class)->in('Feature');

/**
 * POST one JSON-RPC message to an MCP route of the app, the way a
 * 2026-07-28 client does (no session).
 *
 * @param  array<string, mixed>  $params
 */
function mcp(string $uri, string $method, array $params = [], ?string $token = null): TestResponse
{
    $params['_meta'] = [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
        'io.modelcontextprotocol/clientCapabilities' => (object) [],
    ];

    // Each request authenticates again and gets fresh shop data, as two
    // separate HTTP requests would.
    app('auth')->forgetGuards();
    app()->forgetInstance(ShopData::class);

    return test()->postJson($uri, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], [
        'Accept' => 'application/json, text/event-stream',
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => $method,
        ...(isset($params['name']) ? ['Mcp-Name' => $params['name']] : []),
        ...($token !== null ? ['Authorization' => "Bearer {$token}"] : []),
    ]);
}

/**
 * tools/call of a tool, parsed as the client sees it.
 *
 * @param  array<string, mixed>  $arguments
 */
function callTool(string $name, array $arguments, string $uri, ?string $token = null): McpCall
{
    // The journal of the run (ProgramExecuted::$toolNames), for Corpus::compare().
    $executed = null;
    Event::listen(ProgramExecuted::class, function (ProgramExecuted $e) use (&$executed): void {
        $executed = $e;
    });

    $response = mcp($uri, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments], $token);
    $body = $response->baseResponse instanceof StreamedResponse
        ? $response->streamedContent()
        : (string) $response->getContent();

    $call = McpCall::parse(1, $response->getStatusCode(), (string) $response->headers->get('Content-Type'), $body, 0.0);
    $call->executed = $executed;

    return $call;
}

/**
 * tools/call execute_code, parsed as the client sees it.
 */
function executeCode(string $code, string $uri = '/mcp/corpus', ?string $token = null): McpCall
{
    return callTool('execute_code', ['code' => $code], $uri, $token);
}
