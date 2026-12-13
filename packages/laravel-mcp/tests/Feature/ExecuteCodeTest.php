<?php

declare(strict_types=1);

use CodeMode\Contracts\ToolBridge;
use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Laravel\Bridge\SchemaNotChecked;
use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\Events\RunnerFailed;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Laravel\Host;
use CodeMode\Limits;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\Tests\Fixtures\AccountServer;
use CodeMode\Mcp\Tests\Fixtures\ClosedServer;
use CodeMode\Mcp\Tests\Fixtures\DuplicateServer;
use CodeMode\Mcp\Tests\Fixtures\LooseServer;
use CodeMode\Mcp\Tests\Fixtures\NamesServer;
use CodeMode\Mcp\Tests\Fixtures\Strict;
use CodeMode\Mcp\Tools\ExecuteCode;
use CodeMode\RunnerFault;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Mcp\Request;
use Workbench\App\Mcp\Servers\ShopServer;
use Workbench\App\Mcp\Tools\Shop\GetCustomer;

/*
 * execute_code through laravel/mcp on the interpreter runner: the bridge
 * rules (SPEC.md 14.18 to 14.24), the answer rows (14.25, 14.26), the
 * limits (14.7, 14.16), the events (14.31) and the fake (14.14).
 */

function run(string $code, string $server = ShopServer::class): array
{
    return answer($server::tool(ExecuteCode::class, ['code' => $code]));
}

beforeEach(function (): void {
    Strict::$runs = 0;
    Strict::$seen = [];
});

describe('answer rows (14.25)', function (): void {
    it('gives the result, the logs and the call count', function (): void {
        $response = ShopServer::tool(ExecuteCode::class, ['code' => <<<'JS'
            const { items } = await tools.list_order_items({ order_id: 1001 });
            let units = 0;
            for (const item of items) units += item.quantity;
            console.log(`read ${items.length} lines`);
            return { units, skus: items.map((item) => item.sku) };
            JS]);

        $response->assertOk();

        expect(answer($response))->toBe([
            'ok' => true,
            'result' => ['units' => 5, 'skus' => ['ELE-0121', 'APP-0155', 'TOY-0145']],
            'logs' => ['read 3 lines'],
            'toolCalls' => 1,
        ]);
    });

    it('inserts the result JSON as the runner gives it', function (): void {
        expect(answerText(AccountServer::tool(ExecuteCode::class, ['code' => 'return await tools.json_text({ id: 1 });'])))
            ->toBe('{"ok":true,"result":{"empty":{},"list":[],"slash":"a/b","big":12345678901234567000},"logs":[],"toolCalls":1}');
    });

    it('adds the note for a program with no value, and no implicit return (14.17)', function (): void {
        expect(run('const c = await tools.get_customer({ customer_id: 1 }); c.name'))->toBe([
            'ok' => true,
            'result' => null,
            'logs' => [],
            'toolCalls' => 1,
            'note' => 'The program returned no value. End it with return <answer>.',
        ]);

        expect(run('async function main() { return 1; }')['note'])
            ->toBe('The program returned no value. End it with return <answer>. The program defines main but never calls it. End it with return await main();');
    });

    it('gives a program error with its line, after a fence, as an error result', function (): void {
        $response = ShopServer::tool(ExecuteCode::class, ['code' => "```js\nconst a = 1;\nnull.x;\n```"]);

        $response->assertHasErrors();

        expect(answer($response))->toBe([
            'ok' => false,
            'error' => ['type' => 'runtime', 'message' => "TypeError: Cannot read properties of null (reading 'x')", 'line' => 3],
            'logs' => [],
            'toolCalls' => 0,
        ]);
    });

    it('gives a tool error with the text of the tool and the calls that ran', function (): void {
        expect(run("await tools.get_order({ order_id: 1001 });\nawait tools.get_order({ order_id: 9 });"))->toBe([
            'ok' => false,
            'error' => ['type' => 'tool', 'message' => 'Order 9 not found. These tool calls ran: get_order (1). Do not repeat calls that change data.', 'line' => null],
            'logs' => [],
            'toolCalls' => 2,
        ]);
    });

    it('gives the runner fault row with " Use execute_tools." and reports the fault (14.26)', function (): void {
        Exceptions::fake();
        Event::fake([RunnerFailed::class, ProgramExecuted::class]);
        config(['codemode.default' => 'broken']);
        Runner::extend('broken', fn () => throw new RuntimeException('No socket at /run/secret.sock.'));

        $response = ShopServer::tool(ExecuteCode::class, ['code' => 'return 1;']);

        $response->assertHasErrors();

        expect(answer($response))->toBe([
            'ok' => false,
            'error' => ['type' => 'unavailable', 'reason' => 'misconfigured', 'message' => 'The code runner is not set up correctly on this server. Use execute_tools.'],
            'toolCalls' => 0,
        ]);

        Exceptions::assertReported(fn (RunnerUnavailable $e): bool => $e->reason === RunnerFault::Misconfigured && $e->getPrevious()?->getMessage() === 'No socket at /run/secret.sock.');
        Event::assertDispatched(RunnerFailed::class, fn (RunnerFailed $event): bool => $event->runner === 'broken' && $event->reason === RunnerFault::Misconfigured);
        Event::assertNotDispatched(ProgramExecuted::class);
    });

    it('gives not_installed for a driver that no package declares', function (): void {
        config(['codemode.default' => 'firecracker']);

        expect(run('return 1;')['error'])->toBe([
            'type' => 'unavailable',
            'reason' => 'not_installed',
            'message' => 'The code runner is not installed on this server. Use execute_tools.',
        ]);
    });

    it('gives the host row for a fault in the dispatcher and reports it (4.8)', function (): void {
        Exceptions::fake();

        expect(run("await tools.who_am_i({});\ntry { await tools.flaky({ boom: true }); } catch (e) { return 'caught'; }", AccountServer::class))->toBe([
            'ok' => false,
            'error' => ['type' => 'host', 'message' => 'The server failed while it ran tools.flaky.'],
            'toolCalls' => 2,
        ]);

        Exceptions::assertReported(fn (LogicException $e): bool => $e->getMessage() === 'The flag service is down.');
    });

    it('gives the host row with no tool when the catalog cannot be listed', function (): void {
        Exceptions::fake();

        expect(run('return 1;', DuplicateServer::class))->toBe([
            'ok' => false,
            'error' => ['type' => 'host', 'message' => 'The server failed while it listed the tools.'],
            'toolCalls' => 0,
        ]);

        Exceptions::assertReported(fn (InvalidArgumentException $e): bool => $e->getMessage() === 'Duplicate tool name [ping] in ToolSearch catalog.');
    });

    it('gives the aborted row for RunAborted, with no report', function (): void {
        Exceptions::fake();
        Runner::fake(function (string $source, ToolBridge $bridge): never {
            $bridge->call('get_customer', ['customer_id' => 1]);

            throw new RunAborted('The user stopped the run.');
        });

        expect(run('x'))->toBe([
            'ok' => false,
            'error' => ['type' => 'aborted', 'message' => 'The run was stopped.'],
            'toolCalls' => 1,
        ]);

        Exceptions::assertNothingReported();
    });
});

