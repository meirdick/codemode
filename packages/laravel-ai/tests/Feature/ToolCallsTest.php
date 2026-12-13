<?php

declare(strict_types=1);

// The checks and the exception map of each call from a program (SPEC.md rules 14.18 to 14.24).

use CodeMode\Ai\AgentBridge;
use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Tools\ChargeCard;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\ListOrders;
use CodeMode\Ai\Tests\Fixtures\Tools\Weather;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\Facades\Runner;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    GetCustomer::$calls = 0;
    ListOrders::$calls = 0;
    ChargeCard::$received = [];
});

/**
 * A tool that records the arguments and the request ids it gets, and returns the given text.
 */
function recorder(string $name, string $text = 'ok', array $schema = []): Tool
{
    return new class($name, $text, $schema) implements Tool
    {
        /** @var list<array{array<string, mixed>, ?string, ?string}> */
        public array $seen = [];

        public function __construct(private string $name, private string $text, private array $schema) {}

        public function name(): string
        {
            return $this->name;
        }

        public function description(): string
        {
            return 'Records its calls.';
        }

        public function handle(Request $request): string
        {
            $this->seen[] = [$request->all(), $request->toolCallId(), $request->toolInvocationId()];

            return $this->text;
        }

        public function schema(JsonSchema $schema): array
        {
            return array_map(fn (Closure $type) => $type($schema), $this->schema);
        }
    };
}

it('turns an exception of a tool into a tool error that the program can catch, and reports it', function (): void {
    Exceptions::fake();
    Event::fake([ToolFailed::class]);

    $response = runProgram("try { await tools.get_customer({ email: 'eve@example.com' }); } catch (e) { return e.message; }");

    expect(answerOf($response)['result'])->toBe('Customer [eve@example.com] not found.');
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Customer [eve@example.com] not found.');
    Event::assertDispatched(ToolFailed::class, fn (ToolFailed $event): bool => $event->tool instanceof GetCustomer);
});

it('turns a ValidationException of a tool into a tool error with the validation texts, and does not report it', function (): void {
    Exceptions::fake();

    $response = runProgram("try { await tools.Weather({ city: 'P' }); } catch (e) { return e.message; }");

    expect(answerOf($response)['result'])->toBe('The city field must be at least 2 characters.');
    Exceptions::assertNothingReported();
});

it('refuses a name that is not a tool of the run, and does not run a tool', function (): void {
    $runner = Runner::fake(function (string $source, ToolBridge $bridge): string {
        try {
            $bridge->call('list_orders', ['customer_id' => 7]);
        } catch (ToolCallFailed $e) {
            return $e->getMessage();
        }

        return 'ran';
    });

    $response = runProgram('return 1;', [new CodeMode(tools: [new GetCustomer]), new ListOrders]);

    expect(answerOf($response)['result'])->toBe('tools.list_orders is not a tool of this run. Call only the tools of the execute_code description.')
        ->and(ListOrders::$calls)->toBe(0);
    $runner->assertRanTimes(1);
});

it('checks the arguments against the schema with JSON types before the tool runs', function (): void {
    $response = runProgram('try { await tools.list_orders({ customer_id: "7" }); } catch (e) { return e.message; }');

    expect(answerOf($response)['result'])->toStartWith('tools.list_orders did not run: its arguments do not match its schema.')
        ->and(answerOf($response)['toolCalls'])->toBe(1)
        ->and(ListOrders::$calls)->toBe(0);
});

it('refuses an unknown key for every tool, #[Strict] or not, at every depth, as the ObjectSchema of laravel/ai forbids it', function (): void {
    $nest = recorder('nest', 'ok', [
        'filter' => fn (JsonSchema $schema) => $schema->object(['status' => $schema->string()])->required(),
    ]);

    $code = <<<'JS'
        const out = [];
        for (const f of [
          () => tools.charge_card({ customer_id: 7, amount: 500, note: 'x' }),
          () => tools.get_customer({ email: 'ada@example.com', note: 'x' }),
          () => tools.nest({ filter: { status: 'open', sql: '1=1' } }),
        ]) {
          try { out.push(await f()); } catch (e) { out.push(e.message); }
        }
        out.push(await tools.nest({ filter: { status: 'open' } }));
        return out;
        JS;

    $response = runProgram($code, [new CodeMode(tools: [new ChargeCard, new GetCustomer, $nest])]);
    $result = answerOf($response)['result'];

    expect($result[0])->toStartWith('tools.charge_card did not run: its arguments do not match its schema.')
        ->and($result[1])->toStartWith('tools.get_customer did not run: its arguments do not match its schema.')
        ->and($result[2])->toStartWith('tools.nest did not run: its arguments do not match its schema.')
        ->and($result[3])->toBe('ok')
        ->and(ChargeCard::$received)->toBe([])
        ->and(GetCustomer::$calls)->toBe(0)
        ->and($nest->seen)->toHaveCount(1)
        ->and($nest->seen[0][0])->toBe(['filter' => ['status' => 'open']]);
});

it('checks the bounds of a #[Strict] tool', function (): void {
    $response = runProgram('try { await tools.charge_card({ customer_id: 7, amount: -500 }); } catch (e) { return e.message; }', [new CodeMode(tools: [new ChargeCard])]);

    expect(answerOf($response)['result'])->toContain('amount')
        ->and(ChargeCard::$received)->toBe([]);
});

