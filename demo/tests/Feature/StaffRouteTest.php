<?php

use App\Mcp\Servers\ShopServer;
use App\Models\User;
use App\Shop\ShopData;
use CodeMode\Contracts\CodeRunner;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Interpreter\InterpreterRunnerFactory;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Limits;
use CodeMode\RunInputs;
use CodeMode\RunResult;
use CodeMode\ToolDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Facades\Mcp;

/**
 * The staff route /mcp/shop/staff (auth:sanctum) and the ShopServer:
 * read tools under CodeMode::class, the two tools that change data under
 * ToolSearch::class only (rule 14.35). A program runs as the user of the
 * request. StaffOnly hides the write tools from support staff; SalesStaffOnly
 * hides sales_summary, a read tool under CodeMode::class, from them (rule
 * 14.36), and the host bridge refuses it (rule 14.18).
 */
uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['codemode.default' => 'interpreter']);
    $this->admin = User::factory()->create(['email' => 'admin@example.com', 'is_admin' => true])->createToken('t')->plainTextToken;
    $this->support = User::factory()->create(['email' => 'support@example.com', 'is_admin' => false])->createToken('t')->plainTextToken;
});

it('refuses a request without a token', function (): void {
    mcp('/mcp/shop/staff', 'tools/list')->assertUnauthorized();
});

it('lists the three meta-tools', function (): void {
    $names = collect(mcp('/mcp/shop/staff', 'tools/list', [], $this->admin)->json('result.tools'))->pluck('name')->all();

    expect($names)->toBe(['search_tools', 'execute_tools', 'execute_code']);
});

it('describes only the tools under CodeMode::class in execute_code, also for an admin', function (): void {
    $description = collect(mcp('/mcp/shop/staff', 'tools/list', [], $this->admin)->json('result.tools'))->firstWhere('name', 'execute_code')['description'];

    expect($description)->toContain('get_order(')->toContain('list_orders(')
        ->not->toContain('create_refund')->not->toContain('update_order_status');
});

it('lets an admin call a write tool through execute_tools, but not from a program', function (): void {
    $direct = callTool('execute_tools', ['calls' => [['name' => 'create_refund', 'arguments' => ['order_id' => 1137, 'amount_cents' => 100, 'reason' => 'damaged']]]], '/mcp/shop/staff', $this->admin);
    $program = executeCode('const r = await tools.create_refund({ order_id: 1137, amount_cents: 100, reason: "damaged" }); return r.refund.status;', '/mcp/shop/staff', $this->admin);

    expect($direct->isError())->toBeFalse()
        ->and($direct->text())->toContain('"status":"pending"')
        ->and($program->outcome())->toBe('runtime')
        ->and($program->envelope()->error->message)->toStartWith('TypeError: tools.create_refund is not a function')
        ->and($program->envelope()->toolCalls)->toBe(0);
});

it('gives a computed name of a write tool the TypeError of rule 4.4, before the bridge', function (): void {
    $program = 'const name = ["create", "refund"].join("_"); try { await tools[name]({ order_id: 1137, amount_cents: 100, reason: "damaged" }); } catch (e) { return e.message; } return "called";';

    $call = executeCode($program, '/mcp/shop/staff', $this->admin);

    expect($call->outcome())->toBe('ok')
        ->and($call->envelope()->result)->not->toBe('called')
        ->and($call->envelope()->toolCalls)->toBe(0);
});

it('hides the write tools from support staff in search_tools', function (): void {
    $search = fn (string $token): string => (string) callTool('search_tools', ['query' => 'refund'], '/mcp/shop/staff', $token)->text();

    expect($search($this->admin))->toContain('create_refund')
        ->and($search($this->support))->not->toContain('create_refund');
});

it('runs a program as the user of the request', function (): void {
    $program = 'const o = await tools.get_order({ order_id: 1137 }); return o.status;';

    expect(executeCode($program, '/mcp/shop/staff', $this->support)->text())
        ->toBe('{"ok":true,"result":"delivered","logs":[],"toolCalls":1}');
});

it('hides the write tools from a request with no user (fail closed)', function (): void {
    Mcp::web('/mcp/test/no-auth', ShopServer::class);
    app('router')->getRoutes()->refreshNameLookups();

    $search = (string) callTool('search_tools', ['query' => 'refund'], '/mcp/test/no-auth')->text();
    $direct = callTool('execute_tools', ['calls' => [['name' => 'create_refund', 'arguments' => ['order_id' => 1137, 'amount_cents' => 100, 'reason' => 'damaged']]]], '/mcp/test/no-auth');

    expect($search)->not->toContain('create_refund')
        ->and($direct->isError())->toBeTrue();
});

