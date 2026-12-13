# codemode/laravel-mcp

Code mode for laravel/mcp servers.

- The server gets one more meta-tool, `execute_code`, beside `search_tools` and `execute_tools`.
- The model writes one JavaScript program that calls your tools as `tools.<name>({...})`.
- A runner executes the program. The default runner is a JavaScript interpreter in pure PHP: no binary, no Node, no container.
- Only the program's result and its console lines go back to the model. The tool results in between stay in the program.
- So a task that needs ten tool calls takes one model turn, not ten.

Contract: `codemode/codemode` version 1 (`SPEC.md`, rules 14.34 to 14.37). PHP 8.2 or later, Laravel 12.41.1 or later, `laravel/mcp` ^1.4. No change to laravel/mcp is needed.

Documentation: <https://codemode-laravel.meirdick.com/docs/>

## Install

```bash
composer require codemode/laravel-mcp
php artisan vendor:publish --tag=codemode-config    # optional
php artisan codemode:runners                         # runs "return 1" on the runner
```

This also installs `codemode/laravel` (the config, the runners and the run path), the core and the interpreter runner.

When a post-update hook of the app runs `vendor:publish --force`, see the README of `codemode/laravel`.

## The server

```php
<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\DeleteCustomer;
use App\Mcp\Tools\GetOrder;
use App\Mcp\Tools\ListOrders;
use CodeMode\Mcp\CodeMode;
use CodeMode\Mcp\HasCodeMode;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tools\ToolSearch;

class ShopServer extends Server
{
    use HasCodeMode;

    protected array $tools = [
        // search_tools, execute_tools and execute_code cover these.
        // A program calls GetOrder (MCP name get-order) as tools.get_order.
        CodeMode::class => [ListOrders::class, GetOrder::class],

        // search_tools and execute_tools only. A program cannot call it.
        ToolSearch::class => [DeleteCustomer::class],
    ];
}
```

Register the server as any laravel/mcp server, in `routes/ai.php`. `php artisan vendor:publish --tag=ai-routes` makes the file.

```php
use App\Mcp\Servers\ShopServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/shop', ShopServer::class);
```

Code mode needs no other app code. To use another runner, run `php artisan codemode:install <runner>`, for example `php artisan codemode:install workerd`. It runs the setup script of the runner package and writes `CODEMODE_RUNNER` and the runner's own env lines. By hand, it is one env line, for example `CODEMODE_RUNNER=process`, after the setup script.

Do not put `ExecuteCode` in `$tools` yourself. Only the `CodeMode::class` key gives it its tools. With code mode on, an `ExecuteCode` that you list by hand throws `LogicException` (`ExecuteCode::NO_CATALOG`), and `tools/list` fails.

`tools/list` gives:

| `$tools` | Listed |
|---|---|
| `CodeMode::class => [...]` | `search_tools`, `execute_tools`, `execute_code` |
| `CodeMode::class` and `ToolSearch::class` | the same three; `search_tools` and `execute_tools` cover both lists, `execute_code` covers only the `CodeMode::class` list |
| `ToolSearch::class` only, with the trait | `search_tools`, `execute_tools`, no `execute_code` |
| a plain tool beside the keys | the plain tool, in its place |
| a plain tool that is also under `CodeMode::class` | the plain tool and the three; a program can call it too |
| `CODEMODE_ENABLED=false` or `0` | `search_tools` and `execute_tools` over both lists, no `execute_code` |

A tool may be in both lists, and a plain tool may also be under `CodeMode::class`. Write it the same way in each place (the same class name, or the same object). laravel/mcp refuses two entries of one tool in other forms as a duplicate name. The description of execute_code names the scope tools that are also plain tools, so the model knows which names it can call directly.

The trait hooks `start()`, after `boot()`, so tools that `boot()` adds to a list are in it too. It also sets the server's `tools/call` method to `CodeMode\Mcp\Methods\CallTool`, unless the server set its own. A server that overrides `start()` does not use the trait. It writes these lines at the end of `boot()`:

