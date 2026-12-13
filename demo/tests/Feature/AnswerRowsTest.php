<?php

use Illuminate\Support\Facades\Exceptions;

/**
 * The answer rows of rule 14.25 and the fault texts of rule 14.26, in
 * process. codemode:failures sends the same cases over HTTP.
 */
beforeEach(function (): void {
    config(['codemode.default' => 'interpreter']);
});

it('gives the row of each case', function (array $config, string $uri, string $code, string $answer): void {
    Exceptions::fake();
    config($config);

    $text = executeCode($code, $uri)->text();

    // An engine's error message is not part of the contract (rule 1.5): those rows are a pattern.
    str_starts_with($answer, '/') ? expect($text)->toMatch($answer) : expect($text)->toBe($answer);
})->with([
    'success' => [[], '/mcp/faults', 'return (await tools.get_order({ order_id: 1137 })).status;', '{"ok":true,"result":"delivered","logs":[],"toolCalls":1}'],
    'no value' => [[], '/mcp/faults', 'console.log("x");', '{"ok":true,"result":null,"logs":["x"],"toolCalls":0,"note":"The program returned no value. End it with return <answer>."}'],
    'syntax' => [[], '/mcp/faults', 'return (', '/^\{"ok":false,"error":\{"type":"syntax","message":"SyntaxError: [^"]+","line":1\},"logs":\[\],"toolCalls":0\}$/'],
    'not_installed' => [['codemode.default' => 'firecracker'], '/mcp/faults', 'return 1;', '{"ok":false,"error":{"type":"unavailable","reason":"not_installed","message":"The code runner is not installed on this server. Use execute_tools."},"toolCalls":0}'],
    'misconfigured' => [['codemode.limits.timeout_ms' => 'abc'], '/mcp/faults', 'return 1;', '{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server. Use execute_tools."},"toolCalls":0}'],
    'capacity' => [['codemode.default' => 'demo-capacity'], '/mcp/faults', 'return 1;', '{"ok":false,"error":{"type":"unavailable","reason":"capacity","message":"The code runner is over capacity. Try again later. Use execute_tools."},"toolCalls":0}'],
    'host, a call' => [[], '/mcp/faults', 'try { await tools.flaky({ boom: true }); } catch (e) { return 1; }', '{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.flaky."},"toolCalls":1}'],
    'a tool that waits' => [[], '/mcp/faults', 'return await tools.wait({ ms: 10 });', '{"ok":true,"result":{"waited":10},"logs":[],"toolCalls":1}'],
    'host, the list' => [[], '/mcp/faults/broken', 'return 1;', '{"ok":false,"error":{"type":"host","message":"The server failed while it listed the tools."},"toolCalls":0}'],
    'aborted' => [['codemode.default' => 'demo-stop'], '/mcp/faults', 'await tools.get_order({ order_id: 1137 }); await tools.get_order({ order_id: 1138 }); return 1;', '{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":1}'],
]);

it('reports a runner fault and a host fault, and not a stop', function (): void {
    Exceptions::fake();

    config(['codemode.default' => 'demo-capacity']);
    executeCode('return 1;', '/mcp/faults');
    config(['codemode.default' => 'interpreter']);
    executeCode('await tools.flaky({ boom: true });', '/mcp/faults');
    config(['codemode.default' => 'demo-stop']);
    executeCode('await tools.get_order({ order_id: 1137 }); await tools.get_order({ order_id: 1138 });', '/mcp/faults');

    Exceptions::assertReportedCount(2);
});

it('lists no execute_code when code mode is off', function (): void {
    config(['codemode.enabled' => false]);

    expect(collect(mcp('/mcp/faults', 'tools/list')->json('result.tools'))->pluck('name')->all())->toBe(['search_tools', 'execute_tools']);
});

it('reports a fault of the tool list once for one tools/call', function (): void {
    Exceptions::fake();

    $text = executeCode('return 1;', '/mcp/faults/broken')->text();

    expect($text)->toBe('{"ok":false,"error":{"type":"host","message":"The server failed while it listed the tools."},"toolCalls":0}');
    Exceptions::assertReportedCount(1);
});

it('gives no null hint for a field that is null in the tool result, and the hint for a field that does not exist (rule 14.27)', function (): void {
    // Order 1133 has coupon_code null.
    $nullable = json_decode(executeCode('return (await tools.get_order({ order_id: 1133 })).coupon_code;', '/mcp/faults')->text(), true);
    $missing = json_decode(executeCode('return (await tools.get_order({ order_id: 1133 })).coupon;', '/mcp/faults')->text(), true);

    expect($nullable)->toBe(['ok' => true, 'result' => null, 'logs' => [], 'toolCalls' => 1])
        ->and($missing['result'])->toBeNull()
        ->and($missing['note'])->toStartWith('The program returned undefined. Make sure that each field that the program reads exists. The last result of tools.get_order was an object with keys id, ');
});
