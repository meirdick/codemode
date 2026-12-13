<?php

declare(strict_types=1);

// Version 0 held probes that apply to the version 1 shape, ported to it.

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\RememberingShopAgent;
use CodeMode\Ai\Tests\Fixtures\Agents\ShopAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\IssueCredit;
use CodeMode\Ai\Tests\Fixtures\Tools\RefundOrder;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\RunnerFault;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Gateway\ParentInvocation;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    GetCustomer::$calls = 0;
    RefundOrder::$calls = 0;
});

/**
 * Answer each Anthropic request with the next recorded response, and record the request bodies.
 *
 * @param  list<array<string, mixed>>  $responses
 * @param  list<array<string, mixed>>  $requests
 */
function heldHttp(array $responses, ?array &$requests): void
{
    $requests = [];

    Http::fake(['api.anthropic.com/*' => function (HttpRequest $request) use (&$requests, $responses) {
        $requests[] = $request->data();

        return Http::response($responses[count($requests) - 1]);
    }]);
}

it('runs a queued agent with code mode', function (): void {
    Exceptions::fake();
    config(['queue.default' => 'sync']);
    $results = [];
    Event::listen(ToolInvoked::class, function (ToolInvoked $event) use (&$results): void {
        if ($event->tool instanceof CodeMode) {
            $results[] = $event->result;
        }
    });

    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => "return (await tools.get_customer({ email: 'ada@example.com' })).name;"]), 'Ada.']);

    (new ShopAgent)->queue('Who?');

    // The sync driver runs the job inside the PendingDispatch destructor. PHP
    // before 8.4 cannot switch fibers there, and the interpreter needs a fiber
    // for await: a runner fault before the program starts (interpreter README).
    if (PHP_VERSION_ID >= 80400) {
        expect(GetCustomer::$calls)->toBe(1)
            ->and($results)->toBe(['{"ok":true,"result":"Ada","logs":[],"toolCalls":1}']);
        Exceptions::assertNothingReported();

        return;
    }

    expect(GetCustomer::$calls)->toBe(0)
        ->and($results)->toBe(['{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server."},"toolCalls":0}']);
    Exceptions::assertReported(fn (RunnerUnavailable $e): bool => $e->runner === 'interpreter'
        && $e->reason === RunnerFault::Misconfigured
        && str_contains($e->getMessage(), 'PHP '.PHP_VERSION.' cannot switch fibers inside a destructor')
        && str_contains($e->getMessage(), 'Use PHP 8.4 or later, run the program outside the destructor (for a job: a queue worker in place of the sync driver), or use another runner.'));
});

it('runs execute_code in a structured output agent', function (): void {
    $agent = new class extends ShopAgent implements HasStructuredOutput
    {
        public function schema(JsonSchema $schema): array
        {
            return ['name' => $schema->string()->required()];
        }
    };

    heldHttp([
        anthropicMessage([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'execute_code', 'input' => ['code' => "return (await tools.get_customer({ email: 'ada@example.com' })).name;"]]], 'tool_use'),
        anthropicMessage([['type' => 'text', 'text' => '{"name":"Ada"}']]),
    ], $requests);

    $response = $agent->prompt('Who?', provider: 'anthropic');

    expect($response->structured)->toBe(['name' => 'Ada'])
        ->and(toolResultsIn($requests[1])[0]['content'])->toBe('{"ok":true,"result":"Ada","logs":[],"toolCalls":1}');
});

it('stores and replays a conversation that used execute_code', function (): void {
    heldHttp([
        anthropicMessage([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'execute_code', 'input' => ['code' => 'return 41 + 1;']]], 'tool_use'),
        anthropicMessage([['type' => 'text', 'text' => 'It is 42.']]),
        anthropicMessage([['type' => 'text', 'text' => 'Still 42.']]),
    ], $requests);

    $user = (object) ['id' => 1];

    $first = (new RememberingShopAgent)->forUser($user)->prompt('Compute', provider: 'anthropic');
    $second = (new RememberingShopAgent)->continue($first->conversationId, as: $user)->prompt('Again?', provider: 'anthropic');

    $history = json_encode($requests[2]['messages']);

    expect($second->text)->toBe('Still 42.')
        ->and($history)->toContain('"name":"execute_code"')
        ->and($history)->toContain('{\"ok\":true,\"result\":42,\"logs\":[],\"toolCalls\":0}');
});

