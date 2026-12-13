# codemode/codemode

The contract of code mode, version 1. `SPEC.md` is the authority; `CHANGES.md` lists each change from version 0.

```bash
composer require codemode/codemode
```

Documentation: <https://codemode-laravel.meirdick.com/docs/>

## The contract in 10 lines

1. The model writes one JavaScript program. A runner executes it. Only the result goes back to the model.
2. A runner implements `CodeRunner::run(string $source, ToolBridge $bridge, ?Limits $limits, ?RunInputs $inputs): RunResult`.
3. The program calls tools as `tools.<name>({ ... })`. The runner sends each call to `ToolBridge::call()`, one at a time, in call order.
4. Values cross as JSON. `Json::decodeArguments()` and `Json::decodeValue()` keep `{}` and `[]` apart.
5. A fault in the program is a `RunResult` with `ok` false and a `RunError` of type `syntax`, `unsupported`, `runtime`, `tool` or `limit`.
6. A fault of the runner is a `RunnerUnavailable` exception with a `RunnerFault` reason. A bridge stops a run with `RunAborted`.
7. Every program is strict JavaScript of profile version 1 (`Profile`). The clock and `Math.random()` come from `RunInputs`.
8. `Limits` caps time, tool calls, output bytes and memory. A cap gives `limit`.
9. The reference outcome of a program is what `reference/run-node.mjs` gives on node 26.13. A runner gives that outcome or `unsupported`.
10. The conformance suite (`CodeMode\Testing`) checks a runner against the reference.

Requires PHP 8.2 or later. No other runtime dependency. Namespace `CodeMode\`, one class per file.

## Write a runner package

1. Require `codemode/codemode: ^0.1`. The first release of each package is 0.1.0, for contract version 1.
2. Implement `CodeRunner`. In `run()`:
   - `$inputs = ($inputs ?? new RunInputs)->resolve();` and send both values to the engine (rule 9.3).
   - Pass arguments to the bridge as `Json::decodeArguments($json)`. Send results to the engine as `Json::encode($value)`. `encode()` walks the value without recursion first. A value deeper than 500 levels comes out as a text of 501 levels, so the engine ends the run with `limit` (rule 5.5). PHP 8.2 has no stack guard: `json_encode()` of a value of some 25000 levels crashes the process, also with a small depth argument, so never call it on a bridge value yourself.
   - `encode()` throws `InvalidArgumentException` for a value that is not JSON data (`NAN`, `INF`, a resource, an object other than `stdClass`, a cycle). That is a fault of the bridge: stop the program and throw it from `run()`, as for any Throwable from the bridge (rule 5.3).
   - `decodeArguments()` and `decodeValue()` keep an object key that starts with U+0000 (`{"\u0000":1}`), which PHP refuses as a `stdClass` property. Do not `json_decode()` a value to objects yourself.
   - Catch `ToolCallFailed` from the bridge: the program gets a rejected promise. Let `RunAborted` and every other Throwable leave `run()` (rule 4.8).
   - Return `RunResult::success($json, $inputs, $noValue, $logs, $toolCalls, $durationMs)` or `RunResult::failure(new RunError($type, $message, $line, $column), $inputs, $logs, $toolCalls, $durationMs)`. `RunError` cuts the message to 4096 bytes.
   - Throw `new RunnerUnavailable('<driver>', RunnerFault::Lost, $detail, $toolCalls, $cause)` for a runner fault.
3. Implement `RunnerFactory::make(array $config): CodeRunner`. Throw `InvalidArgumentException` for a bad value or an unknown key of the block. Read each boolean key with `BooleanSetting::tryFrom($value)`: it gives `true` for `true`, `1`, `"1"` and `"true"`, `false` for `false`, `0`, `"0"` and `"false"`, and `null` for each other value, which is a bad value (rule 14.6). Laravel's `env()` gives the string `"0"` for a line `X=0`. Implement `Closeable` when the runner keeps a process or a connection.
4. Declare the driver in `composer.json`: `"extra": {"laravel": {"codemode-runners": {"<name>": "<Factory class>"}}}`.
5. Use `Profile` for the globals, the absent globals, the members of the built-ins (`BUILTIN_MEMBERS`), the locales, the date patterns and the harness messages. Do not copy the lists. `reference/profile.json` holds the same data for a harness in JavaScript.

### Run the conformance suite

One Pest test. Each case makes a new runner with the closure; a case with two runs uses the same runner object for both.

```php
use CodeMode\Testing\ConformanceCase;
use CodeMode\Testing\ConformanceCases;

$variants = [
    'websocket' => fn () => (new WorkerdRunnerFactory)->make(['driver' => 'workerd', 'bridge' => 'websocket']),
    'replay' => fn () => (new WorkerdRunnerFactory)->make(['driver' => 'workerd', 'bridge' => 'replay']),
];

$dataset = [];
foreach ($variants as $variant => $make) {
    foreach (ConformanceCases::all() as $case) {
        $dataset["{$variant} / {$case->name}"] = [$variant, $case];
    }
}