```php
$this->tools = CodeMode::rewrite($this->tools);
$this->addMethod('tools/call', \CodeMode\Mcp\Methods\CallTool::class);
```

### A direct call of a program tool

A model may call a tool of the description directly. laravel/mcp answers `Tool [get_order] not found.` (JSON-RPC -32602). With `CallTool`, the message goes on when the name is a catalog tool that the request may see:

- A tool under `CodeMode::class`: `get_order is not a listed tool. Call it in execute_code as tools.get_order(...). Or run it with execute_tools.`
- A tool only under `ToolSearch::class`: `delete_customer is not a listed tool. Run it with execute_tools.`

The code stays -32602. Other names and other errors do not change.

### Annotations

The annotations of `execute_code` come from the tools under `CodeMode::class` that the request may see. A program can call each of them, so `execute_code` claims a property only when every tool has it:

| Tools in scope | Annotations of `execute_code` |
|---|---|
| every tool `#[IsReadOnly]` | `readOnlyHint: true` |
| a tool that writes, and every tool that writes `#[IsDestructive(false)]` | `destructiveHint: false` |
| every tool `#[IsOpenWorld(false)]` | `openWorldHint: false` |
| any other case | `openWorldHint: true`, and no other hint |

`idempotentHint` is never set: a program may call a tool many times. A client that asks the user to approve each tool that is not read-only can then run a read-only scope with no prompt. Mark your read tools `#[IsReadOnly]`. With no annotations on your tools, `execute_code` is `openWorldHint: true` alone, as before.

## What a program can reach

- **Scope.** A program can call only the tools under `CodeMode::class`. A tool that is only under `ToolSearch::class`, or a plain tool, is not in `tools`: a call is a `TypeError` in the program, and the bridge refuses the name too. The bridge check is the security boundary; the `TypeError` is only the message.
- **shouldRegister.** The tool list of a run holds only the tools that the current request may see. A tool that `shouldRegister()` hides for this user is not in `tools` and not in the description.
- **Names.** A program name is the MCP name with each character other than a letter, digit, `_` or `$` changed to `_` (`get-order` is `tools.get_order`). The description says so, because `search_tools` shows the MCP names. Names are taken over the whole catalog, so a name is the same for every user.
- **Checks.** Before a tool runs, the bridge checks the arguments against the tool's input schema with JSON types (`"7"` is not an integer). A mismatch fails the call with a text that names at most 5 fields, and the tool does not run. A schema keyword that the check cannot read goes to `report()` once per tool and run; the tool then validates that part itself.
- **Extra keys.** A laravel/mcp schema does not close its objects, so a key that the schema does not list passes the check, and the tool runs. Many tools ignore such a key: `tools.list_orders({ state: "paid" })` lists every order. With `codemode.hints` on, the answer names the key: `tools.list_orders has no argument state. Its arguments are status, customer_id, placed_from, placed_to, coupon_code, cursor, limit.` On a success it is in `note`. To refuse the key, validate it in the tool. When the tool's error names the key, the hint is left out.
- **The call.** A call runs through the dispatcher of `execute_tools` (`ToolSearch::invokeTool()`): a nested `tools/call` request, a second `shouldRegister()` check, your validation, and the error results of laravel/mcp. An error result is a failed call that the program can catch, with the text that `execute_tools` would show. A tool's notifications go to the client before the answer.
- **Approval.** laravel/mcp has no approval step, so no call needs one. A program never pauses for input.
- **Limits.** `limits.max_tool_calls` (50) caps the calls of one run. `mcp.tool_search.max_tool_calls` does not apply to programs.

## The answer that the model gets

The answer is JSON text. A failed run has `isError: true`.

Success:

```json
{"ok":true,"result":["SO-1165","SO-1148","SO-1095"],"logs":["12 orders"],"toolCalls":1}
```

Success with no value (the program has no `return`):

```json
{"ok":true,"result":null,"logs":[],"toolCalls":1,"note":"The program returned no value. End it with return <answer>."}
```

Success with a hint (the program read a promise, passed a key that the schema does not list, got null where the tool results had values, or returned a whole tool result of more than 2048 bytes):

