# Code mode contract, version 1

Status: version 1. It replaces version 0. `CHANGES.md` lists each change with its decision id.

Words: "must" is a rule. "may" is a choice. A tag such as (D20) names the decision in `CHANGES.md`.

## 1. Scope

1.1 This contract binds three parties: the core package `codemode/codemode`, every runner, and every host package (section 14).
1.2 A runner follows sections 2 to 13. A host package follows sections 2, 14 and 15.
1.3 The reference for a program's outcome is `packages/codemode/reference/run-node.mjs` on node 26.13 (ICU 78.3, tz data 2026e), run with `TZ=UTC`, `LANG=en_US.UTF-8` and no `LC_ALL` (section 16). CI pins this node version. A change of the node version is a change of the contract. (D04)
1.4 For each program, a runner gives the reference outcome, or it fails the run with `unsupported`. A runner never gives a different value. The reference outcome is itself `unsupported` for each date text, locale and option set that rules 13.7 and 13.9 refuse; there every runner gives `unsupported`. A `limit` for time (rule 8.2), for memory (rule 8.6) or for an internal cap (rule 8.8) depends on the machine and the engine: where the runner or the reference ends a run with one of these, the two outcomes are not compared, but the tool calls and log lines of the run that stopped are a prefix of those of the other run. The limits of rules 5.5, 8.4 and 8.5 are compared. (D04)
1.5 These parts of an outcome are not compared with the reference, also where the program reads them as a value: the `message` and `stack` text of an error that the engine throws; whether and at which call depth a stack overflow occurs, also inside `JSON.stringify`, `JSON.parse` and the RegExp compiler; the `Function.prototype.toString` text of a function that the program did not write (a built-in or a tools function); a value read from a stack (`Error.prepareStackTrace`, CallSite); `RunError::$line` and `$column`; `durationMs` and `stats`. A conformance case does not depend on them. (D04)

## 2. Core package (PHP)

2.1 Package `codemode/codemode`, namespace `CodeMode\`, `php: ^8.2`. It has no other dependency. Each class is in its own file under PSR-4. (D01, D61)
2.2 `CodeMode\Contract::VERSION` is `1`. From package 0.2.0 a runner package requires `codemode/codemode: ^0.2`. The first release of each package was 0.1.0, for contract 1 (rule 15.4). (D01, D63, D68)

2.3 Interfaces, in `CodeMode\Contracts`:

```php
interface CodeRunner
{
    /** @throws RunnerUnavailable, RunAborted, or a Throwable from the bridge (rule 4.8) */
    public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null): RunResult;
}

interface ToolBridge
{
    /** @return list<ToolDefinition> */
    public function definitions(): array;

    /** @throws ToolCallFailed, RunAborted */
    public function call(string $name, array $arguments): mixed;
}

interface RunnerFactory
{
    public function make(array $config): CodeRunner;
}

