<?php

declare(strict_types=1);

// Each row of SPEC.md rule 14.25 is a tool result, and the agent run goes on.

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\ShopAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\ListOrders;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\Events\RunnerFailed;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Laravel\Host;
use CodeMode\RunnerFault;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    GetCustomer::$calls = 0;
    ListOrders::$calls = 0;
});

it('gives a success row with the result JSON as the runner wrote it', function (): void {
    $response = runProgram('return { a: 1.5, b: "x/y", c: "é", d: {}, e: [] };');

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":{"a":1.5,"b":"x/y","c":"é","d":{},"e":[]},"logs":[],"toolCalls":0}');
    expectRunGoesOn($response);
});

it('gives the note on a run with no value, and the hint for a function that is never called', function (): void {
    $response = runProgram("async function main() { return 1; }\nconsole.log('x');");

    expect(answerOf($response))->toBe([
        'ok' => true,
        'result' => null,
        'logs' => ['x'],
        'toolCalls' => 0,
        'note' => 'The program returned no value. End it with return <answer>. The program defines main but never calls it. End it with return await main();',
    ]);
    expectRunGoesOn($response);
});

it('runs an empty program and gives the note: empty code is a program, not missing code', function (string $code): void {
    $response = runProgram($code);

    expect($response->toolResults->sole()->result)->toBe('{"ok":true,"result":null,"logs":[],"toolCalls":0,"note":"The program returned no value. End it with return <answer>."}');
    expectRunGoesOn($response);
})->with([
    'empty' => [''],
    'spaces' => ['   '],
    'fence with nothing inside' => ["```js\n```"],
]);

it('cuts each key of the shape hint, so a tool result with long keys gives a short message', function (): void {
    $tool = new class implements Tool
    {
        public function name(): string
        {
            return 'big';
        }

        public function description(): string
        {
            return 'Gives an object with long keys.';
        }

        public function handle(Request $request): string
        {
            $object = [];

            foreach (range(0, 19) as $i) {
                $object[str_repeat(chr(97 + $i), 5000)] = $i;
            }

            return json_encode($object);
        }

        public function schema(JsonSchema $schema): array
        {
            return [];
        }
    };

    $answer = answerOf(runProgram('const r = await tools.big(); return r.x.y;', [new CodeMode(tools: [$tool])]));

    expect($answer['error']['type'])->toBe('runtime')
        ->and($answer['error']['message'])->toContain('The last tool result (tools.big) was an object with keys '.str_repeat('a', 37).'...')
        ->and(strlen($answer['error']['message']))->toBeLessThanOrEqual(4096);
});

it('gives a program error row with the line in the source that the model wrote, fence included', function (): void {
    $response = runProgram("```js\nconst a = 1;\nconst = 2;\n```");

    expect(answerOf($response)['ok'])->toBeFalse()
        ->and(answerOf($response)['error']['type'])->toBe('syntax')
        ->and(answerOf($response)['error']['line'])->toBe(3)
        ->and(answerOf($response)['toolCalls'])->toBe(0);
    expectRunGoesOn($response);
});

it('gives a tool error row for an uncaught tool error, with the calls that ran', function (): void {
    $code = <<<'JS'
        await tools.get_customer({ email: 'ada@example.com' });
        await tools.get_customer({ email: 'eve@example.com' });
        return 1;
        JS;

    Exceptions::fake();

    $response = runProgram($code);

    $answer = answerOf($response);

    // The line is the runner's (rule 1.5); the key is always there.
    expect(array_keys($answer['error']))->toBe(['type', 'message', 'line'])
        ->and($answer['error']['line'])->toBeIn([null, 2])
        ->and($answer)->toMatchArray(['ok' => false, 'logs' => [], 'toolCalls' => 2])
        ->and($answer['error']['type'])->toBe('tool')
        ->and($answer['error']['message'])->toBe('Customer [eve@example.com] not found. These tool calls ran: get_customer (1). Do not repeat calls that change data.');
    expectRunGoesOn($response);
});

it('gives a limit row for a source above limits.max_source_bytes, without a run', function (): void {
    config(['codemode.limits.max_source_bytes' => 20]);

    $runner = Runner::fake(1);
    Event::fake([ProgramExecuted::class]);

    $response = runProgram('return "a long program text";');

    expect(answerOf($response)['error'])->toBe([
        'type' => 'limit',
        'message' => 'Source limit exceeded: the program has 29 bytes; a program can have at most 20 bytes.',
        'line' => null,
    ]);
    $runner->assertNothingRan();
    Event::assertDispatched(ProgramExecuted::class);
    expectRunGoesOn($response);
});

it('gives a runner fault row with the fixed text, reports it and fires RunnerFailed', function (): void {
    Exceptions::fake();
    Event::fake([RunnerFailed::class, ProgramExecuted::class]);

    Runner::fake(function (string $source, ToolBridge $bridge): never {
        $bridge->call('get_customer', ['email' => 'ada@example.com']);

        throw new RunnerUnavailable('workerd', RunnerFault::Unreachable, 'connect to http://127.0.0.1:8787 failed', 1);
    });

    $response = runProgram('return 1;');

    expect($response->toolResults->sole()->result)->toBe('{"ok":false,"error":{"type":"unavailable","reason":"unreachable","message":"The code runner cannot be reached."},"toolCalls":1}');
    Exceptions::assertReported(RunnerUnavailable::class);
    Event::assertDispatched(RunnerFailed::class, fn (RunnerFailed $event): bool => $event->runner === 'interpreter' && $event->reason === RunnerFault::Unreachable);
    Event::assertNotDispatched(ProgramExecuted::class);
    expectRunGoesOn($response);
});

