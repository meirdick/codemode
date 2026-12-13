<?php

declare(strict_types=1);

use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Mcp\Tests\Fixtures\AccountServer;
use CodeMode\Mcp\Tests\Fixtures\Strict;
use CodeMode\Mcp\Tools\ExecuteCode;
use CodeMode\RunnerFault;
use Illuminate\Support\Facades\Exceptions;
use Workbench\App\Mcp\Servers\ShopServer;

/*
 * The same server on the process runner (codemode/runner-process): the
 * engine in a child process, tool calls over stdin and stdout. Set with
 * one config value, as CODEMODE_RUNNER=process does.
 */

beforeEach(function (): void {
    if (! is_executable(dirname(__DIR__, 2).'/vendor/codemode/runner-process/bin/codemode-engine')) {
        $this->markTestSkipped('No codemode-engine binary in codemode/runner-process.');
    }

    config(['codemode.default' => 'process']);
    Strict::$runs = 0;
});

afterEach(function (): void {
    Runner::purge();
});

it('runs a program over the shop tools over HTTP', function (): void {
    $call = mcp('/mcp/shop', 'tools/call', ['name' => 'execute_code', 'arguments' => [
        'code' => "const c = await tools.get_customer({ customer_id: 12 });\nconst o = await tools.list_orders({ customer_id: 12, limit: 50 });\nconsole.log(c.tier);\nreturn { name: c.name, orders: o.data.length };",
    ]])->assertOk();

    expect($call->json('result.content.0.text'))->toBe('{"ok":true,"result":{"name":"Ben Becker","orders":12},"logs":["gold"],"toolCalls":2}')
        ->and(Runner::kept())->toBe(['process']);
});

it('gives the TypeError of rule 4.4 for a tool outside the CodeMode list', function (): void {
    $answer = answer(AccountServer::tool(ExecuteCode::class, ['code' => 'return await tools.delete_customer({ customer_id: 1 });']));

    expect($answer['error']['type'])->toBe('runtime')
        ->and($answer['error']['message'])->toStartWith('TypeError: ')
        ->and($answer['toolCalls'])->toBe(0);
});

it('refuses arguments that do not match the schema, and the tool does not run', function (): void {
    $answer = answer(AccountServer::tool(ExecuteCode::class, ['code' => 'try { await tools.strict({ mode: "c" }); } catch (e) { return e.message; }']));

    expect($answer['result'])->toBe('tools.strict did not run: its arguments do not match its schema. The field mode must be one of: "a", "b".')
        ->and($answer['toolCalls'])->toBe(1)
        ->and(Strict::$runs)->toBe(0);
});

it('stops the engine on a host fault and gives the host row', function (): void {
    Exceptions::fake();

    expect(answer(AccountServer::tool(ExecuteCode::class, ['code' => "try { await tools.flaky({ boom: true }); } catch (e) {}\nreturn 'went on';"])))->toBe([
        'ok' => false,
        'error' => ['type' => 'host', 'message' => 'The server failed while it ran tools.flaky.'],
        'toolCalls' => 1,
    ]);

    Exceptions::assertReported(LogicException::class);
});

it('gives not_installed for a missing engine binary, with no path in the answer', function (): void {
    Exceptions::fake();
    config(['codemode.runners.process.binary' => '/nonexistent/codemode-engine']);

    expect(answer(ShopServer::tool(ExecuteCode::class, ['code' => 'return 1;'])))->toBe([
        'ok' => false,
        'error' => ['type' => 'unavailable', 'reason' => 'not_installed', 'message' => 'The code runner is not installed on this server. Use execute_tools.'],
        'toolCalls' => 0,
    ]);

    Exceptions::assertReported(fn (RunnerUnavailable $e): bool => $e->reason === RunnerFault::NotInstalled);
});
