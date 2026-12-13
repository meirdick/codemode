# Code mode demo: results

All numbers come from one full run after the last change of any file but the three Markdown files, on 2026-12-12 between 14:02 and 14:07 UTC. Machine: Intel Core Ultra X7 358H, 16 CPUs, Linux 7.3.6, PHP 8.6.0, Laravel 13.46.0, node 26.13.1, Docker 29, workerd 2026-12-09 (installed by `vendor/bin/codemode-workerd --install` into `~/.cache/codemode/workerd`). Load average 0.9 to 1.4. Packages: the `codemode/*` packages of this repository at contract version 1, laravel/mcp v1.4.0 plus 1 commit that changes only `CHANGELOG.md`, laravel/ai v1.6.0 plus 2 commits of its `1.x` branch (`d39b8199`, a `CHANGELOG.md` change, and `21369600`, a conversation cache point on Bedrock, which this demo does not use). The run took both from local clones. Since 2026-12-13, `composer.json` takes laravel/mcp v1.4.0 and laravel/ai v1.6.0 from Packagist.

## 1. `php artisan codemode:runners`

14:03 UTC, after the setup scripts (`codemode-engine-install --from=<musl engine>`, `codemode-sandbox-image --build`, `codemode-workerd --install`, then `codemode-workerd` with the token of `.env`) and the two Cloudflare values in `.env`:

```
 INFO Drivers.
 interpreter .. codemode/interpreter installed
 process .. codemode/runner-process installed
 workerd .. codemode/runner-workerd installed
 cloudflare .. codemode/runner-cloudflare installed
 sandbox .. codemode/runner-sandbox installed

 INFO Runner blocks. Default: interpreter.
 interpreter (default) .. ok (26.4 ms)
 process .. ok (7.2 ms)
 workerd .. ok (13.0 ms)
 cloudflare .. ok (287.9 ms)
 sandbox .. ok (392.4 ms)
```

Exit code 0. Before the setup scripts it named each fault and its script: `process .. not_installed` ("no engine at .../vendor/codemode/runner-process/bin/codemode-engine. Run vendor/bin/codemode-engine-install."; seen again in this run after `composer reinstall codemode/runner-process`), `workerd .. unreachable`, `cloudflare .. misconfigured` ("needs url and token ... Run vendor/bin/codemode-cloudflare-deploy"), exit code 1.

## 2. The corpus on five runners

`php artisan codemode:matrix`, 2026-12-12T14:03:46Z to 14:04:45Z.

Method:

- Programs: the 10 gold programs and the 80 model-written programs (4 models x 2 variants x 10 tasks) of the corpus tool set "shop". The programs and the shop data are the copies in `packages/laravel-mcp/tests/Fixtures/shop`.
- Each program is one JSON-RPC `tools/call execute_code` to `POST /mcp/corpus` of this app, in process through the HTTP kernel (routes, middleware, the laravel/mcp transport; a new application for each request). The route serves `CorpusShopServer`: all 17 shop tools under `CodeMode::class`, as a synthetic admin, because 9 programs call `create_refund`.
- Reference: the same request with the runner name `reference`: `CodeMode\Testing\ReferenceRunner`, which runs `packages/codemode/reference/run-node.mjs` (contract version 1) on node 26.13 over the stdio bridge. So the reference and the runners use the same route, host, bridge, PHP tools and data.
- Clock: `Carbon::setTestNow('2026-12-01T00:00:00Z')` in the command. The host passes `nowMs` 1796083200000 and seed 1 to every runner and to the reference (rule 14.13). No runner config pins the clock.
- Limits: the published defaults (10 s, 50 tool calls, 64 KiB output, 64 MiB memory).
- Same: both answers are ok and the answer text is identical byte for byte (result JSON as the runner gave it, logs, toolCalls, note); or both failed with the same program error type, the same logs and the same toolCalls (error messages are not compared, rule 1.5). In both cases the journal (`ProgramExecuted::$toolNames`, the program names of the calls in order) is also the same. Unsupported: the runner gave `unsupported` where the reference did not. Different: any other pair. A runner fault, a host fault or a stop on either side is always different, also when both sides have it.
- Reference outcomes: 87 ok, 3 runtime (opus-a-t03, opus-b-t03: `TypeError: whs is not iterable`; sonnet-a-t03: `TypeError: whs.reduce is not a function`; the programs misread the result of `get_inventory`).