describe('bridge (14.18 to 14.24)', function (): void {
    it('maps host names to program names (14.20)', function (): void {
        expect(run('return [Object.keys(tools), (await tools.who_am_i({})).name];', AccountServer::class)['result'])->toBe([
            ['who_am_i', 'picture', 'steps', 'broken', 'json_text', 'not_json', 'flaky', 'strict'],
            'guest',
        ]);
    });

    it('gives a tool the same program name for every user (14.20)', function (): void {
        $admin = new GenericUser(['id' => 1, 'name' => 'Ada', 'is_admin' => true]);

        expect(run('return [Object.keys(tools), await tools.stats_a_2({})];', NamesServer::class)['result'])->toBe([['stats_a_2'], 'stats'])
            ->and(answer(NamesServer::actingAs($admin)->tool(ExecuteCode::class, ['code' => 'return [Object.keys(tools), await tools.stats_a_2({})];']))['result'])
            ->toBe([['stats_a', 'stats_a_2'], 'stats']);
    });

    it('holds only the tools that the request may see (14.36)', function (): void {
        $guest = run('try { await tools.admin_report({}); } catch (e) { return [e.name, typeof tools.admin_report]; }', AccountServer::class);

        expect($guest['result'])->toBe(['TypeError', 'undefined'])
            ->and($guest['toolCalls'])->toBe(0)
            ->and(listed(AccountServer::tools())['execute_code']['description'])->not->toContain('admin_report');

        $admin = new GenericUser(['id' => 1, 'name' => 'Ada', 'is_admin' => true]);

        expect(answer(AccountServer::actingAs($admin)->tool(ExecuteCode::class, ['code' => 'return [await tools.admin_report({}), (await tools.who_am_i({})).name];']))['result'])
            ->toBe([['revenue' => 100], 'Ada'])
            ->and(listed(AccountServer::actingAs($admin)->tools())['execute_code']['description'])->toContain('admin_report(input?:');
    });

    it('names execute_tools for a tool of the server outside the scope, and ends the runner sentence first (14.27)', function (): void {
        $message = run('return await tools.delete_customer({ customer_id: 1 });', AccountServer::class)['error']['message'];

        expect($message)->toBe('TypeError: tools.delete_customer is not a function. tools.delete_customer is not in code mode. Run delete_customer with execute_tools, not in a program.');

        // A tool that the request may not see is not named.
        $hidden = run('return await tools.admin_report({});', AccountServer::class)['error']['message'];

        expect($hidden)->toStartWith('TypeError: tools.admin_report is not a function. tools.admin_report is not a tool.')
            ->and($hidden)->not->toContain('execute_tools');
    });

    it('refuses a name outside the tool list and does not run it (14.18)', function (): void {
        Runner::fake(function (string $source, ToolBridge $bridge): array {
            $texts = [];

            foreach (['admin_report', 'delete_customer', 'nope'] as $name) {
                try {
                    $bridge->call($name, []);
                } catch (ToolCallFailed $e) {
                    $texts[] = $e->getMessage();
                }
            }

            return $texts;
        });

        expect(run('x', AccountServer::class))->toBe([
            'ok' => true,
            'result' => [
                'tools.admin_report is not a tool of this run. Call only the tools of the execute_code description.',
                'tools.delete_customer is not a tool of this run. Call only the tools of the execute_code description.',
                'tools.nope is not a tool of this run. Call only the tools of the execute_code description.',
            ],
            'logs' => [],
            'toolCalls' => 3,
        ]);
    });

    it('checks the arguments against the schema before the tool runs (14.19)', function (): void {
        $answer = run(<<<'JS'
            const texts = [];
            for (const input of [{ mode: "c" }, { mode: "a", limit: "2" }, { mode: "a", limit: 9 }, {}]) {
              try { await tools.strict(input); } catch (e) { texts.push(e.message); }
            }
            return texts;
            JS, AccountServer::class);

        expect($answer['result'])->toBe([
            'tools.strict did not run: its arguments do not match its schema. The field mode must be one of: "a", "b".',
            'tools.strict did not run: its arguments do not match its schema. The field limit must be an integer, got a string.',
            'tools.strict did not run: its arguments do not match its schema. The field limit must be at most 5.',
            'tools.strict did not run: its arguments do not match its schema. The field mode is required.',
        ])->and($answer['toolCalls'])->toBe(4)
            ->and(Strict::$runs)->toBe(0);
    });

    it('passes plain arrays to laravel/mcp and keeps {} as an object on the way back (14.22)', function (): void {
        expect(answerText(AccountServer::tool(ExecuteCode::class, ['code' => 'return await tools.strict({ mode: "a", note: "n" });'])))
            ->toBe('{"ok":true,"result":{"arguments":{"mode":"a","note":"n"}},"logs":[],"toolCalls":1}')
            ->and(Strict::$seen)->toBe(['mode' => 'a', 'note' => 'n']);
    });

    it('gives the laravel/mcp error result of a tool as a catchable tool error (14.23)', function (): void {
        $answer = run(<<<'JS'
            const texts = [];
            for (const call of [() => tools.json_text({ id: 11 }), () => tools.broken({}), () => tools.picture({}), () => tools.not_json({})]) {
              try { await call(); } catch (e) { texts.push(e.message); }
            }
            return texts;
            JS, AccountServer::class);

        expect($answer['result'])->toBe([
            'The id field must not be greater than 10.',
            'An internal server error occurred.',
            'Tool picture returned image content, which a program cannot read.',
            'An internal server error occurred.',
        ])->and(json_encode($answer))->not->toContain('/var/www');
    });

    it('gives the text of a tool error result, as execute_tools does', function (): void {
        expect(run('try { await tools.list_orders({ pageSize: 5 }); } catch (e) { return e.message; }')['result'])
            ->toBe('Unknown argument [pageSize]. Allowed: status, customer_id, placed_from, placed_to, coupon_code, cursor, limit.')
            ->and(run('try { await tools.get_order({ order_id: 9 }); } catch (e) { return e.message; }')['result'])
            ->toBe('Order 9 not found.');
    });

    it('drops a null for an optional field only with fixes.null_as_absent (14.24)', function (): void {
        Event::fake([ProgramExecuted::class]);

        $off = run('return await tools.strict({ mode: "a", limit: null });', AccountServer::class);

        expect($off['error'])->toBe([
            'type' => 'tool',
            'message' => 'tools.strict did not run: its arguments do not match its schema. The field limit must be an integer, got null. Leave out an optional argument instead of passing null.',
            'line' => null,
        ]);

        config(['codemode.fixes.null_as_absent' => true]);

        expect(run('return await tools.strict({ mode: "a", limit: null, note: null });', AccountServer::class)['result'])
            ->toBe(['arguments' => ['mode' => 'a', 'note' => null]]);

        Event::assertDispatched(ProgramExecuted::class, fn (ProgramExecuted $event): bool => $event->droppedNulls === ['strict.limit']);
    });

    it('forwards the notifications of the tools before the answer', function (): void {
        AccountServer::tool(ExecuteCode::class, ['code' => 'return await tools.steps({});'])
            ->assertSentNotification('notifications/message', ['level' => 'info', 'data' => 'step one'])
            ->assertSee('"result":"done"');
    });

    it('passes no approval check: laravel/mcp has no approval', function (): void {
        expect(run('return (await tools.create_refund({ order_id: 1137, amount_cents: 100, reason: "damaged" })).refund.status;')['result'])
            ->toBe('pending');
    });

    it('reports a schema keyword that it cannot check, once per tool and run, and runs the call', function (): void {
        Exceptions::fake();

        expect(answer(LooseServer::tool(ExecuteCode::class, ['code' => 'await tools.loose({ a: [1] }); return await tools.loose({ a: [2] });']))['result'])->toBe('ran');

        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (SchemaNotChecked $e): bool => $e->tool === 'loose');
    });
});

