<?php

use App\Demo\Tooling;

/**
 * The demo tooling switch: DEMO_TOOLING=true, never in production, and the
 * corpus route (an admin with no sign-in) from loopback only.
 */
it('is off without DEMO_TOOLING and in production', function (): void {
    expect(Tooling::enabled())->toBeTrue();

    config(['demo.tooling' => false]);
    expect(Tooling::enabled())->toBeFalse();

    config(['demo.tooling' => true]);
    app()->detectEnvironment(fn (): string => 'production');
    expect(Tooling::enabled())->toBeFalse();
});

it('stops a demo command when the tooling is off', function (): void {
    config(['demo.tooling' => false]);

    $this->artisan('codemode:run', ['file' => base_path('resources/codemode/trivial.js')]);
})->throws(RuntimeException::class, 'Demo tooling is off. Set DEMO_TOOLING=true');

it('refuses the corpus route from an address that is not loopback', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->postJson('/mcp/corpus', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []])
        ->assertForbidden();

    $this->withServerVariables([]);
    expect(mcp('/mcp/corpus', 'tools/list')->status())->toBe(200);
});