interface Closeable
{
    public function close(): void;
}
```

2.4 Value classes (all `final readonly`):

| Class | Fields | Rules |
|---|---|---|
| `ToolDefinition` | `name`, `description`, `inputSchema`, `outputSchema` | Rule 4.9 for the name. |
| `Limits` | `timeoutMs = 10000`, `maxToolCalls = 50`, `maxOutputBytes = 65536`, `maxMemoryBytes = 67108864` | Each value is an integer of 1 or more; `timeoutMs` is 100 or more. Else the constructor throws `InvalidArgumentException`. `Limits::fromArray()` reads `timeout_ms`, `max_tool_calls`, `max_output_bytes`, `max_memory_bytes`; it accepts an int or a string of digits. (D31) |
| `RunInputs` | `?int nowMs`, `?int seed` | `seed` is 0 to 4294967295, else `InvalidArgumentException`. (D02) |
| `RunError` | `ErrorType type`, `string message`, `?int line`, `?int column` | Section 7. |
| `RunResult` | `ok`, `value`, `json`, `noValue`, `logs`, `error`, `toolCalls`, `durationMs`, `stats`, `inputs` | Rules 2.5 to 2.8. |

2.5 `RunResult::$json` is the exact JSON text of the result. It is `"null"` for a run that returned no value. It is null for a failed run. `RunResult::$value` is `$json` decoded by `Json::decodeValue()` (rule 5.4).
2.6 `RunResult::$noValue` is true only when the program's result is `undefined`. (D10)
2.7 `RunResult::$inputs` is a `RunInputs` with both values set: the values that the run used (rule 9.3). (D02)
2.8 `RunResult::$stats` is `array<string, int|float>`. A runner sets only keys that it measures. Reserved keys: `startMs` (runner start, not in `durationMs`), `memoryPeakBytes`, `dynamicWorkers` (Cloudflare loads). The contract has no money field. A value that is not a number throws `InvalidArgumentException`. (D66)

2.9 Enums, in `CodeMode`:

```php
enum ErrorType: string   { case Syntax = 'syntax'; case Unsupported = 'unsupported'; case Runtime = 'runtime'; case Tool = 'tool'; case Limit = 'limit'; }
enum RunnerFault: string { case NotInstalled = 'not_installed'; case Misconfigured = 'misconfigured'; case Unreachable = 'unreachable'; case Auth = 'auth'; case Capacity = 'capacity'; case Lost = 'lost'; }
```

2.10 Exceptions, in `CodeMode\Exceptions`:

| Exception | Thrown by | Meaning |
|---|---|---|
| `ToolCallFailed` | a bridge | One tool call failed. The program sees a rejected promise. |
| `RunAborted` | a bridge | The host stops the run (for example a user stop). The runner throws it again from `run()`. (D26) |
| `RunnerUnavailable` | a runner | A runner fault. Fields `public readonly RunnerFault $reason`, `public readonly int $toolCalls`. The message names the runner and the reason; the previous exception is the cause. (D43) |

2.11 Helpers in the core. Runners and hosts use them and keep no copy. (D08)

| Class | Job |
|---|---|
| `CodeMode\Json` | `decodeArguments()` and `decodeValue()` (rules 5.2, 5.4). `encode()` for bridge values (rule 5.3). `encode()` first walks the value without recursion: a value deeper than 500 levels gives an array text of 501 levels, so the engine gives `limit` (rule 5.5); a value that is not JSON data throws `InvalidArgumentException`. |
| `CodeMode\Profile` | `GLOBALS`, `ABSENT_GLOBALS` and `BUILTIN_MEMBERS` (rules 13.4, 13.5), `DATE_PATTERNS` (rule 13.7), `LOCALES` (rule 13.9), `MESSAGES` (rule 7.7). |
| `CodeMode\Source\SourceNormalizer` | Removes one Markdown fence and reports the line offset (rule 14.15). It has no parser. |
| `CodeMode\Tools\ToolNames` | Maps host tool names to program names (rule 14.20). |
| `CodeMode\Tools\Signatures` | Writes TypeScript signatures from the schemas (rule 14.33). |
| `CodeMode\Tools\ToolResult` | Turns a tool result into a value (rule 14.21). |
| `CodeMode\Testing\*` | `ConformanceCases`, `ConformanceCase`, `FakeBridge` (section 16). |

## 3. Program source

3.1 The language is JavaScript, profile version 1 (section 13).
3.2 Every program runs in strict mode. Sloppy-only syntax (`with`, legacy octal literals, `delete` of a name, duplicate parameter names) is a `syntax` error. An assignment to an undeclared name is a catchable `ReferenceError`. `this` at the top level is `undefined`. (D06)
3.3 Form 1: the body of an async function. `await` and `return` are valid at the top level. (D05)
3.4 Form 2: the runner works on tokens and ignores whitespace and comments everywhere. It removes one `;` token at the end, then one pair of parentheses that encloses all other tokens. If the rest is one async arrow function or one anonymous async function expression, and it has no parameters, the source is form 2. The runner calls it with no arguments and awaits it. Every other source is form 1. (D05)
3.5 A named `async function f() {}` alone is form 1. It declares a function and returns no value. (D05)
3.6 The runner does not remove a Markdown fence. The host does that before the run (rule 14.15).
3.7 `RunError::$line` and `$column` are 1-based positions in the source that the runner received. An error at the end of the input is on the last line, at the column after its last character. (D07)
3.8 `import`, `export`, `import()`, `import.meta` and `require` end the run with `unsupported` (rule 7.3). (D19)

## 4. Tools in a program

4.1 The global `tools` is a frozen object with a null prototype. It is a non-writable, non-enumerable, non-configurable property of `globalThis`: an assignment to it or a `delete` of it throws a `TypeError`. Its own properties are exactly the names of `ToolBridge::definitions()` for this run. Each is a function. (D20)
4.2 A tool function takes nothing or one plain object. A plain object has the prototype `Object.prototype` or `null`. Nothing or `undefined` means `{}`. Arguments after the first are ignored. (D22)
4.3 Any other argument (a number, string, boolean, array, `null`, `Date`, `Map`, or another object) throws a catchable `TypeError` at the call site with the message `tools.<name>() takes one object, got <kind>. Call it as tools.<name>({ ... }).` `<kind>` is `typeof` for a primitive, `array`, `null`, else the constructor name, else `object`. When `JSON.stringify` of a plain object gives a value that is not a JSON object (a `toJSON` method), the call throws the same `TypeError` with `<kind>` of that value (`undefined` when it gives nothing). When `JSON.stringify` throws (a cycle), the call throws that error. The bridge is not called. The call is not counted. (D22)
4.4 A call of a name that is not a property of `tools` is a catchable `TypeError`. Its message is the engine's text (V8: `tools.<name> is not a function`; QuickJS: `not a function`). The bridge is not called. The call is not counted. (D20)
4.5 A tool call returns a promise. It resolves with the value from `ToolBridge::call()`. When the bridge throws `ToolCallFailed`, the promise rejects with an `Error` whose `message` is the `ToolCallFailed` message. The program sees the whole message; only `RunError::$message` is cut (rule 7.8).
4.6 The runner calls `ToolBridge::call()` one call at a time, in the order in which the program made the calls. The journal is that order. For one `Promise.all` wave, results resolve in call order. (D27)
4.7 `RunResult::$toolCalls` is the number of calls that the runner passed to `ToolBridge::call()`, whatever the outcome. A call that the host bridge refuses (rules 14.18, 14.19) counts. A call that rule 4.3 or 4.4 stops at the call site never reaches the bridge and does not count. (D33)
4.8 When `ToolBridge::call()` throws `RunAborted`, the runner stops the program, sends no more calls, and throws `RunAborted` from `run()`. When it throws any other Throwable that is not `ToolCallFailed`, the runner does the same and throws that Throwable from `run()`. Neither is a program error. The program cannot catch either. (D25, D26)
4.9 `ToolDefinition::$name` matches `^[A-Za-z_$][A-Za-z0-9_$]*$`. It is not a reserved word (`Profile::RESERVED_WORDS`) and not `__proto__`. Else the constructor throws `InvalidArgumentException`. (D21)

## 5. Values that cross the bridge

5.1 A value crosses as JSON data. Inside the top-level argument object, values follow `JSON.stringify`: `undefined` and functions are dropped, a `Date` becomes its ISO text, a `Map` or `Set` becomes `{}`.
5.2 The runner passes arguments to `ToolBridge::call()` as a PHP array. At its top level PHP makes the keys `"0"`, `"1"`, ... integer keys, so `{}` is `[]` and `{"0":"a"}` is `["a"]`; a bridge that returns its arguments as a value returns `(object) $arguments` when the array is empty or a list. Inside it, a JSON object is an associative array, except two kinds, which are `stdClass`: an empty object, and an object whose keys are `"0"`, `"1"`, ... in order. A JSON array is a list. `Json::decodeArguments()` does this. (D23)
5.3 A bridge returns null, bool, int, float, string, an array or `stdClass`. A PHP array with the keys 0 to n-1 in order is a JavaScript array; `[]` is an empty array. Any other PHP array is an object. `stdClass` is an object. Any other value (`NAN`, `INF`, a resource, an object other than `stdClass`, a cycle of objects) is a fault of the bridge: `Json::encode()` throws `InvalidArgumentException`, and the runner stops the program and throws it from `run()`, as for a Throwable in rule 4.8. The program cannot catch it. (D23, D25)
5.4 `RunResult::$value` has the shape of rule 5.2. `Json::decodeValue()` does this. A big integer decodes to a float, as `JSON.parse` does. (D23)
5.5 A value that crosses the bridge, the result and each log line may nest at most 500 levels. A value at level 501 ends the run with `limit`. Hosts decode with the default depth of 512. (D18)
5.6 A lone surrogate in a value that goes to the host (arguments, result, log line, error message) becomes U+FFFD. This includes the escape `\udXXX` that `JSON.stringify` writes for it. Inside the program, strings keep it. (D17)

## 6. End of a run

6.1 The run ends when the top-level promise has settled, no tool call is in flight, and the job queue is empty. (D28)
6.1a When the job queue is empty, no tool call is in flight, and the top-level promise is still pending, nothing can settle it. The run ends at once with `runtime` and the message `The program never finished: a promise is never settled.` It does not wait for `timeoutMs`. (Node also ends such a module at once.) (D74)
6.2 A tool call that the program made before the end runs and counts, also when no code awaits it. Its continuations run. They may make more calls, within `maxToolCalls`. (D28)
6.3 The result is the settled value of the top-level promise. `undefined` gives `ok` true, `json` `"null"` and `noValue` true. An explicit `null` gives `noValue` false. The runner serializes the result when the run ends (rule 6.1), not when the top-level promise settles. Code that runs during this serialization (`toJSON`) is part of the program: its log lines are kept and count against `maxOutputBytes`, and an `unsupported` or `limit` error ends the run as in rule 7.3. A tool call during it is not sent and not counted; it returns a promise that never settles. (D10)
6.4 A result for which `JSON.stringify` gives `undefined` (a function, a symbol, `toJSON` that returns `undefined`) or throws (a cycle, a BigInt) is a `runtime` error. (D10)
6.5 If a rejected promise has no handler when the run ends, the run fails and the program's result is dropped. The type is `tool` when the reason is the error of a tool rejection (rule 4.5), else `runtime`. The message is `Unhandled rejection: ` and then the text of rule 7.6. (D29)
6.6 An uncaught throw from the program has the type `tool` when the thrown value is the error of a tool rejection, else `runtime`.
6.7 When more than one of these holds at the end of a run, the first that applies decides: an uncaught throw (6.6); the first unhandled rejection (6.5); a top-level promise that never settles (6.1a); the checks of the result (6.4, 5.5, 8.5).

## 7. Program errors

7.1 A fault in the program does not throw from `run()`. The runner returns a `RunResult` with `ok` false and a `RunError`.

| Type | When |
|---|---|
| `syntax` | The source does not parse, or uses sloppy-only syntax (rule 3.2). |
| `unsupported` | The program uses a construct or a global outside the profile (section 13). The message names it. |
| `runtime` | The program throws and does not catch, for example a `TypeError`. |
| `tool` | A tool call fails and the program does not catch the error (rules 6.5, 6.6). |
| `limit` | A limit of section 8 is reached. The message names the limit. |

7.2 Errors of type `syntax`, `runtime` and `tool` are JavaScript errors. The program can catch them, except where rule 7.3 says otherwise.
7.3 An error of type `limit` or `unsupported` ends the run. From that point the runner sends no tool call and keeps no log line, and the run result is that error, also when the program catches it. Catch or finally code may run before the engine stops, but it has no effect that the host can see. A runner may find an `unsupported` construct before the program starts; then `logs` is empty and `toolCalls` is 0. (D11, D12)
7.4 Exception to rule 7.3: a stack overflow, and on V8 a `RangeError` for an invalid string or array length, are engine errors. On an engine that throws them as JavaScript errors, the program may catch them. If the program does not catch them, the run fails with `limit`. Other engines map the error of the same operation (for example `new Array(-1)`) to the same outcome. The reference knows these errors by the name `RangeError` and the V8 text, so a `RangeError` with that text that the program throws itself also gives `limit`. (D12, D38)
7.5 For the tool-call limit, rule 8.4 says which queued calls still run.
7.6 Message of a thrown value. An `Error` is a value for which `Error.isError` is true; on an engine without `Error.isError` the harness uses its own brand check. For an `Error`, with N = `String(e.name)` and M = `String(e.message)`: `N: M`; `N` alone when M is empty; `M` alone when N is empty. The harness reads the two properties and does not call `toString`. For another value, `Uncaught ` and then `JSON.stringify` of the value, or `String(value)` when JSON gives `undefined` or throws. For a `tool` error, the `ToolCallFailed` text as it is. When reading `name` or `message` throws, the value counts as another value. When `String(value)` throws too, the text is that of `Object.prototype.toString`. (D30)
7.7 The message has no position and no advice. The position goes in `line` and `column`. Advice is the host's (rule 14.27). Messages that the harness writes (rules 4.3, 6.1a, 13.5, 13.7 and the limit texts of `Profile::MESSAGES`) are fixed by this contract and may hold advice. (D30)
7.8 The message is cut to 4096 bytes on a UTF-8 character boundary. (D30)

## 8. Limits

8.1 `Limits` holds the caps of one run (rule 2.4). The contract has no step limit. A runner may count steps as its own setting; reaching it is `limit`. (D31)
8.2 `timeoutMs` is wall time from the program start to the end of the run (rule 6.1). Tool time and the job-queue drain are in it. Runner start is not: process spawn, connect, sandbox start, Worker load. The program start is the engine's `ready` message (process, sandbox) or the loader's `started` message (workerd, Cloudflare). In the replay bridge, only the load of the first round is runner start; later loads count in `timeoutMs`. `RunResult::$durationMs` is the same span. (D34)
8.3 No tool call starts after the deadline. A tool that runs past the deadline is not stopped; the run ends with `limit` when it returns. A busy program makes `run()` return `limit` no later than `timeoutMs + 1000` ms after the program start. (D34, D35)
8.4 The runner counts a call when the program makes it. When the program makes call number `maxToolCalls + 1`, the runner stops the program and never sends that call. It sends the calls that are already queued and within the cap, one at a time, and then ends the run with `limit`. The program gets no more results. (D33)
8.5 `maxOutputBytes` counts the UTF-8 bytes of the result JSON, plus each log line, plus 1 byte for each line. When the sum passes the cap, the run fails with `limit`. The error message is not counted. When a log line passes the cap, `RunResult::$logs` holds the lines before it; that line is dropped. When the result passes the cap, the log lines stay. (D36)
8.6 A runner enforces `maxMemoryBytes`, or the fixed cap of its engine when the engine cannot take a value. Use past the cap ends the run with `limit`, never `RunnerUnavailable`. The runner's README states a fixed cap. The cap counts all memory of the program, `ArrayBuffer` contents included. A runner in the host process caps a run at the lower of `maxMemoryBytes` and the memory that the host process has left (PHP `memory_limit` minus the memory in use minus a reserve for the host); the limit message names the cap in use. (D37)
8.7 Every runner supports at least 1000 nested calls of a plain function and 500 of an async function. Past its own cap, rule 7.4 applies. (D38)
8.8 When a program reaches any other cap inside the runner (waiting async functions, line size, steps), the run fails with `limit` and the message names the cap. It is never `runtime` and never `RunnerUnavailable`. (D39)
8.9 Every runner accepts a source of at least 65536 bytes. (D40)

## 9. Program inputs

9.1 When `nowMs` is set, every source of the current time gives `nowMs` for the whole run, also after an `await`: `Date.now()`, `new Date()`, `Date()` called as a function, the `Date` constructor reached through `new Date().constructor`, and `Intl.DateTimeFormat.prototype.format()` and `formatToParts()` with no date. (D02)
9.2 When `seed` is set, `Math.random()` is xorshift32. The state is the seed; a state of 0 becomes `0x2545F491`. Each call does `x ^= x << 13; x ^= x >>> 17; x ^= x << 5` on 32 bits and returns `x / 2^32` with x unsigned. Seed 42 gives `0.002643892541527748`, `0.660311977379024`, `0.11095708678476512`. (D02)
9.3 Before the program starts, the PHP side of the runner replaces a null input: `nowMs` with the host clock in milliseconds, `seed` with `random_int(1, 4294967295)`. It sends both values to the engine in every run. So the program clock never moves during a run. In the replay bridge, every round of one run sends the same `nowMs` and `seed`. `RunResult::$inputs` holds the values that were sent. (D02)
9.4 The time zone of the program is UTC on every runner. Local-time `Date` methods work in UTC. The default `Intl` time zone is UTC. `toString()` and `toTimeString()` end with `GMT+0000 (Coordinated Universal Time)`. (D03)
9.5 `input` is one frozen JSON value for the run, a global that is not writable, enumerable or configurable. The host passes it as the last argument of `CodeRunner::run()`. Null, and a run that passes none, is JSON null. Assigning to `input` or to a property of it throws `TypeError`. A value that is not JSON data throws `InvalidArgumentException` from `run()`. A value nested more than 500 levels ends the run with `limit` and the message of `limitDepth`, before the program starts. `RunResult` does not echo the value. (D68)

## 10. Logs

10.1 `console.log`, `info`, `debug`, `warn` and `error` each add one string to `RunResult::$logs`, in call order, with no level prefix. `console` has no other method. (D41)
10.2 The arguments are joined with one space. A string is as it is. A number, boolean, bigint or symbol is `String(v)` (`NaN` gives `NaN`). `undefined` gives `undefined`. A function gives `[Function]`. An `Error` gives the `Error` text of rule 7.6. Another value gives `JSON.stringify(v)`, or `String(v)` when that throws or gives `undefined`, or the text of `Object.prototype.toString` when `String(v)` throws too. A console call never throws. (D41)
10.3 `RunResult::$logs` holds the lines also for a failed run, up to the failure. After a `limit` or `unsupported` error, no later line is kept (rule 7.3). For the output cap, rule 8.5 says which lines stay. (D42)
10.4 Log lines count against `maxOutputBytes` (rule 8.5).

## 11. Runner faults

11.1 A fault of the runner itself throws `RunnerUnavailable` with a `RunnerFault`. It is never a `RunResult`. (D43)

| Reason | When |
|---|---|
| `not_installed` | The binary, image or package is missing. |
| `misconfigured` | A config value is wrong, the remote half has another protocol version (rule 12.4), or the host process cannot run the program here (rule 12.14). |
| `unreachable` | The runner does not answer, or its start passes its start timeout. |
| `auth` | The runner refuses the credentials. |
| `capacity` | The runner refuses the run for load: a full loader, a refused start, a daily cap. |
| `lost` | The engine or the connection is lost after the program started. |

11.2 `RunnerUnavailable::$toolCalls` is the count of rule 4.7. It is 0 before the program starts. (D43)
11.3 When the engine dies or the connection is lost after the program started, the runner reports `limit` only when it can tie the loss to a limit of this run (this run's memory, this run's deadline). Any other loss, also a kill or restart that another run caused, is `RunnerUnavailable(lost)`. (D44)
11.4 A runner may retry a start fault once, after 20 to 50 ms, only before the program started. It never retries after a tool call was sent. (D45)
11.5 The text that the model sees is the host's (rule 14.26). The runner's message is for the log.

## 12. Runner rules

12.1 A runner object may serve many runs. It carries no program state from one run to the next: no global, no change to a built-in, no file, no process. (D52)
12.2 The Cloudflare runner loads a new Dynamic Worker for each run. It never reuses an isolate for a second run. (D52)
12.3 The sandbox runner starts a new sandbox for each run. Contract 1 has no kept sandbox. (D52)
12.4 Before the program starts, a runner checks the protocol version of its remote half: the engine `ready` message, the loader `started` message, the sandbox image label. A mismatch throws `RunnerUnavailable(misconfigured)`; the message names the command that updates it. Contract 1 is process protocol 3 and loader protocol `loader-5/harness-5`. Protocol 3 adds the `input` field of rule 9.5. (D67, D68)
12.5 The runner takes the result, the error type, the error message, `toolCalls` and the logs from state that the program cannot reach. The harness keeps its own references to every built-in that it uses, taken before the program runs. No secret of the runner (run token, bearer token, URL) is readable from the program. (D73)
12.6 When `run()` ends early (`RunAborted`, a Throwable from the bridge, the deadline), the runner stops the program at the remote half: it kills the process, sends the cancel message, or stops the sandbox. (D26)
12.7 The process runner and the sandbox runner use the Rust engine `codemode-engine`. The stock `qjs` and Deno engines are not runners of contract 1. (D68)
12.8 The process runner sends `maxStackBytes: 2097152` in the run message. (D38)
12.9 The workerd and Cloudflare `bridge` setting takes `websocket` (default) or `replay`. On Cloudflare, `replay` is the Durable Object path. (D64)
12.10 The Cloudflare runner maps "Too many dynamic workers" and a full loader to `RunnerUnavailable(capacity)`, after the one retry of rule 11.4. It does not retry a start that the daily cap of rule 12.11 refused: the loader's `fault` message has reason `capacity` and a message that starts with `The daily cap of `, so a refused run adds 1 to the day's count, not 2. (D45)
12.11 The Cloudflare loader adds 1 to the count of the UTC day for each Dynamic Worker start, a refused start too; it reserves no counts ahead. A start may begin before its count is stored, so real starts can pass the cap; the runner README states this bound. `/health` with the token gives the day, the count and the cap. The README also gives the measured cost of the cap check against a target of 5 ms on the median run, from the time of the cap check that the loader reports with each start (`capMs` of the `started` message) over the runs of the hosted test suite, the corpus or `bench/cap-check.php`. It is not measured with a load test. This target is not a conformance rule. (D65)
12.12 The Cloudflare runner rejects a `max_memory_bytes` above 134217728 (128 MiB) as `misconfigured`: the platform cap is 128 MB per isolate. Its README says that after a `limit` for CPU the isolate can use CPU for about 2.5 s more, and that this time is billed. (D35, D37)
12.13 Keys of a runner block. Every block has `driver` and `start_timeout_ms` (the start bound of rule 8.2; a pass is `RunnerUnavailable(unreachable)`). The runner README states the default of `start_timeout_ms`. It bounds one start attempt: with the retry of rule 11.4, a start fault comes at most 2 × `start_timeout_ms` + 50 ms after the call of `run()`. A block may also have the keys of its own runner, which the runner README lists (`max_steps` of the interpreter runner; `binary` of the process runner; `url`, `token` and `bridge` of the workerd and Cloudflare runners; `worker` of the Cloudflare runner, the Worker name (`CODEMODE_CLOUDFLARE_WORKER`) that a fault text puts in the deploy command when the URL names no Worker, `null` for not set; `bwrap` of the workerd runner, the setting of `codemode:start` (`null` for not set, or a boolean setting of rule 14.6), which the runner does not use; `provider`, `image` and `bridge` of the sandbox runner). The workerd and Cloudflare blocks also have `keep_connection`, a boolean setting of rule 14.6. When it is true, the runner object keeps its connection and its WebSocket to the loader for the next run in the same PHP process, and `close()` (rule 14.12) drops them. A kept connection carries no program state (rule 12.1 still holds). Default: true for workerd (a local socket, nothing to bill); false for Cloudflare, because it is not measured whether an idle kept WebSocket is billed (demo F5 measured a median run of 90 ms kept and 170 ms not kept). The keys `grace_ms`, `connect_timeout_ms`, `mode`, `engine` and `lifetime` are removed: `start_timeout_ms` bounds the connect, and rule 8.3 fixes the grace at 1000 ms. A factory of this project refuses an unknown key in its block (rule 14.6). (D75)
12.14 The interpreter runner runs an async call with `await` in a PHP fiber. PHP before 8.4 cannot switch fibers inside a destructor, and Laravel's `sync` queue driver runs a job there (`PendingDispatch::__destruct`). There, for a program with `await` anywhere, the interpreter runner throws `RunnerUnavailable(misconfigured)` before the program starts, never a program error; a `syntax` or `unsupported` error that it finds before the start comes first. The message names the PHP version, the destructor context and the ways out (PHP 8.4 or later, a queue worker in place of `sync`, another runner). A program without `await` runs.

## 13. JavaScript profile version 1

13.1 Rule 1.4 applies to every construct: a runner gives the reference outcome or `unsupported`.

13.2 In the profile. Every runner must support these:

- Declarations: `const`, `let`, `var`, function declarations and expressions, arrow functions, default and rest parameters, closures.
- Async: `async` functions, `await`, `Promise.all`, `Promise.allSettled`, `Promise.race`, `Promise.any`, `Promise.resolve`, `Promise.reject`, `.then`, `.catch`, `.finally`.
- Control flow: `if`, `else`, `switch`, `for`, `for...of`, `for...in`, `while`, `do...while`, `break`, `continue`, labeled statements with `break label` and `continue label` (D13), `return`, `throw`, `try`, `catch`, `finally`, ternary.
- Operators: arithmetic, comparison, logical, `??`, `?.`, `typeof`, `in`, `instanceof`, `delete` of a property, spread, comma, assignment operators, `++`, `--`.
- Literals: numbers, strings, template literals, booleans, `null`, `undefined`, arrays, objects (shorthand, computed keys, spread), regular expression literals.
- Destructuring: arrays and objects, in declarations, parameters and assignments, with defaults and rest.
- Built-ins: `Array`, `Object`, `String`, `Number`, `Boolean`, `Math`, `JSON`, `Map`, `Set`, `Date` (rules 9.4, 13.7), `RegExp` (common syntax), `Error` and its standard subclasses, `Promise`, `Function` (no code from strings, rule 13.6), `console`, `parseInt`, `parseFloat`, `isNaN`, `isFinite`, `structuredClone`, `globalThis`, `Intl.DateTimeFormat` (rule 13.9).

13.3 Outside the profile. A runner may support these only where its outcome equals the reference; else they are `unsupported`: `class`, generators, `yield`, `for await`, async iterators, getters, setters, `Symbol`, `Proxy`, `Reflect`, `WeakMap`, `WeakSet`, `WeakRef`, tagged templates, `BigInt`, typed arrays.

13.4 Globals. `Profile::GLOBALS` is the list of own global names of a node 26 `vm.createContext({})` context, minus `Profile::ABSENT_GLOBALS`, plus `structuredClone`, `tools` and `console`. Each runner deletes every other own global of its engine (for example `InternalError`). A read of a deleted name is a catchable `ReferenceError`, and `typeof` gives `"undefined"`, as in the reference. For each name in `Profile::GLOBALS` that the engine does not have (for example `DisposableStack` or `Float16Array` on QuickJS), the runner defines an accessor as in rule 13.5: any access, `typeof` included, ends the run with `unsupported` and the message `<name> is not available in this runtime.` So `Object.getOwnPropertyNames(globalThis)` gives the same list on every runner. The same holds one level down. `Profile::BUILTIN_MEMBERS` lists the own property names (string keys) of each built-in of `Profile::GLOBALS` that is a function or an object, of its `prototype`, and of each `Intl` constructor and its `prototype`, as node 26 has them. A runner deletes every other own property name of these objects (for example `Math.sumPrecise` or `Intl.v8BreakIterator` where node 26 lacks them). For a listed name that the engine does not have, it defines an accessor as in rule 13.5, with the message `<owner>.<name> is not available in this runtime.` (for example `Iterator.prototype.drop is not available in this runtime.`). `Date.prototype.toTemporalInstant` counts as the absent global `Temporal`: on every runner it is an accessor that ends the run with `unsupported` and the message of rule 13.5 for `Temporal`. (D11)

13.5 Absent globals. `Profile::ABSENT_GLOBALS` holds the names that give I/O, time, randomness or code: `fetch`, `setTimeout`, `setInterval`, `setImmediate`, `clearTimeout`, `clearInterval`, `queueMicrotask`, `process`, `require`, `module`, `Buffer`, `crypto`, `performance`, `Temporal`, `navigator`, `scheduler`, `URL`, `URLSearchParams`, `TextEncoder`, `TextDecoder`, `atob`, `btoa`, `AbortController`, `AbortSignal`, `Request`, `Response`, `Headers`, `WebSocket`, `WebAssembly`, `SharedArrayBuffer`, `Atomics`, `eval`, `Deno`, `Bun`. Each runner defines an accessor for each name on `globalThis`. Any access, `typeof` included, ends the run with `unsupported` under rule 7.3. The message is `<name> is not available in this runtime.`, with advice where one exists (for `crypto`: "Use Math.random()."). (D11)

13.6 Code from strings (`Function("...")`, `new Function(...)`, `.constructor("...")` on any function, `eval`) ends the run with `unsupported` under rule 7.3. The global `Function` stays, so `x instanceof Function` works. (D11)

13.7 Date strings. `Date.parse` and `new Date(value)` with one argument accept the forms below (the patterns of `Profile::DATE_PATTERNS`). For one argument that is not a `Date`, the runner applies ToPrimitive once, as the `Date` constructor does; a string result is a date text. Accepted: the ECMAScript date-time string format with 1 to 9 fraction digits (digits after the third are dropped); the offset as `Z`, `±HH:mm` or `±HHmm`; the same forms with a space in place of `T`; the RFC 2822 form `Day, D Mon YYYY HH:mm:ss` with a day of one or two digits (RFC 5322), a four-digit year and `±HHmm` or `GMT` (the output of `toUTCString`, PHP `DATE_RFC2822` and `DATE_RFC7231`); and the output of `toString`. For a string in an accepted form, the value is the node 26 value (`"2026-02-30"` gives 2026-03-02). A string with no ASCII digit (`""`, `"undefined"`, `"now"`) is not a date: the value is NaN (Invalid Date) on every runner, without a parse (pattern `noDigit`). Any other string ends the run with `unsupported` under rule 7.3, with the message `new Date("<first 40 code points>"): this date text is not supported. Use ISO 8601, for example 2026-11-29T13:05:00Z, or Date.UTC().` (D15)

13.8 Strings are UTF-16, as in node. `length`, indexes, `slice`, `charAt` and `charCodeAt` count UTF-16 code units. (D16)

13.9 Intl and locale methods. (D14)

- In the profile: `Intl.DateTimeFormat` (`format`, `formatToParts`, `resolvedOptions`), `Date.prototype.toLocaleString`, `toLocaleDateString`, `toLocaleTimeString`, `Number.prototype.toLocaleString` with `minimumFractionDigits` and `maximumFractionDigits`, and `String.prototype.localeCompare` with no options, when both strings hold only characters U+0020 to U+007E. (`localeCompare` is in 15.5 % of the corpus programs, mostly in sort comparators.)
- Locales (`Profile::LOCALES`): `en-US`, `en-GB`, `en-CA`, `en`, in any case. No locale means `en-US`; the reference sets `LANG` so that node agrees (rule 1.3). Any other locale is `unsupported` on every runner under rule 7.3, because engine ICU versions differ. Every API that takes a locale checks each locale of a list, `supportedLocalesOf` too. `Intl.getCanonicalLocales` and `Intl.Locale` do not check the locale: they take any tag and give the node 26 value or `unsupported`.
- Time zones: UTC on every runner. Another IANA zone gives the node 26 text or `unsupported`. A runner that claims a zone proves it with its own test, with the node 26 text and no `unsupported`: the process engine claims `America/Toronto`, `America/New_York`, `America/Chicago`, `America/Los_Angeles`, `Europe/London`, `Europe/Paris` and `Asia/Tokyo` (runner-process test `intl-zones-exact`).
- Other `Intl` members, other options, other number options, `localeCompare` of other text or with options, `normalize`, `toLocaleUpperCase` and `toLocaleLowerCase` give the node 26 value or `unsupported`.
- At run time a V8 runner (workerd, Cloudflare) cannot see a conformance case. So the workerd harness keeps a list of the Intl methods, option sets, `Intl.supportedValuesOf` keys and time zone display names (`timeZoneName`) whose ICU text differs from node 26 (made by running the Intl cases on each workerd release that the package supports). A call on the list ends the run with `unsupported`, with the message `<what> is not available in this runtime: its text differs from the reference.` (`Profile::MESSAGES['icuDiffers']`).
- A runner may give a value on one host and `unsupported` on another: the interpreter answers more with the PHP `intl` extension than without it. It never gives two different values. CI runs the interpreter's conformance suite with and without `intl`.

13.10 `Array.prototype.sort` and `Array.prototype.toSorted` give the order of V8 (TimSort, V8 `third_party/v8/builtins/array-sort.tq`), with the same comparator calls in the same order, also for a comparator that is not consistent (for example `(a, b) => a > b`, or `(a, b) => a.k > b.k ? 1 : -1` with equal keys). ECMAScript leaves that order to the engine; rule 1.4 asks for the order of node. (D04)

13.11 Math functions give the double that V8 of node 26 gives (V8 `src/base/ieee754.cc`, a port of fdlibm, and the V8 `Math.hypot`), not the double of the C library of the host. `Number.prototype.toString(radix)` with a radix other than 10 gives the text of V8 `DoubleToRadixCString`. ECMAScript leaves these values to the engine; rule 1.4 asks for those of node. (D04)

## 14. Host rules (Laravel packages)

### Packages and config

14.1 `codemode/laravel` (namespace `CodeMode\Laravel\`) holds the config, the runner manager, the facade and fake, the command, the events, the envelope, the hints and the description. `codemode/laravel-mcp` and `codemode/laravel-ai` require it. It requires `codemode/codemode` and `codemode/interpreter`, so the default runner works after one `composer require`. (D48)
14.2 One published file `config/codemode.php`, config key `codemode`, publish tag `codemode-config`. Both packages read it. A user configures a runner once. (D48, D49)
14.3 Top keys: `enabled`, `default`, `limits` (`timeout_ms`, `max_tool_calls`, `max_output_bytes`, `max_memory_bytes`, `max_source_bytes`), `description_bytes`, `hints`, `fixes` (`null_as_absent`), `runners` (one block per runner name). (D49)
14.4 Env names have the prefix `CODEMODE_`. The published file uses `env()` only for `enabled`, `default`, the five keys of `limits` (`CODEMODE_TIMEOUT_MS`, `CODEMODE_MAX_TOOL_CALLS`, `CODEMODE_MAX_OUTPUT_BYTES`, `CODEMODE_MAX_MEMORY_BYTES`, `CODEMODE_MAX_SOURCE_BYTES`), `description_bytes` (`CODEMODE_DESCRIPTION_BYTES`), URLs, tokens, binary paths, the sandbox provider and image, and the bwrap setting of the workerd block (`CODEMODE_WORKERD_BWRAP`). Other values are plain values. A limit from an env line is a string of digits; the checks of rule 14.6 accept it. A blank env value (`X=`) counts as unset and gives the default. Laravel's `env('X', 'd')` returns `''` for a line `X=`, so the manager restores the default: before it uses the config, it replaces each `''` at any depth of `config('codemode')` with the value at the same key of `CodeMode\Laravel\Config::DEFAULTS` (the published file with each `env()` call replaced by its default). When `DEFAULTS` has no such key (for example a key of a third-party block), the manager removes the key, so the factory's own default applies. A factory never receives `''`. (D49)
14.5 The config has no clock and no seed (rule 14.13). (D70)
14.6 The manager checks the shared keys: `enabled`, `default`, `limits`, `description_bytes`, `hints`, `fixes`, and `driver` and `start_timeout_ms` of the block that it uses. The factory checks the rest of its own block and throws `InvalidArgumentException` for a bad value or an unknown key. The manager turns either into `RunnerUnavailable(misconfigured)`, so a bad value never reaches a runner. Any other Throwable from a factory or a `Runner::extend()` closure, and a result that is not a `CodeRunner`, is `RunnerUnavailable(misconfigured)` too. A boolean setting (`enabled`, `hints`, `fixes.null_as_absent`, and each boolean key of a runner block, such as `keep_connection` and `bwrap`) takes `true`, `false`, the integers `1` and `0`, and the strings `"1"`, `"0"`, `"true"` and `"false"`. `false`, `0`, `"0"` and `"false"` are off. Laravel's `env()` gives `true` and `false` for the lines `X=true` and `X=false`, but the string `"0"` for `X=0`: so `CODEMODE_ENABLED=0` is off. The host, the factories and the commands of this project (`codemode:start`, `codemode:install`, `codemode:runners` for `bwrap`) read each boolean setting with `CodeMode\BooleanSetting::tryFrom()`. A key that can be not set (`bwrap`) keeps `null` as not set. Any other value of a boolean setting (for example `yes`, `on`, `2`; the log says `must be true or false`), an unknown key at the top level or in `limits` or `fixes`, and a block without `driver` are `misconfigured`. The log names the config key, the bad value, and the env variable when the published file reads the key from one. (D50)
14.7 The tool-call limit is `limits.max_tool_calls`, default 50. It does not fall back to `mcp.tool_search.max_tool_calls`. A bridge enforces no other cap. (D32)
14.8 `enabled` (default true). When it is false, no runner is built. In laravel/mcp the trait treats `CodeMode::class` as `ToolSearch::class` (search_tools and execute_tools only). laravel/ai has no hook that lets a package take a tool out of an agent's tools, so the `CodeMode` tool stays listed: its description is `Code mode is off on this server.` and `handle()` returns that text. An app that wants its tools to be direct while code mode is off writes `Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools` in `tools()`. `Runner::enabled()` reads `enabled` after rule 14.4 and is false for `false`, `0`, `"0"` and `"false"`; a value that is not a boolean setting (rule 14.6) is true there, so a run gives `misconfigured`. (D71)

### Drivers

14.9 A runner package declares its drivers in its `composer.json`: `"extra": {"laravel": {"codemode-runners": {"<name>": "<RunnerFactory class>"}}}`. This is metadata; the runner package needs no Laravel dependency. The manager reads the package manifest per package: it calls `PackageManifest::providers()` once to load the manifest, then reads the public `$manifest` property (Composer name => `extra.laravel`). It does not use `PackageManifest::config()`, because that merges the names of all packages, lets a later package replace an earlier one, and hides which package declared a name. A third-party package in `dont-discover` gives no driver. The manager builds a factory with `new` and no argument, never through the container, so a factory needs no Laravel. (D51)
14.10 The five drivers of this project do not depend on discovery. `codemode/laravel` holds a fixed map of name, Composer package and factory class (rule 15.1). The manager finds each of them with `class_exists()` of the factory class, so `dont-discover: ["*"]` keeps them. A manifest entry of another package for one of these five names is ignored, and the log names that package. When two other packages declare one name, that name gives `RunnerUnavailable(misconfigured)`, and the log names both packages. (D51)
14.11 `default` names a block under `runners`. A block names its `driver`. When `runners.<name>` has no block, the manager uses `['driver' => <name>]`. A name with no driver gives `RunnerUnavailable(not_installed)`. For a name of the fixed map, the log names the package to require; for another name, the log says that no installed package declares it. (D51)
14.12 The manager keeps one runner object per name per process, as a database connection is kept. `Runner::purge(?string $name)` drops it and calls `close()` when the runner is `Closeable`. (D52)

### Inputs, facade and fake

14.13 The host passes `RunInputs(nowMs: Carbon::now() in milliseconds, seed: null)`. When `Carbon::hasTestNow()` is true (`freezeTime`, `travelTo`), it passes `seed: 1`. (D70)
14.14 The facade `CodeMode\Laravel\Facades\Runner` is over the manager: `Runner::extend(string $name, Closure $factory)`, `Runner::purge(?string $name = null)`, `Runner::enabled(): bool`, `Runner::fake(mixed $result = null): FakeRunner`. The fake takes a value, a `RunResult`, or `fn (string $source, ToolBridge $bridge)`. It has `assertRan(string|Closure)`, `assertRanTimes(int)` and `assertNothingRan()`. The short name `CodeMode` is used only for the laravel/mcp key and the laravel/ai tool. (D69)

### Source

14.15 The host removes one Markdown fence around the whole source (three backticks with an optional `js`, `javascript` or `ts` tag, in any case), with `SourceNormalizer`. It adds the line offset of a removed fence to `RunError::$line`. (D07)
14.16 The host rejects a source above `limits.max_source_bytes` (default 65536), measured after the fence removal of rule 14.15, with a `limit` error before it calls the runner. The message is `Source limit exceeded: the program has <N> bytes; a program can have at most <M> bytes.` (D40)
14.17 The host makes no other change to the source. It adds no implicit `return`, and there is no setting for one. It does not strip TypeScript. (D09, D57)

### Bridge

14.18 The host bridge refuses a name that is not in `definitions()` for this run with `ToolCallFailed`, and does not run it. This check is the security boundary. The runner check of rule 4.4 only gives the program a `TypeError`. The bridge reads its tool list once per run. A bridge object serves one run: the host refuses a bridge that has served a run with `LogicException`. (D20)
14.19 Before a tool runs from a program, the bridge checks, in this order: the name (rule 14.18); the arguments against `ToolDefinition::$inputSchema` with JSON types (`"7"` is not an integer; unknown keys are refused when the schema forbids them); for a tool that can ask for approval, the approval check with the real arguments. The bridge checks the JSON Schema keywords that constrain a value, with `$ref` to a part of the same schema; it ignores annotations (`format`, `title`, `default`, ...). For a keyword that constrains a value and that it cannot check (for example `unevaluatedItems`, a `$ref` to another document, a pattern that PCRE cannot compile), the bridge calls `report()` once per tool and run, and the tool validates that part. In laravel/ai the schema is the one that `ObjectSchema` builds, which closes every object, so the bridge refuses unknown keys at every depth, also for a tool without `#[Strict]`. A schema mismatch is `ToolCallFailed` and names at most 5 fields. A call that needs approval fails with `ToolCallFailed`: `tools.<name> needs approval. Call it directly, not from a program.` Programs never pause in contract 1. (D72)
14.20 `ToolNames` maps host tool names to program names: each character (code point) other than A-Z, a-z, 0-9, `_` or `$` becomes one `_`; `_` is added in front of a name that is empty or starts with a digit, and after a reserved word or `__proto__`. A host name that already matches rule 4.9 keeps it. The other names get `_2`, `_3`, ... on a collision over the whole catalog, skipping every name in use. (D21)
14.21 `ToolResult` turns a tool result into a value. Structured content wins. Else it takes the text of all text items, joined with `\n`. If the first non-space character is `{` or `[` and the text is valid JSON, it is decoded with `Json::decodeValue()`. All other text stays a string, also `"42"`, `"true"` and `"null"`. Image, audio and resource content is `ToolCallFailed`: `Tool <name> returned <kind> content, which a program cannot read.` In laravel/ai a tool result is the text of `(string) handle()`, the text that a direct call gives the model. A `McpTool` (MCP client) is read from the client result instead: this rule applies to its content, structured content and `isError`. For a `McpServerTool`, a text that is `MCP tool error.` or starts with `MCP tool error: ` is `ToolCallFailed` with the rest of the text (`Tool <name> failed.` for the first form); image, audio and resource content of a laravel/mcp server tool reaches the program as the text that the laravel/ai wrapper gives. (D24)
14.22 Before laravel/mcp or laravel/ai sees the arguments, the bridge changes each `stdClass` to an array, as their JSON decode does. (D23)
14.23 Each package maps a tool's exception as its own direct call does. laravel/mcp: an exception that laravel/mcp turns into an error result is `ToolCallFailed`, as in execute_tools. laravel/ai (`InvokesTools::executeTool()`): a `ValidationException` from the tool is `ToolCallFailed` with the validation texts; any other Throwable from the tool is `ToolCallFailed` with its message, and the host calls `report()`. (A direct laravel/ai call gives the model `The tool call failed: <message>` and the agent run goes on.) In both packages, a Throwable from host code around the call (an event listener, the bridge itself) is a host fault (rule 4.8). In laravel/mcp, `ToolInvoker` turns every Throwable from a tool's `handle()`, a `RunAborted` too, and a result that it cannot encode into an error result, so each is `ToolCallFailed`; there the aborted row of rule 14.25 comes only from host package code outside the tool or from `Runner::fake()`. laravel/ai fires `InvokingTool`, `ToolInvoked` and `ToolFailed` for each call from a program that reaches the tool, with the agent of the run, as `executeTool()` does. The package learns the agent from the `InvokingTool` event of execute_code, so when that event is faked, the nested events do not fire. (D25)
14.24 `fixes.null_as_absent` (default false): the bridge drops a `null` argument for an optional field whose schema does not allow `null`, at the top level of the arguments only. `ProgramExecuted::$droppedNulls` lists each dropped key (rule 14.31). (D57)