it('gives the tool arrays in place of stdClass', function (): void {
    $tool = recorder('echo');

    runProgram('await tools.echo({ a: {}, b: [], c: { 0: "x" } }); return 1;', [new CodeMode(tools: [$tool])]);

    expect($tool->seen[0][0])->toBe(['a' => [], 'b' => [], 'c' => ['x']]);
});

it('keeps a text result that is not a JSON object or array a string', function (string $text, mixed $value): void {
    $response = runProgram('return await tools.text({});', [new CodeMode(tools: [recorder('text', $text)])]);

    expect(answerOf($response)['result'])->toBe($value);
})->with([
    'number text' => ['42', '42'],
    'decimal text' => ['1.10', '1.10'],
    'true' => ['true', 'true'],
    'null' => ['null', 'null'],
    'plain text' => ['Sunny', 'Sunny'],
    'object' => ['{"a":1}', ['a' => 1]],
    'array' => [' [1,2]', [1, 2]],
    'broken JSON' => ['{"a":', '{"a":'],
]);

it('drops a null for an optional field only with fixes.null_as_absent, and records it', function (bool $on): void {
    config(['codemode.fixes.null_as_absent' => $on]);

    $events = [];
    Event::listen(ProgramExecuted::class, function (ProgramExecuted $event) use (&$events): void {
        $events[] = $event;
    });

    $tool = recorder('find', 'ok', [
        'q' => fn (JsonSchema $schema) => $schema->string()->required(),
        'limit' => fn (JsonSchema $schema) => $schema->integer(),
    ]);

    $response = runProgram('return await tools.find({ q: "a", limit: null });', [new CodeMode(tools: [$tool])]);

    if ($on) {
        expect(answerOf($response)['result'])->toBe('ok')
            ->and($tool->seen[0][0])->toBe(['q' => 'a'])
            ->and($events[0]->droppedNulls)->toBe(['find.limit']);
    } else {
        expect(answerOf($response)['error']['message'])->toEndWith('The field limit must be an integer, got null. Leave out an optional argument instead of passing null.')
            ->and($tool->seen)->toBe([])
            ->and($events[0]->droppedNulls)->toBe([]);
    }
})->with(['off' => false, 'on' => true]);

it('gives each nested call the execute_code call id and its position, refused calls included', function (): void {
    $tool = recorder('probe', 'ok', ['n' => fn (JsonSchema $schema) => $schema->integer()->required()]);

    $code = 'await tools.probe({ n: 1 }); try { await tools.probe({ n: "x" }); } catch {} await tools.probe({ n: 3 }); return 1;';

    runProgram($code, [new CodeMode(tools: [$tool])]);

    expect(array_column($tool->seen, 1))->toBe(['call_1.0', 'call_1.2']);
});

it('fires the tool events of a direct call for each nested call, and ProgramExecuted with the invocation ids', function (): void {
    $events = [];

    Event::listen([InvokingTool::class, ToolInvoked::class, ToolFailed::class, ProgramExecuted::class], function (object $event) use (&$events): void {
        $events[] = $event;
    });

    $code = <<<'JS'
        ```js
        const customer = await tools.get_customer({ email: 'ada@example.com' });
        try { await tools.get_customer({ email: 'eve@example.com' }); } catch {}
        try { await tools.list_orders({ customer_id: 'x' }); } catch {}
        return customer.name;
        ```
        JS;

    Exceptions::fake();

    $response = runProgram($code);

    $names = array_map(fn (object $event): string => class_basename($event).(property_exists($event, 'tool') ? ':'.$event->tool->name() : ''), $events);

    expect($names)->toBe([
        'InvokingTool:execute_code',
        'InvokingTool:get_customer',
        'ToolInvoked:get_customer',
        'InvokingTool:get_customer',
        'ToolFailed:get_customer',
        'ProgramExecuted',
        'ToolInvoked:execute_code',
    ]);

    [$outer, $first, , , , $program] = $events;

    expect($program)->toBeInstanceOf(ProgramExecuted::class)
        ->and($program->runner)->toBe('interpreter')
        ->and($program->invocationId)->toBe($response->invocationId)
        ->and($program->toolInvocationId)->toBe($outer->toolInvocationId)
        ->and($program->toolNames)->toBe(['get_customer', 'get_customer', 'list_orders'])
        ->and($program->source)->not->toContain('```')
        ->and($program->result->toolCalls)->toBe(3)
        ->and($first->invocationId)->toBe($response->invocationId);
});

it('builds the input schema that ObjectSchema builds for the provider: every object closed, for every tool', function (): void {
    $nest = recorder('nest', 'ok', [
        'filter' => fn (JsonSchema $schema) => $schema->object(['status' => $schema->string()])->required(),
    ]);

    expect(AgentBridge::inputSchema(new ChargeCard))->toMatchArray(['additionalProperties' => false])
        ->and(AgentBridge::inputSchema(new GetCustomer))->toMatchArray(['additionalProperties' => false])
        ->and(AgentBridge::inputSchema(new GetCustomer)['required'])->toBe(['email'])
        ->and(AgentBridge::inputSchema(new Weather)['properties'])->toHaveKey('city')
        ->and(AgentBridge::inputSchema($nest)['properties']['filter'])->toMatchArray(['additionalProperties' => false])
        ->and(AgentBridge::inputSchema(recorder('none')))->toBe(['type' => 'object']);
});