describe('limits and source (14.7, 14.15 to 14.17)', function (): void {
    it('takes the tool-call limit from codemode.limits, never from mcp.tool_search (14.7)', function (): void {
        config(['mcp.tool_search.max_tool_calls' => 3]);

        expect(run('for (let i = 0; i < 20; i++) await tools.get_customer({ customer_id: 1 }); return "done";')['result'])->toBe('done');

        config(['codemode.limits.max_tool_calls' => 3]);

        expect(run('for (let i = 0; i < 20; i++) await tools.get_customer({ customer_id: 1 }); return "done";'))->toMatchArray([
            'ok' => false,
            'toolCalls' => 3,
        ]);
    });

    it('passes the config limits and the Carbon clock to the runner', function (): void {
        config(['codemode.limits.timeout_ms' => 2500, 'codemode.limits.max_output_bytes' => 1000]);
        $this->travelTo('2026-12-01T00:00:00Z');
        $runner = Runner::fake();

        run('return 1;');

        expect($runner->runs()[0]['limits'])->toEqual(new Limits(timeoutMs: 2500, maxToolCalls: 50, maxOutputBytes: 1000))
            ->and($runner->runs()[0]['inputs']->nowMs)->toBe(1796083200000)
            ->and($runner->runs()[0]['inputs']->seed)->toBe(1);
    });

    it('refuses a source above limits.max_source_bytes before the runner (14.16)', function (): void {
        config(['codemode.limits.max_source_bytes' => 10]);
        $runner = Runner::fake();

        expect(run("```js\nreturn \"a long program\";\n```"))->toBe([
            'ok' => false,
            'error' => ['type' => 'limit', 'message' => 'Source limit exceeded: the program has 24 bytes; a program can have at most 10 bytes.', 'line' => null],
            'logs' => [],
            'toolCalls' => 0,
        ]);

        $runner->assertNothingRan();
    });

    it('runs both source forms', function (): void {
        expect(run('async () => (await tools.get_customer({ customer_id: 1 })).tier')['result'])->toBe('gold')
            ->and(run('const = ;')['error']['type'])->toBe('syntax');
    });

    it('gives the program error row for a missing code or a code that is not a string, and runs nothing (14.25)', function (array $arguments): void {
        Event::fake([ProgramExecuted::class]);
        $runner = Runner::fake(1);

        $response = ShopServer::tool(ExecuteCode::class, $arguments);

        $response->assertHasErrors();

        expect(answerText($response))->toBe(json_encode([
            'ok' => false,
            'error' => ['type' => 'syntax', 'message' => Host::MISSING_CODE, 'line' => null],
            'logs' => [],
            'toolCalls' => 0,
        ], JSON_UNESCAPED_SLASHES))
            ->and(Host::MISSING_CODE)->toBe('The argument code is missing or is not a string. Put the JavaScript program in code.');

        $runner->assertNothingRan();
        Event::assertNotDispatched(ProgramExecuted::class);
    })->with([
        'missing' => [[]],
        'null' => [['code' => null]],
        'number' => [['code' => 42]],
        'array' => [['code' => ['return 1;']]],
    ]);

    it('passes a string code as it is, also an empty one', function (): void {
        $runner = Runner::fake(fn (string $source): string => "[{$source}]");

        expect(run('')['result'])->toBe('[]');

        $runner->assertRan('');
    });
});