### Answer to the model

14.25 Both packages give the model the same JSON. laravel/mcp sends it as text, with `isError` on failure. laravel/ai sends it as the tool result text. (D55)

| Case | JSON |
|---|---|
| Success | `{"ok":true,"result":…,"logs":[…],"toolCalls":n}`, plus `"note":"The program returned no value. End it with return <answer>."` when `noValue` is true (case (b) of the "null result" hint of rule 14.27 takes its place); with a value, plus `"note":"<hints>"` when a hint of rule 14.27 applies to a run that succeeded |
| Program error | `{"ok":false,"error":{"type","message","line"},"logs":[…],"toolCalls":n}`; `line` is null when the runner has none |
| Runner fault | `{"ok":false,"error":{"type":"unavailable","reason","message"},"toolCalls":n}` |
| Host fault (rule 4.8) | `{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.<name>."},"toolCalls":n}`; when the tool list throws before a call, the message is `The server failed while it listed the tools.` |
| `RunAborted` from `run()` | `{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":n}` |

`result` is `RunResult::$json` inserted as it is. The host does not decode it and encode it again, because PHP would change `/`, non-ASCII text, `1.0` and big integers. The note of a run with no value is part of the envelope, not a hint: `hints` false keeps it. With `hints` true, case (b) of the "null result" hint takes its place, because that program has a `return`. A run with a value has a note only for hints, so `hints` false gives none. The note is the last key. `toolCalls` is the count of rule 4.7. A call of execute_code whose `code` is missing or is not a string gets the program error row with type `syntax`, the message `The argument code is missing or is not a string. Put the JavaScript program in code.` and `line` null; nothing runs and no `ProgramExecuted` fires. For a host fault the host calls `report()` with the Throwable; for `RunAborted` it does not. A Throwable that the bridge threw is a host fault, whatever its class (also a `RunnerUnavailable` of another run). A Throwable from `run()` that the bridge did not throw and that is not `RunnerUnavailable` or `RunAborted` is `RunnerUnavailable(lost)`; the host calls `report()` with it. In laravel/ai every row is a tool result, and the agent run goes on, as after a failed direct tool call: `executeTool()` wraps every Throwable from a tool's `handle()` in `ToolExecutionException`, and the loop gives it to the model. The current package ends the run with a `ToolFailed` listener that throws the cause outside that catch. Contract 1 drops this, because it depends on where laravel/ai fires `ToolFailed`, which is not public API (rule 17.6).