```json
{"ok":true,"result":null,"logs":[],"toolCalls":1,"note":"The program returned no value. End it with return <answer>. The program reads the result of tools.list_orders() without await. Write await tools.list_orders(...)."}
```

```json
{"ok":true,"result":null,"logs":[],"toolCalls":1,"note":"The result is null, but no tool result was null. Make sure that each field that the program reads exists. The last result of tools.get_order_timeline was a string."}
```

A program with `return` that gave undefined gets this note in place of the note of a run with no value. Here the program is `return (await tools.get_conversation({ id: 1 })).score;`, and the tool result has no key score:

```json
{"ok":true,"result":null,"logs":[],"toolCalls":1,"note":"The program returned undefined. Make sure that each field that the program reads exists. The last result of tools.get_conversation was an object with keys conversation, analysis."}
```

There is no such note when the program reads a key whose value in the tool result is null (`return order.coupon_code;` when coupon_code is null).

A tool with no output schema returns `Promise<unknown>` in its signature. Then the description also says: "Promise<unknown> means that the tool declares no result shape. Do not guess field names. If you do not know them, first return JSON.stringify(<result>).slice(0, 500)." Give a tool an `outputSchema()` to get a typed result.

Program error, with the hints of `codemode.hints`. "Do not repeat calls that change data." comes only when a tool in scope is not `#[IsReadOnly]`:

```json
{"ok":false,"error":{"type":"runtime","message":"TypeError: Cannot read properties of undefined (reading 'city'). The last tool result (tools.get_customer) was an object with keys id, name, email, country, city, tier, marketing_opt_in, created_at. These tool calls ran: get_customer (1). Do not repeat calls that change data.","line":2},"logs":[],"toolCalls":1}
```

A program that calls a tool outside the scope, with execute_tools listed:

```json
{"ok":false,"error":{"type":"runtime","message":"TypeError: tools.delete_customer is not a function. tools.delete_customer is not in code mode. Run delete_customer with execute_tools, not in a program.","line":1},"logs":[],"toolCalls":0}
```

A call of `execute_code` whose `code` is missing or is not a string. No runner runs:

```json
{"ok":false,"error":{"type":"syntax","message":"The argument code is missing or is not a string. Put the JavaScript program in code.","line":null},"logs":[],"toolCalls":0}
```

A call that the bridge refused and the program did not catch:

```json
{"ok":false,"error":{"type":"tool","message":"tools.get_order did not run: its arguments do not match its schema. The field order_id is required.","line":null},"logs":[],"toolCalls":1}
```

Runner fault. The text has no path, URL or token; the cause goes to `report()`:

```json
{"ok":false,"error":{"type":"unavailable","reason":"not_installed","message":"The code runner is not installed on this server. Use execute_tools."},"toolCalls":0}
```

Host fault: a Throwable outside the tool's `handle()`, for example from `shouldRegister()` during the call. The Throwable goes to `report()`. When the tool list itself cannot be read (for example, a tool class that the container cannot make), `tools/list` still works, the description lists no tools, and the message is `The server failed while it listed the tools.`:

```json
{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.flaky."},"toolCalls":1}
```

Stop (`RunAborted`). laravel/mcp has no cancel path, so only a custom runner or `Runner::fake()` gives this row:

```json
{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":1}
```

`result` is the runner's JSON text as it is. `{}` stays `{}`, and `/`, non-ASCII text and big numbers are not changed.

## Config and runners

One file, `config/codemode.php`, from `codemode/laravel`. The README of `codemode/laravel` lists every key. The keys that you change most:

| Env | Key | Default |
|---|---|---|
| `CODEMODE_ENABLED` | `enabled` | `true` |
| `CODEMODE_RUNNER` | `default` | `interpreter` |
| `CODEMODE_TIMEOUT_MS` | `limits.timeout_ms` | `10000` |
| `CODEMODE_MAX_TOOL_CALLS` | `limits.max_tool_calls` | `50` |
| `CODEMODE_MAX_OUTPUT_BYTES` | `limits.max_output_bytes` | `65536` |
| `CODEMODE_MAX_MEMORY_BYTES` | `limits.max_memory_bytes` | `67108864` |
| `CODEMODE_MAX_SOURCE_BYTES` | `limits.max_source_bytes` | `65536` |
| `CODEMODE_DESCRIPTION_BYTES` | `description_bytes` | not set: 6144 |

