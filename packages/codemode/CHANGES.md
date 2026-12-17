# Changes in the contract

This file records the changes to the shared contract (SPEC.md and the conformance cases). Each change has its decision id and says if it is breaking. Breaking means: a runner or a host of version 0 must change its behavior.

## Version 1

### 0.2.0

- D68, breaking. `CodeRunner::run()` takes `mixed $input = null` as its last argument. The program reads it as the frozen global `input`. Null is JSON null. A value that is not JSON data throws `InvalidArgumentException`. A value nested more than 500 levels ends the run with `limit` before the program starts. Process protocol 3. Loader protocol `loader-5/harness-5`. `Contract::VERSION` stays 1.

### Core API

- D01, breaking. `CodeRunner::run()` takes `?RunInputs $inputs` as a fourth argument. `CodeMode\Contract::VERSION = 1`. Runner packages require `codemode/codemode: ^1.0`. One class per file; `src/Core.php` is removed.
- D31, breaking. `Limits` has no `maxSteps`. Each value must be an integer of 1 or more (`timeoutMs` 100 or more). `Limits::fromArray()` is new.
- D10, breaking. `RunResult::$noValue` is new.
- D02, breaking. `RunInputs` is new. `RunResult::$inputs` is new. Every round of a replay run sends the same inputs.
- D66, not breaking. Reserved `stats` keys `startMs`, `memoryPeakBytes`, `dynamicWorkers`. No money field.
- D43, breaking. `RunnerFault` enum and `RunnerUnavailable::$reason`, `::$toolCalls`.
- D26, breaking. `RunAborted` is new. The laravel/ai `RunStopped` is replaced by it.
- D51, breaking. `RunnerFactory` and `Closeable` interfaces are new.
- D08, not breaking. `SourceNormalizer`, `ToolNames`, `Signatures`, `ToolResult`, `Json` and `Profile` move into the core.
- D21, not breaking. `ToolDefinition` checks its name.

### Program and profile

- D04, breaking. The reference is `packages/codemode/reference/run-node.mjs` on node 26.13 with `TZ=UTC` and `LANG=en_US.UTF-8`. It does every rule that changes an outcome, the date and locale refusals included, so its outcome is `unsupported` where 13.7 or 13.9 refuse. A runner gives the reference outcome or `unsupported`. Conformance compares json with `===`. Time, memory and PHP-side expectations are written by hand.
- D05, breaking. Form 2 is an async arrow function or an anonymous async function expression with no parameters, after leading and trailing comments, `;` and one pair of parentheses are removed. A named function alone is form 1.
- D06, breaking. Strict mode on every runner.
- D11, breaking. Allow list `Profile::GLOBALS` and absent list `Profile::ABSENT_GLOBALS`. A name of `GLOBALS` that the engine lacks gets an `unsupported` accessor. An absent global ends the run with `unsupported`, also inside `typeof` and inside try. The case `no-network` now expects `unsupported`. Code from strings is `unsupported`; the global `Function` stays.
- D12, breaking. `limit` and `unsupported` end the run: no later tool call, no later log line, also when caught. A stack overflow stays catchable where the engine throws it.
- D13, not breaking. Labels are in the profile.
- D14, breaking. Intl.DateTimeFormat, the locale methods and `localeCompare` of printable ASCII text are in the profile, for 4 English locales. Other locales are `unsupported` everywhere. A V8 runner refuses, at run time, the option sets whose ICU text differs from node 26. A runner may answer on one host and give `unsupported` on another, never two values.
- D15, breaking. Date strings: a fixed set of accepted forms (with 1 to 9 fraction digits, `±HHmm`, RFC 2822). Other forms are `unsupported`.
- D16, breaking. Strings are UTF-16 on every runner.
- D19, breaking. Modules are `unsupported`.
- D03, not breaking. The time zone is UTC; `toString()` has the node zone name.

### Bridge and values

- D20, breaking. `tools` is frozen with a null prototype. An unknown or hidden name is a `TypeError` with the engine's text; the bridge is not called and the call is not counted. The host bridge must refuse unknown names.
- D22, breaking. A tool takes one plain object. Another argument is a `TypeError` with a fixed message.
- D23, breaking. Empty objects and list-keyed objects are `stdClass` in arguments and in `RunResult::$value`. Laravel bridges change them to arrays before a tool sees them.
- D24, breaking. Text tool results: only text that starts with `{` or `[` is decoded. `"1.10"` and `"42"` stay strings.
- D25, not breaking. A bridge Throwable that is not `ToolCallFailed` is thrown from `run()`. In laravel/ai a tool Throwable is `ToolCallFailed`, as for a direct call; only host code around the call gives a host fault, and the agent run goes on.
- D27, not breaking. Calls go to the bridge one at a time, in call order.
- D17, not breaking. A lone surrogate becomes U+FFFD at the host. The reference does the same, so it is compared.
- D18, breaking. Nesting depth is at most 500 levels.

### End of a run, errors, logs

- D28, breaking. A run ends when no call is in flight and the job queue is empty. Calls that are not awaited run, and their continuations run.
- D74, breaking. A top-level promise that nothing can settle ends the run at once with `runtime`.
- D29, breaking. An unhandled rejection fails the run.
- D10, breaking. A result that is not JSON is `runtime`.
- D30, breaking. Error message format: `Name: message` (`Name` alone for an empty message; `Error.isError` decides) or `Uncaught <JSON>`, no position, no advice, cut to 4096 bytes.
- D41, breaking. Log format: `NaN`, `[Function]`, `Name: message`, `String(v)` when JSON fails; five console methods, no prefix.
- D42, breaking. Logs are kept for a failed run.

### Limits and faults

- D32, breaking. One tool-call limit, default 50, with no fallback to the laravel/mcp catalog limit.
- D33, not breaking. Call `maxToolCalls + 1` is never sent; queued calls within the cap run. `toolCalls` counts every call passed to `ToolBridge::call()`, refused ones included.
- D34, breaking. `timeoutMs` starts at the program start, not at the runner start. The workerd and Cloudflare loaders send a `started` message.
- D35, not breaking. `run()` returns `limit` for a busy program within `timeoutMs + 1000` ms.
- D36, breaking. The output cap counts UTF-8 bytes of the result and the logs; the error message does not count. After the cap, the lines that fit stay.
- D37, not breaking. Memory past the cap is `limit`. Cloudflare rejects a value above 134217728 bytes.
- D38, breaking. Call depth: at least 1000 sync and 500 async. The process runner sends `maxStackBytes`.
- D39, not breaking. Every internal cap is `limit`.
- D40, not breaking. The host checks the source size.
- D44, breaking. A loss after the start is `limit` only when tied to this run's limit; else `RunnerUnavailable(lost)`.
- D45, breaking. One retry before the start. Cloudflare capacity is `RunnerUnavailable(capacity)`.

### Runners

- D52, not breaking. No state between runs. Cloudflare loads a new Worker per run. The sandbox has no kept lifetime.
- D64, breaking. The `bridge` setting takes `websocket` or `replay` only.
- D65, not breaking. The Cloudflare daily cap is counted in reserved blocks; the README states the overshoot bound and the measured cost of the check.
- D67, breaking. Protocol handshake: process protocol 2, loader `loader-4/harness-4`.
- D68, breaking. The process and sandbox runners use only the Rust engine. The `qjs` and Deno engines leave the runner.
- D73, not breaking. Harness integrity: the runner reads its outcome from state the program cannot reach.
- D75, breaking. Runner block keys: `driver`, `start_timeout_ms`, and `keep_connection` for workerd (default true) and Cloudflare (default false). `grace_ms`, `connect_timeout_ms`, `mode`, `engine`, `bwrap` and `lifetime` are removed; an unknown key is `misconfigured`.

### Host (Laravel packages)

- D48, breaking. New package `codemode/laravel` with the shared config, manager, facade, command, events, envelope, hints and description.
- D49, breaking. One file `config/codemode.php`, key `codemode`, env prefix `CODEMODE_`, top key `default`. Few env names. Blank env counts as unset: the manager replaces `''` from `Config::DEFAULTS` or removes the key.
- D50, not breaking. The manager checks the shared keys; the factory checks its own block. A bad value is `misconfigured`.
- D51, breaking. Drivers come from `extra.laravel.codemode-runners`, read per package from the `PackageManifest`. The five project drivers come from a fixed map and `class_exists()`, so `dont-discover` cannot remove them.
- D53, breaking. One command, `codemode:runners`; it skips drivers that are not installed unless `--all`. Setup scripts live in the runner packages under `vendor/bin`, `codemode-sandbox-image` included.
- D54, breaking. Event `ProgramExecuted` (with the source, the tool names and the keys that `null_as_absent` dropped) and `RunnerFailed`.
- D55, breaking. One envelope for both packages, with `toolCalls` and logs on every outcome, and the `unavailable`, `host` and `aborted` types. `result` is `RunResult::$json` as it is. The no-value note is part of the envelope.
- D46, not breaking. One text per runner fault reason; the host calls `report()`.
- D47, not breaking. No fallback runner.
- D56, not breaking. Hints for the model, on by default; they never change a value. New: a function that is defined and never called. The shape hint matches the QuickJS text.
- D57, breaking. `fixes.null_as_absent` is off by default. There is no TypeScript strip and no call of a function that the program never calls (open-weight fix 2a and 2b); a hint names it.
- D09, breaking. The host adds no implicit `return`. The setting is removed.
- D07, not breaking. The host removes one Markdown fence and corrects the line.
- D58, not breaking. The description has a hard byte budget and no "cheaper" line. In laravel/mcp it gives the program-name rule for tools found with search_tools.
- D59, breaking. laravel/mcp: the `CodeMode::class` key. execute_code covers only that list.
- D60, breaking. laravel/ai: `new CodeMode(tools: [...])` is the only shape. The middleware form, its options, `ProgrammaticAnthropicGateway` and the `~1.6.0` pin are removed.
- D69, breaking. Facade `Runner` with `extend`, `purge` and `fake`. The package fakes are removed.
- D70, breaking. No `now` or `seed` in config. The clock comes from `Carbon::now()`; a frozen Carbon clock also pins the seed to 1.
- D71, not breaking. `codemode.enabled` turns execute_code off without a deploy. In laravel/ai the `CodeMode` tool stays listed and answers that code mode is off.
- D72, breaking. Bridge checks before a tool runs: name, schema with JSON types, approval. A call that needs approval fails.