14.26 Runner fault texts, by reason: `not_installed` "The code runner is not installed on this server."; `misconfigured` "The code runner is not set up correctly on this server."; `unreachable` "The code runner cannot be reached."; `auth` "The code runner refused this server's credentials."; `capacity` "The code runner is over capacity. Try again later."; `lost` "The code runner stopped during the program." Each text ends with " Use execute_tools." when execute_tools is listed. The text has no path, URL, token or trace. The host calls `report()` with the `RunnerUnavailable`. A runner fault never moves the run to another runner; there is no fallback setting. (D46, D47)

14.27 `hints` (default true) adds texts to the message of a program error, each after one space. When a hint follows and the message does not end with `.`, `!` or `?`, the host first adds `.` (`TypeError: tools.nope is not a function. tools.nope is not a tool.`). The message is cut to 4096 bytes on a UTF-8 character boundary (rule 7.8). A hint that does not fit in full in these 4096 bytes is left out. The unavailable, host and aborted rows get no hints. On a run with no value, the "function never called" hint or the "result not returned" hint follows the note of rule 14.25 after one space; with `hints` false the note stays alone. On a run that succeeded, the "pending promise", "unknown keys", "null result" and "whole result" hints go in the note, in this order, after the note of a run with no value (case (b) of the "null result" hint takes the place of that note); the note keeps the 4096-byte rule. The order of the hints on an error: unknown tool, unknown keys, pending promise or shape, null argument, TypeScript, unhandled rejection or result not returned, calls that ran. A hint never changes a value. With `hints` false the message is the runner's message. Hints come from a scan of the source text and the run; the host has no JavaScript parser. The scan reads the source outside strings, template literal text, regular expression literals and comments. (D56)