Each runner package has a README with its config block and its setup.

| Runner | Package | Setup | Where the program runs |
|---|---|---|---|
| `interpreter` | `codemode/interpreter` (installed) | none | in the PHP process |
| `process` | `codemode/runner-process` | `php artisan codemode:install process` (runs `vendor/bin/codemode-engine-install`) | a child process with no permissions |
| `workerd` | `codemode/runner-workerd` | `php artisan codemode:install workerd`, then `php artisan codemode:start` (runs `vendor/bin/codemode-workerd`) | a V8 isolate in a local workerd sidecar |
| `cloudflare` | `codemode/runner-cloudflare` | `php artisan codemode:install cloudflare` (at a terminal it offers the deploy with `vendor/bin/codemode-cloudflare-deploy` and deploys only after a yes; then it checks the Worker) | a Cloudflare Dynamic Worker |
| `sandbox` | `codemode/runner-sandbox` | `php artisan codemode:install sandbox` (runs `vendor/bin/codemode-engine-install`, then `vendor/bin/codemode-sandbox-image --build`) | a new Docker or Podman container |

```bash
composer require codemode/runner-workerd
php artisan codemode:install workerd    # installs workerd; writes CODEMODE_RUNNER=workerd, a new token and the bwrap setting to .env
php artisan codemode:start              # the sidecar; a process supervisor runs it in production
```

workerd is not a hardened sandbox. Without bwrap it has no outer sandbox. bwrap is on when it can run: `codemode:install workerd` checks bwrap and writes `CODEMODE_WORKERD_BWRAP` (and, when bwrap can run and no URL is set, a unix socket URL under `storage/codemode`: bwrap needs a unix socket). When bwrap cannot run (many containers do not allow user namespaces; bwrap runs only on Linux), the install writes `CODEMODE_WORKERD_BWRAP=false` at a terminal, and fails with no terminal. `--no-bwrap` turns bwrap off. The README of `codemode/laravel` has the long form by hand, a Supervisor program and a systemd unit.

A runner fault never moves the run to another runner.

## Limits

| Key | Default | |
|---|---|---|
| `limits.timeout_ms` | 10000 | Program time, tool time included. Runner start is not included. It does not stop a tool call: see below. |
| `limits.max_tool_calls` | 50 | Tool calls of one run. |
| `limits.max_output_bytes` | 65536 | The result JSON plus the log lines. |
| `limits.max_memory_bytes` | 67108864 | Memory of the program in one run. The PHP of a tool is outside this cap. The workerd and Cloudflare runners cannot take this value: each run has 128 MB, and the execute_code description says so. |
| `limits.max_source_bytes` | 65536 | A longer program gets `limit` before the runner is called. |
| `description_bytes` | 6144 | The `execute_code` description. A smaller description keeps `tools/list` short for clients that cut a long tool list. `CODEMODE_DESCRIPTION_BYTES=16384` gives a larger one with more signatures. When the signatures do not fit, the other tools are listed by name only. search_tools gives their input schemas, but not their result types. An app that published `config/codemode.php` before this default has `env('CODEMODE_DESCRIPTION_BYTES', 16384)` and keeps 16384: change the line to `'description_bytes' => env('CODEMODE_DESCRIPTION_BYTES'),` to get 6144. When every name fits, the list is `More tools, with no signature here: a, b. Use search_tools to read their schemas.` When the names do not fit either, it ends with `and N more: use search_tools.` |

- A tool runs to its end. The runner checks `limits.timeout_ms` while the program computes and between tool calls, not during a call. A slow tool can push a run past the limit, and the run ends with `limit` when the tool returns. Give a slow tool its own timeout, for example `Http::timeout()`.
- `limits.max_memory_bytes` caps the program. The PHP of a tool runs in the app process; PHP `memory_limit` caps it.
- The interpreter runner also stops a program after `max_steps` steps (its config block). The description gives the number.

