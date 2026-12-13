# Changelog

The releases of the packages in this repository. Before 1.0.0, a minor version can break.

## 0.1.0 (2026-12-13)

The first public release. All packages implement contract version 1 and require `codemode/codemode` ^0.1.1.

- `codemode/laravel-mcp`: the `execute_code` meta-tool for a laravel/mcp server, beside `search_tools` and `execute_tools`.
- `codemode/laravel-ai`: the `CodeMode` tool for a laravel/ai agent: `execute_code` over a list of tools.
- `codemode/laravel`: the shared part: config, runner manager, `Runner` facade and fake, answer envelope, hints, events, and the commands `codemode:install`, `codemode:start` and `codemode:runners`.
- `codemode/interpreter`: the default runner, a JavaScript interpreter in pure PHP, in the app process.
- `codemode/runner-process`: runs the program in a child process with seccomp and rlimits (Linux x86_64). Its engine is the release asset of the tag `engine-v0.1.0`.
- `codemode/runner-workerd`: runs the program in a V8 isolate of a local workerd sidecar.
- `codemode/runner-cloudflare`: runs the program in a Cloudflare Dynamic Worker, with a deploy script and a daily cap.
- `codemode/runner-sandbox`: runs the program with the static musl engine of `codemode/runner-process` in a new docker or podman container for each run (Linux x86_64). No image is published: `php artisan codemode:install sandbox` builds it on the host.

Documentation: <https://codemode-laravel.meirdick.com/docs/>
