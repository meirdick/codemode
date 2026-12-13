<?php

declare(strict_types=1);

use CodeMode\Mcp\Tests\TestCase;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Testing\TestListResponse;
use Laravel\Mcp\Server\Testing\TestResponse as McpTestResponse;
use Laravel\Mcp\Transport\JsonRpcRequest;

// No test child may leave a core: a core can hold tool results (packages/codemode/README.md).
CodeMode\NoCoreDump::apply();

require_once __DIR__.'/Fixtures/Fixtures.php';

pest()->extend(TestCase::class)->in('Feature', 'Corpus');

/**
 * The text of the last content item of an MCP test response.
 */
function answerText(McpTestResponse $response): string
{
    $content = (fn () => $this->response->toArray())->call($response);

    return $content['result']['content'][array_key_last($content['result']['content'])]['text'] ?? '';
}

/**
 * The answer that execute_code sends, decoded. With $objects, JSON objects
 * stay stdClass, so {} and [] stay different.
 *
 * @return ($objects is true ? stdClass : array<string, mixed>)
 */
function answer(McpTestResponse $response, bool $objects = false): array|stdClass
{
    return json_decode(answerText($response), ! $objects, 512, JSON_THROW_ON_ERROR);
}

/**
 * @return list<string>
 */
function names(TestListResponse $response): array
{
    return array_column((fn () => $this->items)->call($response), 'name');
}

/**
 * The tools of a tools/list test response, by name.
 *
 * @return array<string, array<string, mixed>>
 */
function listed(TestListResponse $response): array
{
    return array_column((fn () => $this->items)->call($response), null, 'name');
}

/**
 * POST one JSON-RPC message to an MCP route, as a 2026-07-28 client does.
 *
 * @param  array<string, mixed>  $params
 */
function mcp(string $uri, string $method, array $params = [], int $id = 1): TestResponse
{
    $params['_meta'] = [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
        'io.modelcontextprotocol/clientCapabilities' => (object) [],
    ];

    $message = ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params];
    $request = new JsonRpcRequest($id, $method, $params);

    return test()->postJson($uri, $message, [
        'Accept' => 'application/json, text/event-stream',
        'MCP-Protocol-Version' => '2026-07-28',
        ...$request->mirroredHeaders(),
    ]);
}

/**
 * The decoded answer of a tools/call execute_code over HTTP.
 *
 * @return array<string, mixed>
 */
function httpAnswer(TestResponse $response): array
{
    return json_decode((string) $response->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * The last JSON-RPC message of an HTTP response: a plain JSON body, or the
 * last "data:" event of a text/event-stream body (a tool that sends
 * notifications, or execute_tools).
 *
 * @return array<string, mixed>
 */
function rpc(TestResponse $response): array
{
    $type = (string) $response->headers->get('Content-Type');

    if (! str_starts_with($type, 'text/event-stream')) {
        return $response->json();
    }

    $messages = [];

    foreach (preg_split('/\R/', $response->streamedContent()) ?: [] as $line) {
        if (str_starts_with($line, 'data:')) {
            $messages[] = json_decode(trim(substr($line, 5)), true, 512, JSON_THROW_ON_ERROR);
        }
    }

    return $messages === [] ? [] : $messages[array_key_last($messages)];
}

/**
 * Every JSON-RPC message of an event-stream body, in order.
 *
 * @return list<array<string, mixed>>
 */
function rpcMessages(TestResponse $response): array
{
    $messages = [];

    foreach (preg_split('/\R/', $response->streamedContent()) ?: [] as $line) {
        if (str_starts_with($line, 'data:')) {
            $messages[] = json_decode(trim(substr($line, 5)), true, 512, JSON_THROW_ON_ERROR);
        }
    }

    return $messages;
}
