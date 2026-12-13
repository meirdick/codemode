# codemode/laravel-ai

Code mode for laravel/ai agents.

- The agent gets one tool, `execute_code`, over a list of your tools.
- The model writes one JavaScript program that calls those tools as `tools.<name>({...})`.
- A runner executes the program. The default runner is a JavaScript interpreter in pure PHP: no binary, no Node, no container.
- Only the program's result and its console lines go back to the model. The tool results in between stay in the program.
- So a task that needs ten tool calls takes one model turn, not ten.

Contract: `codemode/codemode` version 1 (`SPEC.md`, rules 14.38 to 14.41). PHP 8.3 or later, Laravel 12 or 13, `laravel/ai` ^1.6. No change to laravel/ai is needed.

Documentation: <https://codemode-laravel.meirdick.com/docs/>

## Install

```bash
composer require codemode/laravel-ai
php artisan vendor:publish --tag=codemode-config    # optional
php artisan codemode:runners                         # runs "return 1" on the runner
```

This also installs `codemode/laravel` (the config, the runners and the run path), the core and the interpreter runner.

## Use it in an agent

```php
<?php

namespace App\Ai\Agents;

use App\Ai\Tools\GetOrder;
use App\Ai\Tools\ListOrders;
use CodeMode\Ai\CodeMode;
use CodeMode\Laravel\Facades\Runner;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

#[MaxSteps(5)]
class SupportAgent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): string
    {
        return 'You answer questions about orders.';
    }

    public function tools(): iterable
    {
        $tools = [new ListOrders, new GetOrder];

        // With CODEMODE_ENABLED=false or 0 the model gets the direct tools.
        return Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools;
    }
}
```

- `ListOrders` and `GetOrder` are your own laravel/ai tools. `php artisan make:tool ListOrders` makes the class with an empty `handle()`; fill in `handle()` and `schema()`. A tool class without a `name()` method has its class name as its name, so the program calls `tools.ListOrders({...})`. Add `public function name(): string { return 'list_orders'; }` for `tools.list_orders`.
- `#[MaxSteps(5)]`: laravel/ai counts `CodeMode` as one tool and gives an agent with one tool 2 steps. Set the steps on an agent whose only tool is `CodeMode`.
- `CodeMode(tools: [...])` takes what an agent's `tools()` takes: a laravel/ai `Tool`, an `Agent` (it becomes an `AgentTool`), a laravel/mcp server tool and an MCP client tool (each wrapped as laravel/ai wraps it).
- It refuses a provider tool (`WebSearch`, `CodeExecution`, ...) and a `ToolSearch` with `InvalidArgumentException`: the provider runs these, so a program cannot call them. Put them next to `CodeMode`.
- It refuses a value that is not a tool, and two tools with the same name.
- A tool outside `CodeMode` stays a direct tool. A tool can be in both places. Then give it to `direct:` too, so that the description does not tell the model that it cannot call the tool directly:

```php
$direct = [new GetOrder];

return [new CodeMode(tools: [new GetOrder, new ListOrders], direct: $direct), ...$direct];
```

## What a program can reach

A program can call only the tools in `CodeMode(tools: [...])`, under their program names: each character of the tool name other than a letter, digit, `_` or `$` becomes `_` (`order-totals` is `tools.order_totals`). It has no network, no file, no timer, no clock other than the run's fixed time, and no PHP. The execute_code description lists the missing globals and the signatures of the tools.

Each call from a program goes through these steps, in this order:

1. The name must be a tool of this run. Else the call fails and no tool runs.
2. The arguments are checked against the tool's schema with JSON types (`"7"` is not an integer). The schema is the one that laravel/ai sends to the provider (`ObjectSchema`): every object is closed, so an unknown key fails the call at every depth, also for a tool without `#[Strict]`. A mismatch fails the call and names at most 5 fields.
3. An `Approvable` tool is asked `shouldRequestApproval()` with the real arguments. A call that needs approval fails with `tools.<name> needs approval. Call it directly, not from a program.` A program cannot pause.
4. The tool runs as a direct call runs: the same `InvokingTool`, `ToolInvoked` and `ToolFailed` events under the agent invocation, and an agent that the tool prompts is a child of the call.
5. A `ValidationException` from the tool fails the call with the validation texts. Any other exception from the tool fails the call with its message, and goes to `report()`. The program can catch the failure.
6. The tool's text is the value. Text that starts with `{` or `[` and is valid JSON is parsed. All other text stays a string, also `"42"` and `"true"`.
7. An MCP client tool is read from its MCP result, as in laravel/mcp: structured content wins; else the text items, joined with a newline. An error result fails the call with its text. Image, audio and resource content fails the call: `Tool <name> returned image content, which a program cannot read.`
8. A laravel/mcp server tool gives the text of the laravel/ai wrapper. An error result (`MCP tool error: <text>`) fails the call with its text. Image, audio and resource content reaches the program as the wrapper text.