### Packages

- D61, not breaking. `php: ^8.2`, except laravel-ai (`^8.3`). Today only `json_validate()` (2 places) needs 8.3.
- D62, breaking. `codemode/laravel-mcp` and `codemode/laravel-ai` (`CodeMode\Ai\`) replace the `-codemode` names before v1.0.0. If Laravel adopts a package, only the Composer name changes.
- D63, not breaking. Tags v1.0.0; the engine is installed by a script with a checksum list; the sandbox image tag follows the package version and a script pulls or builds it; `codemode-workerd` checks the workerd version.

### Conformance cases

Changed: `unknown-tool`, `no-network`, `undefined-result-is-null`, `uncaught-tool-error`, `tool-call-cap`, `infinite-loop-hits-limit`. All cases compare json with `===`.

New: `pinned-clock`, `seeded-random`, `inputs-reported`, `utc-local-time`, `strict-mode`, `strict-mode-with`, `form-2-anonymous-async-function`, `form-2-leading-comment-and-parentheses`, `named-function-alone-is-form-1`, `form-2-with-parameter-is-form-1`, `explicit-null-has-value`, `non-json-result-is-runtime`, `absent-global-caught-still-fails`, `typeof-absent-global`, `globals-allow-list`, `function-constructor-unsupported`, `limit-not-catchable`, `labels`, `intl-en-utc`, `intl-zones`, `intl-other-locale-unsupported`, `date-parse-forms`, `date-parse-other-form-unsupported`, `utf16-strings`, `lone-surrogate-to-host`, `deep-value-limit`, `import-is-unsupported`, `hidden-tool`, `tools-null-prototype`, `non-object-arguments`, `empty-object-round-trip`, `list-keyed-object-round-trip`, `bridge-host-exception-propagates`, `bridge-abort-stops-run`, `promise-all-call-order`, `unawaited-call-runs`, `unawaited-call-continuation-runs`, `unhandled-rejection-fails`, `throw-non-error`, `long-error-message-cut`, `error-message-has-no-position`, `tool-call-cap-promise-all`, `slow-tool-counts-in-timeout`, `no-call-after-deadline`, `log-output-cap`, `memory-cap`, `recursion-depth-ok`, `deep-recursion-limit`, `source-64k-accepted`, `log-format-non-json`, `logs-kept-on-failure`, `no-state-between-runs`, `harness-integrity`, `harness-integrity-ok`, `never-settled-promise`, `missing-global`, `locale-compare-ascii`, `error-empty-message`, `bridge-refusal-counts`. Runner-process test: `intl-zones-exact`.

### After the independent check of version 1

The check confirmed 6 high, 10 medium and 4 low findings (H1 to H6, M1 to M10, L1 to L4). None changes a decision. Each fix makes the reference, the core or the wording agree with a rule.

SPEC.md wording:

- 2.11: `Json::encode()` is listed; it does not cap the depth (H5).
- 3.4: form 2 works on tokens; comments between the last `)` and the `;` are ignored, as the reference did.
- 4.2: `undefined` means `{}`; arguments after the first are ignored.
- 4.3, breaking for a runner that sent such a call: an argument whose `toJSON` gives no JSON object is the rule 4.3 `TypeError`; a `JSON.stringify` that throws is thrown at the call site. Neither reaches the bridge (H4).
- 4.9, 14.20: reserved words are `Profile::RESERVED_WORDS`. One `_` per character, not per byte (H6). A host name that is already a valid program name keeps it; suffixes skip names in use (M9).
- 5.2: PHP makes the top-level keys `"0"`, `"1"` integer keys; a bridge that echoes its arguments returns `(object) $arguments` (M1).
- 5.6: the `\udXXX` escape counts, also in log lines and error messages (H3).
- 6.3: the result is serialized when the run ends.
- 6.7, new: the order of end conditions (uncaught throw, unhandled rejection, never settled, result checks).
- 7.3: a runner may report `unsupported` before the program starts, with no logs and no calls.
- 7.4: other engines map the same operation to `limit`; a program-thrown `RangeError` with the V8 text also gives `limit`.
- 7.6, 10.2: a `name` or `message` getter that throws, and a `String()` that throws.
- 7.7: the limit texts are those of `Profile::MESSAGES`.
- 10.1: `console` has only the five methods.
- 13.7: `new Date(value)` applies ToPrimitive once (H2); the forms are `Profile::DATE_PATTERNS`; the RFC 2822 year has four digits (L4); the message holds the first 40 code points.
- 13.9: every locale API checks each locale, `supportedLocalesOf` too; `Intl.getCanonicalLocales` and `Intl.Locale` take any tag (M10).
- 14.15: the fence tag is matched in any case.
- 16.6: `globals-allow-list` has no `unsupported` alternative (M4). The `deep-value-limit` row says what the case does (M3). Rows for the new cases.

Reference and core:

- H1: the reference reads the program promise with its own `then()`, not with `await`.
- H2: `new Date(object)` checks the primitive of the object as a date text.
- H3: U+FFFD in the JSON parts of log lines and in `Uncaught <JSON>`.
- H4: the tool function checks the JSON text of the arguments.
- H5: `Json::encode()` has no depth cap; a value too deep for PHP gives a 501-level text.
- H6, M9: `ToolNames` as in 14.20.
- M1: the PHP and node tool fakes give the same values (`echo`, `get_item`, `get_user`).
- M6: `structuredClone` copies an own `cause`; its `DataCloneError` has `code` 25.
- M7: `Profile::DATE_PATTERNS` refuses the year `-000000`.
- M8: `import` and `export` as property names are not module syntax.
- L1: `RunResult` throws `InvalidArgumentException` for a json text that is not JSON.
- L2: a syntax error at the end of the input is on the last line of the source.
- L3: the reference command line refuses limits below the floors of rule 2.4.

New cases (70): one for each rule that changes an outcome and had none (M2, M3, M5), plus `structured-clone-error`. See SPEC.md 16.6. Changed: `globals-allow-list` (no `unsupported` alternative).

### Open problems of version 0, settled

1 by D11 and D12. 2 by D20. 3 by D24 (the host bridge). 4 by D23. 5 by D16. 6 by D27 and D28 (the order follows the reference). 7 by D29. 8 by D41. 9 by D03. 10 by D34. 11 by D37. 12 by D18.

### After the runner builds of version 1

Three runner builds (interpreter, engine, worker) and their checks reported 38 faults of the core and the wording. Each change below makes a rule say what the reference does, or makes the reference and the core follow a rule. Breaking means: a runner of version 1 must change.

SPEC.md wording:

- 1.4, not breaking: a `limit` for time, memory or an internal cap depends on the machine. Where either side ends with one, the outcomes are not compared; the calls and logs of the run that stopped are a prefix of the other's. Depth, tool-call and output limits stay compared. (D04)
- 1.5, not breaking: not compared, also where the program reads them as a value: engine error messages and stacks; whether a stack overflow occurs (also in `JSON.stringify`, `JSON.parse`, the RegExp compiler); `Function.prototype.toString` of a built-in or a tools function; values read from a stack; `RunError::$line` and `$column`. (D04)
- 2.11: `Json::encode()` walks the value without recursion and gives the 501-level text for a value deeper than 500 levels. It throws `InvalidArgumentException` for a value that is not JSON data. (D08, D18)
- 4.1, breaking for a runner where `globalThis.tools = {}` works: the global `tools` is non-writable, non-enumerable and non-configurable. (D20)
- 4.5, breaking for a runner that cut it: the program sees the whole `ToolCallFailed` message. (D30)
- 5.3, breaking: a bridge value that is not JSON data (`NAN`, `INF`, a resource, an object other than `stdClass`, a cycle) is a bridge fault; `run()` throws `InvalidArgumentException`; the program cannot catch it. (D23, D25)
- 6.3, breaking: a `toJSON` of the result is program code: its logs are kept and counted, `unsupported` and `limit` end the run; a tool call during it is not sent and not counted. (D10)
- 8.6, not breaking: `ArrayBuffer` memory counts. A runner in the host process caps at the memory that the host has left when that is lower. (D37)
- 12.11, not breaking: the cost of the cap check comes from `capMs` of the `started` message, not from a load test. The block may grow from 1 to the stated size. (D65)
- 12.13, not breaking: each runner README lists its own keys and the default of `start_timeout_ms`; the bound is per start attempt. (D75)
- 13.4, breaking: `Profile::BUILTIN_MEMBERS` lists the own names of each built-in, its prototype and each `Intl` constructor and prototype (125 owners, 810 names). A runner deletes other names and defines an `unsupported` accessor for a listed name that its engine lacks. `Date.prototype.toTemporalInstant` is such an accessor for `Temporal` on every runner. (D11)
- 13.7, breaking: the RFC 2822 day has one or two digits. A text with no ASCII digit gives NaN on every runner, without a parse (pattern `noDigit`). (D15)
- 13.9: `Intl.getCanonicalLocales` and `Intl.Locale` give the node value or `unsupported`. The workerd list covers whole methods, `supportedValuesOf` keys and time zone names, with the message `icuDiffers`. (D14)
- 13.10, new, breaking for a runner that is not V8: `sort` and `toSorted` give the V8 order and comparator calls, also for a comparator that is not consistent. (D04)
- 13.11, new, breaking for a runner that is not V8: Math functions give the V8 double; `toString(radix)` gives the V8 text. (D04)

Reference and core:

- `Json::encode()`: no recursion before the depth check, so PHP 8.2 does not crash (seen at about 25000 levels on PHP 8.2.36; `json_encode()` with depth 512 crashes too). `InvalidArgumentException` for a value that is not JSON data.
- `Json::decodeValue()`, `decodeArguments()`, `isValid()`: an object key that starts with U+0000 no longer throws `JsonException`.
- `ToolResult` catches `InvalidArgumentException` from `encode()`. `ReferenceRunner` reads the harness lines as arrays and the call arguments as text.
- `run-node.mjs`: the result is serialized before the run is marked as ended; a stack overflow in a `toJSON` of the program realm is `limit`; `toTemporalInstant` is an accessor; harness functions show `function <name>() { [native code] }`; stacks show `harness.js` for harness frames; the realm is checked against `BUILTIN_MEMBERS` before each run.
- `Profile`: `BUILTIN_MEMBERS`, the `noDigit` pattern, the one-digit RFC 2822 day, the message `icuDiffers`.

New cases (17): `tools-global-read-only`, `tool-error-message-not-cut`, `nul-property-name`, `bridge-value-not-json-throws`, `bridge-value-object-throws`, `result-tojson-logs-kept`, `result-tojson-absent-global-unsupported`, `result-tojson-date-text-unsupported`, `result-tojson-output-cap`, `result-tojson-tool-call-not-sent`, `result-tojson-stack-overflow-is-limit`, `builtin-members`, `temporal-through-date-is-unsupported`, `date-parse-rfc2822-one-digit-day`, `date-text-without-digit-is-nan`, `sort-inconsistent-comparator`, `math-v8-values`. No case changed.

### After the check of codemode/laravel

An independent check of the shared Laravel package found 13 faults (F01 to F13) and 19 places where section 14 was not clear. Each change below writes down what the package does now. Breaking means: a host package of version 1 must change.

SPEC.md wording:

- 14.6, not breaking: any other Throwable from a factory or a `Runner::extend()` closure, and a closure result that is not a `CodeRunner`, is `misconfigured`. A value of `enabled` that is not a boolean, an unknown top-level, `limits` or `fixes` key, and a block without `driver` are `misconfigured`. (D50)
- 14.16, not breaking: the size is measured after the fence removal; the message text is fixed. (D40)
- 14.18, breaking: the bridge reads its tool list once per run; a bridge object serves one run, and the host refuses a used bridge with `LogicException`. (D20)
- 14.19, not breaking: the bridge checks the keywords that constrain a value, with a local `$ref`, and ignores annotations. For a keyword that it cannot check it calls `report()` once per tool and run; the tool validates that part. (D72)
- 14.24, not breaking: `null_as_absent` works at the top level of the arguments only. (D57)
- 14.25, not breaking: `line` is null when the runner has none; the note is the last key. A Throwable that the bridge threw is a host fault, whatever its class. A tool list that throws gives the host message `The server failed while it listed the tools.` Any other Throwable from `run()` is `RunnerUnavailable(lost)`. (D25, D55)
- 14.27, not breaking: hints go only on a program error, each after one space; the never-called hint follows the note. The scan skips strings, template literal text, regular expression literals and comments. Top-level means bracket depth 0 at the start of a statement. A source with its own binding named `tools` gets no unknown-tool hint. The shape hint needs a last call that returned a value and a message that does not start with `TypeError: tools.`. (D56)
- 14.28, not breaking: the scope sentence is "Only the tools that this description names or counts can be called from a program.", because the tools of the `and N more` line can be called. (D58)
- 14.29, not breaking: in laravel/ai the first line is cut to 160 bytes with `...`, and a list that does not fit ends with `- and N more tools that do not fit in this description.` (D58)
- 14.31, not breaking: `ProgramExecuted` fires after each run that gives a `RunResult` and after the source-size limit, not after a runner fault, a host fault or a stop. `$runner` is the block name of `codemode.default`; `$source` is the source after the fence removal; `$toolNames` holds every call that reached the bridge, refused calls included. A Throwable from a listener goes to `report()`. (D54)
- 14.32, not breaking: with `enabled` false the command builds no runner and exits 0. (D53)

### After the host package builds

The builds of `codemode/laravel-mcp` and `codemode/laravel-ai` and their checks reported 27 items against the core, `codemode/laravel` and the wording. Each change below writes down what the packages do now. Breaking means: a host package of version 1 must change.

SPEC.md wording:

- 14.19, breaking for laravel/ai: the schema of a laravel/ai tool is the one that `ObjectSchema` builds, which closes every object. The bridge refuses unknown keys at every depth, also for a tool without `#[Strict]`. (D72)
- 14.21, breaking for laravel/ai: a laravel/ai tool result is the text of `(string) handle()`. A `McpTool` is read from the client result, so this rule applies to its content, structured content and `isError`. A `McpServerTool` text `MCP tool error.` or `MCP tool error: <text>` is `ToolCallFailed`; its image, audio and resource content reaches the program as the wrapper text. (D24)
- 14.23, not breaking: in laravel/mcp, `ToolInvoker` turns a `RunAborted` from `handle()` and a result that it cannot encode into an error result, which is `ToolCallFailed`. laravel/ai fires the tool events for each call from a program that reaches the tool. (D25)
- 14.25, not breaking: a `code` argument that is missing or is not a string gives the program error row with type `syntax` and `line` null; nothing runs. `Host::execute()` does this. (D55)
- 14.27, not breaking: the message with its hints is cut to 4096 bytes on a UTF-8 character boundary; each key of the shape hint is cut to 40 bytes with `...`. (D56)
- 14.28, not breaking: the name rule says that a colliding name gets `_2`, `_3` and so on in this description. (D58)
- 14.35, not breaking: a tool under both keys is merged when the two entries are the same class name or the same object; other forms are a duplicate name, which laravel/mcp refuses. (D59)
- 14.39, not breaking: an entry that is not a tool, and two entries with one tool name, throw `InvalidArgumentException`. (D60)
- 15.3, not breaking: the sentences about the version 0 code are removed. (D61)

