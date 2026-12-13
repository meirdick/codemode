<?php

declare(strict_types=1);

// codemode.enabled false (SPEC.md rule 14.8).

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\SupportAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\RunnerManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    GetCustomer::$calls = 0;
    config(['codemode.enabled' => false]);
});

it('gives the fixed description and handle() text, and builds no runner', function (): void {
    Event::fake([ProgramExecuted::class]);

    $codeMode = new CodeMode(tools: [new GetCustomer]);

    expect($codeMode->description())->toBe('Code mode is off on this server.')
        ->and($codeMode->handle(new Request(['code' => "return await tools.get_customer({ email: 'ada@example.com' });"], 'call_1', 'id_1')))->toBe('Code mode is off on this server.')
        ->and(GetCustomer::$calls)->toBe(0)
        ->and(app(RunnerManager::class)->kept())->toBe([]);

    Event::assertNotDispatched(ProgramExecuted::class);
});

it('answers a call of execute_code with the fixed text in the agent loop, and the run goes on', function (): void {
    $response = runProgram("return await tools.get_customer({ email: 'ada@example.com' });");

    expect($response->toolResults->sole()->result)->toBe('Code mode is off on this server.')
        ->and($response->text)->toBe('Done.')
        ->and(GetCustomer::$calls)->toBe(0)
        ->and(app(RunnerManager::class)->kept())->toBe([]);
});

it('gives the model the direct tools with the line of the README', function (): void {
    $requests = [];

    Http::fake(['api.anthropic.com/*' => function (HttpRequest $request) use (&$requests) {
        $requests[] = $request->data();

        return Http::response(anthropicMessage([['type' => 'text', 'text' => 'Hi.']]));
    }]);

    (new SupportAgent)->prompt('Hi', provider: 'anthropic');

    config(['codemode.enabled' => true]);

    (new SupportAgent)->prompt('Hi', provider: 'anthropic');

    expect(array_column($requests[0]['tools'], 'name'))->toBe(['list_orders', 'get_customer'])
        ->and(array_column($requests[1]['tools'], 'name'))->toBe(['execute_code']);
});

it('keeps the agent fake working with code mode off', function (): void {
    SupportAgent::fake([new ToolCall('call_1', 'get_customer', ['email' => 'ada@example.com']), 'Ada.']);

    $response = (new SupportAgent)->prompt('Who is Ada?');

    expect($response->toolResults->sole()->result)->toBe('{"id":7,"name":"Ada","tags":{}}')
        ->and(GetCustomer::$calls)->toBe(1);
});

it('keeps code mode on with the line of the README for a blank CODEMODE_ENABLED (rule 14.4)', function (): void {
    // A line CODEMODE_ENABLED= gives the config value ''. The runner manager reads it as unset (true).
    config(['codemode.enabled' => '']);

    $tools = [...(new SupportAgent)->tools()];

    expect($tools)->toHaveCount(1)
        ->and($tools[0])->toBeInstanceOf(CodeMode::class)
        ->and($tools[0]->description())->not->toBe('Code mode is off on this server.');
});

it('turns code mode off for codemode.enabled "0", 0 and "false", as the env line CODEMODE_ENABLED=0 gives (rules 14.6, 14.8)', function (mixed $value): void {
    Event::fake([ProgramExecuted::class]);
    config(['codemode.enabled' => $value]);

    $codeMode = new CodeMode(tools: [new GetCustomer]);

    expect(array_map(fn ($tool) => $tool::class, [...(new SupportAgent)->tools()]))->not->toContain(CodeMode::class)
        ->and($codeMode->description())->toBe('Code mode is off on this server.')
        ->and($codeMode->handle(new Request(['code' => 'return 1;'], 'call_1', 'id_1')))->toBe('Code mode is off on this server.')
        ->and(app(RunnerManager::class)->kept())->toBe([]);

    Event::assertNotDispatched(ProgramExecuted::class);
})->with([
    'string "0"' => '0',
    'integer 0' => 0,
    'string "false"' => 'false',
]);
