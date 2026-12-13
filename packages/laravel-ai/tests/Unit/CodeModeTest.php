<?php

declare(strict_types=1);

// The CodeMode tool: nested entries and the description (SPEC.md rules 14.38, 14.39, 14.28, 14.29).

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\SubShopAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\ListOrders;
use CodeMode\Ai\Tests\Fixtures\Tools\OrderTotals;
use CodeMode\Laravel\Description;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Providers\Tools\CodeExecution;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Tools\AgentTool;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Laravel\Mcp\Client\Primitives\Tool as McpClientTool;

it('is one tool named execute_code that takes code', function (): void {
    $codeMode = new CodeMode(tools: [new GetCustomer]);
    $schema = $codeMode->schema(new JsonSchemaTypeFactory);

    expect($codeMode->name())->toBe('execute_code')
        ->and(array_keys($schema))->toBe(['code'])
        ->and($schema['code']->toArray()['type'])->toBe('string');
});

it('resolves nested entries as laravel/ai resolves agent tools', function (): void {
    $client = McpClientTool::from(null, ['name' => 'forecast', 'description' => 'Get the forecast.', 'inputSchema' => ['type' => 'object']]);

    $tools = (new CodeMode(tools: [new GetCustomer, new SubShopAgent, new OrderTotals, $client]))->tools;

    expect($tools[0])->toBeInstanceOf(GetCustomer::class)
        ->and($tools[1])->toBeInstanceOf(AgentTool::class)
        ->and($tools[2])->toBeInstanceOf(McpServerTool::class)
        ->and($tools[3])->toBeInstanceOf(McpTool::class)
        ->and($tools[3]->name())->toBe('mcp_tools_forecast');
});

it('takes any iterable of tools', function (): void {
    $generator = (function () {
        yield new GetCustomer;
        yield new ListOrders;
    })();

    expect((new CodeMode(tools: $generator))->tools)->toHaveCount(2);
});

it('refuses a provider tool or a ToolSearch inside it', function (object $tool, string $message): void {
    expect(fn () => new CodeMode(tools: [new GetCustomer, $tool]))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'ToolSearch' => fn () => [new ToolSearch([new ListOrders]), 'A ToolSearch cannot be inside CodeMode.'],
    'WebSearch' => fn () => [new WebSearch, 'The provider tool ['.WebSearch::class.'] cannot be inside CodeMode'],
    'CodeExecution' => fn () => [new CodeExecution, 'The provider tool ['.CodeExecution::class.'] cannot be inside CodeMode'],
]);

it('refuses a value that is not a tool, and two tools with one name', function (): void {
    expect(fn () => new CodeMode(tools: ['get_customer']))->toThrow(InvalidArgumentException::class, 'CodeMode takes laravel/ai tools, agents and MCP tools. Got string.')
        ->and(fn () => new CodeMode(tools: [new GetCustomer, new GetCustomer]))->toThrow(InvalidArgumentException::class, 'CodeMode has two tools with the name [get_customer].');
});

it('describes the program rules, the limits and the signatures, without the laravel/mcp name rule', function (): void {
    $description = (new CodeMode(tools: [new GetCustomer, new ListOrders]))->description();

    expect($description)->toContain('return <answer>')
        ->and($description)->toContain('Promise.all')
        ->and($description)->toContain(Description::NULL_LINE)
        ->and($description)->toContain('get_customer(input: {')
        ->and($description)->toContain('list_orders(input: {')
        ->and($description)->toContain('50')
        ->and($description)->not->toContain('search_tools')
        ->and($description)->not->toContain('cheaper');
});

it('keeps the description within description_bytes and lists a tool that does not fit by name and first line', function (): void {
    config(['codemode.description_bytes' => 4096]);

    $tools = array_map(fn (int $i) => new class($i) extends ListOrders
    {
        public function __construct(private int $i) {}

        public function name(): string
        {
            return "list_orders_{$this->i}";
        }

        public function description(): string
        {
            return "List the orders of shop {$this->i} as JSON.\nSecond line.";
        }
    }, range(1, 120));

    $description = (new CodeMode(tools: $tools))->description();

    expect(strlen($description))->toBeLessThanOrEqual(4096)
        ->and($description)->toContain('- list_orders_')
        ->and($description)->toMatch('/- and \d+ more tools that do not fit in this description\.$/');
});