| Runner | Same | Unsupported | Different | Median ms of one request (in process) | Dynamic Workers |
|---|---:|---:|---:|---:|---:|
| interpreter | 90 | 0 | 0 | 11.5 | 0 |
| process | 90 | 0 | 0 | 19.1 | 0 |
| workerd | 90 | 0 | 0 | 21.8 | 0 |
| cloudflare | 90 | 0 | 0 | 232.4 | 90 |
| sandbox | 90 | 0 | 0 | 257.2 | 0 |

No program is not same, so there is no cause to give. No run needed a retry. Each of the 450 runner journals equals the journal of the reference.

Control (`--real-clock`: the runners get the real clock and a random seed, the reference stays at 2026-12-01; local runners only; 14:05 UTC): interpreter, process, workerd and sandbox each give 77 same and 13 different. The 13 are the same programs on all four: fable-a-t05, fable-a-t08, fable-b-t05, fable-b-t08, haiku-b-t05, opus-a-t05, opus-a-t08, opus-b-t05, opus-b-t08, sonnet-a-t05, sonnet-a-t08, sonnet-b-t05, sonnet-b-t08. Each reads the clock. So the Carbon pin is what makes them same, on workerd and Cloudflare too.

In an earlier run of this step (13:11 UTC) the Worker refused every run for 4 minutes with `capacity`: "The daily cap of 60000 Dynamic Workers is reached for 2026-12-12 (UTC)". The cause was a fault of the cap counter of the loader: it reserved counts in blocks and lost the unused part of each block, so it counted more starts than Cloudflare did. The loader now adds 1 for each start. The run above had no refusal.

Raw answers: `storage/app/matrix/<runner>/<program>.json`, summary `storage/app/matrix/summary.json` (git-ignored).

## 3. One MCP session over HTTP with curl, on each runner

`scripts/http-runners.sh`: for each runner, `CODEMODE_RUNNER=<runner> php artisan serve --no-reload` (one PHP worker), then `scripts/mcp-session.sh` with curl against `POST /mcp/shop/staff` (the real `ShopServer`, `auth:sanctum`, a token of admin@example.com): `initialize` (protocol 2025-11-25), `notifications/initialized`, `tools/list`, `tools/call execute_code` with `resources/codemode/biggest-customers.js` (6 tool calls). The server logs the runner name of each run (`DEMO_CODEMODE_RUN_LOG`), so the output proves which runner answered.

14:05 to 14:06 UTC. The output of all five runners is byte-identical (md5 `1fb2a90be2531c1a2d253378d635f3e4`):

```
{"initialize":{"protocolVersion":"2025-11-25","server":"Shop Server"}}
{"tools/list":["search_tools","execute_tools","execute_code"]}
tools/call isError=false {"ok":true,"result":[{"name":"Keiko Jansen","email":"keiko.jansen@example.net","orders":4,"total_spend":891.81},{"name":"Farah Moreau","email":"farah.moreau@example.com","orders":1,"total_spend":641.95},{"name":"Carlos Evans","email":"carlos.evans@example.com","orders":2,"total_spend":613.93},{"name":"Uma Ito","email":"uma.ito@example.org","orders":2,"total_spend":511.96},{"name":"Amir Kowalski","email":"amir.kowalski@example.net","orders":1,"total_spend":442.78}],"logs":[],"toolCalls":6}
```

Server run logs: interpreter 63 runs, process 63, workerd 63, sandbox 63, cloudflare 43 runs and 43 Dynamic Workers; 0 faults.

## 4. Each answer row (rule 14.25) and each fault text (rule 14.26) over HTTP

`php artisan codemode:failures`, 14:05 UTC: for each case a new `php artisan serve --no-reload` with the env values of the case, one request with curl, the answer, and the first line that the app wrote to `storage/logs/laravel.log`. 18 of 18 cases give the expected answer text. Routes `/mcp/faults` (`get_order`, `wait`, `flaky`) and `/mcp/faults/broken` (two tools named `wait`) are demo tooling.