it('passes the conformance case', function (string $variant, ConformanceCase $case) use ($variants) {
    expect($case->check($variants[$variant]))->toBe([]);
})->with($dataset);
```

With one variant: `->with(ConformanceCases::dataset())` and `$case->check(fn () => new MyRunner)`. Without Pest: `ConformanceCases::failures(fn () => new MyRunner)` returns the failing cases with their lines.

`check()` compares `RunResult::$json` with `===`, and the error type, message, `noValue`, `toolCalls`, logs, journal, the calls the bridge saw and `durationMs` where the case gives them. A case with `acceptUnsupported` passes with an `unsupported` error (rule 16.4). Every case must pass on every variant of a runner. A case that a runner cannot pass is a finding, not a skip.

The tools of every case are `ConformanceCases::tools()`. The same fakes for node are in `reference/fakes/conformance.mjs`; both give the same value for every input. `echo` returns `(object) $arguments` when the arguments are empty or a list, because PHP turns `{}` and `{"0": ...}` into a list at the top level (rule 5.2). `get_item` finds only an integer id.

## No core dumps

A runner and its helpers must not leave a core dump. A core is a copy of the memory of a process, and that memory can hold the run message and tool results. On a host where `core_pattern` is a pipe (for example systemd-coredump), each core is also stored and reported as a crash. This applies to a runner in production and to every test, script and harness that starts a child process.

How each part does it:

- Interpreter runner: it runs in the host process and must not crash it. A deep value ends the run with a row: `Teardown` frees chains of values (iterator helpers too) in a loop, a tool result is freed one level at a time (`HostValue::release()`), and recursion gives `limit`. It does not change the core settings of the host.
- Process runner and sandbox runner: the engine sets `RLIMIT_CORE` 0 and `PR_SET_DUMPABLE` 0 for itself and for the relay of `--inbox` (`sandbox::no_core()`, see `packages/runner-process`). After the sandbox is in place, SIGSEGV and SIGBUS have their default action, so a fault ends the engine. The sandbox runner starts each container with `--ulimit core=1:1`, so `sh` and `awk` in it make no core either. The host side frees each tool result with `HostValue::release()`.
- workerd runner: the `Sidecar` starts `workerd` with a core limit of 1 byte (`NoCoreDump::command()`), whatever the limit of the host process. The host side frees each tool result with `HostValue::release()`.
- Cloudflare runner: the program runs remotely; there is no local child. The host side is the one of the workerd runner.
- Reference harness: `reference/no-core-dump.mjs` sets `PR_SET_DUMPABLE` 0 through `node:ffi` before the run, so a V8 abort on a full heap makes no core. `ReferenceRunner` also starts node with a core limit of 1 byte, and frees each tool result with `HostValue::release()`.
- Tests and scripts: `CodeMode\NoCoreDump::apply()` sets the soft core limit of the PHP process to 1 byte, and every child inherits it. The `tests/Pest.php` of each package that starts a child calls it: codemode, interpreter, runner-process, runner-sandbox, runner-workerd, runner-cloudflare, laravel, laravel-mcp, and the demo app. laravel-ai starts no child. The corpus and generate scripts call it at the start. `NoCoreDump::command()` starts one child with that limit (`prlimit`, or `ulimit -c 0` without it).
- A fake engine that kills itself on purpose calls `prctl(PR_SET_DUMPABLE, 0)` first.

Why 1 byte: Linux skips a piped core when the limit is exactly 1 byte, so no core file and no crash report come. A limit of 0, or `ulimit -c 1` in sh (512 bytes), stops the core file, but systemd-coredump still starts and logs the crash. `PR_SET_DUMPABLE` 0 also stops both, but an exec sets it back, so it only works inside the process that crashes.

A deep value from the host is also a crash risk in the host. PHP frees nested arrays and chains of objects recursively in C, so a tool result of some 200000 levels crashes PHP when the last reference to it goes. Each runner frees a tool result with `HostValue::release()`: a walk with its own stack that holds each child before it drops the parent. `Json::encode()` throws for a value that is not JSON data with no arguments in the trace, so a trace does not keep the value (with `zend.exception_ignore_args=0`, the PHP default, a trace keeps the arguments of each frame). A host that keeps a deep value itself must free it the same way.

What can still crash: a tool that builds a deep value and stops with a fatal error (for example `memory_limit`) inside its own code. PHP then frees the half-built value at shutdown, before any runner gets it. A chain that PHP keeps outside properties (the bound values of a Closure, a Generator, an `SplObjectStorage`) is not walked.

## The reference harness

`reference/run-node.mjs` runs one program on node 26.13 with `TZ=UTC` and `LANG=en_US.UTF-8`. It re-runs itself with that environment when it differs. It refuses another node version unless `CODEMODE_REFERENCE_ANY_NODE=1`.

```sh
# Tool fakes from an ES module: default export { name: (args) => value }, optional export hidden = ['name'].
node reference/run-node.mjs program.js --tools reference/fakes/conformance.mjs --now-ms 1765411200000 --seed 42
echo 'return 1 + 2' | node reference/run-node.mjs - --tools reference/fakes/conformance.mjs

