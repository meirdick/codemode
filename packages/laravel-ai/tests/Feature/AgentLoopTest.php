<?php

declare(strict_types=1);

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\MixedAgent;
use CodeMode\Ai\Tests\Fixtures\Agents\ShopAgent;
use CodeMode\Ai\Tests\Fixtures\Agents\SubShopAgent;
use CodeMode\Ai\Tests\Fixtures\Agents\SupportAgent;
use CodeMode\Ai\Tests\Fixtures\Mcp\FakeMcpClient;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\ListOrders;
use CodeMode\Ai\Tests\Fixtures\Tools\OrderTotals;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Gateway\ParentInvocation;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use Laravel\Mcp\Client\Primitives\Tool as McpClientTool;

beforeEach(function (): void {
    GetCustomer::$calls = 0;
    ListOrders::$calls = 0;
});

const TWO_CALLS = <<<'JS'
    const customer = await tools.get_customer({ email: 'ada@example.com' });
    const { orders } = await tools.list_orders({ customer_id: customer.id });
    return { name: customer.name, total: orders.reduce((sum, order) => sum + order.total, 0) };
    JS;

it('runs a program from a faked model turn and gives its result to the next model turn', function (): void {
    $requests = [];

    Http::fake(['api.anthropic.com/*' => function (HttpRequest $request) use (&$requests) {
        $requests[] = $body = $request->data();

        if (count($requests) === 1) {
            return Http::response(anthropicMessage([
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'execute_code', 'input' => ['code' => TWO_CALLS]],
            ], 'tool_use'));
        }

        // The next model turn reads the answer of the program from the tool result.
        $answer = json_decode(toolResultsIn($body)[0]['content'], true);

        return Http::response(anthropicMessage([
            ['type' => 'text', 'text' => "{$answer['result']['name']} spent {$answer['result']['total']}."],
        ]));
    }]);

    $response = (new SupportAgent)->prompt('How much did Ada spend?', provider: 'anthropic');

    $tools = $requests[0]['tools'];

    expect($response->text)->toBe('Ada spent 200.')
        ->and($requests)->toHaveCount(2)
        ->and(array_column($tools, 'name'))->toBe(['execute_code'])
        ->and($tools[0]['input_schema']['required'])->toBe(['code'])
        ->and($tools[0]['description'])->toContain('get_customer(input: {')
        ->and($tools[0]['description'])->toContain('list_orders(input: {')
        ->and($tools[0]['description'])->not->toContain('search_tools')
        ->and(toolResultsIn($requests[1])[0]['content'])->toBe('{"ok":true,"result":{"name":"Ada","total":200},"logs":[],"toolCalls":2}')
        ->and(toolResultsIn($requests[1])[0])->not->toHaveKey('is_error')
        ->and(GetCustomer::$calls)->toBe(1)
        ->and(ListOrders::$calls)->toBe(1);
});

it('runs a program with the agent fake of laravel/ai', function (): void {
    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => TWO_CALLS]), 'Ada spent 200.']);

    $response = (new ShopAgent)->prompt('How much did Ada spend?');

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":{"name":"Ada","total":200},"logs":[],"toolCalls":2}')
        ->and($response->toolResults->sole()->failed)->toBeFalse()
        ->and($response->steps)->toHaveCount(2)
        ->and($response->text)->toBe('Ada spent 200.');
});

it('runs a tool that is in CodeMode and also direct, both ways', function (): void {
    ShopAgent::fake([
        new ToolCall('call_1', 'get_customer', ['email' => 'ada@example.com']),
        new ToolCall('call_2', 'execute_code', ['code' => "return (await tools.get_customer({ email: 'bob@example.com' })).name;"]),
        'Done.',
    ]);

    $agent = new ShopAgent([new CodeMode(tools: [new GetCustomer, new ListOrders]), new GetCustomer]);

    $response = $agent->prompt('Who are Ada and Bob?');

    expect($response->toolResults->pluck('name')->all())->toBe(['get_customer', 'execute_code'])
        ->and($response->toolResults[0]->result)->toBe('{"id":7,"name":"Ada","tags":{}}')
        ->and($response->toolResults[1]->result)->toBe('{"ok":true,"result":"Bob","logs":[],"toolCalls":1}')
        ->and(GetCustomer::$calls)->toBe(2);
});