A failed call counts in `toolCalls`. Tool calls that ran are not undone when the program fails later.

## The answer that the model gets

`execute_code` returns one JSON text as its tool result. The agent run goes on after every row, as after a failed direct tool call.

| Case | Answer |
|---|---|
| Result | `{"ok":true,"result":…,"logs":[…],"toolCalls":n}`, plus `"note":"The program returned no value. End it with return <answer>."` when the program returned nothing (with hints on, a program with `return` that gave undefined after a tool call gets `The program returned undefined.` and the shapes of the tool results instead) |
| Program error | `{"ok":false,"error":{"type","message","line"},"logs":[…],"toolCalls":n}`; `type` is `syntax`, `unsupported`, `runtime`, `tool` or `limit` |
| Runner fault | `{"ok":false,"error":{"type":"unavailable","reason","message"},"toolCalls":n}` |
| Host fault | `{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.<name>."},"toolCalls":n}`; when the tool list fails before a call: `"message":"The server failed while it listed the tools."` |
| Stop | `{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":n}` |

Examples from the test suite:

```json
{"ok":true,"result":{"name":"Ada","total":200},"logs":[],"toolCalls":2}
{"ok":false,"error":{"type":"tool","message":"Customer [eve@example.com] not found. These tool calls ran: get_customer (1). Do not repeat calls that change data.","line":null},"logs":[],"toolCalls":2}
{"ok":false,"error":{"type":"unavailable","reason":"unreachable","message":"The code runner cannot be reached."},"toolCalls":1}
{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.list_orders."},"toolCalls":2}
```

- `result` is the JSON text of the runner as it is. PHP does not decode and encode it again.
- With `hints` on (the default), a program error gets short help after the message: similar tool names, a tool result read without `await`, the shape of the last tool result, the calls that ran. A run that succeeded gets hints in `note` when it read a tool result without `await`, when the result is null (or holds null) where the tool results had values (the note names the shape of the last tool results), and when the result is a whole tool result of more than 2048 bytes, or holds one as an item or a value.
- A laravel/ai tool has no output schema, so its signature returns `Promise<unknown>`, and the description says: "Promise<unknown> means that the tool declares no result shape. Do not guess field names. If you do not know them, first return JSON.stringify(<result>).slice(0, 500)." A laravel/mcp server tool or an MCP client tool with an output schema gets a typed result.
- laravel/ai tools have no read-only annotation, so the calls-that-ran hint always ends with "Do not repeat calls that change data."
- The description says that the tools exist only inside a program. laravel/ai cannot tell which tools the agent also lists directly. The description names only the tools of `direct:` as an exception.
- A runner fault text has no path, URL or token. The cause goes to `report()` and the `RunnerFailed` event.
- A host fault is an exception from your code around a call, for example a listener of `InvokingTool` that throws. It goes to `report()`. A direct call would end the agent run here; a call from a program gives this row and the run goes on.
- A tool that throws `CodeMode\Exceptions\RunAborted` stops the program with the stop row.
- A call of `execute_code` without a `code` string gets a `syntax` error with the message `The argument code is missing or is not a string. Put the JavaScript program in code.` and runs nothing. Empty code is a program: it runs and gets the note.

## Turn it off

`CODEMODE_ENABLED=false` or `CODEMODE_ENABLED=0` turns code mode off for the app. No runner is built. laravel/ai has no way for a package to take a tool out of an agent's tool list, so a listed `CodeMode` tool stays: its description and its answer are `Code mode is off on this server.` To give the model the direct tools in place of it, write `tools()` as in the example above:

```php
return Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools;   // CodeMode\Laravel\Facades\Runner
```

`Runner::enabled()` reads `codemode.enabled` as the runner manager does: a blank `CODEMODE_ENABLED=` is unset (true); `false`, `0`, `"0"` and `"false"` are off. Another value (`yes`) is on, and each run gives `misconfigured`. Do not use `config('codemode.enabled')` here: it gives `''` for a blank line, and the agent would lose code mode while the runner manager keeps it on.

## Config and runners

One file, `config/codemode.php`, for `codemode/laravel-ai` and `codemode/laravel-mcp`. `php artisan codemode:install <runner>` sets up a runner: it runs the setup script of the runner package and writes `CODEMODE_RUNNER` and the runner's own env lines. For workerd, `php artisan codemode:start` then runs the sidecar. By hand, the runner is one env line, for example `CODEMODE_RUNNER=process`, after the setup script. The five runners (interpreter, process, workerd, cloudflare, sandbox), their setup scripts, every key and the env names are in the README of the `codemode/laravel` package.

## Limits