| Case | Env | Route | Check | Answer | Log (`report()`) |
|---|---|---|---|---|---|
| success | - | `/mcp/faults` | pass | `{"ok":true,"result":{"id":1137,"status":"delivered"},"logs":[],"toolCalls":1}` | - |
| success, no value | - | `/mcp/faults` | pass | `{"ok":true,"result":null,"logs":[],"toolCalls":0,"note":"The program returned no value. End it with return <answer>. The program defines main but never calls it. End it with return await main();"}` | - |
| program error: runtime | - | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"runtime","message":"TypeError: Cannot read properties of undefined (reading 'name') The last tool result (tools.get_order) was an object with keys id, number, customer_id, status, placed_at, currency, subtotal_cents, discount_cents, shipping_cents, total_cents, coupon_code, item_count, shipping_country, updated_at, refunded_cents, refundable_cents. These tool calls ran...` | - |
| program error: tool (schema) | - | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"tool","message":"tools.get_order did not run: its arguments do not match its schema. The field order_id must be an integer, got a string.","line":null},"logs":[],"toolCalls":1}` | - |
| program error: syntax, no code | - | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"syntax","message":"The argument code is missing or is not a string. Put the JavaScript program in code.","line":null},"logs":[],"toolCalls":0}` | - |
| program error: limit (source size) | - | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"limit","message":"Source limit exceeded: the program has 65548 bytes; a program can have at most 65536 bytes.","line":null},"logs":[],"toolCalls":0}` | - |
| unavailable: not_installed | CODEMODE_RUNNER=process, CODEMODE_PROCESS_BINARY=/nonexistent/codemode-engine | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"not_installed","message":"The code runner is not installed on this server. Use execute_tools."},"toolCalls":0}` | ERROR: The process runner is unavailable (not_installed): no engine at /nonexistent/codemode-engine. Run vendor/bin/codemode-engine-install. |
| unavailable: misconfigured | CODEMODE_RUNNER=sandbox, CODEMODE_SANDBOX_PROVIDER=nerdctl | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server. Use execute_tools."},"toolCalls":0}` | ERROR: The sandbox runner is unavailable (misconfigured): the block runners.sandbox is not valid: The sandbox runner key "provider" must be "docker" or "podman", got 'nerdctl'. (env: runners.sandbox.provider from CODEMODE_SANDBOX_PROVIDER, runners.sandbox.image from CODEMODE_SANDBOX_IMAGE) |
| unavailable: misconfigured (enabled) | CODEMODE_ENABLED=yes | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"misconfigured","message":"The code runner is not set up correctly on this server. Use execute_tools."},"toolCalls":0}` | ERROR: The interpreter runner is unavailable (misconfigured): Config key codemode.enabled (value "yes") must be true or false. The published file reads it from CODEMODE_ENABLED. |
| unavailable: unreachable | CODEMODE_RUNNER=workerd, CODEMODE_WORKERD_URL=http://127.0.0.1:9 | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"unreachable","message":"The code runner cannot be reached. Use execute_tools."},"toolCalls":0}` | ERROR: The workerd runner is unavailable (unreachable): Cannot reach the loader at http://127.0.0.1:9: Cannot connect to tcp://127.0.0.1:9:  (0) |
| unavailable: auth | CODEMODE_RUNNER=workerd, CODEMODE_WORKERD_TOKEN=wrong-token | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"auth","message":"The code runner refused this server's credentials. Use execute_tools."},"toolCalls":0}` | ERROR: The workerd runner is unavailable (auth): The loader refused the token (HTTP 401). Check the token of the workerd runner. |
| unavailable: auth (cloudflare) | CODEMODE_RUNNER=cloudflare, CODEMODE_CLOUDFLARE_TOKEN=<64 zeros> | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"auth","message":"The code runner refused this server's credentials. Use execute_tools."},"toolCalls":0}` | ERROR: The cloudflare runner is unavailable (auth): The loader refused the token (HTTP 401). Check the token of the cloudflare runner. |
| unavailable: capacity | CODEMODE_RUNNER=demo-capacity | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"capacity","message":"The code runner is over capacity. Try again later. Use execute_tools."},"toolCalls":0}` | ERROR: The demo-capacity runner is unavailable (capacity): the demo runner refuses every run (codemode:failures). |
| unavailable: lost | CODEMODE_RUNNER=process | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"unavailable","reason":"lost","message":"The code runner stopped during the program. Use execute_tools."},"toolCalls":2}` | ERROR: The process runner is unavailable (lost): the engine stopped while the program ran (exit code NULL, signal 9).  |
| host: a tool call | - | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.flaky."},"toolCalls":2}` | ERROR: The feature flag service is down. |
| host: the tool list | - | `/mcp/faults/broken` | pass | `{"ok":false,"error":{"type":"host","message":"The server failed while it listed the tools."},"toolCalls":0}` | ERROR: Duplicate tool name [wait] in ToolSearch catalog. |
| aborted | CODEMODE_RUNNER=demo-stop | `/mcp/faults` | pass | `{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":1}` | - |
| off | CODEMODE_ENABLED=false | `/mcp/faults` | pass | `tools/list: search_tools, execute_tools; tools/call execute_code: Tool [execute_code] not found.` | - |