it('gives a misconfigured row for a bad shared config value', function (): void {
    Exceptions::fake();
    config(['codemode.enabled' => 'off']);

    $response = runProgram('return 1;');

    expect($response->toolResults->sole()->result)->toBe('{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server."},"toolCalls":0}');
    expectRunGoesOn($response);
});

it('gives a not_installed row for a runner that no package declares', function (): void {
    Exceptions::fake();
    config(['codemode.default' => 'firecracker']);

    $response = runProgram('return 1;');

    expect(answerOf($response)['error'])->toBe(['type' => 'unavailable', 'reason' => 'not_installed', 'message' => 'The code runner is not installed on this server.']);
    expectRunGoesOn($response);
});

it('gives a lost row when run() throws something that is not a fault of rule 4.8', function (): void {
    Exceptions::fake();

    Runner::fake(fn (): never => throw new LogicException('engine bug'));

    $response = runProgram('return 1;');

    expect(answerOf($response)['error'])->toBe(['type' => 'unavailable', 'reason' => 'lost', 'message' => 'The code runner stopped during the program.']);
    Exceptions::assertReported(fn (RunnerUnavailable $e): bool => $e->reason === RunnerFault::Lost && $e->getPrevious() instanceof LogicException);
    expectRunGoesOn($response);
});

it('gives a host row when a listener of a nested tool event throws, reports it, and the run goes on', function (): void {
    Exceptions::fake();
    Event::fake([ProgramExecuted::class]);

    Event::listen(InvokingTool::class, function (InvokingTool $event): void {
        if ($event->tool instanceof ListOrders) {
            throw new RuntimeException('audit log is down');
        }
    });

    $code = <<<'JS'
        const customer = await tools.get_customer({ email: 'ada@example.com' });
        try { await tools.list_orders({ customer_id: customer.id }); } catch (e) { return 'caught'; }
        return 'not caught';
        JS;

    $response = runProgram($code);

    expect($response->toolResults->sole()->result)->toBe('{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.list_orders."},"toolCalls":2}')
        ->and(ListOrders::$calls)->toBe(0);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'audit log is down');
    Event::assertNotDispatched(ProgramExecuted::class);
    expectRunGoesOn($response);
});

it('gives the host row with no tool when the tool list throws', function (): void {
    Exceptions::fake();

    $broken = new class implements Tool
    {
        public function name(): string
        {
            return 'broken';
        }

        public function description(): string
        {
            return 'Its schema throws.';
        }

        public function handle(Request $request): string
        {
            return '';
        }

        public function schema(JsonSchema $schema): array
        {
            throw new RuntimeException('schema store is down');
        }
    };

    $text = (new CodeMode(tools: [$broken]))->handle(new Request(['code' => 'return 1;'], 'call_1', 'tool-invocation-1'));

    expect($text)->toBe('{"ok":false,"error":{"type":"host","message":"The server failed while it listed the tools."},"toolCalls":0}');
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'schema store is down');
});

it('gives an aborted row when a tool stops the run, and does not report it', function (): void {
    Exceptions::fake();

    $stop = new class implements Tool
    {
        public function name(): string
        {
            return 'stop';
        }

        public function description(): string
        {
            return 'Stops the run.';
        }

        public function handle(Request $request): string
        {
            throw new RunAborted('The user pressed stop.');
        }

        public function schema(JsonSchema $schema): array
        {
            return [];
        }
    };

    $code = "await tools.get_customer({ email: 'ada@example.com' });\ntry { await tools.stop(); } catch { return 'caught'; }\nreturn 'not caught';";

    $response = runProgram($code, [new CodeMode(tools: [new GetCustomer, $stop])]);

    expect($response->toolResults->sole()->result)->toBe('{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":2}');
    Exceptions::assertNothingReported();
    expectRunGoesOn($response);
});

it('gives a syntax row when the model sends no code string, and runs nothing', function (mixed $arguments): void {
    $runner = Runner::fake(1);
    Event::fake([ProgramExecuted::class]);

    ShopAgent::fake([new ToolCall('call_1', 'execute_code', $arguments), 'Done.']);

    $response = (new ShopAgent)->prompt('Go');

    expect($response->toolResults->sole()->result)->toBe('{"ok":false,"error":{"type":"syntax","message":"'.Host::MISSING_CODE.'","line":null},"logs":[],"toolCalls":0}');
    $runner->assertNothingRan();
    Event::assertNotDispatched(ProgramExecuted::class);
    expectRunGoesOn($response);
})->with([
    'no code' => [[]],
    'null' => [['code' => null]],
    'array' => [['code' => ['return 1;']]],
]);
