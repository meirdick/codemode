<?php

declare(strict_types=1);

// The result rule for MCP tools (SPEC.md rule 14.21): an MCP client tool is read
// from the client result; a laravel/mcp server tool from the wrapper text.

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Mcp\FakeMcpClient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request as AiRequest;
use Laravel\Mcp\Client\Primitives\Tool as McpClientTool;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool as McpServerToolBase;

/**
 * MCP client tools over one fake client with the given tools/call results.
 *
 * @param  array<string, array<string, mixed>>  $results
 * @return list<McpClientTool>
 */
function mcpClientTools(array $results, ?FakeMcpClient &$client = null): array
{
    $client = new FakeMcpClient($results);

    return array_map(fn (string $name): McpClientTool => McpClientTool::from($client, [
        'name' => $name,
        'description' => "The {$name} tool.",
        'inputSchema' => ['type' => 'object'],
    ]), array_keys($results));
}

it('reads an MCP client result as laravel/mcp does: text items joined with a newline, structured content, isError', function (): void {
    $tools = mcpClientTools([
        'two' => ['content' => [['type' => 'text', 'text' => 'line one'], ['type' => 'text', 'text' => 'line two']], 'isError' => false],
        'json' => ['content' => [['type' => 'text', 'text' => '{"a":'], ['type' => 'text', 'text' => '1}']], 'isError' => false],
        'structured' => ['content' => [['type' => 'text', 'text' => 'ignored']], 'structuredContent' => ['mm' => 4.5], 'isError' => false],
        'number' => ['content' => [['type' => 'text', 'text' => '42']], 'isError' => false],
        'broken' => ['content' => [], 'isError' => true],
    ]);

    $code = <<<'JS'
        const out = [await tools.mcp_tools_two({}), await tools.mcp_tools_json({}), await tools.mcp_tools_structured({}), await tools.mcp_tools_number({})];
        try { await tools.mcp_tools_broken({}); } catch (e) { out.push(e.message); }
        return out;
        JS;

    $result = answerOf(runProgram($code, [new CodeMode(tools: $tools)]))['result'];

    expect($result)->toBe(["line one\nline two", ['a' => 1], ['mm' => 4.5], '42', 'Tool mcp_tools_broken failed.']);
});

it('fails a call of an MCP client tool that returns image, audio or resource content', function (string $type, array $item): void {
    $tools = mcpClientTools(['chart' => ['content' => [['type' => $type, ...$item]], 'isError' => false]]);

    $answer = answerOf(runProgram('try { await tools.mcp_tools_chart({}); return "read"; } catch (e) { return e.message; }', [new CodeMode(tools: $tools)]));

    expect($answer['result'])->toBe("Tool mcp_tools_chart returned {$type} content, which a program cannot read.");
})->with([
    'image' => ['image', ['data' => base64_encode('PNG'), 'mimeType' => 'image/png']],
    'audio' => ['audio', ['data' => base64_encode('WAV'), 'mimeType' => 'audio/wav']],
    'resource' => ['resource', ['resource' => ['uri' => 'file:///a.txt', 'text' => 'a']]],
]);

it('gives ToolInvoked of a nested MCP client call the text that a direct call gives the model', function (): void {
    $events = [];
    Event::listen(ToolInvoked::class, function (ToolInvoked $event) use (&$events): void {
        $events[] = [$event->tool->name(), $event->result];
    });

    $tools = mcpClientTools([
        'two' => ['content' => [['type' => 'text', 'text' => 'line one'], ['type' => 'text', 'text' => 'line two']], 'isError' => false],
        'broken' => ['content' => [['type' => 'text', 'text' => 'The station is down.']], 'isError' => true],
    ]);

    runProgram('await tools.mcp_tools_two({}); try { await tools.mcp_tools_broken({}); } catch {} return 1;', [new CodeMode(tools: $tools)]);

    expect($events)->toBe([
        ['mcp_tools_two', 'line oneline two'],
        ['mcp_tools_broken', 'MCP tool error: The station is down.'],
        ['execute_code', '{"ok":true,"result":1,"logs":[],"toolCalls":2}'],
    ]);
});

it('runs the handle() of an McpTool subclass that has its own, and reads its text', function (): void {
    $tools = mcpClientTools(['plain' => ['content' => [['type' => 'text', 'text' => 'unused']], 'isError' => false]], $client);

    $tool = new class($tools[0]) extends McpTool
    {
        public function handle(AiRequest $request): string
        {
            return 'MCP tool error: Denied by the subclass.';
        }
    };

    $answer = answerOf(runProgram('try { return await tools.mcp_tools_plain({}); } catch (e) { return e.message; }', [new CodeMode(tools: [$tool])]));

    expect($answer['result'])->toBe('Denied by the subclass.')
        ->and($client->calls)->toBe([]);
});

it('gives the host row when an McpTool holds no MCP client tool, and calls nothing', function (): void {
    Exceptions::fake();

    $tool = new McpTool(new class
    {
        public string $name = 'odd';

        public ?string $description = 'Not a client tool.';

        public array $inputSchema = [];

        public ?array $outputSchema = null;
    });

    $response = runProgram('return await tools.mcp_tools_odd({});', [new CodeMode(tools: [$tool])]);

    expect($response->toolResults->sole()->result)->toBe('{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.mcp_tools_odd."},"toolCalls":1}');
    Exceptions::assertReported(fn (LogicException $e): bool => str_contains($e->getMessage(), 'cannot read the MCP client tool'));
});

it('maps the error text of a laravel/mcp server tool, and gives its image content as the wrapper text', function (): void {
    $error = new class extends McpServerToolBase
    {
        protected string $name = 'denied';

        protected string $description = 'Always denies.';

        public function handle(Request $request): Response
        {
            return Response::error('Not allowed.');
        }

        public function schema(JsonSchema $schema): array
        {
            return [];
        }
    };

    $image = new class extends McpServerToolBase
    {
        protected string $name = 'chart';

        protected string $description = 'A chart.';

        public function handle(Request $request): Response
        {
            return Response::image('PNGDATA', 'image/png');
        }

        public function schema(JsonSchema $schema): array
        {
            return [];
        }
    };

    $code = 'let denied; try { await tools.denied({}); } catch (e) { denied = e.message; } return [denied, await tools.chart({})];';

    $result = answerOf(runProgram($code, [new CodeMode(tools: [$error, $image])]))['result'];

    // Rule 14.21: the laravel/ai wrapper gives the text of the image content, so the program gets it.
    expect($result)->toBe(['Not allowed.', (string) Response::image('PNGDATA', 'image/png')->content()]);
});