Core:

- `ToolResult::fromText()`: a text that is valid JSON and nests deeper than `json_decode()` reads (512 levels and more) gives a value of 501 levels, so the program gets `limit` (rule 5.5). Before, the program got the text as a string. A deep text that is not JSON stays a string. (D18, D24)

### After the check of the demo app

An adversarial check of the demo app found that the line of rule 14.8 disagrees with rule 14.4, and that rule 15.5 does not say what `codemode-workerd --install` does. Breaking means: a host package or an app of version 1 must change.

SPEC.md wording:

- 14.8, not breaking: the app line is `Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools`. `config('codemode.enabled')` gives `''` for a line `CODEMODE_ENABLED=`, so the agent lost code mode while the manager kept it on. `Runner::enabled()` reads the value as the manager does. (D71)
- 14.14, not breaking: the facade list names `Runner::enabled(): bool`, which the facade already had. (D69)
- 15.5, not breaking: `codemode-workerd --install` installs workerd into the user cache and exits 0; it needs no token. (D63)

### After the cap counter fix

On 2026-12-12 the Cloudflare loader refused runs at its cap of 60000 while Cloudflare counted about 44,000 Dynamic Workers for the day. The block scheme of rule 12.11 lost each count that a loader isolate reserved and did not use, and most loader isolates serve few starts. Breaking means: a runner of version 1 must change.

SPEC.md wording:

- 12.11, not breaking: the loader adds 1 for each start, a refused start too, and reserves no blocks. A start may begin before its count is stored; the README states by how much real starts can pass the cap. `/health` with the token gives the day, the count and the cap (a new `cap` key). The cost of the check may also come from `bench/cap-check.php`. (D65)

### After the fiber fix

PHP before 8.4 cannot switch fibers inside a destructor. Before the fix, the interpreter runner gave the program error `unsupported` there for a correct program with `await`. Breaking means: a runner or a host of version 1 must change.

SPEC.md wording:

- Rule 12.14 and the `misconfigured` row of section 11, breaking for the interpreter runner (it has the change); a host needs no change: the interpreter runner in a destructor on PHP before 8.4.

### After the open-weight loop on version 1

In a test loop with open-weight models on version 1, gpt-oss-20b ended 22 of its 83 programs with `main();` after `async function main() { ... return x }`. None gave a value: 10 gave no value and 12 failed with `Unhandled rejection: ...`. The hint "Await each tool call or add .catch() to it." came 12 times and fixed 0, because the call that is not awaited is `main()`, not a tool call. A host hint text changes. No runner changes.

SPEC.md wording:

- 14.27, not breaking: new hint "result not returned". When the last statement drops the result of a top-level async function of the program (`<name>()`, `await <name>()`, `<name>().then(...)`, or `(async () => { ... })()`), the source has no `return` at bracket depth 0, the name occurs only in its declaration and that call, and the function returns a value, the host adds `The program calls <name>() but does not return its result. Replace the last statement with return await <name>();` (for the async function expression: "The program calls an async function but does not return its result. Start the last statement with return."). On a run with no value it follows the note. On an unhandled rejection it takes the place of "Await each tool call or add .catch() to it.", except when a tool call at bracket depth 0 is not awaited. (D56)

An independent check found cases where the new hint was false. Five sources with an unhandled rejection from another promise (a tool call in the function that is not awaited, a `.then()` or a `const p = tools.x()` that is not awaited, a second async function that is dropped, an async IIFE with a tool call that is not awaited) got the new hint, and the fix gave the same failure. `main(42);` and `show(main());` got a hint with no arguments, and the fix broke the program. `if (c) main();` and the same body of `else`, `while` and `for` got the hint, and the fix removed the condition. A function whose only return is `return console.log(x)` or `return undefined` got the hint, and the fix again gave no value. A message near 4096 bytes ended in the middle of a hint. The 22 run-file programs and the 16 corpus programs still get the hint.

SPEC.md wording:

- 14.27, not breaking: on an unhandled rejection, the "result not returned" hint takes the place of the unhandled-rejection hint only when each `tools.` and each `Promise`, at any depth, comes directly after `await`, and the source has no other `async` keyword. (D56)
- 14.27, not breaking: the "result not returned" hint needs a call of `<name>` with no arguments, a last statement that is not the body of `if`, `else`, `while`, `for`, `with` or `do`, and a return value that is not `undefined`, `void ...` or `console.<x>(...)`. (D56)
- 14.27, not breaking: a hint that does not fit in full in the 4096 bytes of the message is left out. Before, the message with its hints was cut. (D56)

### After the app trial: syntax errors at the end of the input

A trial on an app found that the interpreter runner gave `SyntaxError: Unexpected: )` at column 22 for the 21-character source `if (true) { return 1;`. The `)` came from the form 1 wrapper. The interpreter runner now gives `SyntaxError: Unexpected end of input` at the end of the last line. A stray `}` is reported at its place in the source. No case changes.

SPEC.md wording:

- 3.7, not breaking: an error at the end of the input is on the last line, at the column after its last character. The reference does this since L2. (D07)

### After the app trial: host texts, hints and annotations