it('runs execute_code and a direct tool that the model calls in the same step', function (): void {
    heldHttp([
        anthropicMessage([
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'execute_code', 'input' => ['code' => "return (await tools.get_customer({ email: 'ada@example.com' })).id;"]],
            ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'get_customer', 'input' => ['email' => 'bob@example.com']],
        ], 'tool_use'),
        anthropicMessage([['type' => 'text', 'text' => 'Done.']]),
    ], $requests);

    $response = (new ShopAgent([new CodeMode(tools: [new GetCustomer]), new GetCustomer]))->prompt('Go', provider: 'anthropic');

    expect(array_column(toolResultsIn($requests[1]), 'content'))->toBe(['{"ok":true,"result":7,"logs":[],"toolCalls":1}', '{"id":8,"name":"Bob","tags":{}}'])
        ->and($response->text)->toBe('Done.')
        ->and(GetCustomer::$calls)->toBe(2);
});

it('never runs a gated tool from a program: real name, a name built at run time, a look through the tools object, globalThis', function (): void {
    $code = <<<'JS'
        const out = [];
        const name = ['refund', 'order'].join('_');
        for (const f of [
          () => tools.refund_order({ order_id: 1 }),
          () => tools[name]({ order_id: 1 }),
          () => Object.values(tools).find((t) => t.name.includes('refund'))({ order_id: 1 }),
          () => globalThis.tools.refund_order({ order_id: 1 }),
          () => tools['refund-order']({ order_id: 1 }),
        ]) {
          try { out.push(await f()); } catch (e) { out.push('blocked: ' + e.message); }
        }
        out.push(Object.keys(tools));
        return out;
        JS;

    $result = answerOf(runProgram($code, [new CodeMode(tools: [new RefundOrder, new GetCustomer])]))['result'];

    expect(RefundOrder::$calls)->toBe(0)
        ->and(array_slice($result, 0, 4))->each->toBe('blocked: tools.refund_order needs approval. Call it directly, not from a program.')
        ->and($result[4])->toStartWith('blocked: ')
        ->and($result[5])->toBe(['refund_order', 'get_customer']);
});

it('stops programs that never return, and the agent run goes on', function (string $code, string $type): void {
    config(['codemode.limits.timeout_ms' => 1000]);

    $response = runProgram($code, [new CodeMode(tools: [new GetCustomer, new IssueCredit])]);

    expect(answerOf($response)['ok'])->toBeFalse()
        ->and(answerOf($response)['error']['type'])->toBe($type)
        ->and(ParentInvocation::current())->toBe([null, null]);
    expectRunGoesOn($response);
})->with([
    'busy loop' => ['while (true) {}', 'limit'],
    'promise that never settles' => ['await new Promise(() => {}); return 1;', 'runtime'],
    'tool calls without end' => ["while (true) { await tools.get_customer({ email: 'ada@example.com' }); }", 'limit'],
    'deep recursion' => ['const f = (n) => f(n + 1); return f(0);', 'limit'],
]);

it('passes a long text, null-like text and text that is not JSON through the result rule', function (): void {
    $tool = new class implements Tool
    {
        /** @var array<string, string> */
        public array $texts;

        public function __construct()
        {
            $this->texts = ['long' => str_repeat('x', 20_000), 'null' => 'null', 'true' => 'true', 'zero' => '007', 'plain' => 'Sunny, 20 C'];
        }

        public function name(): string
        {
            return 'text_result';
        }

        public function description(): string
        {
            return 'Gives a fixed text.';
        }

        public function handle(Request $request): string
        {
            return $this->texts[$request['key']];
        }

        public function schema(JsonSchema $schema): array
        {
            return ['key' => $schema->string()->required()];
        }
    };

    $code = <<<'JS'
        const long = await tools.text_result({ key: 'long' });
        return [long.length, await tools.text_result({ key: 'null' }), await tools.text_result({ key: 'true' }),
          await tools.text_result({ key: 'zero' }), await tools.text_result({ key: 'plain' })];
        JS;

    expect(runProgram($code, [new CodeMode(tools: [$tool])])->toolResults->sole()->result)
        ->toBe('{"ok":true,"result":[20000,"null","true","007","Sunny, 20 C"],"logs":[],"toolCalls":5}');
});