it('sends execute_code and the direct tools to the model', function (): void {
    $requests = [];

    Http::fake(['api.anthropic.com/*' => function (HttpRequest $request) use (&$requests) {
        $requests[] = $request->data();

        return Http::response(anthropicMessage([['type' => 'text', 'text' => 'Hi.']]));
    }]);

    (new ShopAgent([new CodeMode(tools: [new GetCustomer, new ListOrders]), new GetCustomer]))->prompt('Hi', provider: 'anthropic');

    expect(array_column($requests[0]['tools'], 'name'))->toBe(['execute_code', 'get_customer']);
});

it('does not let a program call a tool that is only direct', function (): void {
    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => 'return await tools.list_orders({ customer_id: 7 });']), 'Done.']);

    $response = (new ShopAgent([new CodeMode(tools: [new GetCustomer]), new ListOrders]))->prompt('Go');

    expect(answerOf($response)['ok'])->toBeFalse()
        ->and(answerOf($response)['error']['type'])->toBe('runtime')
        ->and(answerOf($response)['error']['message'])->toContain('tools.list_orders is not a tool.')
        ->and(answerOf($response)['toolCalls'])->toBe(0)
        ->and(ListOrders::$calls)->toBe(0);
});

it('runs a nested agent as a tool, with its own code mode', function (): void {
    SubShopAgent::fake([
        new ToolCall('sub_1', 'execute_code', ['code' => "return (await tools.get_customer({ email: 'ada@example.com' })).name;"]),
        'The customer is Ada.',
    ]);

    ShopAgent::fake([
        new ToolCall('call_1', 'execute_code', ['code' => 'return await tools.SubShopAgent({ task: "Who is ada@example.com?" });']),
        'Done.',
    ]);

    $response = (new ShopAgent([new CodeMode(tools: [new SubShopAgent, new ListOrders])]))->prompt('Go');

    expect(answerOf($response))->toBe(['ok' => true, 'result' => 'The customer is Ada.', 'logs' => [], 'toolCalls' => 1])
        ->and(GetCustomer::$calls)->toBe(1)
        ->and(ParentInvocation::current())->toBe([null, null]);
});

it('calls a laravel/mcp server tool from a program: structured content and an error result', function (): void {
    $code = <<<'JS'
        const totals = await tools.order_totals({ order_ids: [1, 2] });
        let error;
        try { await tools.order_totals({ order_ids: [] }); } catch (e) { error = e.message; }
        return { totals, error };
        JS;

    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => $code]), 'Done.']);

    $response = (new ShopAgent([new CodeMode(tools: [new OrderTotals])]))->prompt('Go');

    expect(answerOf($response)['result'])->toBe([
        'totals' => ['count' => 2, 'sum' => 30],
        'error' => 'Give at least one order id.',
    ]);
});

it('types the result of a laravel/mcp server tool from its output schema', function (): void {
    $description = (new CodeMode(tools: [new OrderTotals]))->description();

    expect($description)->toContain(<<<'TS'
          order_totals(input: {
            order_ids: number[];
          }): Promise<{
            count: number;
            /** Sum in cents. */
            sum: number;
          }>;
        TS);
});

it('gives an agent whose only tool is CodeMode the steps of #[MaxSteps]', function (): void {
    SupportAgent::fake(array_fill(0, 30, new ToolCall('call', 'execute_code', ['code' => 'return 1;'])));

    $response = (new SupportAgent)->prompt('Go');

    // The last step cannot run its call.
    expect($response->steps)->toHaveCount(5)
        ->and($response->toolResults->last()->result)->toBe('The agent reached its maximum number of steps without running this tool call.');
});