A trial of the Laravel packages on a real app found faults in the texts that a model reads, in the hints, in the config and in the annotations of execute_code. Breaking means: a runner or a host of version 1 must change. No runner changes and no conformance case changes.

SPEC.md wording:

- 14.4, not breaking: env names for the five keys of `limits` (`CODEMODE_TIMEOUT_MS`, `CODEMODE_MAX_TOOL_CALLS`, `CODEMODE_MAX_OUTPUT_BYTES`, `CODEMODE_MAX_MEMORY_BYTES`, `CODEMODE_MAX_SOURCE_BYTES`) and for `description_bytes` (`CODEMODE_DESCRIPTION_BYTES`). Before, an app had to publish the config to lower the tool-call limit. (D49)
- 14.25, not breaking: a run with a value gets a `note` when a hint applies (pending promise, unknown keys). The rows keep their keys; `note` is still the last key. (D55, D56)
- 14.27, not breaking: when a hint follows and the message does not end with `.`, `!` or `?`, the host adds `.` first. Before: `TypeError: tools.nope is not a function tools.nope is not a tool.` (D56)
- 14.27, not breaking: a program name of a tool of the server outside the scope gets `tools.<x> is not in code mode. Run <MCP name> with execute_tools, not in a program.` when execute_tools is listed. (D56)
- 14.27, not breaking: new hint "unknown keys". laravel/mcp schemas allow keys that `properties` does not list, so `tools.list_orders({ state: "paid" })` ran with no filter and the program gave a wrong answer with `ok` true. The answer now names each unknown key, the tool and its keys. The call still runs. Fixture: `packages/laravel/tests/Fixtures/unknown-keys.json`. (D56)
- 14.27, not breaking: new hint "pending promise". `const r = tools.list_orders({}); return r.count;` gave `ok` true, no value and no hint about the missing `await`. (D56)
- 14.27, not breaking: the shape hint names the keys of the nested object that the program read (`In the last tool result (tools.get_order), customer was an object with keys ...`). Before, it named only the top-level keys. (D56)
- 14.27, not breaking: "Do not repeat calls that change data." comes only when a tool of the run is not read-only (MCP `readOnlyHint`). (D56)
- 14.28, not breaking: the description says "Return only the fields and numbers that the answer needs, not whole tool results." In the trial a small model returned whole tool results from 5 of 10 programs. (D58)
- 14.28, not breaking: the description says "The tools below exist only inside a program. You cannot call them directly." and names the scope tools that the server also lists directly. In the trial models called names of the signatures as direct MCP tools and got `Tool [x] not found.` (D58)
- 14.28, not breaking: the limits line names the step limit of the runner in use (the interpreter runner), the real ceiling of that runner. (D58)
- 14.29, not breaking: the wording of the laravel/mcp name list when every name fits. The code did not change. (D58)
- 14.35, not breaking: a plain entry of `$tools` may also be under `CodeMode::class`. The code did not change. (D59)
- 14.36a, not breaking: the annotations of execute_code come from the tools in scope. Before, execute_code was always `openWorldHint` true with no `readOnlyHint`, so a client that asks to approve each tool that is not read-only asked for every program, also with a read-only scope. (D59)
- 14.36b, not breaking: with the trait, a direct `tools/call` of a catalog tool gets the place to call it after `Tool [x] not found.` The JSON-RPC code stays -32602. (D59)
- 17.3, not breaking: a host package reads the annotations of its own tools; `ToolDefinition` still has none. (D59)

### After the check of the app trial fixes

An independent check of the two sections above found eight problems. Five are fixed here. No conformance case changes.

SPEC.md wording:

- 14.27, not breaking: the "pending promise" hint fired on correct programs that keep a tool promise in an array or object and await it later (`const list = [a, b]; await Promise.all(list)`). Now a value in an array or object literal is a read only when the program returns the literal, or reads a key or an item of the binding that holds it and never settles that binding. (D56)
- 14.27, not breaking: the "unknown keys" hint repeated the refusal of a tool that names the key itself (`Unknown argument [state]. Allowed: ...`). A call that failed or was refused gets no such hint when the error message has each of its unknown keys as a whole word. (D56)
- 14.28 and 14.38, not breaking: laravel/ai has `new CodeMode(tools: [...], direct: [...])`. The description names the tools of `direct:` that are also in `tools:` as the exception to "You cannot call them directly". Before, the sentence was false for a tool in both places. (D58, D60)

Runners, no contract change:

- Interpreter runner: an unclosed string is reported at its opening quote, as V8 does. Before, it was one line later, or one column after the quote (rule 1.5 does not compare positions).
- Interpreter runner: a list costs 32 bytes per item in the memory estimate (`Meter::LIST_ITEM_BYTES`), not 64. PHP uses about 21. Before, `new Array(1e6).fill(0)` (8 MB in V8) got the memory limit.
- workerd and Cloudflare runners (`worker/forms.js`): when the wrapped source does not parse, or closes the wrapper early, the loader parses the source alone. A missing `}` is now `SyntaxError: Unexpected end of input` at the end of the last line, and a stray `}`, `)` or `]` is `Unexpected token '<x>'` at its place. Before, every error was `Unexpected token`, and a stray `}` had the position of the wrapper. The Cloudflare runner gets this at its next deploy.

### After the core dump check of the process runner

The relay process of `--inbox` was dumpable for the whole run, and the engine until its kernel layers. A sandbox test that sent SIGABRT to the engine made one core of the relay for each provider. A core is a copy of the process memory, and the relay copies tool results. No SPEC change and no conformance case change.

Runners, no contract change:

- Process and sandbox runners (`codemode-engine`): the first lines of `main` set `RLIMIT_CORE` 0 and `PR_SET_DUMPABLE` 0, before the engine reads the run message. The relay of `--inbox` sets them again before it reads an input file. New engine builds and a new image; `EngineChecksums` has the new SHA-256 values.
- Process and sandbox runners: a form 1 source that ends too early is now `SyntaxError: Unexpected end of input` at the end of the last line, as in the interpreter and workerd runners. Before, the engine named the `)` or `}` of its wrapper (`unexpected token in expression: ')'` for `if (true) { return 1;`). A stray closing token was already reported at its place.

### After the check of the core dump work

A check found PHP crashes and processes that could still leave a core. A tool result of 200000 levels or more crashed the host PHP of the process, sandbox, workerd and Cloudflare runners when it was dropped, and of the interpreter runner for a chain of objects that are not `stdClass`. A deep result next to NAN or another object crashed PHP when the host freed the exception of `Json::encode()`. No SPEC change and no conformance case change: no limit that a program can see changed.

Shared code (`packages/codemode`):

- New `CodeMode\HostValue::release()`: frees a host value one level at a time. It walks arrays and the properties of objects of any class, visits an object once (a cycle ends), and walks each PHP reference once.
- `Json::encode()`: the exception for a value that is not JSON data has no arguments in its trace and no previous exception. With `zend.exception_ignore_args=0` (the PHP default) a trace kept the deep value alive, and PHP crashed when the host freed the exception. The messages did not change.
- `NoCoreDump` moved from `CodeMode\Testing` to `CodeMode`, because the workerd sidecar uses it in production.
- `ReferenceRunner` frees each tool result with `HostValue::release()`.

Runners, no contract change:

- Interpreter runner: `ToolGateway` uses `HostValue::release()` in place of `Teardown::releaseHostValue()`, which walked only arrays and `stdClass`.
- Process and sandbox runners: `Session` frees each tool result with `HostValue::release()`. The engine sets SIGSEGV and SIGBUS to their default action before its seccomp filter. Before, the stack guard handler of Rust could not reset the signal (seccomp blocks `rt_sigaction`), so a fault repeated until the CPU limit and a `kill -SEGV` did not end the engine. A stack overflow of the engine now ends by SIGSEGV, not SIGABRT; both are `lost`. New engine builds and a new image.
- Sandbox runner: each container starts with `--ulimit core=1:1`. Docker does not pass the core limit of its client to a container, so a crash of `sh` or `awk` there (they copy tool results for the mailbox and replay bridges) went to the core handler of the host.
- workerd and Cloudflare runners: `WorkerdRunner` frees each tool result with `HostValue::release()`. The `Sidecar` starts `workerd` with a core limit of 1 byte (`NoCoreDump::command()`).
- Tests: the bootstraps of runner-process, runner-sandbox and the demo app call `NoCoreDump::apply()`, so their node and php children start with a core limit of 1 byte.

### After the setup commands

The owner decided on 2026-12-12 to replace the seven hand steps of the workerd runner with two artisan commands. No SPEC change and no conformance case change: what a program sees did not change. Rule 14.32 still says that `codemode/laravel` ships one command; it now ships three. The rule was not changed in this round: the owner decides its new text.

Laravel package (`codemode/laravel`), no contract change:

