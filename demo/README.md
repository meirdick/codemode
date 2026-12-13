# Code mode for Laravel: install guide and demo app

Code mode gives a laravel/mcp server or a laravel/ai agent one more tool, `execute_code`. The model writes one JavaScript program that calls your tools as `tools.<name>({...})`. A runner executes it. Only the program's result goes back to the model, so a task that needs ten tool calls takes one model turn.

The packages are not published yet. The commands below are the commands after publication; [Run this demo](#run-this-demo) shows how to run them today from this repository.

## Install, default runner

```bash
composer require codemode/laravel-mcp
```

```php
class ShopServer extends Server   // laravel/mcp
{
    use HasCodeMode;                                                          // CodeMode\Mcp\HasCodeMode
    protected array $tools = [CodeMode::class => [ListOrders::class, GetOrder::class]];   // CodeMode\Mcp\CodeMode
}
```

That is 1 command and 4 lines in an existing server (2 imports, the trait, the key). The default runner is a JavaScript interpreter in pure PHP: no binary, no Node, no container. `tools/list` now gives `search_tools`, `execute_tools` and `execute_code`. Optional: `php artisan vendor:publish --tag=codemode-config`, and `php artisan codemode:runners` (it runs `return 1` on each installed runner).

Scope: a program can call only the tools under `CodeMode::class`. Put tools that change data under `ToolSearch::class` to keep them out of programs; `search_tools` and `execute_tools` still reach them:

```php
protected array $tools = [
    CodeMode::class => [ListOrders::class, GetOrder::class],
    ToolSearch::class => [CreateRefund::class],
];
```

A laravel/ai agent (`composer require codemode/laravel-ai`). The whole class, with your own tools `ListOrders` and `GetOrder`; code mode adds 4 lines to an existing agent (the 2 imports `CodeMode` and `MaxSteps`, `#[MaxSteps(5)]`, `new CodeMode(tools: [...])`):

```php
use CodeMode\Ai\CodeMode;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

#[MaxSteps(5)]
class ShopAgent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): string
    {
        return 'You answer questions about the orders of an online shop.';
    }

    public function tools(): iterable
    {
        return [new CodeMode(tools: [new ListOrders, new GetOrder])];
    }
}
```

`CodeMode(tools: [...])` takes laravel/ai tools, agents, laravel/mcp server tools and MCP client tools. This demo gives its laravel/mcp shop tools to the agent (`app/Ai/Agents/ShopAgent.php`).

## Other runners

Each runner is one Composer package, its setup script, and `CODEMODE_RUNNER` plus the runner's own values. `php artisan codemode:install <runner>` runs the setup script of the package and writes the env lines. One runner serves at a time: `CODEMODE_RUNNER` picks it. A runner fault never moves a run to another runner.

### process

The engine binary in a child process with no permissions. Linux x86_64.

```bash
composer require codemode/runner-process
php artisan codemode:install process    # runs vendor/bin/codemode-engine-install, runs `return 1`, writes CODEMODE_RUNNER=process
```

Run it again after each `composer install` or `composer update` (in a deploy too: `php artisan codemode:install process --no-interaction`): the engine lives in the package directory, so a new `vendor/` removes it. The script downloads the engine from the release `engine-v0.1.0` of the repository. When it cannot (no network, or no release asset), build the engine from the source and give its path after `--`. The Composer package has no engine source: it is in `packages/runner-process/engine-rust` of the repository. The build needs cargo, the musl target and zig; Cargo builds in `~/.cache/codemode/engine-target`.

```bash
git clone --branch engine-v0.1.0 https://github.com/meirdick/codemode ../codemode
../codemode/packages/runner-process/engine-rust/build.sh --musl
php artisan codemode:install process -- --from=../codemode/packages/runner-process/bin/codemode-engine-musl
```

`--from` takes only a file with a SHA-256 that the package knows. Another toolchain can give other bytes: then set `CODEMODE_PROCESS_BINARY` to the absolute path of the build.

The long form, by hand: `vendor/bin/codemode-engine-install --from=<path>`, then `CODEMODE_RUNNER=process` in `.env`.

### workerd

A V8 isolate in a local workerd sidecar. Three commands:

```bash
composer require codemode/runner-workerd
php artisan codemode:install workerd    # installs workerd; writes CODEMODE_RUNNER=workerd, a new token and the bwrap setting to .env
php artisan codemode:start              # the sidecar, in the foreground, on CODEMODE_WORKERD_URL
```

Then `php artisan codemode:runners`. Keep `codemode:start` running under a process supervisor, as you run `queue:work`. The README of `codemode/laravel` has a Supervisor program and a systemd unit. `codemode:start` reads the config, so it works after `config:cache`; the token goes to the sidecar in its environment, not in its arguments.

workerd is not a hardened sandbox, and without bwrap it has no outer sandbox. bwrap is on when it can run. `codemode:install workerd` checks it:

- bwrap can run: it writes `CODEMODE_WORKERD_BWRAP=true` and a unix socket URL under `storage/codemode` (in bwrap, workerd has no network). `codemode:start` runs workerd in bwrap, and fails when bwrap cannot run.
- bwrap cannot run (many containers and hosted platforms do not allow user namespaces; bwrap runs only on Linux): at a terminal it writes `CODEMODE_WORKERD_BWRAP=false` and says why. With no terminal or with `--no-interaction` (CI, a deploy script), it fails and names `--no-bwrap`.
- `--no-bwrap`: no check, and `CODEMODE_WORKERD_BWRAP=false`.

A `CODEMODE_WORKERD_URL` that `.env` sets stays. A TCP URL keeps bwrap off; `--socket` replaces it with the unix socket. With no setting, `codemode:start` tries bwrap, and with no terminal it fails when bwrap cannot run. `--bwrap` and `--no-bwrap` override the setting for one start.

Under a process supervisor, run `codemode:install workerd` as the user of the program, or set `WORKERD_BIN`: `--install` puts workerd in the cache of the user that runs it.

Local workerd has no CPU limit per isolate: a busy program blocks every run of the sidecar until it restarts workerd (time limit plus about 3 s).

The long form, by hand:

```bash
composer require codemode/runner-workerd
vendor/bin/codemode-workerd --install                 # npm install of workerd into ~/.cache/codemode/workerd; exits 0, needs no token
export CODEMODE_WORKERD_TOKEN=$(openssl rand -hex 32)  # put the same value in .env
vendor/bin/codemode-workerd                            # the sidecar, on http://127.0.0.1:8787
```

```dotenv
CODEMODE_RUNNER=workerd
CODEMODE_WORKERD_TOKEN=<the same token>
```

By hand, the sidecar reads the token from its process environment, not from `.env`.

### cloudflare

A V8 isolate in a Cloudflare Dynamic Worker, a new one for each run. Needs a Workers Paid account and a logged-in `wrangler`.

```bash
composer require codemode/runner-cloudflare
php artisan codemode:install cloudflare      # at a terminal: asks, deploys after a yes, checks the Worker, writes CODEMODE_RUNNER=cloudflare
```

A deploy makes a public Worker on your account, and the Worker costs money, so the command deploys only at a terminal and only after a yes (the default is no). It finds wrangler, reads your account with `wrangler whoami`, and asks the Worker name (it must start with `codemode-`) and the daily cap. With no terminal or with `--no-interaction` it does not deploy: it prints the command (`CLOUDFLARE_ACCOUNT_ID=... vendor/bin/codemode-cloudflare-deploy --name codemode-<app> --env-file .env`) and the next step, and exits 1 (the Worker is not deployed). When the URL and the token are set, it checks them with one `GET /health` and exits 1 with the reason when the Worker refuses the token or does not answer.

Each run loads one Dynamic Worker. The Worker has a daily cap (`--daily-cap`); past it, every run gets the `capacity` answer until 00:00 UTC.

### sandbox

The engine in a new Docker or Podman container for each run. This app takes `codemode/runner-sandbox` from `../packages/runner-sandbox` (a path repository). In another app, `composer require codemode/runner-sandbox` installs it from Packagist.

```bash
composer require codemode/runner-sandbox
php artisan codemode:install sandbox      # when the runner does not work: checks for docker or podman, runs vendor/bin/codemode-engine-install, then vendor/bin/codemode-sandbox-image --build --provider=<provider of the config>; writes CODEMODE_RUNNER=sandbox
```

For podman, set `CODEMODE_SANDBOX_PROVIDER=podman` in `.env` first. The runner uses only the provider of the config.

The long form, by hand: `vendor/bin/codemode-engine-install`, `vendor/bin/codemode-sandbox-image --build`, then `CODEMODE_RUNNER=sandbox` in `.env`.

### Off

```dotenv
CODEMODE_ENABLED=false
```

laravel/mcp then lists `search_tools` and `execute_tools` only. A laravel/ai agent keeps the `CodeMode` tool unless `tools()` gives the direct tools when code mode is off. `app/Ai/Agents/ShopAgent.php` does:

```php
return Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools;   // CodeMode\Laravel\Facades\Runner
```

Use `Runner::enabled()`, not `config('codemode.enabled')`: a blank line `CODEMODE_ENABLED=` gives the config value `''`, which the runner manager reads as unset (on). `false` and `0` are off (rule 14.6). Another value, such as `yes`, keeps `execute_code` listed and makes each run `misconfigured`.

## What this app has

What an app writes for code mode:

| File | What |
|---|---|
| `composer.json` | `codemode/laravel-mcp`, `codemode/laravel-ai` and the four runner packages. |
| `config/codemode.php` | The published file, unchanged. |
| `.env` | `CODEMODE_RUNNER` and the values of the workerd and Cloudflare runners. `.env.example` lists every `CODEMODE_` name of `config/codemode.php`; the limits are in comments, with their defaults. |
| `app/Mcp/Servers/ShopServer.php` | `use HasCodeMode;`, 15 read tools under `CodeMode::class`, the 2 tools that change data under `ToolSearch::class`. |
| `routes/ai.php` | `Mcp::web('/mcp/shop/staff', ShopServer::class)->middleware('auth:sanctum')`. |
| `app/Ai/Agents/ShopAgent.php` | `#[MaxSteps(5)]` and `new CodeMode(tools: [...])` over 4 shop tools; the direct tools when `Runner::enabled()` is false. |
| `app/Mcp/Tools/Shop/Concerns/StaffOnly.php` | `shouldRegister()` with the Gate `manage-orders`, on the 2 tools that change data. Only admins find them with `search_tools` and run them with `execute_tools`. |
| `app/Mcp/Tools/Shop/Concerns/SalesStaffOnly.php` | `shouldRegister()` with the Gate `view-sales`, on `sales_summary`, a read tool under `CodeMode::class`. A program runs as the user of the request: support staff do not see `sales_summary` in the execute_code description, and the host bridge refuses it for them. |
| `tests/Feature/ShopServerTest.php`, `ShopAgentTest.php`, `StaffRouteTest.php` | `Runner::fake()`, a real run, the clock pinned with `travelTo()`, the laravel/ai agent fake, the tools of each user. |

That part has no runner code, no driver registration and no config reader. Everything else is demo tooling: `app/Demo` (with two small demo runner classes in `app/Demo/Runners`), `app/Console/Commands/CodeMode*`, `scripts/`, and the routes `/mcp/corpus` and `/mcp/faults*`. The routes, the demo runner names and the demo commands exist only with `DEMO_TOOLING=true` in `.env`, never in production. `.env.example` has `DEMO_TOOLING=false`, because `/mcp/corpus` acts as an admin with no sign-in (from loopback only):

- `php artisan codemode:run <file> [--runner=] [--as=] [--url=] [--now=]`: one program, with its answer, tool calls, time and reported exceptions.
- `php artisan codemode:matrix`: the 90 corpus programs on each runner and on the reference harness of the contract, with the clock pinned through Carbon.
- `php artisan codemode:failures`: each answer row and each runner fault text, over HTTP against `php artisan serve`.
- `scripts/http-runners.sh [N] [N for cloudflare] [runners...]`: for each runner, one MCP session with curl (initialize, tools/list, tools/call) and N timed `execute_code` calls.
- The runner names `reference`, `demo-capacity` and `demo-stop` (`app/Providers/DemoToolingServiceProvider.php`): the node reference harness for the matrix, and two answers that no real runner gives on demand (`CapacityRunner`, `StopRunner`).

## Run this demo

From the repository root, PHP 8.3 or later, Composer, node 26.13 (for the reference harness), Docker for the sandbox runner. `composer.json` takes the `codemode/*` packages from `../packages/*` (path repositories) and laravel/mcp and laravel/ai from Packagist. `codemode/runner-process` is copied, not linked, so its setup script writes into `vendor/` of this app. The copy leaves out the files that the `.gitattributes` of the package marks `export-ignore`, as a Composer install from Packagist does.

```bash
cd demo
composer install
cp .env.example .env && php artisan key:generate
echo DEMO_TOOLING=true >> .env        # the demo routes and commands below
php artisan migrate --seed            # users admin@example.com (admin) and support@example.com
../packages/runner-process/engine-rust/build.sh --musl                   # writes ../packages/runner-process/bin/codemode-engine-musl
rm -f vendor/codemode/runner-process/bin/codemode-engine*                # the copy brings the build of the repository; start as a user would
php artisan codemode:install process -- --from=../packages/runner-process/bin/codemode-engine-musl   # with no --from: the download of the release
php artisan codemode:install sandbox      # builds the image
php artisan codemode:install workerd      # installs workerd, writes CODEMODE_WORKERD_TOKEN
```

Each `codemode:install` writes `CODEMODE_RUNNER`, so the last one picks the default runner. Then run `php artisan codemode:start` in a second terminal for the workerd sidecar. It replaces the steps of earlier runs: a token by hand in `.env`, and `set -a; . ./.env; set +a; vendor/bin/codemode-workerd`. Cloudflare: copy `CODEMODE_CLOUDFLARE_URL` and `CODEMODE_CLOUDFLARE_TOKEN` from the env file of `codemode-cloudflare-deploy` into `.env`, then run `php artisan codemode:install cloudflare` (it checks the Worker).

```bash
php artisan codemode:runners          # all five: ok
php artisan codemode:matrix           # about 1 minute; 90 Dynamic Workers on Cloudflare
php artisan codemode:failures         # about 20 s
scripts/http-runners.sh 30 20         # about 2 minutes; 43 Dynamic Workers on Cloudflare
php artisan test                      # Pest; DEMO_TEST_RUNNERS=interpreter,process,workerd,sandbox for more runners
```

A call with curl, as an admin:

```bash
TOKEN=$(php artisan shop:token admin@example.com)
scripts/mcp-session.sh http://127.0.0.1:8000 "$TOKEN" resources/codemode/biggest-customers.js
```

## Results

Last full run 2026-12-12, 14:02 to 14:07 UTC, PHP 8.6.0, Laravel 13.46.0. Details and method: [`RESULTS.md`](RESULTS.md).

| Runner | `codemode:runners` | Corpus: same / unsupported / different (of 90) | MCP session over HTTP | `execute_code` over HTTP, 6 tool calls: median / p95 ms |
|---|---|---|---|---|
| interpreter | ok | 90 / 0 / 0 | same answer | 18.1 / 18.7 (n=30) |
| process | ok | 90 / 0 / 0 | same answer | 19.0 / 20.5 (n=30) |
| workerd | ok | 90 / 0 / 0 | same answer | 23.1 / 27.0 (n=30) |
| cloudflare | ok | 90 / 0 / 0 | same answer | 241.8 / 291.9 (n=20) |
| sandbox | ok | 90 / 0 / 0 | same answer | 255.2 / 266.2 (n=30) |

- "Same" needs the same answer and the same tool-call journal as the reference harness. A runner fault or a host fault on either side counts as different.
- The clock is pinned with `Carbon::setTestNow()` (rule 14.13). Without it, 13 programs that read the clock differ on every local runner, and only those 13.
- `codemode:failures`: 18 of 18 cases give the expected row and text. Pest at that run: 225 passed, 0 failed (the setup tests of `codemode:install` and `codemode:start` came later); with `DEMO_TEST_RUNNERS=interpreter,process,workerd,sandbox`, 405 passed, 0 failed.
