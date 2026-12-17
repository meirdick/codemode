# Code mode for Laravel

Code mode adds one tool, `execute_code`, to a [`laravel/mcp`](https://github.com/laravel/mcp) server or a [`laravel/ai`](https://github.com/laravel/ai) agent. The model writes one JavaScript program that calls your tools as `tools.<name>({...})`. A runner executes the program. Only the answer of the program goes back to the model.

This is a community project. It is not an official Laravel package.

Documentation: <https://codemode-laravel.meirdick.com/docs/>

## Install

For a `laravel/mcp` server:

```bash
composer require codemode/laravel-mcp
```

For a `laravel/ai` agent:

```bash
composer require codemode/laravel-ai
```

Then check the runner:

```bash
php artisan codemode:runners
```

The default runner is a JavaScript interpreter in PHP. It needs no binary and no second process.

## Packages

Each folder in `packages/` is one Composer package. Each released package also has a read-only repository that Packagist reads, for example `meirdick/codemode-laravel-mcp`. The contract `codemode/codemode` comes from `meirdick/codemode-contract`.

| Package | What it does |
| --- | --- |
| [`codemode/laravel-mcp`](packages/laravel-mcp) | `execute_code` for a `laravel/mcp` server. |
| [`codemode/laravel-ai`](packages/laravel-ai) | `execute_code` for a `laravel/ai` agent. |
| [`codemode/laravel`](packages/laravel) | Config, runner manager, schema checks, hints and Artisan commands. The two packages above share it. |
| [`codemode/interpreter`](packages/interpreter) | The default runner: a JavaScript interpreter in PHP. |
| [`codemode/runner-process`](packages/runner-process) | Runs the program in a child process with no permissions (Linux). |
| [`codemode/runner-workerd`](packages/runner-workerd) | Runs the program in a V8 isolate of a local `workerd` process. |
| [`codemode/runner-cloudflare`](packages/runner-cloudflare) | Runs the program in a Cloudflare Dynamic Worker. |
| [`codemode/runner-sandbox`](packages/runner-sandbox) | Runs the program in a new Docker or Podman container for each run (Linux). |
| [`codemode/codemode`](packages/codemode) | The contract: interfaces, value classes, the specification and the conformance suite. No Laravel code. |

## Other folders

- `demo/`: a Laravel application that uses each package.
- `docs-site/` and `site/`: the source of the documentation and of the landing page.

## Status

The packages are at version 0.2. Names and behavior can change before 1.0. Linux is the only tested platform. [CHANGELOG.md](CHANGELOG.md) lists the releases.

## Develop

Each package has its own test suite:

```bash
cd packages/laravel
composer install
vendor/bin/pest
```

Some suites need more: node 26.13, the engine of the process runner, or workerd. The README of each package says what, and `.github/workflows/tests.yml` installs it.

Send changes to this repository. The package repositories are read-only.

## Security

See [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