## Testing

```php
use App\Mcp\Servers\ShopServer;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Laravel\Facades\Runner;
use CodeMode\Mcp\Tools\ExecuteCode;

it('runs a program', function () {
    $runner = Runner::fake(['total' => 3]);   // a value, a RunResult, or fn (string $source, ToolBridge $bridge)

    ShopServer::tool(ExecuteCode::class, ['code' => 'return 1;'])->assertOk();

    $runner->assertRan('return 1;');
});

it('calls a real tool from a fake run', function () {
    Runner::fake(fn (string $source, ToolBridge $bridge) => $bridge->call('get_order', ['order_id' => 7]));

    ShopServer::tool(ExecuteCode::class, ['code' => 'x'])->assertOk();
});
```

Without `Runner::fake()` the program runs on the interpreter runner with your real tools. With `$this->freezeTime()` or `$this->travelTo()`, `Date.now()` in the program is the frozen time and `Math.random()` uses seed 1.

## Code execution at the model provider

Some clients and model providers run code of their own that calls MCP tools, for example Claude Code Code Mode or an OpenAI program through the hosted `mcp` tool. Such a client sees the tools of `tools/list`: `search_tools`, `execute_tools`, `execute_code` and your plain tools. A tool that is only under `CodeMode::class` is not in that list, so the code of the client reaches it only through these meta-tools. To let that code call a tool directly, also list the tool as a plain entry, or register a second route without code mode. Anthropic's MCP connector does not let code at the provider call MCP tools, so for that client `execute_code` is the only way to run a program over your tools. `execute_code` runs the program with the runner of your config, on your server (or in your Cloudflare account with the Cloudflare runner): the tool results do not go to the model provider, and only the result and the log lines of the program go to the model.

## Not in contract version 1

- A program cannot pause for approval or user input.
- No replay of a run across requests.
- Tool annotations are not passed to the program or the description. They set the annotations of `execute_code` and the calls-that-ran hint only.
- No provider runner and no kept sandbox.
- A cancel while the program computes and makes no tool call waits for `limits.timeout_ms`.

## Tests

```bash
composer install
vendor/bin/pest
```

`composer.json` has path repositories (`../codemode`, `../laravel`, ...) for work in the monorepo: there `composer install` takes the `codemode/*` packages from the sibling folders. laravel/mcp comes from Packagist. The tests read no other file outside the package.

The suite sends real JSON-RPC requests through Testbench (initialize, `server/discover`, `tools/list`, `tools/call` of `search_tools`, `execute_tools` and `execute_code`). It runs on the interpreter runner and on the process runner (`bin/codemode-engine` of `codemode/runner-process`; the process tests are skipped without it). The corpus test runs the 133 programs of the shop tool set (123 model-written, 10 hand-written gold programs) on both runners and compares each outcome with the contract 1 reference. The programs are in `tests/Fixtures/shop/`, the reference outcomes in `tests/Fixtures/reference/shop.json`.

Tested on 2026-12-13 against laravel/mcp v1.4.0 (Packagist) and laravel/mcp `main` at `20bb4ca`, with Laravel 12.77.0 on PHP 8.2 and Laravel 13.46.0 on PHP 8.3 to 8.6. With each laravel/mcp version: 363 passed, 1 skipped. The skipped test compares the copies in `tests/Fixtures/shop/` with a corpus folder; it runs only when `CODEMODE_CORPUS` names one.

The repository `meirdick/codemode` runs this suite on PHP 8.2 to 8.5 on each push (`.github/workflows/tests.yml`), and each night against laravel/mcp `main` (`.github/workflows/upstream.yml`).

The `workbench/` app has the 17 tools of the shop tool set and four routes: `/mcp/shop` (code mode), `/mcp/shop-catalog` (`ToolSearch` only), `/mcp/shop-direct` (plain tools) and `/mcp/shop-private` (code mode behind `auth`). Its data is `workbench/data/shop.json`.