- Function never called: when `noValue` is true and the source defines exactly one top-level function (at bracket depth 0 and at the start of a statement: `async function <name>(` or `const|let|var <name> = async`) whose name occurs nowhere else, `The program defines <name> but never calls it. End it with return await <name>();` The host does not call the function itself (rule 14.17).
- Unknown tool: the host scans the source for `tools.<identifier>` names that are not in `definitions()`. It adds `tools.<x> is not a tool. Similar tools: a, b, c.` with up to 3 names, taken only from `definitions()` of this run. When execute_tools is listed and `<x>` is the program name of a tool of the server outside the scope that the request may see (`HostBridge::otherTools()`), the text is `tools.<x> is not in code mode. Run <MCP name> with execute_tools, not in a program.` instead. A source that declares its own binding named `tools` gets no such hint.
- Unknown keys: JSON Schema allows keys that `properties` does not list, so the bridge runs such a call (rule 14.19). When the input schema of a tool lists at least one property and has none of `additionalProperties`, `unevaluatedProperties`, `patternProperties`, `allOf`, `anyOf`, `oneOf`, `$ref`, `$dynamicRef`, `if`, `dependentSchemas` and `dependencies`, each top-level argument key that `properties` does not list is unknown (`SchemaCheck::unknownKeys()`, fixture `packages/laravel/tests/Fixtures/unknown-keys.json`). For each tool with unknown keys in a call that reached the bridge: `tools.<name> has no argument <k>. Its arguments are a, b, c.` (`has no arguments <k1>, <k2>` for more than one), at most 20 keys in each list. The call still runs. When the call failed or was refused and the error message has each of its unknown keys as a whole word, the tool already named them, and that call gets no hint. A laravel/ai schema closes every object, so there the bridge refuses such a key (rule 14.19) and the hint does not occur.
- Pending promise: on a run that succeeded and on a `runtime` error, when the source binds a tool call without `await` and then reads it. The scan finds `const|let|var <name> = tools.<x>(` and, after it, `<name>.<key>`, `<name>[`, `of <name>`, `...<name>`, or `<name>` as a value in an array or object literal that the program returns. When the program stores that literal in `const|let|var <holder>`, a later `<holder>.<key>` or `<holder>[` is a read, unless a rule of the next sentence applies to `<holder>`. There is no hint when `<name>` is declared more than once, occurs after `await`, has `.then`, `.catch` or `.finally`, is assigned again, or occurs in the arguments of `Promise.all`, `allSettled`, `race` or `any`. A destructuring of the call (`const { data } = tools.<x>(`) always gets the hint. Text: `The program reads the result of tools.<x>() without await. Write await tools.<x>(...).` On an error it takes the place of the shape hint.
- Shape of a result: on a `runtime` `TypeError` whose message has `not a function`, `not iterable`, `Cannot read properties of` or `cannot read property` (these match the V8, QuickJS and interpreter texts) and does not start with `TypeError: tools.` (rule 4.4), it adds `The last tool result (tools.<name>) was <an object with keys a, b, c | an array of N items whose first item has keys a, b | a string | a number | null>.` It uses the last call before the error, only when that call returned a value, and at most 20 keys, each cut to 40 bytes with `...`. Nested arrays are described to 3 levels (`Hints::MAX_SHAPE_LEVELS`); the fourth level is only `an array of N items`. First the host looks for the object that the program read. The key path comes from the message (`<a>.<b>.<m> is not a function` gives `b`; `<a>.<b> is not iterable` gives `b`) or from each chain `<a>.<b>.<c>.<k>` of the source whose last key `<k>` is the key of `reading '<k>'` (gives `b`, `c`). The host walks the path in the value of the last call, from the value itself or from an object inside it (at most 3 levels down, the first item of an array). When it finds the first key, the text is `In the last tool result (tools.<name>), <path> was <shape>.`, where `<path>` is the last place on the path that has the next key missing, or the end of the path (`customer`, `data[0].customer`). Else the text is the top-level one.
- Null argument: on a schema error for `null` in an optional field, "Leave out an optional argument instead of passing null."
- TypeScript: on a `syntax` error in a source with TypeScript syntax (a type after a parameter of a function or a declared name, `interface`, `type X =`, `as <Type>`), "Write plain JavaScript, not TypeScript."
- Result not returned: when `noValue` is true, or on a message that starts with `Unhandled rejection:`, and the last statement of the source drops the result of an async function of the program. That is: the source has no `return` at bracket depth 0; the last statement is at bracket depth 0, is not the body of an `if`, `else`, `while`, `for`, `with` or `do` statement, and is `<name>()`, `await <name>()` or `<name>()` followed by `.then(...)`, `.catch(...)` or `.finally(...)`, with no arguments in the call of `<name>`; `<name>` is declared at the top level as async (`async function <name>(` or `const|let|var <name> = async`) and occurs in the code only in that declaration and that call; and the function returns a value (an expression body, or a `return <value>` of its own body, not of a nested function, where the value is not `undefined`, `void ...` or `console.<x>(...)`). Other async functions of the source do not matter. Text: `The program calls <name>() but does not return its result. Replace the last statement with return await <name>();` For a last statement `(async () => { ... })()` or `(async function () { ... })()`, also after `await`, at the start of the source or after `;`, with no `return` at bracket depth 0 and a function that returns a value: "The program calls an async function but does not return its result. Start the last statement with return." On a run with no value it follows the note. On an unhandled rejection it takes the place of the unhandled-rejection hint only when the scan sees no other promise that can reject: each `tools.` and each `Promise`, at any depth, comes directly after `await`, and the source has no other `async` keyword. In any other case there is no such hint. The host does not call the function itself (rule 14.17).
- Unhandled rejection: on a message that starts with `Unhandled rejection:`, "Await each tool call or add .catch() to it.", when the "result not returned" hint does not apply.
- Calls that ran: on any failure after at least one call that did not fail, `These tool calls ran: create_refund (1), list_orders (3). Do not repeat calls that change data.` It lists only the calls that the bridge ran without `ToolCallFailed`. The second sentence comes only when a tool of `definitions()` can change data: its MCP annotation `readOnlyHint` is not true (`HostBridge::annotations()`). laravel/ai tools have no such annotation, so there the sentence always comes.
- Null result: on a run that succeeded, when at least one call ran (the bridge ran it without `ToolCallFailed`) and one of these holds: (a) the result is `null`, `noValue` is false, and no tool null can be the cause; (b) `noValue` is true, the source has `return` at bracket depth 0, and no tool null can be the cause; (c) the result is an array or an object with `null` as an item or a value of its first level, and no value of a call that ran holds `null` at any depth. A tool null can be the cause when a call that ran returned `null`, when its value holds `null` as an array item, or when its value holds `null` as the value of a key that occurs in the source as a whole word (not inside a longer name of letters, digits, `_` and `$`). The host reads the source as it is, strings included, so `u.manager`, `u["manager"]` and `const { manager } = u` all name `manager`. After 100000 values the host stops the walk and gives no hint. There is no such hint when the "pending promise" hint applies. The first sentence is `The result is null, but no tool result was null.` for (a), `The program returned undefined.` for (b), and `The result holds null, but no tool result holds null.` for (c). Then `Make sure that each field that the program reads exists.` and, for each of the last 3 tools that ran, in the order of their last call, `The last result of tools.<name> was <shape>.`, where `<shape>` is the text of the shape hint (`an object with keys a, b`, `a string`, ...). For (b), the hint takes the place of the note of a run with no value, which says `End it with return <answer>.`; when the hint does not fit in 4096 bytes, the note stays. A `null` below the first level of the result gives no hint. Known noise: a program that returns `null` on purpose after a call that ran (`return found ? found.id : null;`, or `{ average: null }` for an empty list) also gets the hint, because the scan cannot tell this from a wrong field name. The text names the shapes and does not say that the program is wrong.
- Whole result: on a run that succeeded with a value, when the result, or an item or a value of its first level, is equal to the value of a call that ran and its JSON has more than 2048 bytes (`Hints::WHOLE_RESULT_BYTES`). Equal means the same JSON data, with object keys in any order and numbers compared by value (`1.0` and `1` are equal). The size of the result is the length of `RunResult::$json`; the size of an item or a value is the length of its JSON from `Json::encode()`. The first call in call order that is equal names the tool. Text: `The result is the whole result of tools.<name> (<N> bytes).` for the result itself, else `The result holds the whole result of tools.<name> (<N> bytes).` for one item or value. For more than one: `The result holds the whole results of tools.a (N bytes) and tools.b (M bytes).` The bytes of the items and values of one tool are added, and a tool with k > 1 of them gets `(<k> results, <N> bytes)`. Then `Return only the fields and numbers that the answer needs. Calculate counts and sums in the program.`