describe('events and fake (14.14, 14.31)', function (): void {
    it('fires ProgramExecuted with the program names of every call that reached the bridge', function (): void {
        Event::fake([ProgramExecuted::class]);

        run("```js\ntry { await tools.get_order({ order_id: 'x' }); } catch {}\nawait tools.get_customer({ customer_id: 1 });\nreturn 1;\n```");

        Event::assertDispatched(ProgramExecuted::class, fn (ProgramExecuted $event): bool => $event->runner === 'interpreter'
            && $event->source === "try { await tools.get_order({ order_id: 'x' }); } catch {}\nawait tools.get_customer({ customer_id: 1 });\nreturn 1;"
            && $event->toolNames === ['get_order', 'get_customer']
            && $event->result->json === '1'
            && $event->invocationId === null
            && $event->toolInvocationId === null);
    });

    it('swaps the runner with Runner::fake()', function (): void {
        $runner = Runner::fake(fn (string $source, ToolBridge $bridge): string => $bridge->call('get_order', ['order_id' => 1001])['number']);

        expect(run('the program'))->toBe(['ok' => true, 'result' => 'SO-1001', 'logs' => [], 'toolCalls' => 1]);

        $runner->assertRan('the program');
        $runner->assertRanTimes(1);

        Runner::fake(['total' => 3]);

        expect(run('x')['result'])->toBe(['total' => 3]);
    });

    it('serves many calls with one ExecuteCode object: a new bridge for each run', function (): void {
        $tool = CodeMode::rewrite([CodeMode::class => [GetCustomer::class]])[0];

        expect((string) $tool->handle(new Request(['code' => 'return (await tools.get_customer({ customer_id: 1 })).id;']))->content())
            ->toBe('{"ok":true,"result":1,"logs":[],"toolCalls":1}')
            ->and((string) $tool->handle(new Request(['code' => 'return (await tools.get_customer({ customer_id: 2 })).id;']))->content())
            ->toBe('{"ok":true,"result":2,"logs":[],"toolCalls":1}');
    });
});