# Tool calls over stdin and stdout, for a host in another language.
node reference/run-node.mjs program.js --bridge stdio --tool-names get_user,echo --timeout-ms 2000
```

Options: `--timeout-ms`, `--max-tool-calls`, `--max-output-bytes`, `--max-memory-bytes`, `--now-ms`, `--seed`. Output is one line:

```json
{"type":"outcome","ok":true,"json":"3","noValue":false,"error":null,"logs":[],"toolCalls":0,"journal":[],"inputs":{"nowMs":1765411200000,"seed":42},"durationMs":0.4}
```

`error` is `{type, message, line, column}`. `journal` holds `{name, arguments, result}` or `{name, arguments, error}` in call order. Status 2 and a `run-node:` line on stderr mean a fault of the harness or of the command line.

Stdio protocol: the harness writes `{"type":"call","name":"get_user","arguments":{"id":1}}` and reads one line back: `{"ok":true,"json":"<JSON text>"}`, `{"ok":false,"message":"..."}` or `{"abort":true}`. Then it writes the outcome line.

In PHP, `CodeMode\Testing\ReferenceRunner` is the harness as a `CodeRunner` over that protocol, with any `ToolBridge`. `vendor/bin/codemode-reference-check` runs every case on it and fails when a case and the reference disagree (rule 16.6). Run it after each change to a case.

How the harness works: the program runs in a `node:vm` context without contextify, in a worker thread. The host side (tool queue, journal, logs, caps, deadline) is the main thread; it stops the worker to end a run. Form 2 is found with acorn (vendored in `reference/vendor/acorn`, MIT). It is a measuring harness, not a sandbox.

## Traps for a harness (found by the check of version 1)

Each of these gave a wrong reference outcome once. A runner harness must avoid them too.

- Do not `await` the program promise. `await` reads `Promise.prototype.constructor`, and the program can replace it and `then`. Call the intrinsic `then` that the harness took before the run, on the promise, after you give the promise an own `constructor` of `undefined` (rule 12.5).
- `new Date(object)` with one argument that is not a `Date` turns the object into a primitive (`Symbol.toPrimitive`, then `valueOf`, then `toString`) and parses a string result. Check that string as a date text (rule 13.7).
- `JSON.stringify` writes a lone surrogate as the six characters `\udXXX`. Replace that escape with U+FFFD in the result, the arguments, the JSON parts of a log line and an `Uncaught <JSON>` message (rule 5.6).
- A plain object with a `toJSON` method can stringify to a number, a list or nothing. Check the JSON text of the arguments, not only the object (rule 4.3).
- A host name with a character outside ASCII becomes one `_` per character, not per byte (rule 14.20). Use `ToolNames`.

- The result is serialized when the run ends, and a `toJSON` of the result is program code: keep its log lines, let an absent global or a date text end the run with `unsupported`, and do not send a tool call that it makes (rule 6.3). Serialize first, then mark the run as ended.
- Know a stack overflow by `Error.isError(e) && e.name === 'RangeError'` and the V8 text, not by `instanceof RangeError` of another realm (rule 7.4).
- `Date.prototype.toTemporalInstant` reaches `Temporal`. Make it an accessor that ends the run, as for an absent global (rule 13.4).
- Harness functions (tools, `console`, the pinned `Date`, `Math.random`) show their source in `Function.prototype.toString` and in a `DataCloneError` message, and harness frames show a host path in a stack. The reference gives `function <name>() { [native code] }` and the file name `harness.js`. Rule 1.5 does not compare these texts.

## Hand-written expectations (rule 16.6)

node cannot give these parts. They are written by hand and the reference passes them too:

- time: `infinite-loop-hits-limit` (durationMs), `slow-tool-counts-in-timeout`, `no-call-after-deadline`, `never-settled-promise` (durationMs);
- memory: `memory-cap`;
- the PHP side: `bridge-host-exception-propagates`, `bridge-abort-stops-run`, `bridge-value-not-json-throws`, `bridge-value-object-throws` (run() throws), `inputs-reported` and `no-state-between-runs` (two runs), the `stdClass` check of `empty-object-round-trip`;
- the `unsupported` alternative of `intl-zones`.

## Texts that SPEC.md does not fix

`Profile::MESSAGES` holds every text that the harness writes. The contract fixes those of rules 4.3, 6.1a, 6.5, 13.5, 13.7 and the limit texts (rule 7.7). The others (locale, code from strings, modules, a result that is not JSON, `icuDiffers` of rule 13.9) are the reference texts. Conformance does not compare them; a runner should use them.

## Tests

```sh
composer install
vendor/bin/pest                       # unit tests and the reference on every case (needs node 26.13)
php bin/codemode-reference-check      # the same check of the cases, on the command line (vendor/bin/ in a package that requires the core)
```
