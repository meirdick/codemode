<?php

declare(strict_types=1);

// Runner::fake() and the program clock in tests (SPEC.md rules 14.13, 14.14).

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\ShopAgent;
use CodeMode\Ai\Tests\Fixtures\Agents\SupportAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Laravel\Facades\Runner;
use Illuminate\Support\Carbon;
use Laravel\Ai\Responses\Data\ToolCall;

it('runs the program on the fake runner', function (): void {
    $runner = Runner::fake(['total' => 3]);

    $response = runProgram('return 1;');

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":{"total":3},"logs":[],"toolCalls":0}');
    $runner->assertRan('return 1;');
    $runner->assertRanTimes(1);
});

it('lets a fake closure call the tools of the run through the bridge', function (): void {
    $runner = Runner::fake(fn (string $source, ToolBridge $bridge) => $bridge->call('get_customer', ['email' => 'ada@example.com'])['name']);

    $response = runProgram('ignored', [new CodeMode(tools: [new GetCustomer])]);

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":"Ada","logs":[],"toolCalls":1}');
    $runner->assertRan(fn (string $source, ToolBridge $bridge): bool => $source === 'ignored' && count($bridge->definitions()) === 1);
});

it('records nothing when the model makes no execute_code call', function (): void {
    $runner = Runner::fake();

    ShopAgent::fake(['No program needed.']);

    (new ShopAgent)->prompt('Hi');

    $runner->assertNothingRan();
});

it('pins Date.now() to a frozen Carbon clock and seeds Math.random() with 1', function (): void {
    $this->travelTo(Carbon::parse('2026-12-01T10:00:00Z'));

    $first = answerOf(runProgram('return [new Date().toISOString(), Math.random()];'))['result'];
    $second = answerOf(runProgram('return [new Date().toISOString(), Math.random()];'))['result'];

    expect($first[0])->toBe('2026-12-01T10:00:00.000Z')
        ->and($second)->toBe($first);
});

it('runs the test of the README', function (): void {
    $runner = Runner::fake(['total' => 3]);

    SupportAgent::fake([
        new ToolCall('call_1', 'execute_code', ['code' => 'return 1;']),
        'The total is 3.',
    ]);

    $response = (new SupportAgent)->prompt('What is the total?');

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":{"total":3},"logs":[],"toolCalls":0}')
        ->and($response->text)->toBe('The total is 3.');
    $runner->assertRan('return 1;');
});