- Every row of rule 14.25 appears: success, success with the note, program error (runtime, tool, syntax, limit), runner fault, host fault (a call; the tool list), stop. Every reason of rule 14.26 appears with its text and " Use execute_tools.".
- Real runners give `not_installed`, `misconfigured`, `unreachable`, `auth` (workerd and Cloudflare) and `lost`. `lost`: the engine of the process runner gets SIGKILL 1.5 s after the request, during `tools.wait` (3 s); the answer comes when the tool returns (3.1 s) and counts the 2 calls that ran. The program ends with `while (true) {}`, so a kill that lands after the call also gives `lost`.
- `capacity` and `aborted` come from the demo runner names `demo-capacity` and `demo-stop`: no runner gives `capacity` on demand, and laravel/mcp has no cancel path (rule 14.23). The Cloudflare runner gave the real `capacity` row over HTTP once, at 13:14 in an earlier run of this step, while the daily cap of the Worker held: `{"ok":false,"error":{"type":"unavailable","reason":"capacity","message":"The code runner is over capacity. Try again later. Use execute_tools."},"toolCalls":0}`.
- `aborted` has `toolCalls` 1: `demo-stop` stops the second call before it reaches the host bridge.
- With `CODEMODE_ENABLED=false` laravel/mcp has no execute_code, so the `off` answer of the host does not reach an MCP client.
- The row `misconfigured (enabled)` was run again on 2026-12-13 with `CODEMODE_ENABLED=yes` (`--only`, the interpreter runner). Before, it used `CODEMODE_ENABLED=0`. Since rule 14.6 of 2026-12-13, `0` is off like `false`, and only a value that is not a boolean setting (`yes`, `on`, `2`) gives `misconfigured`.
- The host fault of the tool list is reported once for one request (it was twice before a fix in codemode/laravel: `HostBridge::definitions()` now throws the kept fault and does not read the tools again).

## 5. Time of one `execute_code` call over HTTP

Method: `scripts/http-runners.sh 30 20`, 14:05 to 14:06 UTC. One `php artisan serve --no-reload` per runner, one PHP worker, so each request is a new PHP request: a runner object and its connection are not kept between requests. curl on the same machine sends requests one after the other to `/mcp/shop/staff` with a Sanctum token; the time is curl `time_total`. One warm-up request is not counted. p95 is the nearest rank. Two programs: `trivial.js` (`return 1 + 2;`, no tool call) and `biggest-customers.js` (6 tool calls in 2 waves).

| Runner | n | trivial: median / p95 ms | 6 tool calls: median / p95 ms |
|---|---:|---:|---:|
| interpreter | 30 | 8.9 / 13.6 | 18.1 / 18.7 |
| process | 30 | 13.3 / 15.8 | 19.0 / 20.5 |
| workerd | 30 | 17.7 / 20.7 | 23.1 / 27.0 |
| cloudflare | 20 | 164.3 / 207.4 | 241.8 / 291.9 |
| sandbox | 30 | 246.6 / 259.4 | 255.2 / 266.2 |

- The time includes Laravel boot, Sanctum auth, the laravel/mcp transport, the runner start and the 6 PHP tool calls.
- Cloudflare opens a new TLS and WebSocket connection and loads a new Dynamic Worker for each request (`keep_connection` false, rule 12.13). Sandbox starts a new container for each run (rule 12.3).
- One machine, one pass: a guide, not a benchmark. Cloudflare was slower than in an earlier pass of this step (median 168.4 ms for 6 calls at 13:18 UTC); the network path varies.

## 6. Tests

`php artisan test`, 14:02 UTC, after the last change of code: 225 passed, 0 failed, 0 skipped (457 assertions, 11.2 s).