| Key | Default | Meaning |
|---|---|---|
| `limits.timeout_ms` | 10000 | Program time, tool time included. Runner start is not included. |
| `limits.max_tool_calls` | 50 | Tool calls in one run, failed calls included. |
| `limits.max_output_bytes` | 65536 | The result JSON plus the log lines. |
| `limits.max_memory_bytes` | 67108864 | Memory of one run. |
| `limits.max_source_bytes` | 65536 | A longer program gets a `limit` error and does not run. |
| `description_bytes` | 16384 (when not set) | The size of the execute_code description, 4096 or more. Tools that do not fit are listed by name and the first line of their description. laravel/ai has no search_tools, so the model cannot read the schema of such a tool. For this reason the default stays 16384 here; laravel/mcp has 6144. |

A limit gives a `limit` program error, never a runner fault.

## Testing

Use the agent fake of laravel/ai for the model, and the runner fake of `codemode/laravel` when the test does not need a real run. The test is a PHPUnit test, so it runs with PHPUnit and with Pest:

```php
<?php

namespace Tests\Feature;

use App\Ai\Agents\SupportAgent;
use CodeMode\Laravel\Facades\Runner;
use Laravel\Ai\Responses\Data\ToolCall;
use Tests\TestCase;

class SupportAgentTest extends TestCase
{
    public function test_it_answers_with_a_program(): void
    {
        $runner = Runner::fake(['total' => 3]);   // a value, a RunResult, or fn (string $source, ToolBridge $bridge)

        SupportAgent::fake([
            new ToolCall('call_1', 'execute_code', ['code' => 'return 1;']),
            'The total is 3.',
        ]);

        $response = (new SupportAgent)->prompt('What is the total?');

        $this->assertSame('{"ok":true,"result":{"total":3},"logs":[],"toolCalls":0}', $response->toolResults->sole()->result);
        $runner->assertRan('return 1;');
    }
}
```

Without `Runner::fake()` the program runs on the interpreter runner with your real tools. With `$this->freezeTime()` or `$this->travelTo()`, `Date.now()` in the program is the frozen time and `Math.random()` uses seed 1, so a run gives the same result each time.

## Events

- `CodeMode\Laravel\Events\ProgramExecuted` after each run that gives a result. It has the runner name, the source, the `RunResult`, the program names of the calls, the keys that `fixes.null_as_absent` dropped, the agent `invocationId` and the `toolInvocationId` of the `execute_code` call.
- `CodeMode\Laravel\Events\RunnerFailed` on a runner fault.
- The laravel/ai tool events for `execute_code` and for each call from the program. The package learns the agent of a run from the `InvokingTool` event of `execute_code`. With `Event::fake()` for all events, the calls from a program fire no laravel/ai tool events. Fake only the events that you assert.

## Code execution at the model provider

Anthropic programmatic tool calling and OpenAI programmatic tool calling are a different feature: the provider runs a program that its model writes, and your tool results go to the provider. laravel/ai 1.x cannot mark a tool for these features yet. You can list a provider tool such as `new CodeExecution` next to `new CodeMode(...)`, but the code of the provider cannot call `execute_code` or your tools. This package runs the program with the runner of your config, on your server (or in your Cloudflare account with the Cloudflare runner): the tool results do not go to the model provider, and only the result and the log lines of the program go to the model. On the server side, an MCP client with its own code mode can use a laravel/mcp server with `codemode/laravel-mcp`: it sees `search_tools`, `execute_tools`, `execute_code` and the plain tools of the server.

## Not in contract version 1

- A program cannot pause for approval or for user input. A call that needs approval fails.
- No provider runner: the model provider does not run the program. See "Code execution at the model provider".
- A listener that throws on a call from a program does not end the agent run. It gives the host row.
- A stop reaches a runner only at a tool call. A program that computes and calls no tool runs until `timeout_ms`.
- No replay of a run across requests.

## Known limits

- PHP 8.3 cannot switch fibers inside a destructor, and a job of the `sync` queue that you send with `->queue()` or `dispatch()` runs inside one (`PendingDispatch::__destruct`). Any other destructor that runs an agent has the same limit. There the interpreter runner gives a runner fault for a program with `await` (SPEC.md rule 12.14): the model gets the `misconfigured` row ("The code runner is not set up correctly on this server.") and the log names the cause.
- Ways out: PHP 8.4 or later, a queue worker (database, Redis, SQS) in place of `sync`, or another runner.

## Tested against

The suite calls no model: it uses the agent fake and the HTTP fake of laravel/ai. Tested on 2026-12-13 against laravel/ai v1.6.0 (Packagist) and laravel/ai `1.x` at `2136960`, and laravel/mcp v1.4.0 and `main` at `20bb4ca`, with Laravel 13.46.0 on PHP 8.3 to 8.6. With each upstream version: 104 passed. On PHP 8.3 the queued agent test expects the runner fault of "Known limits"; on PHP 8.4 and later it runs the program.

The repository `meirdick/codemode` runs this suite on PHP 8.3 to 8.5 on each push (`.github/workflows/tests.yml`), and each night against laravel/ai `1.x` and laravel/mcp `main` (`.github/workflows/upstream.yml`).

```bash
composer install
vendor/bin/pest
```