it('gives an agent without #[MaxSteps] two steps for CodeMode, as for any one tool', function (): void {
    ShopAgent::fake(array_fill(0, 30, new ToolCall('call', 'execute_code', ['code' => 'return 1;'])));

    expect((new ShopAgent)->prompt('Go')->steps)->toHaveCount(2);
});

it('streams a run and gives the answer as a tool result event', function (): void {
    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => "return (await tools.get_customer({ email: 'ada@example.com' })).name;"]), 'Ada.']);

    $nested = [];
    Event::listen(ToolInvoked::class, function (ToolInvoked $event) use (&$nested): void {
        $nested[] = $event->tool->name();
    });

    $events = collect((new ShopAgent)->stream('Who?'));

    expect($events->whereInstanceOf(ToolResultEvent::class)->first()->toolResult->result)
        ->toBe('{"ok":true,"result":"Ada","logs":[],"toolCalls":1}')
        ->and($nested)->toBe(['get_customer', 'execute_code']);
});

it('calls an MCP client tool from a program', function (): void {
    $client = new FakeMcpClient([
        'forecast' => ['content' => [['type' => 'text', 'text' => 'ignored']], 'structuredContent' => ['mm' => 4.5], 'isError' => false],
        'broken' => ['content' => [['type' => 'text', 'text' => 'The station is down.']], 'isError' => true],
    ]);

    $forecast = McpClientTool::from($client, [
        'name' => 'forecast',
        'description' => 'Get the rain forecast.',
        'inputSchema' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']], 'required' => ['city']],
        'outputSchema' => ['type' => 'object', 'properties' => ['mm' => ['type' => 'number']], 'required' => ['mm']],
    ]);

    $broken = McpClientTool::from($client, [
        'name' => 'broken',
        'description' => 'Always fails.',
        'inputSchema' => ['type' => 'object'],
    ]);

    $code = <<<'JS'
        const { mm } = await tools.mcp_tools_forecast({ city: 'Pune' });
        let error;
        try { await tools.mcp_tools_broken({}); } catch (e) { error = e.message; }
        return { mm, error };
        JS;

    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => $code]), 'Done.']);

    $codeMode = new CodeMode(tools: [$forecast, $broken]);
    $response = (new ShopAgent([$codeMode]))->prompt('Go');

    expect(answerOf($response))->toBe(['ok' => true, 'result' => ['mm' => 4.5, 'error' => 'The station is down.'], 'logs' => [], 'toolCalls' => 2])
        ->and($client->calls)->toBe([['forecast', ['city' => 'Pune']], ['broken', []]])
        ->and($codeMode->description())->toContain('mcp_tools_forecast(input: {')
        ->and($codeMode->description())->toContain('}): Promise<{
    mm: number;
  }>;');
});

it('runs one program that calls a laravel/ai tool, a laravel/mcp server tool and an agent, under #[MaxSteps(5)]', function (): void {
    SubShopAgent::fake(['Ada is a regular.']);

    $code = <<<'JS'
        const [customer, totals, note] = await Promise.all([
            tools.get_customer({ email: 'ada@example.com' }),
            tools.order_totals({ order_ids: [1, 2] }),
            tools.SubShopAgent({ task: 'Describe ada@example.com.' }),
        ]);
        return { name: customer.name, sum: totals.sum, note };
        JS;

    MixedAgent::fake([
        new ToolCall('call_1', 'execute_code', ['code' => $code]),
        ...array_fill(0, 10, new ToolCall('call_n', 'execute_code', ['code' => 'return 1;'])),
    ]);

    $response = (new MixedAgent)->prompt('Go');

    expect(answerOf($response))->toBe(['ok' => true, 'result' => ['name' => 'Ada', 'sum' => 30, 'note' => 'Ada is a regular.'], 'logs' => [], 'toolCalls' => 3])
        ->and($response->steps)->toHaveCount(5);
});
