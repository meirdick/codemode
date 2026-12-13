<?php

declare(strict_types=1);

use CodeMode\Laravel\Description;
use CodeMode\Mcp\Tests\Fixtures\AccountServer;
use CodeMode\Mcp\Tests\Fixtures\DuplicateServer;
use CodeMode\Mcp\Tests\Fixtures\ManyToolsServer;
use Illuminate\Support\Facades\Exceptions;
use Workbench\App\Mcp\Servers\ShopServer;
use Workbench\App\Mcp\Servers\ShopTools;

/*
 * The execute_code description of laravel/mcp (SPEC.md rules 14.28 to
 * 14.30), read from tools/list.
 */

function shopDescription(): string
{
    return listed(ShopServer::tools())['execute_code']['description'];
}

it('holds the rules, the limits, the name rule, the scope sentence and the signatures (14.28)', function (): void {
    config(['codemode.description_bytes' => 16384]);

    expect(shopDescription())->toContain(
        'end it with return <answer>',
        'Promise.all',
        'Leave out an optional argument; do not pass null for it.',
        'fetch, setTimeout',
        'Limits of one run: 10 seconds (tool calls included), 50 tool calls',
        Description::NAME_RULE,
        'list_orders(input?: {',
        'get_order_timeline(input: {',
        'create_refund(input: {',
    )->not->toContain('cheaper')->not->toContain('and 0 more');
});

it('stays within description_bytes and lists the names that do not fit (14.29)', function (int $bytes): void {
    config(['codemode.description_bytes' => $bytes]);

    $text = shopDescription();

    expect(strlen($text))->toBeLessThanOrEqual($bytes)
        ->and($text)->toContain(Description::NAME_RULE);

    foreach (ShopTools::ALL as $class) {
        expect($text)->toContain(app($class)->name());
    }
})->with([4096, 8192, 16384]);

it('ends the name list with "and N more: use search_tools" when the names do not fit either (14.29)', function (): void {
    config(['codemode.description_bytes' => 4096]);

    $text = listed(ManyToolsServer::tools())['execute_code']['description'];

    expect(strlen($text))->toBeLessThanOrEqual(4096)
        ->and($text)->toMatch('/and \d+ more: use search_tools/');
});

it('follows the limits of the config', function (): void {
    config(['codemode.limits.max_tool_calls' => 7, 'codemode.limits.timeout_ms' => 3000]);

    expect(shopDescription())->toContain('3 seconds (tool calls included), 7 tool calls');
});

it('keeps tools/list working when the catalog cannot be read, and reports why', function (): void {
    Exceptions::fake();

    expect(listed(DuplicateServer::tools())['execute_code']['description'])->toContain('Run a JavaScript program')->not->toContain('ping(');

    Exceptions::assertReported(fn (InvalidArgumentException $e): bool => $e->getMessage() === 'Duplicate tool name [ping] in ToolSearch catalog.');
});

// Fault B1 of the chat-client trial: a tool with an output schema gets a
// typed result; a tool with none returns Promise<unknown>, and the
// description then has the unknown-result line (rules 14.28, 14.33).

it('writes the result type of a tool with an output schema, and Promise<unknown> with its line for a tool without one', function (): void {
    config(['codemode.description_bytes' => 16384]);

    $text = listed(AccountServer::tools())['execute_code']['description'];

    expect($text)->toMatch('/who_am_i\(input\?: Record<string, unknown>\): Promise<\{\s*name: string;\s*\}>;/')
        ->and($text)->toContain('steps(input?: Record<string, unknown>): Promise<unknown>;')
        ->and($text)->toContain("\n- ".Description::UNKNOWN_LINE."\n");
});

// Fault A: a 15 KB description made tools/list too long for one client.
// laravel/mcp lists search_tools, so its default is 6144 bytes; one config
// value sets it back (rule 14.29).

it('has a default description budget of 6144 bytes, and 16384 when the config sets it (14.29)', function (): void {
    $default = shopDescription();

    expect(strlen($default))->toBeLessThanOrEqual(6144)
        ->and($default)->toContain('More tools, with no signature here')
        ->and($default)->toContain('Use search_tools to read their schemas.');

    config(['codemode.description_bytes' => 16384]);

    expect(strlen(shopDescription()))->toBeGreaterThan(6144)
        ->toBeLessThanOrEqual(16384);
});