it('names an argument key that the schema does not list, on a success and on a refused call (Q3, rule 14.27)', function (): void {
    // ClosedReader ignores keys that its schema does not list; the shop tools refuse them.
    $ignored = answer(ClosedServer::tool(ExecuteCode::class, ['code' => 'const r = await tools.closed_reader({ lmit: 1 }); return r.n;']));
    $refused = answer(ShopServer::tool(ExecuteCode::class, ['code' => 'return await tools.list_orders({ state: "paid" });']));

    expect($ignored)->toBe(['ok' => true, 'result' => 1, 'logs' => [], 'toolCalls' => 1, 'note' => 'tools.closed_reader has no argument lmit. Its arguments are limit.'])
        // The tool named the key itself: no second text (F2).
        ->and($refused['error']['message'])->toBe('Unknown argument [state]. Allowed: status, customer_id, placed_from, placed_to, coupon_code, cursor, limit.');
});

it('gives the pending-promise hint in the note of a run that succeeded (Q6, rule 14.27)', function (): void {
    $pending = answer(ShopServer::tool(ExecuteCode::class, ['code' => 'const r = tools.list_orders({ limit: 1 }); r.data;']));

    expect($pending['note'])->toBe('The program returned no value. End it with return <answer>. The program reads the result of tools.list_orders() without await. Write await tools.list_orders(...).');
});