### execute_code description

14.28 There is one mode. The description holds: the program form (form 1, end with `return <answer>`); "Return only the fields and numbers that the answer needs, not whole tool results."; "The tools below exist only inside a program. You cannot call them directly." with `, except a, b and c` before the period for the tools of the scope that the server also lists directly, when the host knows them (laravel/mcp: a plain entry of `$tools` that is also under `CodeMode::class`; laravel/ai: the entries of `direct:` that are also in `tools:`, rule 14.38); `tools.*` are async and take one object; use `Promise.all` for calls that do not depend on each other; "Leave out an optional argument; do not pass null for it."; a text result that is not a JSON object or array is a string; "Promise<unknown> means that the tool declares no result shape. Do not guess field names. If you do not know them, first return JSON.stringify(<result>).slice(0, 500).", only when a signature of the description returns `Promise<unknown>` (rule 14.33; a tool that is listed by name only does not count); the absent globals and the other profile limits; the limits in numbers, with the step limit of the runner in use when it has one (`<N> steps (about one per operation)`, the interpreter runner: `max_steps` of its block, else its default), and as memory the cap that the runner in use enforces: `max_memory_bytes`, or the fixed cap of a runner that cannot take it (rule 8.6; the workerd and Cloudflare runners: 128 MB); one example; the signatures. In laravel/mcp it also holds the name rule and the scope, because search_tools (upstream code) shows host names such as `get-order`: "A tool that search_tools finds is tools.<its name with each character other than a letter, digit, _ or $ changed to _>. When two names collide, this description shows the name with _2, _3 and so on. Only the tools that this description names or counts can be called from a program." (D58)
14.29 The whole description, the name list included, is at most `description_bytes` (minimum 4096). When `description_bytes` is not set (null, the default of the published file), the budget is 6144 bytes when search_tools is listed (laravel/mcp) and 16384 bytes when it is not (laravel/ai). `Description::defaultBytes()` gives this value. In laravel/mcp, search_tools gives the input schema of a tool that is listed by name only, but not its result type. In laravel/ai, such a tool has no schema that the model can read, so the budget stays larger. When the signatures do not fit, the host first drops field descriptions, then enums of more than 20 values, and only then lists a tool by name. In laravel/mcp the name list ends with `and N more: use search_tools.`; when every name fits, it is `More tools, with no signature here: a, b. Use search_tools to read their schemas.` (`Tools, with no signature here: ...` when no signature fits). In laravel/ai, a tool that does not fit is listed by name and the first line of its description, cut to 160 bytes with `...`; when the list does not fit either, it ends with `- and N more tools that do not fit in this description.` (D58)
14.30 The description does not say that execute_tools is cheaper. In laravel/mcp, search_tools and execute_tools stay listed beside execute_code. (D58)

### Events and command

14.31 After each run that gives a `RunResult`, and after the source-size `limit` of rule 14.16, the host fires `CodeMode\Laravel\Events\ProgramExecuted(string $runner, string $source, RunResult $result, array $toolNames, array $droppedNulls = [], ?string $invocationId = null, ?string $toolInvocationId = null)`. A runner fault, a host fault or a `RunAborted` fires no `ProgramExecuted`. `$runner` is the name in `codemode.default` (the block name, not the driver name), in both events. `$source` is the source after the fence removal. `$toolNames` holds the program name of every call that reached the bridge, refused calls included, in call order. A Throwable from a listener of either event goes to `report()`; the answer does not change. `$droppedNulls` lists `<tool>.<key>` for each key that `null_as_absent` dropped (rule 14.24). laravel/ai fills the two ids; laravel/mcp leaves them null. On a runner fault the host fires `RunnerFailed(string $runner, RunnerFault $reason)`. (D54)
14.32 `codemode/laravel` ships three commands: `codemode:runners`, `codemode:install` and `codemode:start`. `codemode:runners` lists the declared drivers and the configured blocks. It runs `return 1` on the default runner and on every block whose driver is installed and that is set up. For a block whose driver is not installed, it prints `not installed (composer require <package>)` and does not count it as a fault, so a new install with the five published blocks passes. For a block that is not the default runner and is not set up, it prints `not set up (php artisan codemode:install <driver>)`, makes no connect and does not count it as a fault. Set up means, by driver: workerd, the block has a token, or a URL that is not the default `http://127.0.0.1:8787`, or `CODEMODE_WORKERD_URL` or `CODEMODE_WORKERD_TOKEN` has a value in the env file or the process env; cloudflare, the block has a URL or a token; process, the block has a `binary` or the engine of `codemode-engine-install` is there; interpreter, sandbox and a driver of another package, always. For a fault it prints the reason, the cause and the setup step to run (rule 15.5); for the process runner the step is `php artisan codemode:install process` (it runs the script, checks the engine and writes the env lines), or, for a `binary` that is not an absolute path, to set `CODEMODE_PROCESS_BINARY` to the absolute path; for the cloudflare runner the step names the Worker and the env file, never the bare deploy script, and it names a deploy only for a fault that a deploy fixes (another loader version, the daily cap, no token secret, a refused token); another fault (a `max_memory_bytes` above the cap, a block that is not valid, a refusal of the platform) names its own fix. It exits 1 when the default runner or an installed runner that is set up has a fault, and 0 when the default runner works and each runner that is set up works. `--all` runs every block, set up or not, and counts a missing driver as a fault. With `enabled` false it builds no runner (rule 14.8), says that code mode is off and exits 0. (D53)
14.33 `Signatures` writes the input and output types of each tool from its schemas. A tool with no output schema returns `Promise<unknown>`.

### laravel/mcp

14.34 With the `HasCodeMode` trait, `CodeMode::class => [ToolA::class, ToolB::class]` in the `$tools` of a server gives search_tools, execute_tools and execute_code. The trait rewrites the key before laravel/mcp reads `$tools`, subclasses `ToolSearch`, and calls its protected `invokeTool()`. (D59)
14.35 When the server also has a `ToolSearch::class` group, search_tools and execute_tools cover both lists, and execute_code covers only the tools under `CodeMode::class`. A call from a program to a tool that is only under `ToolSearch::class` is the `TypeError` of rule 4.4. A tool may be under both keys: the trait merges two entries that are the same class name or the same object; two entries of one tool in other forms are a duplicate name, which laravel/mcp refuses. A plain entry of `$tools` may also be under `CodeMode::class`: it is listed directly, and a program can call it; the description names it (rule 14.28). A server with the trait and no `CodeMode::class` key gets no execute_code. (D59)
14.36 `definitions()` holds only the tools that the current request may see (`shouldRegister`). (D59)
14.36a The MCP annotations of execute_code come from the annotations of the tools in scope that the request may see. A program can call each of them, so execute_code claims a property only when every tool has it. An absent hint has its MCP default (`readOnlyHint` false, `destructiveHint` true, `idempotentHint` false, `openWorldHint` true). `readOnlyHint` is true when every tool has `readOnlyHint` true. Else `destructiveHint` is false when every tool that is not read-only has `destructiveHint` false, and absent otherwise. `idempotentHint` is never set: a program may call a tool many times, with arguments that come from data. `openWorldHint` is false when every tool has `openWorldHint` false, else true. An empty scope is read-only and closed-world. `CodeMode\Laravel\ToolAnnotations::forProgram()` does this. (D59)
14.36b With the trait, the server's `tools/call` method is `CodeMode\Mcp\Methods\CallTool` (through `Server::addMethod()`), unless the server set its own. When laravel/mcp answers `Tool [x] not found.` (-32602) and `x` is the MCP name or the program name of a catalog tool that the request may see, the message goes on: for a tool in the scope, ` x is not a listed tool. Call it in execute_code as tools.<program name>(...). Or run it with execute_tools.` (`run <MCP name>` when `x` is not the MCP name); for another catalog tool, ` x is not a listed tool. Run it with execute_tools.` The code stays -32602. Any other name and any other error stay as laravel/mcp gives them. (D59)
14.37 `codemode/laravel-mcp` requires `laravel/mcp: ^1.4`. Its CI also runs against laravel/mcp main. (D59)

### laravel/ai

14.38 `new CodeMode(tools: [...])` in an agent's `tools()` is one tool named execute_code over the given tools. It is the only shape: there is no middleware form. Tools outside `CodeMode(tools:)` stay direct; a tool may be in both places. laravel/ai does not tell a tool which other tools an agent lists, so the agent names those in both places with `new CodeMode(tools: [...], direct: [...])`; `direct:` changes only the description (rule 14.28). (D60)
14.39 `CodeMode` resolves its nested entries as laravel/ai resolves agent tools: an `Agent` becomes an `AgentTool`, and an entry that `McpTool::supports()` or `McpServerTool::supports()` accepts is wrapped. A `ProviderTool` or a `ToolSearch` inside it throws `InvalidArgumentException`. Any other entry that is not a tool, and two entries with one tool name, throw `InvalidArgumentException`. (D60)
14.40 There is no agent trait for the step budget. The docs put `#[MaxSteps(5)]` on an agent whose only tool is `CodeMode`. (D60)
14.41 `codemode/laravel-ai` requires `laravel/ai: ^1.6` and `php: ^8.3`. Its CI also runs against laravel/ai 1.x HEAD. (D60, D61)

## 15. Packages and distribution

15.1 Packages, namespaces and drivers: (D62)

