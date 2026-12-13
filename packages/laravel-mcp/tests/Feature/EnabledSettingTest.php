<?php

declare(strict_types=1);

use CodeMode\Laravel\Facades\Runner;
use CodeMode\Mcp\Tests\Fixtures\BothKeysServer;
use Laravel\Mcp\Facades\Mcp;

/*
 * SPEC.md rules 14.6 and 14.8: the env line CODEMODE_ENABLED=0 turns code
 * mode off. Laravel's env() gives the string "0" for it, not false.
 */

beforeEach(function (): void {
    Mcp::web('/mcp/both', BothKeysServer::class);
});

it('lists no execute_code and builds no runner for codemode.enabled "0", 0 or "false"', function (mixed $value): void {
    config(['codemode.enabled' => $value]);
    $runner = Runner::fake(1);

    expect(array_column(mcp('/mcp/both', 'tools/list')->assertOk()->json('result.tools'), 'name'))->toBe(['search_tools', 'execute_tools'])
        ->and(mcp('/mcp/both', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return 1;']])->json('error.message'))
        ->toBe('Tool [execute_code] not found.');

    $runner->assertNothingRan();

    expect(Runner::kept())->toBe([]);
})->with([
    'string "0"' => '0',
    'integer 0' => 0,
    'string "false"' => 'false',
]);

it('lists execute_code for codemode.enabled "1"', function (): void {
    config(['codemode.enabled' => '1']);

    expect(array_column(mcp('/mcp/both', 'tools/list')->assertOk()->json('result.tools'), 'name'))->toContain('execute_code');
});
