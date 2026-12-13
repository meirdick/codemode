<?php

use App\Ai\Agents\ShopAgent;
use CodeMode\Ai\CodeMode;
use CodeMode\Laravel\Facades\Runner;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Responses\Data\ToolCall;

/**
 * The laravel/ai agent in code mode, with the agent fake of laravel/ai: no
 * model is called. The program runs on the interpreter runner over the
 * laravel/mcp shop tools, which laravel/ai wraps.
 */
beforeEach(function (): void {
    config(['codemode.default' => 'interpreter']);
});

it('has one tool, execute_code, and five steps', function (): void {
    $tools = [...(new ShopAgent)->tools()];
    $steps = (new ReflectionClass(ShopAgent::class))->getAttributes(MaxSteps::class)[0]->newInstance();

    expect($tools)->toHaveCount(1)
        ->and($tools[0])->toBeInstanceOf(CodeMode::class)
        ->and($tools[0]->name())->toBe('execute_code')
        ->and(array_map(fn ($tool) => $tool->name(), $tools[0]->tools))->toBe(['list_orders', 'get_order', 'list_order_items', 'get_customer'])
        ->and($steps->value)->toBe(5);
});

it('answers with one program that calls the tools', function (): void {
    $this->travelTo('2026-12-01T00:00:00Z');

    ShopAgent::fake([
        new ToolCall('call_1', 'execute_code', ['code' => <<<'JS'
            const order = await tools.get_order({ order_id: 1137 });
            const customer = await tools.get_customer({ customer_id: order.customer_id });
            return { number: order.number, status: order.status, customer: customer.name, today: new Date().toISOString().slice(0, 10) };
            JS]),
        'Order SO-1137 was delivered.',
    ]);

    $response = (new ShopAgent)->prompt('What is the status of order 1137?');
    $answer = json_decode($response->toolResults->sole()->result, true);

    expect($response->text)->toBe('Order SO-1137 was delivered.')
        ->and($answer['ok'])->toBeTrue()
        ->and($answer['toolCalls'])->toBe(2)
        ->and($answer['result']['status'])->toBe('delivered')
        ->and($answer['result']['today'])->toBe('2026-12-01');
});

it('gives the program error to the model and goes on', function (): void {
    ShopAgent::fake([
        new ToolCall('call_1', 'execute_code', ['code' => 'return await tools.create_refund({ order_id: 1137 });']),
        'I cannot refund from here.',
    ]);

    $response = (new ShopAgent)->prompt('Refund order 1137.');
    $answer = json_decode($response->toolResults->sole()->result);

    expect($response->text)->toBe('I cannot refund from here.')
        ->and($answer->error->type)->toBe('runtime')
        ->and($answer->error->message)->toStartWith('TypeError: tools.create_refund is not a function')
        ->and($answer->toolCalls)->toBe(0);
});

it('uses the runner fake', function (): void {
    $runner = Runner::fake(['total' => 3]);

    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => 'return 1;']), 'The total is 3.']);

    $response = (new ShopAgent)->prompt('What is the total?');

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":{"total":3},"logs":[],"toolCalls":0}');
    $runner->assertRan('return 1;');
});

it('gives the model the direct tools when code mode is off', function (): void {
    config(['codemode.enabled' => false]);

    expect(array_map(fn ($tool) => $tool->name(), [...(new ShopAgent)->tools()]))
        ->toBe(['list_orders', 'get_order', 'list_order_items', 'get_customer']);
});

it('keeps code mode on for a blank CODEMODE_ENABLED, as the MCP server does', function (): void {
    // A line CODEMODE_ENABLED= gives config value '' (rule 14.4: unset, so true).
    config(['codemode.enabled' => '']);

    $tools = [...(new ShopAgent)->tools()];

    expect(Runner::enabled())->toBeTrue()
        ->and($tools)->toHaveCount(1)
        ->and($tools[0])->toBeInstanceOf(CodeMode::class);
});

it('gives the model the direct tools for CODEMODE_ENABLED=0, as the MCP server does', function (): void {
    // env() gives the string '0' for the line CODEMODE_ENABLED=0. It is off (rules 14.6, 14.8).
    config(['codemode.enabled' => '0']);

    expect(Runner::enabled())->toBeFalse()
        ->and(array_map(fn ($tool) => $tool->name(), [...(new ShopAgent)->tools()]))
        ->toBe(['list_orders', 'get_order', 'list_order_items', 'get_customer']);
});

it('gives the misconfigured row for CODEMODE_ENABLED=yes, as the MCP server does', function (): void {
    // 'yes' is not a boolean setting (rule 14.6): code mode stays listed and each run says misconfigured.
    config(['codemode.enabled' => 'yes']);

    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => 'return 1;']), 'Code mode is broken here.']);

    $response = (new ShopAgent)->prompt('What is 1?');
    $answer = json_decode($response->toolResults->sole()->result);

    expect($answer->error->type)->toBe('unavailable')
        ->and($answer->error->reason)->toBe('misconfigured');
});