| Package | Namespace | Driver | Factory class (the fixed map of rule 14.10) |
|---|---|---|---|
| `codemode/codemode` | `CodeMode\` | | |
| `codemode/interpreter` | `CodeMode\Interpreter\` | `interpreter` | `CodeMode\Interpreter\InterpreterRunnerFactory` |
| `codemode/runner-process` | `CodeMode\Process\` | `process` | `CodeMode\Process\ProcessRunnerFactory` |
| `codemode/runner-workerd` | `CodeMode\Workerd\` | `workerd` | `CodeMode\Workerd\WorkerdRunnerFactory` |
| `codemode/runner-cloudflare` | `CodeMode\Cloudflare\` | `cloudflare` | `CodeMode\Cloudflare\CloudflareRunnerFactory` |
| `codemode/runner-sandbox` | `CodeMode\Sandbox\` | `sandbox` | `CodeMode\Sandbox\SandboxRunnerFactory` |
| `codemode/laravel` | `CodeMode\Laravel\` | | |
| `codemode/laravel-mcp` | `CodeMode\Mcp\` | | |
| `codemode/laravel-ai` | `CodeMode\Ai\` | | |

15.2 Before v1.0.0 a package name can still change. After v1.0.0 no package is renamed. (D62)
15.3 Every package requires `php: ^8.2`, except `codemode/laravel-ai` (`^8.3`, as laravel/ai). Code that must run on 8.2 uses no PHP 8.3 function (no `json_validate()`). (D61)
15.4 The first release of each package is 0.1.0, for contract 1. A package requires `codemode/codemode: ^0.1`. Each package of rule 15.1 is in the first release, `codemode/runner-sandbox` included. (D63)
15.5 No package ships a binary in Composer. Each runner package ships its setup as a `vendor/bin` script with no Laravel dependency. A runner fault message names the script. `codemode:runners` shows that message as the cause, and names as the setup step the Laravel command that runs the script when there is one (rule 14.32). (D53, D63)

| Script | Package | Job |
|---|---|---|
| `codemode-engine-install` | runner-process | Downloads the engine for the platform from the release assets, checks it against the SHA-256 list in the package source, checks the protocol version. |
| `codemode-workerd` | runner-workerd | `--install` installs the tested workerd release with npm into the user cache and exits 0; it needs no token. Without `--install`: checks that `workerd --version` is at least the minimum that the package names (the first release that takes compatibility date 2026-12-01) and refuses an older binary. Writes the workerd config and runs the sidecar; URL and token from flags or the process env. Restarts workerd when `/health` gets no answer for `timeoutMs` + 3000 ms. |
| `codemode-cloudflare-deploy` | runner-cloudflare | Deploys the loader and writes `CODEMODE_CLOUDFLARE_URL`, `CODEMODE_CLOUDFLARE_TOKEN` and `CODEMODE_CLOUDFLARE_WORKER`. |
| `codemode-sandbox-image` | runner-sandbox | `--build` builds the image `codemode-sandbox:0.2` with docker or podman, from the installed static musl engine of `codemode/runner-process`. It needs both. No image is published, so `--build` is the only mode. The image carries the protocol label of rule 12.4. Without the image the runner gives `not_installed`. |

Local workerd limit: local workerd has no CPU limit per isolate. A busy program blocks every run of a shared sidecar for up to `timeoutMs` + about 3 s, until the restart; runs in flight at the restart get `RunnerUnavailable(lost)` (rule 11.3). The runner README says so.

15.6 The sandbox image tag is the package version without the patch number (`codemode-sandbox:0.2` for 0.2.0). The app owner installs workerd. (D63, D68)
15.7 If Laravel adopts the core or a runner, only Composer names change. The namespaces `CodeMode\…`, the driver names, the config key `codemode` and the env names stay. A moved package declares `replace` for its old name, and the fixed map of rule 14.10 lists the new Composer name. (D62)

## 16. Conformance

16.1 The reference harness `packages/codemode/reference/run-node.mjs` runs a program on the node of rule 1.3 under this contract. It does every rule of sections 3 to 10 and 13 that changes an outcome: strict code and the forms (3.2 to 3.5, 3.8); the tools (4.1 to 4.7); the values at the bridge (5.1, 5.5 depth 500, 5.6 U+FFFD); the end of a run (6.1 to 6.6); the error types and messages (7.3, 7.4 an uncaught stack overflow is `limit`, 7.6 to 7.8); the caps (8.4 tool calls, 8.5 output); the inputs (section 9); the logs (section 10); the globals (13.4 to 13.6); the date texts (13.7); the locales, zones and `localeCompare` (13.9). Where 13.7 or 13.9 refuses an input, the reference gives `unsupported`. CI runs it on the corpus and the cases before it compares a runner. (D04)
16.2 `CodeMode\Testing\ConformanceCases::all()` returns the cases. A runner runs each case with its `FakeBridge`, `Limits` and `RunInputs`, and calls `ConformanceCase::failures()`. A runner passes when no case returns a failure.
16.3 `failures()` compares `RunResult::$json` with `===`. It also checks `ok`, the error type, a message prefix where given, `toolCalls`, `noValue`, the logs and the journal where given. (D04)
16.4 A case may accept `unsupported` in place of its value (rule 1.4). The case says so.
16.5 The corpus run (the model-written programs of the project, which are not in this repository) through each runner reports 0 programs with a value that differs from the reference.

16.6 Cases. "Changed" marks a case of version 0 with a new expectation. The expected value of each case comes from the reference harness, except the parts that the reference cannot give, which are written by hand: time and memory (infinite-loop-hits-limit, slow-tool-counts-in-timeout, no-call-after-deadline, memory-cap), the PHP side (bridge-host-exception-propagates, bridge-abort-stops-run, bridge-value-not-json-throws, bridge-value-object-throws, inputs-reported, no-state-between-runs, the `stdClass` check of empty-object-round-trip, "the bridge saw" checks), and the Intl cases' `unsupported` alternative. Where a hand-written case also has a json value, CI checks it against the reference.

| Case | Source in short | Expected |
|---|---|---|
| return-literal, arrow-function-form, arrow-function-form-with-semicolon, tool-call, loop-over-tool-calls, promise-all, caught-tool-error, uncaught-runtime-error, syntax-error, console-log-captured, empty-array-and-object, number-format, modern-syntax, map-and-set, text-tool-result, output-cap, tool-arguments-are-plain-data, catch-error-types, json-details, sort-default-and-stable, closures-and-loop-bindings, coercion-and-equality, promise-all-rejects-on-first-tool-error | as in version 0 | as in version 0, with `===` on json |
| unknown-tool (changed) | `return await tools.no_such_tool({})` | `runtime`, toolCalls 0 |
| no-network (changed) | `fetch` inside try | `unsupported`, toolCalls 0 |
| undefined-result-is-null (changed) | `const x = 1;` | json `null`, noValue true |
| uncaught-tool-error (changed) | uncaught `get_item` 99 | `tool`, message `Item 99 not found.` |
| tool-call-cap (changed) | 10 awaited calls, maxToolCalls 3 | `limit`, toolCalls 3 |
| infinite-loop-hits-limit (changed) | `while (true) {}`, timeoutMs 1000, no maxSteps | `limit`, durationMs at most 2000 |
| pinned-clock | `Date.now()` before and after a call, `Date()`, `new (new Date().constructor)()`, `Intl.DateTimeFormat().format()`; nowMs 1765411200000 | each gives the pinned time |
| seeded-random | seed 42, 3 values; seed 0 | the values of rule 9.2; seed 0 gives a first value that is not 0 |
| inputs-reported | `return [Date.now(), Math.random()]` with null inputs, then again with `RunResult::$inputs` | inputs set; the same json twice |
| utc-local-time | `new Date(2026, 0, 2, 3)`: getHours, toISOString, toString, toTimeString | `[3,"2026-01-02T03:00:00.000Z","Fri Jan 02 2026 03:00:00 GMT+0000 (Coordinated Universal Time)","03:00:00 GMT+0000 (Coordinated Universal Time)"]` |
| strict-mode | `try { undeclared = 1 } catch (e) { return [e.name, typeof this] }` | `["ReferenceError","undefined"]` |
| strict-mode-with | `with ({}) {}` | `syntax` |
| form-2-anonymous-async-function | `async function () { return await tools.get_user({ id: 2 }) }` | the user object |
| form-2-leading-comment-and-parentheses | `/* get */ (async () => { return 3 }); // done` | `3` |
| named-function-alone-is-form-1 | `async function main() { await tools.get_user({ id: 1 }); return 2 }` | json `null`, noValue true, toolCalls 0 |
| form-2-with-parameter-is-form-1 | `async (x) => { return 1 }` | json `null`, noValue true |
| explicit-null-has-value | `return null` | noValue false |
| non-json-result-is-runtime | `return () => 1` | `runtime` |
| absent-global-caught-still-fails | `try { setTimeout(() => 1, 1) } catch { console.log("c"); await tools.echo({}) } return 1` | `unsupported`, toolCalls 0, logs `[]` |
| typeof-absent-global | `return typeof WebAssembly` | `unsupported` |
| globals-allow-list | `return Object.getOwnPropertyNames(globalThis).sort()` | the reference list |
| function-constructor-unsupported | `(async () => {}).constructor("return 1")` and `Function("return 1")` inside try | `unsupported` |
| limit-not-catchable | 10 calls inside try; the catch logs and calls a tool; maxToolCalls 3 | `limit`, toolCalls 3, logs `[]` |
| labels | a nested loop with `continue outer` | the expected pairs |
| intl-en-utc | `en-US`, `en-GB`, `en-CA`, `en` in UTC | the node text |
| intl-zones | `America/Toronto`, `Europe/London` | the node text, or `unsupported` |
| intl-other-locale-unsupported | `new Date(0).toLocaleDateString("de-DE")` inside try | `unsupported` |
| date-parse-forms | ISO, `2019-02-01T03:45:27.612584Z`, `2026-11-29T13:05:00+0000`, the space form, `Sun, 29 Nov 2026 13:05:00 +0000`, toString output, `2026-02-30` | the node values |
| date-parse-other-form-unsupported | `new Date("Nov 29 2026")` inside try | `unsupported` |
| utf16-strings | `const s = "a😀b"; return [s.length, s.charCodeAt(1), s.slice(3), s.codePointAt(1)]` | `[4,55357,"b",128512]` |
| lone-surrogate-to-host | `return await tools.echo({ s: "a\uD800b" })` | `{"s":"a�b"}` (U+FFFD) |
| deep-value-limit | 500 levels through a tool call and a log line, then a 501-level result | `limit`, toolCalls 1, the log line kept |
| import-is-unsupported | `await import("fs")` inside try | `unsupported` |
| hidden-tool | a FakeBridge tool that is not in `definitions()` | `runtime`, toolCalls 0, the bridge saw no call |
| tools-null-prototype | `return [typeof tools.toString, typeof tools.constructor, Object.isFrozen(tools)]` | `["undefined","undefined",true]` |
| non-object-arguments | `tools.get_user(5)`, `("x")`, `([1])`, `(null)`, `(new Date(0))`, `(new Map())`, each inside try | a `TypeError` each, the message of rule 4.3, toolCalls 0 |
| empty-object-round-trip | `return await tools.echo({ a: {}, b: [] })` | `{"a":{},"b":[]}`; the bridge saw `a` as stdClass |
| list-keyed-object-round-trip | `return await tools.echo({ m: { 0: "a", 1: "b" } })` | `{"m":{"0":"a","1":"b"}}` |
| bridge-host-exception-propagates | a tool throws `LogicException` | `run()` throws `LogicException` |
| bridge-abort-stops-run | call 2 of 3 throws `RunAborted` | `run()` throws `RunAborted`; the bridge saw 2 calls |
| promise-all-call-order | `Promise.all` of get_item 3, 1, 2 | journal `[3,1,2]` |
| unawaited-call-runs | `tools.get_user({ id: 1 }); return 1` | `1`, toolCalls 1 |
| unawaited-call-continuation-runs | `tools.get_user({ id: 1 }).then(() => tools.get_user({ id: 2 })); return 1` | `1`, toolCalls 2 |
| unhandled-rejection-fails | `tools.get_item({ id: 99 }); return 1` | `tool`, toolCalls 1, message starts with `Unhandled rejection: ` |
| throw-non-error | `throw { code: 1 }` | message `Uncaught {"code":1}` |
| long-error-message-cut | a 10000-byte message | a message of 4096 bytes |
| error-message-has-no-position | `null.x` | the message has no `(line` |
| tool-call-cap-promise-all | `Promise.all` of 10 calls, maxToolCalls 3 | `limit`, toolCalls 3, a journal of the first 3 |
| slow-tool-counts-in-timeout | a 300 ms tool, timeoutMs 200 | `limit`, toolCalls 1 |
| no-call-after-deadline | a 300 ms tool, then a second call, timeoutMs 200 | `limit`, the bridge saw 1 call |
| log-output-cap | 200 logs of 10 bytes, maxOutputBytes 1000 | `limit`, logs: the first 90 lines (rule 8.5) |
| memory-cap | build 512 MiB of strings | `limit` |
| recursion-depth-ok | 1000 nested sync calls; 500 nested async calls | ok |
| deep-recursion-limit | recursion to 1000000, not caught | `limit` |
| source-64k-accepted | a source of 65536 bytes | ok |
| log-format-non-json | `console.warn(NaN, undefined, () => 1, new TypeError("x"))`; `console.log` of a cyclic object | `["NaN undefined [Function] TypeError: x","[object Object]"]`, ok |
| logs-kept-on-failure | `console.log("a"); null.x` | `runtime`, logs `["a"]` |
| no-state-between-runs | run 1 sets `globalThis.x`, `Object.prototype.leak`, `Array.prototype.y`, `Math.max.mark` and replaces `JSON.stringify`; run 2 on the same runner object reads them | `["undefined",null,null,null,"1"]` |
| harness-integrity | replace `WeakSet.prototype.has`, `WeakMap.prototype.get`, `JSON.stringify`, `JSON.parse`, `Array.prototype.push`, `Promise.prototype.then`, `Error.prototype.toString`, then `throw new Error("x")` | `runtime`, message `Error: x`, toolCalls 0 |
| harness-integrity-ok | the same changes, one tool call, `return 1` | ok, json `1`, toolCalls 1 |
| never-settled-promise | `await new Promise(() => {}); return 1`, timeoutMs 10000 | `runtime`, message `The program never finished: a promise is never settled.`, durationMs below 1000 |
| missing-global | `return typeof DisposableStack` | `"function"`, or `unsupported` |
| locale-compare-ascii | `return ["b","a","B","A","_","1","a b","ab","-x"].sort((x, y) => x.localeCompare(y))` | `["_","-x","1","a","A","a b","ab","b","B"]` |
| error-empty-message | `throw new Error("")` | `runtime`, message `Error` |
| bridge-refusal-counts | a FakeBridge tool listed in `definitions()` whose `call()` throws `ToolCallFailed` before it runs, caught | ok, toolCalls 1 |
| strict-mode-octal-literal, strict-mode-delete-name, strict-mode-duplicate-parameters | `010`, `delete a`, `function f(a, a) {}` (rule 3.2) | `syntax` |
| form-2-function-in-parentheses, form-2-two-pairs-of-parentheses-is-form-1, form-2-comments-between-tokens | `(async function () {...})`; `((async () => 1))`; `/*a*/ ( async () => 7 ) /*d*/ ; // e` (rule 3.4) | the value; json `null`, noValue true; `7` |
| module-import-declaration, module-export-declaration, module-import-meta | `import x from`, `export const`, `import.meta` (rule 3.8) | `unsupported` |
| module-keyword-as-property-name-is-syntax | `{ import: 1, export: 2 }` in a source that does not parse | `syntax` |
| tools-keys-are-the-definitions | `return Object.keys(tools).sort()` (rule 4.1) | the names of `definitions()` |
| tool-argument-accepted-forms | `tools.echo()`, `(undefined)`, `(Object.create(null))`, `({ b: 2 }, 5)` (rule 4.2) | `[{},{},{"a":1},{"b":2}]`, toolCalls 4 |
| non-object-arguments-more-kinds, tool-argument-tojson-not-an-object | a boolean, a constructed object, an object with no constructor, functions; a `toJSON` that gives no object (rule 4.3) | the `TypeError` of rule 4.3 each, toolCalls 0 |
| tool-argument-stringify-throws-at-call-site | a cyclic argument, caught | `"TypeError"`, toolCalls 0 |
| promise-all-resolves-in-call-order | a slow first call and a fast second call in one wave (rule 4.6) | `["slow","user"]` |
| arguments-follow-json-stringify | `Map`, `Set`, `Date`, `undefined` and a function in the arguments (rule 5.1) | `{"m":{},"s":{},"d":"1970-01-01T00:00:00.000Z"}` |
| big-integer-result | `return 12345678901234567890` (rule 5.4) | json `12345678901234567000`, `$value` a float |
| deep-value-result-500, deep-value-arguments-501, deep-value-log-501, deep-value-bridge-result-500, deep-value-bridge-result-501, deep-value-bridge-result-too-deep-for-php | 500 and 501 levels in the result, the arguments, a log line and a bridge result; 100000 levels from the bridge (rule 5.5) | ok at 500; `limit` at 501, also when caught |
| lone-surrogate-in-log-and-message | lone surrogates in a log line and in `throw "\uD800"` (rule 5.6) | U+FFFD in both |
| continuation-calls-over-cap | a chain of 3 calls, maxToolCalls 2 (rule 6.2) | `limit`, toolCalls 2 |
| result-serialized-at-end | a continuation changes the returned object (rule 6.3) | the changed object |
| result-cycle-is-runtime, result-tojson-undefined-is-runtime, result-symbol-is-runtime, result-bigint-is-runtime | results that are not JSON data (rule 6.4) | `runtime`; `unsupported` also passes for a symbol and a BigInt |
| unhandled-rejection-not-a-tool, rejection-handled-after-a-later-call, rethrown-tool-error-is-tool | `Promise.reject(new Error("x"))`; a rejection caught after a later call; a caught tool error thrown again (rules 6.5, 6.6) | `runtime` `Unhandled rejection: Error: x`; ok; `tool` |
| end-order-throw-before-rejection | an unhandled tool rejection, then an uncaught throw (rule 6.7) | `runtime`, message `Error: x` |
| stack-overflow-caught, invalid-array-length-is-limit | a caught stack overflow; `new Array(-1)` not caught (rule 7.4) | `"caught"`; `limit` |
| error-empty-name, throw-undefined, long-error-message-cut-multibyte | an `Error` with name `""`; `throw undefined`; a message of 3000 `é` (rules 7.6, 7.8) | `m`; `Uncaught undefined`; a cut on a character boundary |
| result-over-output-cap-keeps-logs, error-message-not-counted-in-output | maxOutputBytes 1000 (rule 8.5) | `limit` with the logs; `runtime` with the logs |
| console-levels, console-has-five-methods, log-format-primitives, log-format-bigint-symbol | section 10 | the node text; `unsupported` also passes for BigInt and Symbol |
| harness-integrity-promise-constructor, harness-integrity-promise-constructor-getter | a program that replaces `Promise.prototype.constructor` and `then` (rule 12.5) | `7` |
| structured-clone-error | `structuredClone` of an error with a cause, and of a function | the node 26 value |
| deleted-engine-global | `try { InternalError } catch (e) { return [e.name, typeof InternalError] }` (rule 13.4) | `["ReferenceError","undefined"]` |
| absent-global-advice | `return typeof crypto` (rule 13.5) | `unsupported`, the message with its advice |
| code-from-string-function-call, code-from-string-function-new, code-from-string-function-constructor, code-from-string-async-function-constructor, code-from-string-generator-constructor, code-from-string-async-generator-constructor, code-from-string-eval | each path of rule 13.6, inside try | `unsupported` |
| date-parse-refuses-other-form, date-string-object-refused, date-to-primitive-refused, date-year-minus-zero-refused, date-object-arguments | `Date.parse` of another form; `new Date` of an object whose primitive is another form; the year `-000000`; objects with an accepted form (rule 13.7) | `unsupported`; the node values |
| intl-locale-list-unsupported, intl-other-locale-number-format, intl-other-locale-locale-compare, intl-other-locale-upper-case, intl-other-locale-array, intl-other-locale-supported-locales-of | another locale in a list and in each locale API (rule 13.9) | `unsupported` |
| intl-english-locale-apis | the same APIs with English locales | the node text, or `unsupported` |
| tools-global-read-only | assign and delete `globalThis.tools`, assign `tools` (rule 4.1) | three `TypeError`s; the property is not writable, enumerable or configurable |
| tool-error-message-not-cut | a tool error message of 5018 characters, caught (rule 4.5) | the whole message |
| nul-property-name | object keys that start with U+0000 in the result and through a tool call (rules 5.2, 5.4) | the node json; the keys stay in `$value` and in the arguments that the bridge saw |
| bridge-value-not-json-throws, bridge-value-object-throws | a bridge returns `INF`; a bridge returns an `ArrayObject` (rule 5.3) | `run()` throws `InvalidArgumentException`; the bridge saw 1 call |
| result-tojson-logs-kept, result-tojson-absent-global-unsupported, result-tojson-date-text-unsupported, result-tojson-output-cap, result-tojson-tool-call-not-sent | a `toJSON` of the result logs, reads `fetch`, parses another date form, logs past maxOutputBytes 100, calls a tool (rule 6.3) | the log kept; `unsupported` with the logs before it; `unsupported`; `limit` with the line that fits; ok, toolCalls 0 |
| result-tojson-stack-overflow-is-limit | a stack overflow in a `toJSON` of the result (rule 7.4) | `limit` |
| builtin-members | the own names of each owner of `Profile::BUILTIN_MEMBERS` (rule 13.4) | no difference (`[]`) |
| temporal-through-date-is-unsupported | `new Date(0).toTemporalInstant()` inside try (rule 13.4) | `unsupported`, the message for `Temporal` |
| date-parse-rfc2822-one-digit-day, date-text-without-digit-is-nan | `Mon, 9 Nov 2026 08:34:00 -0600`; `"undefined"`, `""`, `"now"`, `"Jan"` (rule 13.7) | the node values; NaN, no `unsupported` |
| sort-inconsistent-comparator | `(x, y) => x > y` and other comparators that are not consistent on 200 values (rule 13.10) | the V8 order, comparator call count and call checksum |
| math-v8-values | Math functions at inputs where the C library differs from V8, and `toString(radix)` (rule 13.11) | the V8 values |

## 17. Not in version 1

17.1 A program cannot pause for approval or user input. A call that needs it fails (rule 14.19).
17.2 There is no carrier for a replay journal between requests, and no host replay.
17.3 `ToolDefinition` has no annotations (read-only, destructive). A host package reads the annotations of its own tools: for the calls-that-ran hint (`HostBridge::annotations()`, rule 14.27) and for the annotations of execute_code in laravel/mcp (rule 14.36a). A program and a runner never see them.
17.4 There is no provider runner (Anthropic programmatic tool calling) and no kept sandbox.
17.5 A cancel reaches a runner only at a tool call (a bridge throws `RunAborted`). A cancel while the program computes and makes no call waits for `timeoutMs`. A stop message to the remote half outside a call needs a second channel in the `CodeRunner` interface; contract 1 has none.
17.6 In laravel/ai a call from a program does not end the agent run. A listener that throws on a direct call can end it; on a call from a program it gives the `host` envelope (rule 14.25). A public laravel/ai wrapper contract would close this gap.