it('serves more than one run with one instance', function (): void {
    $codeMode = new CodeMode(tools: [new GetCustomer]);

    $first = $codeMode->handle(new Request(['code' => "return (await tools.get_customer({ email: 'ada@example.com' })).id;"], 'call_1', 'id_1'));
    $second = $codeMode->handle(new Request(['code' => "return (await tools.get_customer({ email: 'bob@example.com' })).id;"], 'call_2', 'id_2'));

    expect($first)->toBe('{"ok":true,"result":7,"logs":[],"toolCalls":1}')
        ->and($second)->toBe('{"ok":true,"result":8,"logs":[],"toolCalls":1}');
});

it('names the tools that the agent also lists directly, when direct: gives them (F3)', function (): void {
    $direct = [new GetCustomer];
    $text = (string) (new CodeMode(tools: [new GetCustomer, new ListOrders], direct: $direct))->description();

    expect($text)->toContain('- '.Description::ONLY_IN_PROGRAM.', except get_customer.');

    // A direct tool that is not in the scope is not named.
    $other = (string) (new CodeMode(tools: [new ListOrders], direct: [new GetCustomer]))->description();

    expect($other)->toContain('- '.Description::ONLY_IN_PROGRAM.'.')
        ->not->toContain('except');
});

it('shares the description lines of codemode/laravel: only inside a program, the answer, the step limit', function (): void {
    $text = (string) (new CodeMode(tools: [new GetCustomer]))->description();

    expect($text)->toContain('- '.Description::ONLY_IN_PROGRAM.'.')
        ->toContain('- '.Description::RETURN_LINE)
        ->toContain('1000000 steps (about one per operation)')
        ->not->toContain('execute_tools');
});

// Fault B1 of the chat-client trial: a tool with an output schema gets a
// typed result. In laravel/ai only an MCP tool can declare one (a laravel/mcp
// server tool or an MCP client tool); a laravel/ai tool returns
// Promise<unknown>, and the description then has the unknown-result line
// (rules 14.28, 14.33).

it('writes the result type of a tool with an output schema and Promise<unknown> for a laravel/ai tool', function (): void {
    $client = McpClientTool::from(null, [
        'name' => 'forecast',
        'description' => 'Get the forecast.',
        'inputSchema' => ['type' => 'object'],
        'outputSchema' => ['type' => 'object', 'properties' => ['mm' => ['type' => 'number']], 'required' => ['mm']],
    ]);

    $typed = (new CodeMode(tools: [new OrderTotals, $client]))->description();
    $mixed = (new CodeMode(tools: [new OrderTotals, new GetCustomer]))->description();

    expect($typed)->toContain("}): Promise<{\n    count: number;")
        ->and($typed)->toMatch('/mcp_tools_forecast\(input\?: Record<string, unknown>\): Promise<\{\s*mm: number;\s*\}>;/')
        ->and($typed)->not->toContain('Promise<unknown>')
        ->and($typed)->not->toContain(Description::UNKNOWN_LINE)
        ->and($mixed)->toMatch('/get_customer\(input: \{[^}]*\}\): Promise<unknown>;/')
        ->and($mixed)->toContain("\n- ".Description::UNKNOWN_LINE."\n");
});

// Fault A: laravel/ai has no search_tools, so a tool that is listed by name
// only has no schema that the model can read. Its default stays 16384.

it('keeps a default description budget of 16384 bytes (14.29)', function (): void {
    config(['codemode.description_bytes' => null]);

    $tools = array_map(fn (int $i) => new class($i) extends ListOrders
    {
        public function __construct(private int $i) {}

        public function name(): string
        {
            return "list_orders_{$this->i}";
        }
    }, range(1, 120));

    $description = (new CodeMode(tools: $tools))->description();

    expect(strlen($description))->toBeGreaterThan(6144)
        ->and(strlen($description))->toBeLessThanOrEqual(16384);
});