it('gives a hidden tool and a missing tool the same error', function (): void {
    // Through a name that is known only at run time.
    $hidden = 'const name = ["create", "refund"].join("_"); try { await tools[name]({ order_id: 1137, amount_cents: 100, reason: "damaged" }); } catch (e) { return e.message; } return "called";';
    $missing = 'const name = ["no", "such"].join("_"); try { await tools[name]({}); } catch (e) { return e.message; } return "called";';

    $a = executeCode($hidden, '/mcp/shop/staff', $this->support)->envelope()->result;
    $b = executeCode($missing, '/mcp/shop/staff', $this->support)->envelope()->result;

    expect($a)->not->toBe('called')
        ->and(str_replace('create_refund', 'X', $a))->toBe(str_replace('no_such', 'X', $b));
});

/**
 * A runner that shows the program more tools than the bridge lists: the
 * interpreter runner, with definitions() plus the given names. It stands for
 * a runner fault or a forged call; the host bridge must still refuse.
 */
function leakyRunner(string ...$names): CodeRunner
{
    return new class((new InterpreterRunnerFactory)->make([]), $names) implements CodeRunner
    {
        /** @param list<string> $names */
        public function __construct(private readonly CodeRunner $runner, private readonly array $names) {}

        public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null, mixed $input = null): RunResult
        {
            $leaky = new class($bridge, $this->names) implements ToolBridge
            {
                /** @param list<string> $names */
                public function __construct(private readonly ToolBridge $bridge, private readonly array $names) {}

                public function definitions(): array
                {
                    $listed = array_map(fn (ToolDefinition $d): string => $d->name, $this->bridge->definitions());
                    $extra = array_map(fn (string $n): ToolDefinition => new ToolDefinition($n), array_values(array_diff($this->names, $listed)));

                    return [...$this->bridge->definitions(), ...$extra];
                }

                public function call(string $name, array $arguments): mixed
                {
                    return $this->bridge->call($name, $arguments);
                }
            };

            return $this->runner->run($source, $leaky, $limits, $inputs);
        }
    };
}

it('shows a read tool under CodeMode::class only to the users who may see it (rule 14.36)', function (): void {
    $description = fn (string $token): string => collect(mcp('/mcp/shop/staff', 'tools/list', [], $token)->json('result.tools'))->firstWhere('name', 'execute_code')['description'];
    $search = fn (string $token): string => (string) callTool('search_tools', ['query' => 'sales summary'], '/mcp/shop/staff', $token)->text();

    // At the default budget of 6144 bytes, the admin gets sales_summary by name, with no signature (rule 14.29).
    expect($description($this->admin))->toContain('sales_summary')
        ->and($description($this->support))->not->toContain('sales_summary')
        ->and($description($this->support))->toContain('get_order(')
        ->and($search($this->admin))->toContain('sales_summary')
        ->and($search($this->support))->not->toContain('sales_summary');
});

it('gives the program of a user who may not see a tool the TypeError of rule 4.4', function (): void {
    $program = "return await tools.sales_summary({ from: '2026-11-01', to: '2026-11-30', group_by: 'month' }).then((r) => r.totals.orders);";

    $admin = executeCode($program, '/mcp/shop/staff', $this->admin);
    $support = executeCode($program, '/mcp/shop/staff', $this->support);

    expect($admin->outcome())->toBe('ok')
        ->and($admin->envelope()->result)->toBeInt()
        ->and($support->outcome())->toBe('runtime')
        ->and($support->envelope()->error->message)->toStartWith('TypeError: tools.sales_summary is not a function')
        ->and($support->envelope()->toolCalls)->toBe(0);
});

it('refuses a hidden tool in the host bridge when the runner shows it to the program (rule 14.18)', function (): void {
    Runner::extend('leaky', fn (): CodeRunner => leakyRunner('sales_summary', 'create_refund'));
    config(['codemode.default' => 'leaky']);
    $refused = 'tools.%s is not a tool of this run. Call only the tools of the execute_code description.';
    $sales = "return await tools.sales_summary({ from: '2026-11-01', to: '2026-11-30', group_by: 'month' }).then(() => 'ran', (e) => e.message);";
    $refund = "return await tools.create_refund({ order_id: 1137, amount_cents: 100, reason: 'damaged' }).then(() => 'ran', (e) => e.message);";
    $refunds = fn (): int => count(app(ShopData::class)->where('refunds', 'order_id', 1137));
    $before = $refunds();

    $support = executeCode($sales, '/mcp/shop/staff', $this->support);
    $admin = executeCode($sales, '/mcp/shop/staff', $this->admin);
    $write = executeCode($refund, '/mcp/shop/staff', $this->admin);

    expect($support->envelope()->result)->toBe(sprintf($refused, 'sales_summary'))
        ->and($support->envelope()->toolCalls)->toBe(1)
        ->and($support->executed->toolNames)->toBe(['sales_summary'])
        ->and($admin->envelope()->result)->toBe('ran')
        // A tool under ToolSearch::class only: refused for an admin too, and no refund is made.
        ->and($write->envelope()->result)->toBe(sprintf($refused, 'create_refund'))
        ->and($write->envelope()->toolCalls)->toBe(1)
        ->and($refunds())->toBe($before);
});