- New `codemode:install {runner}`. It checks the runner package (it prints the `composer require` line, or, when stdin is a terminal, it asks, runs Composer and goes on in a new PHP process with `--no-interaction`), runs the setup script of the package as a child process, and writes `CODEMODE_RUNNER` and the runner's own lines to the env file. It keeps every other byte and the mode of the file; a second run changes nothing. workerd: `vendor/bin/codemode-workerd --install`, one line on bwrap, a new `CODEMODE_WORKERD_TOKEN` when the file has none (never printed; `--force` makes a new one), `--socket` for a unix socket under `storage/codemode`. `process` and `sandbox` run `return 1` and run their script only when that fails. `cloudflare` never deploys: it prints the deploy command and the env names.
- New `codemode:start`. It runs the long-lived process of a runner in the foreground for a process supervisor; today only workerd has one. URL, token and `--timeout-ms` (from `limits.timeout_ms`) come from the config, so it works after `config:cache`. The token goes to the sidecar in its environment, never in its arguments. With ext-pcntl the sidecar takes the place of the artisan process (`pcntl_exec`), so a SIGKILL of the command leaves no sidecar and no workerd; without it, a shell stops the sidecar when PHP dies. It refuses a URL that is already served, `--bwrap` on a TCP URL, and a TCP URL with no token. bwrap stays off by default (changed later: see "After the bwrap default").
- New manifest keys for a third-party runner package: `extra.laravel.codemode-install` and `extra.laravel.codemode-start`, driver name => a `vendor/bin` script of the same package.
- New dependencies: `illuminate/process`, and `vlucas/phpdotenv` (Laravel's env loader; `laravel/framework` requires it already).
- After two independent checks, these faults were fixed:
  - Without a terminal, `codemode:install` no longer runs Composer, and the new PHP process after Composer runs with `--no-interaction`. Before, a package that stayed missing started copies of the command without end.
  - The env file is read with phpdotenv rules: a token line with only a comment is empty and gets a new token; a line inside a multi-line quoted value is not changed; a comment on a changed line and the spaces around `=` stay. The file is written to a new file and renamed over the old one (in place when a rename cannot keep the owner or replace the file).
  - `codemode:start` gives the sidecar no name that the app's env file sets (a short list of names that the sidecar needs always stays), so the values of the app's `.env` do not reach it. It refuses a URL with a path or a scheme other than `http`, an empty or relative socket path, and a runner name with no block and no driver (exit 1). A lock file next to the socket (or under `storage/codemode` for TCP) stops a second `codemode:start` that starts at the same moment.
  - Without ext-pcntl, the sidecar writes after the earlier lines of a stdout file, not over them.
  - The bwrap lines of both commands name `codemode:install workerd --socket` when the URL is TCP. `--socket` writes the real path of the storage directory. `codemode:runners` names `php artisan codemode:start` when the workerd sidecar does not answer (an added line; the setup line of rule 14.32 stays).

Runners, no contract change:

- workerd runner: `vendor/bin/codemode-workerd --check --bwrap` runs `workerd --version` in the bwrap sandbox of `--bwrap` and says whether bwrap can run workerd on the host (`Sidecar::bwrapCheck()`).
- workerd runner: workerd gets no open file of the sidecar's process: each fd above 2 goes to workerd as `/dev/null`. With `codemode:start`, the sidecar takes the place of the artisan process, and artisan can hold the artisan file and `storage/logs/laravel.log` open; before, workerd (also in bwrap) got them.
- workerd runner: the sidecar runs the real path of the binary, so a relative `WORKERD_BIN` or `XDG_CACHE_HOME` also works in bwrap. The text for a missing or old workerd names the install for the user that runs the sidecar, `php artisan codemode:install workerd`, and the install dir.

### After the chat-client trial

A trial with chat-style clients on an app with 21 tools in code mode found three faults. The execute_code description had 15336 bytes, so tools/list grew from 4962 to 21229 bytes, and one client cut its tool list at about 20000 bytes and lost the last 5 tools. 2 of 23 programs read fields that a result with no declared shape did not have, and came back ok with null and no note. One small model returned whole tool results (30114 bytes in 5 of 6 programs) and then counted in its own context. No conformance case changes: what a program sees did not change. A hint never changes a value.

SPEC.md wording:

- 14.29, breaking: `description_bytes` is null by default. Then the budget is 6144 bytes when search_tools is listed (laravel/mcp) and 16384 bytes when it is not (laravel/ai). Before, both hosts had 16384. An earlier test with small models found that a 6 KB description cost less and did not score worse than a 16 KB one. laravel/ai keeps 16384, because without search_tools a tool that is listed by name only has no schema that the model can read. In laravel/mcp, search_tools gives the input schema of such a tool, but not its result type. `CODEMODE_DESCRIPTION_BYTES=16384`, or `'description_bytes' => 16384` in the published file, gives the old size to both hosts. Upgrade: an app that published `config/codemode.php` before this change has `env('CODEMODE_DESCRIPTION_BYTES', 16384)` and keeps 16384 in laravel/mcp. Change that line to `'description_bytes' => env('CODEMODE_DESCRIPTION_BYTES'),` to get 6144. On the demo routes the laravel/mcp description went from 11951 to 6108 bytes (corpus) and from 15391 to 6072 bytes (shop, admin). (D58)
- 14.28, not breaking: the description has the line "Promise<unknown> means that the tool declares no result shape. Do not guess field names. If you do not know them, first return JSON.stringify(<result>).slice(0, 500)." when a signature returns `Promise<unknown>` (rule 14.33). A tool that is listed by name only does not count. A tool with an output schema already had a typed result, in laravel/mcp and in laravel/ai (laravel/mcp server tools and MCP client tools); new tests show it. (D58)
- 14.27, not breaking: new hint "null result". A run that succeeded after a tool call that ran gets the shapes of the last tool results when the result is null, when the result holds null at its first level and no tool result holds null, or when a program with a top-level `return` returned no value. For a null result and for no value, there is no hint when a tool null can be the cause: a call returned null, or a tool result holds null as an array item or under a key that the source names. In the case of no value, the hint starts with `The program returned undefined.` and takes the place of the note `The program returned no value. End it with return <answer>.` (rule 14.25, not breaking). (D55, D56)
- 14.27, not breaking: new hint "whole result". A run that succeeded gets `The result is the whole result of tools.<name> (<N> bytes).` (or `holds`, for an item or a value of the first level; `(<k> results, <N> bytes)` for k copies from one tool) and the advice to return only the needed fields, when that value is equal to a tool result and its JSON has more than 2048 bytes. Whole results of 3533 to 13111 bytes were the fault in the trial; results of 196 to 1702 bytes were answers. In the shop corpus (133 programs), one program gets it (`claude/shop/haiku/a/t07`, which returns the whole result of `get_coupon_report`, 3241 bytes), and no program gets the null-result hint. (D56)
- 14.27, not breaking: the shape text describes nested arrays to 3 levels. Before, a tool result of 480 nested arrays gave an 18728-byte shape, and the 4096-byte rule left out the whole null-result hint. (D56)
- 14.32, not breaking: the rule now says that `codemode/laravel` ships three commands (`codemode:runners`, `codemode:install`, `codemode:start`). The section "After the setup commands" left this sentence open. The rest of the rule is about `codemode:runners` and did not change. (D53)

Laravel packages, no contract change:

- `codemode/laravel`: `Description::defaultBytes()`, `Description::DEFAULT_BYTES` (16384), `Description::DEFAULT_BYTES_WITH_SEARCH` (6144) and `Description::UNKNOWN_LINE` are new. `Settings::$descriptionBytes` and the `$bytes` argument of `Description` are `?int`; null is the default of the host. `Config::DEFAULTS['description_bytes']` is null. `Hints::nullResult()`, `Hints::wholeResults()`, `Hints::WHOLE_RESULT_BYTES`, `Hints::RETURNED_UNDEFINED` and `Hints::MAX_SHAPE_LEVELS` are new; `Hints::forSuccess()` takes the `RunResult`, and `Hints::describe()` takes an optional level. `Envelope::success()` takes a third argument, `$replaceNote`. The protected `Host::successHint()` is now `Host::successNote()`, which returns the note and that flag.
- `codemode/laravel-mcp`: the corpus test expects the whole-result note of `claude/shop/haiku/a/t07`.
- After two independent checks, these faults were fixed:
  - The null-result hint came for a program that read a field whose value in the tool result is null (`return order.coupon_code;`). Now a null of a tool result under a key that the source names stops the hint for a null result and for no value.
  - A program with `return` that returned undefined got `The program returned no value. End it with return <answer>.` and then the hint. Now the hint starts with `The program returned undefined.` and takes the place of that note.
  - The unknown-result line said "first return Object.keys() of the result". For a text or an array result, Object.keys() gives indexes. Now it says "first return JSON.stringify(<result>).slice(0, 500)".
  - The whole-result hint added the bytes of two copies of one tool result under "the whole result". Now it says `the whole results of tools.<name> (2 results, <N> bytes)`.
  - A very deep tool result made the shape text so long that the 4096-byte rule left out the whole null-result hint. Now nested arrays are described to 3 levels.
  - The texts said that search_tools gives "the schemas" of a tool that is listed by name only. It gives the input schema only, not the result type. SPEC 14.29, the config comment and the READMEs now say this.

### After the bwrap default

The owner decided on 2026-12-13: bwrap of the workerd sidecar is on when it can run. Before, it was off by default and `codemode:start --bwrap` turned it on. No conformance case changes: what a program sees did not change.

SPEC.md wording, not breaking:

- 12.13: the workerd block has the key `bwrap` again, with a new meaning: the setting of `codemode:start` (`true`, `false` or `null`). The runner does not use it; the factory refuses another value (rule 14.6), so a value such as `1` makes the workerd runner `misconfigured`. `bwrap` is no longer in the list of removed keys. The Cloudflare block has no `bwrap` key.
- 14.4: the published file reads `CODEMODE_WORKERD_BWRAP` for `runners.workerd.bwrap`.

Laravel package (`codemode/laravel`):

- `codemode:install workerd` runs `vendor/bin/codemode-workerd --check --bwrap`. bwrap can run: it writes `CODEMODE_WORKERD_BWRAP=true` and, when no URL is set, the unix socket URL under `storage/codemode` (bwrap needs a unix socket). bwrap cannot run and a person is at a terminal: it writes `CODEMODE_WORKERD_BWRAP=false`, gives the reason and exits 0. bwrap cannot run with no terminal or with `--no-interaction`: it writes no env line, gives the reason, names `--no-bwrap` and exits 1; a setting that says `true` becomes blank. New `--no-bwrap`: no check, and `CODEMODE_WORKERD_BWRAP=false`.
- A URL that is set (a line of the env file, or a config value from outside the file) stays. A TCP URL keeps bwrap off: at a terminal the install goes on with bwrap off, with no terminal it fails. `--force` does not change the URL; `--socket` replaces it.
- The install warns when the workerd block of a published config has no `bwrap` key: then `codemode:start` does not read the setting.
- `codemode:start` obeys the setting. `true`: it runs the check and starts workerd in bwrap, or fails with the reason. `false`: it starts without bwrap and says so in one line. Not set: it tries bwrap; at a terminal it says why bwrap is off and starts without it; with no terminal or with `--no-interaction`, it fails unless `--no-bwrap` is given. New `--no-bwrap`; `--bwrap` and `--no-bwrap` override the setting for one start, and both together are an error (exit 2).
- `codemode:runners` prints the bwrap setting of a workerd block (`bwrap setting: on`, `off`, `not set`, or `not read` when the block has no `bwrap` key). It is the setting, not the state of a running sidecar.

Breaking for an existing deploy: a process supervisor that runs `codemode:start` with no `CODEMODE_WORKERD_BWRAP` line now fails (exit 1, and the supervisor restarts it again and again) when bwrap cannot be on: on a TCP URL (the old default URL), in a container that blocks user namespaces, or on a host with no bwrap. Before, the same deploy started without bwrap. Upgrade: before you deploy, as the user of the program, run `php artisan codemode:install workerd --socket` (a unix socket, and bwrap on when it can run) or `php artisan codemode:install workerd --no-bwrap` (bwrap off, the URL stays), or add `--no-bwrap` to the command of the program. Then restart the program. The README of `codemode/laravel` ("Upgrade of a deploy from before the bwrap default") has the steps.

After two independent checks, these faults were fixed:

- A URL from outside the env file (a process env var) that was equal to the default URL counted as not set: the install wrote a socket URL and `CODEMODE_WORKERD_BWRAP=true` that had no effect, and the next `codemode:start` failed. A `CODEMODE_WORKERD_BWRAP=false` from outside got `true` in the env file in the same way. Now a value from outside the env file wins, as in the env loader: a URL from outside is set (`--socket` cannot replace it); `false` from outside gives bwrap off with no check; `true` from outside fails the install when bwrap cannot run, also at a terminal; another value fails. The install says when a line that it writes differs from the value from outside.
- A fault of workerd (not found, or too old, for example through `WORKERD_BIN`) in `--check --bwrap` was reported as "bwrap cannot run workerd on this host". At a terminal, the install then wrote `CODEMODE_WORKERD_BWRAP=false`. Now only the line `codemode-workerd: bwrap cannot run workerd on this host: ...` of the script is a bwrap reason. Another fault stops `codemode:install` and `codemode:start` with exit status 1 and the text of the fault, also at a terminal, and the setting does not change.
- The terminal test of both commands counted `APP_ENV=testing` as a terminal. Now only stdin decides; the tests bind a command class with a fixed answer.
- With an old published config (no `bwrap` key), `codemode:start` said that `CODEMODE_WORKERD_BWRAP` is not set and told you to set it. Now it names the missing key and the line to add.
- With no terminal, `codemode:start` advised a plain `codemode:install workerd`, which also fails with no terminal. Now it names `codemode:install workerd --socket` for a TCP URL and for a socket directly in `/tmp`, and else only `--no-bwrap` and the setting. The install names `--socket` for a socket in `/tmp` too.
- The text for a socket path that is too long showed the path without the base path (a console component cuts it). Now it gives the length and the full path on a plain line.
- `codemode:start` said nothing about `--bwrap` or `--no-bwrap` for a runner that is not workerd. Now it says that they are for workerd only.
- Two `codemode:start` runs at the same moment could both find no socket directory. The one whose `mkdir` lost said "Cannot create the directory" and not "already served" (seen once in the demo test of two starts). Now it checks the directory again after a failed `mkdir`.
- The README lists all that workerd sees in bwrap, and says that workerd can read and write every file in the directory of the socket, so the socket needs a directory of its own. It also says that a value of `CODEMODE_WORKERD_BWRAP` other than `true` or `false` makes the runner `misconfigured`.

Runners, no contract change:

- workerd runner: `Sidecar::bwrapCheck()` gives the reason `bwrap runs only on Linux, and this host runs <OS>` on a host that is not Linux. `WorkerdRunnerFactory` accepts the key `bwrap`.

### After the Cloudflare install trial

On 2026-12-13 an install of the Cloudflare runner in a new Laravel app on the owner's account worked, and found these faults. No conformance case changes: what a program sees did not change. The loader protocol stays `loader-4/harness-4`, and the loader that is deployed now needs no redeploy.

SPEC.md, not breaking:

- 12.10: the runner does not retry a start that the daily cap refused (reason `capacity`, a message that starts with `The daily cap of `). Before, each refused run made 2 starts, and the day's count grew by 2. The PHP side reads the text that the deployed loader sends; it reads no new field.
- 14.28: the memory of the limits line is the cap that the runner in use enforces. The workerd and Cloudflare runners cannot take `max_memory_bytes`: the line says 128 MB for them, not the 64 MB of the default config.
- 14.32: `codemode:runners` does not run a block that is not the default runner and is not set up. It prints `not set up (php artisan codemode:install <driver>)`, makes no connect, and counts no fault. The rule says what set up means for each driver. Before, an app with only the Cloudflare runner exited 1: `codemode/runner-cloudflare` installs `codemode/runner-workerd`, and the check of the workerd block connected to `http://127.0.0.1:8787` (also the default port of `wrangler dev`), gave `unreachable` and named `codemode:start`. For a cloudflare fault the setup step names the Worker of the URL and the env file, never the bare deploy script.

Laravel package (`codemode/laravel`):

- `codemode:install cloudflare` with a URL and a token makes one `GET /health` with the token. It answers: the command gives the loader version and the day's count and cap, and writes `CODEMODE_RUNNER=cloudflare`. A refused token, another loader version, no token secret on the Worker, or no answer: exit 1 with the reason and the next step, and no `CODEMODE_RUNNER` line. Before, it said "The cloudflare runner has a URL and a token" and exited 0 also with a wrong token.
- `codemode:install cloudflare` with no URL and no token offers the deploy at a terminal: it finds wrangler (`WRANGLER`, `PATH`, `node_modules/.bin`), needs 4.156 or later, reads the account (`CLOUDFLARE_ACCOUNT_ID`, else `wrangler whoami --json`: one account, a choice by name, or `wrangler login`), asks the Worker name (it must start with `codemode-`) and the daily cap, says what the deploy does, and deploys after a yes (default no). Then it checks the Worker as above. With no terminal or with `--no-interaction` it never deploys: it prints the full command and the next step and exits 0, as before. It never prints the account ID, the URL or the token. Before, the install took three steps (install, deploy by hand, install again).
- `codemode:install sandbox` without the package says that `codemode/runner-sandbox` is not released yet, names the released runners and exits 1. It does not run Composer. `codemode:runners` shows the block as `not installed (codemode/runner-sandbox is not released yet)`. With the package installed it works as before.
- The execute_code description: see rule 14.28 above.
- `codemode:install cloudflare` with a cached config checks the URL and the token of the env file when they differ from the cached config, and says that the app reads them only after `php artisan config:cache`. Before, after a deploy or a new token, it checked the old cached token, gave "refuses the token" and a step that made a new token again; with a cached config that had no URL, it offered a deploy although the env file had the Worker.
- After a failed deploy script, `codemode:install cloudflare` says that the output of the script tells what changed. Before, it said "Nothing was written to the env file" also after the script had put a new token.
- A Worker with no `RUNNER_TOKEN` (HTTP 503): `codemode:runners` and `codemode:install cloudflare` name a deploy that makes a new token, not `--keep-token` (a code-only deploy sets no token).
- The comments of the published config name `php artisan codemode:install cloudflare`, not the bare deploy script, and say that `codemode/runner-sandbox` is not released yet.

Runners, no contract change:

- Cloudflare runner, `bin/codemode-cloudflare-deploy`:
  - It writes `CODEMODE_CLOUDFLARE_WORKER=<name>` to the env file. With no `--name` it takes that line, else the name in `CODEMODE_CLOUDFLARE_URL`, else `codemode-runner`. Before, a redeploy that forgot `--name` went to `codemode-runner`.
  - Before a deploy, when the env file does not hold the URL and the token of this name, it asks wrangler whether a Worker of this name is on the account. If it is, it stops (exit 2) and names `--name` and the new `--replace`. This applies to `--keep-token` too, because a code-only deploy sets the code and the cap of that Worker. Before, the default name wrote over a Worker of another app and rotated its token.
  - When the env file holds a Worker of this name on another workers.dev subdomain (another account), it stops before the new token (exit 2) and names `CLOUDFLARE_ACCOUNT_ID` and `--replace`. The check comes after the deploy, because the script cannot see the subdomain of an account before it: the code and the cap of that Worker are deployed, its token does not change.
  - Before a deploy that makes a new token, it checks that it can write the env file; if it cannot, it stops (exit 1) and changes nothing on the account. If the write fails after the secret is put, it says that the Worker has a new token, that each app server gets HTTP 401, and gives the command that makes a new token again. Before, a read-only env file lost the new token, and the message did not say that the token had changed.
  - With no `--daily-cap`, a redeploy keeps the cap that the Worker has now (`GET /health` with the token of the env file); `--keep-token` stops (exit 2) when it cannot read it. It prints the cap as a number. Before, `--keep-token` set the cap back to 1000 and printed no number.
  - An option with no value gives `<option> needs a value` (exit 2), not a bash error.
  - `WRANGLER` can be a command with arguments (`npx wrangler`), split at spaces, with no eval. A command that is not found gives a clear error.
  - It keeps the owner, the group and the mode of an existing env file (a new file gets 600), and replaces its lines in place. For a symlinked env file it writes the target, and the link stays. When a rename cannot keep the owner and the group, or the folder is read-only, it writes the file in place, as `EnvFile` of `codemode/laravel` does. Before, it changed 644 to 600, and a web server of another user could not read the file.
  - It deploys from a copy in a temp folder that it removes, also after a fault: wrangler writes nothing in `vendor`.
  - A failed deploy starts with one short line: what failed, and what to check (`wrangler whoami`, `wrangler login`, the Workers Paid plan, the workers.dev subdomain). The wrangler output has no account ID and no workers.dev subdomain.
  - After a new token it says to run `config:cache` again and to give each app server the new token line.
- Cloudflare runner: the fault texts name `vendor/bin/codemode-cloudflare-deploy --keep-token --name <the Worker of the URL>`, never the bare script. For a Worker with no `RUNNER_TOKEN` (HTTP 503) they name the deploy with a new token, with no `--keep-token`. `CloudflareRunner::check()` (one `GET /health`), `CloudflareRunner::workerName()` and `CloudflareRunner::tokenCommand()` are new.
- workerd runner: `WorkerdRunner` takes an optional `tokenCommand`: the command in the 503 fault text (no `RUNNER_TOKEN`). With none, the text names the update command, as before.
- workerd runner: `StartFault::retryable()` is false for a refusal of the daily cap (`StartFault::DAILY_CAP_TEXT`).

### After the outside review of 2026-12-13: settings and versions

An outside code review found these faults on 2026-12-13. No conformance case changes: what a program sees did not change.

SPEC.md:

- D50, D71, breaking for a host and a runner factory. 14.6, 14.8, 12.13: a boolean setting takes `true`, `false`, the integers `1` and `0`, and the strings `"1"`, `"0"`, `"true"` and `"false"`. `0`, `"0"` and `"false"` are off. Laravel's `env()` gives the string `"0"` for the line `CODEMODE_ENABLED=0`: before, that value was on for `Runner::enabled()`, execute_code stayed listed, and each run gave `misconfigured`. An operator who wrote `0` to turn code mode off got a broken tool. Now `CODEMODE_ENABLED=0` turns code mode off. This applies to `enabled`, `hints`, `fixes.null_as_absent`, and `keep_connection` and `bwrap` of the workerd and Cloudflare blocks. Any other value (`yes`, `on`, `""` given to a factory, `2`) stays `misconfigured`, with the same text as before. `bwrap` keeps `null` as not set. This replaces the line of "After the bwrap default" that `1` and `0` make the workerd runner `misconfigured`.
- D01, D62, D63, not breaking. 2.2, 15.2, 15.4, 15.5, 15.6: the owner decided on 2026-12-13 that the first release of each package is 0.1.0, for contract 1 (the contract version stays 1). A package requires `codemode/codemode: ^0.1`, not `^1.0`. A package name can still change before v1.0.0; after v1.0.0 no package is renamed. The sandbox image tag is `codemode-sandbox:0.1`, not `codemode-sandbox:1.0`. `codemode/runner-sandbox` is not in the first release. This replaces `^1.0` in the line of D01 and "Tags v1.0.0" in the line of D63.

Core package (`codemode/codemode`):

- `CodeMode\BooleanSetting::tryFrom(mixed $value): ?bool` is new. It gives `true` or `false` for the values of rule 14.6, and `null` for each other value. A host and a runner factory use it, so that each reads a boolean setting the same way.

Laravel package (`codemode/laravel`):

- `Settings` and `RunnerManager::enabled()` read `enabled`, `hints` and `fixes.null_as_absent` with `BooleanSetting`.
- The default `image` of the sandbox block is `codemode-sandbox:0.1`.
- The comments of the published config say that `0` turns code mode off, and that `1` and `0` are good values of `CODEMODE_WORKERD_BWRAP`.

laravel/ai package (`codemode/laravel-ai`):

- `CodeMode` keeps a `WeakReference` to the agent of each execute_code call in flight, not the agent. When an `InvokingTool` listener that runs after the one of this package throws, `handle()` does not run and its entry stays. Before, that entry kept the agent alive for the life of the tool object, and the map grew with each such call. Now the entry does not keep the agent alive, `invokedBy()` removes the dead entries, and the map holds at most `CodeMode::MAX_IN_FLIGHT` (100) entries.

Runners, no contract change:

- workerd and Cloudflare runners: the factory reads `keep_connection` and `bwrap` with `BooleanSetting`.
- Sandbox runner: `Image::TAG` is `codemode-sandbox:0.1`. Its tests read the engine version from `EngineChecksums::VERSION`. A test that needs the image skips when the image is not there or is old (another `codemode.protocol` label or `codemode.version`); `SANDBOX_REQUIRE_IMAGE=1` makes it fail instead. The suite never builds or pulls the image.

### After the fresh-app checks of the install (2026-12-13)

Two installs in a new Laravel app (the process runner with the engine from a local server, and the Cloudflare runner with a fake wrangler) found these faults. No conformance case changes: what a program sees did not change.

SPEC.md, not breaking:

- 14.32: for a cloudflare fault, `codemode:runners` names a deploy only for a fault that a deploy fixes (another loader version, the daily cap, no token secret, a refused token). A `max_memory_bytes` above the cap, a block that is not valid and a refusal of the platform name their own fix. Before, every `misconfigured` and `capacity` fault named a deploy with `--keep-token`.

Laravel package (`codemode/laravel`):

- `codemode:install process` always runs `vendor/bin/codemode-engine-install`. The script downloads nothing when the engine of this version is in place, so an upgrade replaces an older engine. Then it runs `return 1` on the engine and writes `CODEMODE_RUNNER=process` only when that works. Before, it ran `return 1` first and skipped the script when an engine ran, also an engine of an older version.
- `codemode:install process -- --to=<path>` writes `CODEMODE_PROCESS_BINARY=<absolute path>` (a relative path is taken from the app root) and says so. Before, it wrote only `CODEMODE_RUNNER=process`, exited 0, and the runner looked for the engine in `vendor`. With `CODEMODE_PROCESS_BINARY` set and no `--to`, it runs no script and does not change that file; it checks it with `return 1`.
- `codemode:install process` says that each deploy must run `php artisan codemode:install process --no-interaction` after `composer install`: the engine is in `vendor/`.
- After a failed engine script, the form `-- --from=<path>` comes only when no arguments were given and the script names `--from`. Before, it came after each failure.
- `codemode:install cloudflare` with no URL and no token, with no terminal or with `--no-interaction`, exits 1 with the deploy steps. Before, it exited 0, and a deploy script could not tell "installed" from "not deployed".
- The guided deploy asks wrangler whether a Worker of the name is on the account before the confirm. If one is, it says so in plain words and asks for another name. Before, the deploy script refused the name with `--name` and `--replace` in its text. The Worker name and the daily cap show their default as a placeholder: an empty answer takes it, and typed text is the whole value. Before, the default was prefilled, and typed text went after it (`codemode-runnercodemode-shop`, `1000100`). The summary shows the first 6 characters of the account ID, not the account name, which on a personal account is the login email.
- The version fault of `codemode:install cloudflare` says its sentence once.
- When the URL names no Worker, the fault lines take the name of `CODEMODE_CLOUDFLARE_WORKER` of the env file. Before, they said `NAME`.

Runners, no contract change:

- process runner: the key `binary` must be an absolute path. A path that is not absolute gives `RunnerUnavailable(misconfigured)` in `ProcessRunnerFactory::make()` and in `ProcessRunner::run()`. Before, a relative path was taken from the working directory: it worked in artisan (the app root) and failed on the web (`public/`).
- process runner: an engine file that is not executable gives `misconfigured` with `chmod 755 <path>` and the install command. Before, it gave `not_installed` with "no engine at <path>". The `not_installed` text names `php artisan codemode:install process --no-interaction`, and for an engine in `vendor/` it says to run the install after each `composer install`.
- process runner: the 404 text of the release names what the local build needs (cargo, gcc, zig, `rustup target add <cpu>-unknown-linux-musl`). The 404 text of a `--url` base says that the base holds the asset file directly, not the root of the releases.
- Cloudflare runner, `bin/codemode-cloudflare-deploy`: the wrangler output that it prints after a fault has no account data. After an auth error wrangler prints the login email, a table of the accounts (name and ID) and the token scopes; the script drops the table, the scopes and the list of accounts, and replaces each account ID, email address and workers.dev host. It runs wrangler with `WRANGLER_HIDE_BANNER=true`, `FORCE_COLOR=0` and `NO_COLOR=1`. Before, it replaced only the ID of `CLOUDFLARE_ACCOUNT_ID` and the `https://` workers.dev URLs. Each failure of a wrangler call ends with the hint too; before, the failure of the check for a Worker of the name ended with the wrangler log.
- Cloudflare runner: the `max_memory_bytes` fault names the setting to lower and says that a deploy does not change the cap. The empty `.wrangler` folders of the source tree are removed.

### After the review of the two tracks of 2026-12-13

A review of the settings work and the install work together found these faults. No conformance case changes: what a program sees did not change.

SPEC.md, not breaking:

- 14.6: the commands `codemode:start`, `codemode:install` and `codemode:runners` also read the `bwrap` setting with `BooleanSetting`. Before, the factory took `CODEMODE_WORKERD_BWRAP=1` and `0`, but `codemode:start` refused them, `codemode:install workerd` refused them from outside the env file, and `codemode:runners` printed no bwrap line for them.
- 12.13: the Cloudflare block has the key `worker` (`CODEMODE_CLOUDFLARE_WORKER`, `null` for not set). The runner puts it in the deploy command of a fault text when the URL names no Worker. Before, that command said `NAME`. A value that is not a Worker name of the deploy script is `misconfigured` (rule 14.6).
- 14.32, 15.5: for the process runner, the setup step of `codemode:runners` is `php artisan codemode:install process`, which runs the script; the cause line still shows the fault message, which names the script. Before, 15.5 said that `codemode:runners` names the script.

Laravel package (`codemode/laravel`):

- `codemode:start` takes the bwrap settings `1`, `"1"` and `"true"` as on, and `0`, `"0"` and `"false"` as off. `codemode:runners` shows them as `on` and `off`.
- `codemode:install workerd` takes `1` and `0` from outside the env file. It compares an outside value with the line it writes by value, so `1` and `true` give no warning. With no terminal, when bwrap cannot run, it keeps a line that says `0`, as it keeps `false`. Before, it blanked that line.
- `codemode:install process` with `CODEMODE_PROCESS_BINARY` set and script arguments (`-- --from=<path>`, `-- --url=<base>`) runs the script with them and `--to=<that path>`. Before, it dropped the arguments, ran no script and exited 0, so the old engine stayed. With no arguments it still only checks that engine.
- `codemode:install sandbox` runs `return 1` after it builds the image, and writes `CODEMODE_RUNNER=sandbox` only when that works. When it does not, it exits 1 and names the image of the block. Before, it wrote the line also when the block named another image (for example `codemode-sandbox:1.0` of an old env file).
- The published config has `'worker' => env('CODEMODE_CLOUDFLARE_WORKER')` in the cloudflare block.

Runners, no contract change:

- Cloudflare runner: `CloudflareRunner` takes `worker` (the Worker name), and the factory reads the key `worker`.
- Sandbox runner: with a shared sandbox user, the replay bridge gives the input file of each round its own name. Before, each round used one name, and an exec that was stopped could remove the input of the next round late (the next round then gave `lost`, exit code 2). In the suite, `ReplayTest` failed in about half of the full runs.

### After the sandbox release decision (2026-12-13)

The owner decided on 2026-12-13 that `codemode/runner-sandbox` is in the first release (0.1.0). No conformance case changes: what a program sees did not change.

SPEC.md, not breaking:

- D63. 15.4: `codemode/runner-sandbox` is in the first release. This replaces the sentence "`codemode/runner-sandbox` is not in the first release" in "After the outside review of 2026-12-13: settings and versions".
- D63. 15.5: the row of `codemode-sandbox-image` said that the script pulls an image that the release publishes, and that `--build` needs the musl target and zig. Both were wrong. No image is published, and `--build` is the only mode. It needs the installed static musl engine of `codemode/runner-process` and docker or podman.

Laravel package (`codemode/laravel`):

- `DriverRegistry::UNRELEASED`, `DriverRegistry::unreleased()` and `DriverRegistry::released()` are removed. `codemode:install sandbox` without the package gives the `composer require` line, and at a terminal offers to run Composer, as for each other runner. `codemode:runners` shows `not installed (composer require codemode/runner-sandbox)`. This replaces the line on `codemode:install sandbox` without the package in "After the Cloudflare install trial".
- `codemode:install sandbox`, when the runner does not work: it first checks that docker or podman is in `PATH`. When it is not, the command exits 1, runs no script and writes nothing; it names the other provider when only that one is in `PATH`. Then it runs `vendor/bin/codemode-engine-install` of `codemode/runner-process` with no arguments, then the image script. When the engine script fails, it exits 1 and names `php artisan codemode:install process`. Before, it ran only the image script, which failed in a new app: Composer installs no engine.
- `codemode:runners` names `php artisan codemode:install sandbox` as the setup step of the sandbox runner (rule 15.5). Before, it named the bare image script, which exits 1 without `--build`.
- The comment of the sandbox block in the published config gives `composer require codemode/runner-sandbox` and `php artisan codemode:install sandbox`. `composer.json` suggests `codemode/runner-sandbox`.
- `codemode:install sandbox` uses only the provider of the sandbox block (`CODEMODE_SANDBOX_PROVIDER`). A `--provider=` after `--` with another value stops the command before any script: it exits 1, names `CODEMODE_SANDBOX_PROVIDER` and writes nothing. Before, the command built the image with the provider of the argument and checked the runner with the provider of the block. On a host with only podman this gave a wrong cause. On a host with both, it wrote `CODEMODE_RUNNER=sandbox` for a runner that uses docker. Arguments after `--` with no `--provider=` now get the provider of the block; before, the image script built with docker.
- `codemode:install sandbox` names `CODEMODE_SANDBOX_IMAGE` after a failed check only when the block names another image than `codemode-sandbox:0.1`.

Runners, no contract change:

- Sandbox runner: before the first run, `Image::check()` reads the label `codemode.engine.sha256` of the image. When the label is missing or is not the pinned SHA-256 of a static musl engine of this version, each run gets `misconfigured` with the rebuild command. An engine patch release keeps the tag `codemode-sandbox:0.1`, so the protocol label alone does not stop an image of the old engine.
- Sandbox runner: a test that needs the image now also skips when the label `codemode.engine.sha256` is not a pinned engine. This replaces the skip rule (protocol label or `codemode.version`) in "After the outside review of 2026-12-13: settings and versions".
- Sandbox runner: each container starts with `--entrypoint ""`. The image check reads only the labels, so an image with the correct labels and another `ENTRYPOINT` passed it, and the `ENTRYPOINT` ran before the command of the runner. Now only the command of the runner runs. The check still does not verify the engine file in the image.
- Sandbox runner: with no engine, `codemode-sandbox-image` names `php artisan codemode:install sandbox`, which installs the engine and builds the image. Before, it named `php artisan codemode:install process`, which writes `CODEMODE_RUNNER=process`.

### After the first runs on GitHub and the real Cloudflare deploy (2026-12-13)

No contract change and no conformance case change.

- `codemode/interpreter`: a match no longer stops on a JIT warning of PCRE. PCRE cannot compile a pattern with some thousand groups with its JIT: PHP gives a warning and matches without JIT. The handler of a run threw on the warning, so the run ended with `unsupported`. PCRE 10.47 gives the warning for each such pattern. The result is now the result of the match, or the `limit` of the frame memory cap.
- `codemode/interpreter`, tests only: the child PHP process of the attack tests loads `mbstring`, `ctype` and `intl` when they are shared modules. It starts with no ini file, so on such a PHP build it had no `mbstring`.
- `codemode/laravel`: `codemode:install cloudflare` checks the Worker again for up to 30 seconds after its own deploy, also when the Worker says that it has no token or refuses the token. A new token secret takes some seconds to work. Before, the first check could fail with "no `RUNNER_TOKEN`", the command named a second deploy and did not write `CODEMODE_RUNNER`. When the token still does not work after 30 seconds, the command says to run it again and names no deploy. With no deploy in the same run, the text for a refused or missing token first says to run the command again if the deploy was in the last minute.
- `codemode/laravel`: `codemode:install cloudflare` warns when the count of the day is at the daily cap, and gives the command that raises the cap.
- `codemode/runner-cloudflare`: the deploy script removes color codes from the wrangler output that it shows after a fault, drops the line with the path of the wrangler credentials, and writes `~` for the home folder. The path of the home folder holds the user name of the machine.
- `codemode/laravel-mcp`: `composer.json` suggests `codemode/runner-sandbox`.

## Version 0


### Added conformance cases

Added by the interpreter runner (Path A). The meaning of the existing cases did not change. Node 26 gives the expected result for each new case.

- New tool `echo` in the shared tools. It returns its arguments.
- `arrow-function-form-with-semicolon`: source form 2 with a trailing `;` and newline.
- `tool-arguments-are-plain-data`: `undefined` and functions are dropped, a `Date` becomes its ISO text.
- `catch-error-types`: `TypeError`, `ReferenceError`, `SyntaxError` from `JSON.parse`, `` `${error}` ``, and `finally`.
- `json-details`: property order (index keys first), dropped values, `NaN`, `-0`, `Date`, indentation.
- `sort-default-and-stable`: default sort compares strings; a comparator sort is stable.
- `closures-and-loop-bindings`: a new `let` binding per iteration, closures, function hoisting.
- `coercion-and-equality`: `+` and `-` coercion, `==` against `===`, truthiness, `typeof null`.
- `promise-all-rejects-on-first-tool-error`: `Promise.all` over tool calls rejects with the first tool error.

### Open problems (settled in version 1)

1. **Unsupported names: an error the program can catch, or a failed run?** SPEC.md says that the interpreter "returns an `unsupported` error" for `fetch`, `require`, `setTimeout` and the other names in the list. The case `no-network` expects that a program can catch the error from `fetch`. The interpreter runner now does this:
   - A construct outside the profile (`class`, generators, getters, labels, tagged templates, BigInt, `import`) fails the run before the program starts. The type is `unsupported`. No tool is called.
   - A global name outside the profile (`fetch`, `require`, `process`, `setTimeout`, `eval`, `Symbol`, `Proxy`, ...) throws a `ReferenceError` with the message "X is not available in this runtime (line N). advice". The program can catch it. If it does not, the type of the run error is `unsupported`.
   
   Proposal: put this rule in SPEC.md.

2. **The case `unknown-tool` has no expected error type.** The interpreter runner gives a `runtime` error (`TypeError: tools.no_such_tool is not a function ... Tools: ...`) and does not call the bridge. A runner that sends the call to the bridge gets a `tool` error from `FakeBridge`. Proposal: choose one type. `runtime` is better, because the program has the bug, and the message can list the tools.

3. **Who turns a text tool result into a value?** SPEC.md says: structured content, else the parsed JSON when the text is JSON, else the text. `ToolBridge::call()` returns plain data and does not say which side parses. The interpreter runner uses the value from the bridge as it is: a string stays a string. Proposal: the bridge does this step, so that all runners give the same value.

4. **`[]` from PHP is ambiguous.** A tool result of `[]` can be an empty list or an empty object. The interpreter runner makes it an empty array, and `stdClass` an object. `RunResult::$value` has the same problem in the other direction: `{}` and `[]` both decode to `[]`. `$json` is exact. Proposal: document this, and tell bridges to return `stdClass` (or `new ArrayObject`) for an empty object.

5. **String length.** JavaScript counts UTF-16 code units: `'😀'.length` is 2. The interpreter runner counts code points: `'😀'.length` is 1. Text in the Basic Multilingual Plane gives the same answer. A lone surrogate becomes U+FFFD. Proposal: allow this difference in the profile, or require UTF-16 counting from all runners.

6. **Order of promise callbacks.** The interpreter runner has no job queue. A tool call gives a settled promise, async functions run to the end when they are called, and `then` callbacks run at once. `Promise.resolve().then(f); g();` runs `f` before `g`; in node, `g` runs first. Results of glue code are the same. Proposal: say in SPEC.md that a program must not depend on this order.

7. **Unhandled rejections.** SPEC.md has no rule. The interpreter runner fails the run when a rejected promise was never awaited, caught or combined at the end, like node: "Unhandled promise rejection: Error: ... Await the promise or add .catch() to it." The type is `tool` when a tool call failed, else `runtime`. Proposal: put this rule in SPEC.md and add a case.

8. **Format of a log line for values that are not JSON data.** SPEC.md says "other values as JSON". It does not say what to do with `undefined`, `NaN`, functions, errors, `Map` or a cycle. The interpreter runner writes `undefined`, `NaN`, `[Function: name]`, `Name: message`, `{}` and `[object Object]`. Proposal: use node's short forms for these values, and add a case.

9. **Time zone.** SPEC.md says "Date (UTC basics)". It does not say which time zone `getHours()` and `toString()` use. The interpreter runner uses UTC as the local time zone. Proposal: require UTC, so that results do not depend on the host.

10. **The time limit cannot stop a slow tool.** The interpreter runner checks the time before and after each tool call, and every 1024 steps. A tool that takes 30 seconds is not stopped; the run fails with a limit error after the tool returns. Proposal: say that the bridge must apply its own time limit per call.

11. **Memory is measured, not exact.** The interpreter runner measures the PHP heap of the run, checks it every 1024 steps, and reserves memory before large strings and arrays. A run can go a little above `maxMemoryBytes` (in tests, by less than 5%) before it stops. The PHP `memory_limit` of the host must be higher than `maxMemoryBytes`.

12. **JSON nesting depth.** SPEC.md has no limit. The interpreter runner stops `JSON.stringify` and `JSON.parse` at 1000 levels with a `RangeError` or `SyntaxError`, and the parser stops programs that nest brackets more than 500 levels. Proposal: put both numbers in the Limits section.
