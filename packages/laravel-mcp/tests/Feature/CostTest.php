<?php

declare(strict_types=1);

use CodeMode\Mcp\Tests\Fixtures\BrokenCatalogServer;
use CodeMode\Mcp\Tests\Fixtures\Counted;
use CodeMode\Mcp\Tests\Fixtures\CountedServer;
use CodeMode\Mcp\Tests\Fixtures\Unresolvable;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Mcp\Facades\Mcp;

/*
 * laravel/mcp builds the execute_code description before tools/call runs the
 * tool (the mirrored-header check of CallTool). The run uses the bridge of
 * that description, so the catalog is read once per run.
 */

beforeEach(function (): void {
    Counted::$made = 0;
    Counted::$checks = 0;
    Unresolvable::$tries = 0;

    Mcp::web('/mcp/counted', CountedServer::class);
    Mcp::web('/mcp/broken-catalog', BrokenCatalogServer::class);
});

it('reads the catalog once for one execute_code call over HTTP', function (): void {
    $response = mcp('/mcp/counted', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return await tools.counted({});']]);

    expect(httpAnswer($response))->toBe(['ok' => true, 'result' => 'counted', 'logs' => [], 'toolCalls' => 1])
        // One object for the description and the run. Two checks: the tool list of the run, and the second check of invokeTool() (rule 14.36).
        ->and(Counted::$made)->toBe(1)
        ->and(Counted::$checks)->toBe(2);
});

it('makes a new bridge for each call over HTTP', function (): void {
    foreach ([1, 2, 3] as $id) {
        $response = mcp('/mcp/counted', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return await tools.counted({});']], $id);

        expect(httpAnswer($response)['ok'])->toBeTrue();
    }

    expect(Counted::$made)->toBe(3);
});

it('gives the host row over HTTP when the catalog cannot be read, and reports the fault', function (): void {
    Exceptions::fake();

    $names = array_column(mcp('/mcp/broken-catalog', 'tools/list')->json('result.tools'), 'name');
    $response = mcp('/mcp/broken-catalog', 'tools/call', ['name' => 'execute_code', 'arguments' => ['code' => 'return 1;']], 2);

    expect($names)->toBe(['search_tools', 'execute_tools', 'execute_code'])
        ->and(httpAnswer($response))->toBe(['ok' => false, 'error' => ['type' => 'host', 'message' => 'The server failed while it listed the tools.'], 'toolCalls' => 0]);

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The tool cannot be made.');
});