| File | Tests | What |
|---|---:|---|
| `tests/Feature/CorpusTest.php` | 184 | 90 corpus programs x interpreter and process against the reference, clock pinned with `travelTo()`, journals compared; `Corpus::compare()` counts a fault on both sides and another journal as different |
| `tests/Feature/AnswerRowsTest.php` | 13 | the answer rows in process, `report()` calls (the tool-list fault once), a tool that waits, code mode off |
| `tests/Feature/StaffRouteTest.php` | 12 | auth, the three meta-tools, the scope rule (`create_refund` through `execute_tools` yes, from a program no), `shouldRegister` with and without a user, a hidden tool and a missing tool give the same error; `sales_summary` (under `CodeMode::class`) is in the description of an admin only, a support program gets the `TypeError`, and the host bridge refuses it (and `create_refund`, with no refund made) when a runner shows it to the program |
| `tests/Feature/ShopServerTest.php` | 6 | `Runner::fake()`, a real run with a Markdown fence, the Carbon clock and seed 1 on interpreter and process, the real clock |
| `tests/Feature/ShopAgentTest.php` | 7 | the laravel/ai agent with the agent fake: one tool, `#[MaxSteps(5)]`, a program over 2 tools, a program error, `Runner::fake()`, code mode off, a blank `CODEMODE_ENABLED` (code mode stays on), `CODEMODE_ENABLED=0` (the `misconfigured` row; since 2026-12-13 `0` is off, and the test uses `yes` for that row) |
| `tests/Feature/DemoToolingTest.php` | 3 | `DEMO_TOOLING` off and production turn the demo tooling off; a demo command stops; `/mcp/corpus` refuses an address that is not loopback |

With `DEMO_TEST_RUNNERS=interpreter,process,workerd,sandbox`, 14:03 UTC: 405 passed, 0 failed (36.9 s). A runner of that list that cannot run fails the test; no test is skipped.

## 7. A new Laravel app

To check the install text, a new `composer create-project laravel/laravel` (Laravel 13.46.0) in a temporary directory, with laravel/mcp v1.4.0 and laravel/ai v1.6.0 from Packagist and the `codemode/*` packages from path repositories:

- `composer require codemode/laravel-mcp`: `codemode:runners` gave `interpreter (default) .. ok` and `not installed (composer require codemode/runner-...)` for the other four, exit 0.
- `make:mcp-server`, `make:mcp-tool GetOrder`, then 4 lines in the server; `Mcp::web('/mcp/shop', ...)`. curl: `tools/list` gave `search_tools`, `execute_tools`, `execute_code`; a program with two calls of `tools.get_order` gave `{"ok":true,"result":["shipped",2],"logs":[],"toolCalls":2}`.
- `composer require codemode/laravel-ai` and an agent with `#[MaxSteps(5)]` and `new CodeMode(tools: [new GetOrder])` (the laravel/mcp tool): the agent fake ran the program: `{"ok":true,"result":"shipped","logs":[],"toolCalls":1}`.
- `composer require codemode/runner-process`, `vendor/bin/codemode-engine-install --from=...`, `CODEMODE_RUNNER=process`: `process (default) .. ok`, and the same curl call gave the answer from the process runner.

The temporary app was removed.

A second new app, made by an independent check, found three steps that did not work as written. Each is now fixed in its package and checked again in this repository:

- `vendor/bin/codemode-workerd --install` before the token export: it gave exit 2 "give a token" and, with a token, started the sidecar. Now it installs workerd into `~/.cache/codemode/workerd`, prints `workerd 2026-12-09 at ...: installed` and exits 0, with no token in the environment. A second call keeps the install and exits 0. The demo sidecar of this run used that binary.
- `vendor/bin/codemode-workerd` in an app with a copied package that has its own `vendor/`: it loaded the package's `vendor/autoload.php` first and died with `Class "CodeMode\Profile" not found`. Now it loads the autoloader of the Composer proxy (`_composer_autoload_path`) first. Checked with a copy of the script next to a `vendor/autoload.php` that exits: through a proxy that sets `_composer_autoload_path`, `--check` gave `ok`; without it, the package autoloader ran.
- `engine-rust/build.sh --musl` had no working directory in the README and left 97 MB in `vendor/.cache`. Now it runs from any directory and builds in `~/.cache/codemode/engine-target`. A build from the scratch directory took 11.8 s and gave sha256 `7431ffa0...`, the hash in `EngineChecksums`.

## 8. Cloudflare

No deploy, no change to the Worker. Dynamic Workers of the final run, by the ledger (`.cache/cloudflare/ledger.jsonl`, "finish demo v1"): `codemode:runners` 1, the matrix 90, the HTTP session and timing 43. Total 134 of the limit of 300 (about $0.27 at $0.002 each). The wrong-token case of `codemode:failures` is refused at auth and loads none.

Earlier runs of this demo ("demo v1", "verify demo v1"): 154 and 49. In the first of them, 74 runs of the stopped matrix and 1 HTTP session were refused at start (`capacity`) and loaded no Dynamic Worker; by rule 12.11 a refused start counts against the cap of the Worker.
