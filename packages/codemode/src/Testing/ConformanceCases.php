<?php

declare(strict_types=1);

namespace CodeMode\Testing;

use Closure;
use CodeMode\Contracts\CodeRunner;
use CodeMode\ErrorType;
use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Json;
use CodeMode\Limits;
use CodeMode\Profile;
use CodeMode\RunInputs;
use CodeMode\RunResult;
use ArrayObject;
use InvalidArgumentException;
use LogicException;
use stdClass;

/**
 * The conformance cases of contract version 1 (SPEC.md section 16).
 *
 * Every expected value that node can give comes from the reference harness:
 * bin/codemode-reference-check runs each case on ReferenceRunner and fails
 * when a case and the reference disagree. The parts that node cannot give
 * are written by hand; each such case says which in $handWritten.
 *
 * A runner package runs the suite in one of two ways:
 *
 *     it('passes', fn (ConformanceCase $case) => expect($case->check(fn () => new MyRunner))->toBe([]))
 *         ->with(ConformanceCases::dataset());
 *
 *     expect(ConformanceCases::failures(fn () => new MyRunner))->toBe([]);
 */
final class ConformanceCases
{
    private function __construct() {}

    /**
     * The tools of every case: the fakes of reference/fakes/conformance.mjs.
     *
     * @return array<string, Closure(array<string, mixed>): mixed>
     */
    public static function tools(): array
    {
        $items = [
            1 => ['id' => 1, 'name' => 'pen', 'price' => 10, 'tags' => ['office']],
            2 => ['id' => 2, 'name' => 'ink', 'price' => 20, 'tags' => ['office', 'refill']],
            3 => ['id' => 3, 'name' => 'pad', 'price' => 30, 'tags' => []],
        ];

        return [
            'list_ids' => fn (array $a): array => ['items' => array_keys($items)],
            // Only an integer id of an item: "1", 1.5 and true are not found, as in the node fake.
            'get_item' => fn (array $a): array => is_int($a['id'] ?? null) && isset($items[$a['id']])
                ? $items[$a['id']]
                : throw new ToolCallFailed('Item '.Json::encode($a['id'] ?? null).' not found.'),
            'get_user' => fn (array $a): array => ['id' => $a['id'] ?? null, 'name' => 'Ada', 'email' => null],
            'plain_text' => fn (array $a): string => 'not json',
            // The arguments as a value. {} and {"0": ...} are a PHP list at the top level (rule 5.2);
            // as stdClass they stay objects (rule 5.3).
            'echo' => fn (array $a): array|stdClass => $a === [] || array_is_list($a) ? (object) $a : $a,
            'slow' => function (array $a): string {
                usleep(300_000);

                return 'slow done';
            },
            'refuse' => fn (array $a): never => throw new ToolCallFailed('Refused: the bridge did not run refuse.'),
        ];
    }

    /**
     * The cases as a Pest dataset: name => [case].
     *
     * @return array<string, array{ConformanceCase}>
     */
    public static function dataset(): array
    {
        $dataset = [];

        foreach (self::all() as $case) {
            $dataset[$case->name] = [$case];
        }

        return $dataset;
    }

    /**
     * Run every case. Each case gets a runner from the factory.
     *
     * @param  Closure(): CodeRunner  $factory
     * @return array<string, list<string>> case name => failure lines, only for cases that fail
     */
    public static function failures(Closure $factory): array
    {
        $failures = [];

        foreach (self::all() as $case) {
            $lines = $case->check($factory);

            if ($lines !== []) {
                $failures[$case->name] = $lines;
            }
        }

        return $failures;
    }

    /**
     * @return list<ConformanceCase>
     */
    public static function all(): array
    {
        $tools = self::tools();
        $nest = 'const nest = (n) => { let v = 0; for (let i = 0; i < n; i++) v = [v]; return v; };';

        return [
            // Version 0 cases. Json is compared with === (D04).
            new ConformanceCase(
                name: 'return-literal',
                source: 'return 1 + 2;',
                tools: $tools,
                expectJson: '3',
                expectNoValue: false,
                expectToolCalls: 0,
            ),
            new ConformanceCase(
                name: 'arrow-function-form',
                source: 'async () => { const r = await tools.get_user({ id: 7 }); return r.name; }',
                tools: $tools,
                expectJson: '"Ada"',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'tool-call',
                source: 'const r = await tools.get_user({ id: 7 }); return { id: r.id, name: r.name };',
                tools: $tools,
                expectJson: '{"id":7,"name":"Ada"}',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'loop-over-tool-calls',
                source: <<<'JS'
                    const { items } = await tools.list_ids({});
                    let total = 0;
                    for (const id of items) {
                      const item = await tools.get_item({ id });
                      total += item.price;
                    }
                    return { total, count: items.length };
                    JS,
                tools: $tools,
                expectJson: '{"total":60,"count":3}',
                expectToolCalls: 4,
            ),
            new ConformanceCase(
                name: 'promise-all',
                source: <<<'JS'
                    const { items } = await tools.list_ids({});
                    const all = await Promise.all(items.map((id) => tools.get_item({ id })));
                    return all.filter((i) => i.tags.includes('office')).map((i) => i.name).sort();
                    JS,
                tools: $tools,
                expectJson: '["ink","pen"]',
                expectToolCalls: 4,
            ),
            new ConformanceCase(
                name: 'caught-tool-error',
                source: <<<'JS'
                    try {
                      await tools.get_item({ id: 99 });
                      return 'found';
                    } catch (e) {
                      return { failed: true, message: e.message, isError: e instanceof Error };
                    }
                    JS,
                tools: $tools,
                expectJson: '{"failed":true,"message":"Item 99 not found.","isError":true}',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'uncaught-tool-error',
                source: 'const item = await tools.get_item({ id: 99 }); return item;',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Tool,
                expectMessage: 'Item 99 not found.',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'unknown-tool',
                source: 'return await tools.no_such_tool({});',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            new ConformanceCase(
                name: 'uncaught-runtime-error',
                source: 'const x = null; return x.name;',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessagePrefix: 'TypeError',
            ),
            new ConformanceCase(
                name: 'syntax-error',
                source: 'const = ;',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Syntax,
                expectToolCalls: 0,
            ),
            new ConformanceCase(
                name: 'console-log-captured',
                source: 'console.log("a", 1, { b: [2] }); return null;',
                tools: $tools,
                expectJson: 'null',
                expectNoValue: false,
                expectLogs: ['a 1 {"b":[2]}'],
            ),
            new ConformanceCase(
                name: 'undefined-result-is-null',
                source: 'const x = 1;',
                tools: $tools,
                expectJson: 'null',
                expectNoValue: true,
            ),
            new ConformanceCase(
                name: 'empty-array-and-object',
                source: 'return { a: [], b: {} };',
                tools: $tools,
                expectJson: '{"a":[],"b":{}}',
                check: fn (RunResult $r): array => $r->value['b'] instanceof stdClass && $r->value['a'] === [] ? [] : ['value: expected b as stdClass and a as []'],
            ),
            new ConformanceCase(
                name: 'number-format',
                source: 'return [10 / 2, 0.1 + 0.2, 1e21, -0, 7 % 3, 2 ** 10, 1 / 3];',
                tools: $tools,
                expectJson: '[5,0.30000000000000004,1e+21,0,1,1024,0.3333333333333333]',
            ),
            new ConformanceCase(
                name: 'modern-syntax',
                source: <<<'JS'
                    const user = await tools.get_user({ id: 1 });
                    const { name, email = 'none', ...rest } = user;
                    const label = `${name} <${user.email ?? 'no email'}>`;
                    const deep = user?.profile?.city ?? 'unknown';
                    const merged = { ...rest, tags: [...['a'], 'b'] };
                    return { label, deep, email, merged };
                    JS,
                tools: $tools,
                expectJson: '{"label":"Ada <no email>","deep":"unknown","email":null,"merged":{"id":1,"tags":["a","b"]}}',
            ),
            new ConformanceCase(
                name: 'map-and-set',
                source: <<<'JS'
                    const { items } = await tools.list_ids({});
                    const byTag = new Map();
                    const seen = new Set();
                    for (const id of items) {
                      const item = await tools.get_item({ id });
                      for (const tag of item.tags) {
                        seen.add(tag);
                        byTag.set(tag, [...(byTag.get(tag) ?? []), item.name]);
                      }
                    }
                    return { tags: [...seen].sort(), office: byTag.get('office'), size: byTag.size };
                    JS,
                tools: $tools,
                expectJson: '{"tags":["office","refill"],"office":["pen","ink"],"size":2}',
            ),
            new ConformanceCase(
                name: 'text-tool-result',
                source: 'const t = await tools.plain_text({}); return typeof t + ":" + t.toUpperCase();',
                tools: $tools,
                expectJson: '"string:NOT JSON"',
            ),
            new ConformanceCase(
                name: 'no-network',
                source: <<<'JS'
                    try {
                      await fetch('http://example.com/');
                      return 'reached';
                    } catch (e) {
                      return 'blocked';
                    }
                    JS,
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: 'fetch is not available in this runtime.',
                expectToolCalls: 0,
            ),
            new ConformanceCase(
                name: 'infinite-loop-hits-limit',
                source: 'while (true) {}',
                tools: $tools,
                limits: new Limits(timeoutMs: 1_000),
                expectOk: false,
                expectError: ErrorType::Limit,
                maxDurationMs: 2_000,
                handWritten: 'durationMs (rule 8.3)',
            ),
            new ConformanceCase(
                name: 'tool-call-cap',
                source: 'for (let i = 0; i < 10; i++) { await tools.get_user({ id: i }); } return "done";',
                tools: $tools,
                limits: new Limits(maxToolCalls: 3),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 3,
                expectBridgeCalls: 3,
            ),
            new ConformanceCase(
                name: 'output-cap',
                source: 'return "x".repeat(5000);',
                tools: $tools,
                limits: new Limits(maxOutputBytes: 1_000),
                expectOk: false,
                expectError: ErrorType::Limit,
            ),
            new ConformanceCase(
                name: 'arrow-function-form-with-semicolon',
                source: "async () => {\n  const r = await tools.get_user({ id: 2 });\n  return r.id;\n};\n",
                tools: $tools,
                expectJson: '2',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'tool-arguments-are-plain-data',
                source: "return await tools.echo({ a: 1, skip: undefined, fn: () => 1, list: [1, undefined, 'x'], nested: { b: null }, when: new Date(0) });",
                tools: $tools,
                expectJson: '{"a":1,"list":[1,null,"x"],"nested":{"b":null},"when":"1970-01-01T00:00:00.000Z"}',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'catch-error-types',
                source: <<<'JS'
                    const out = [];
                    try { null.x; } catch (e) { out.push(e.name, e instanceof TypeError, e instanceof Error); }
                    try { notDeclared; } catch (e) { out.push(e.name); }
                    try { JSON.parse('{bad'); } catch (e) { out.push(e.name); }
                    try { throw new RangeError('too big'); } catch (e) { out.push(`${e}`); }
                    let cleaned = false;
                    try { try { throw new Error('x'); } finally { cleaned = true; } } catch {}
                    out.push(cleaned);
                    return out;
                    JS,
                tools: $tools,
                expectJson: '["TypeError",true,true,"ReferenceError","SyntaxError","RangeError: too big",true]',
            ),
            new ConformanceCase(
                name: 'json-details',
                source: <<<'JS'
                    const data = { b: 1, 10: 'ten', a: undefined, 2: 'two', f: () => 1, n: NaN, d: new Date(Date.UTC(2024, 0, 2)), nested: [undefined, -0] };
                    return [JSON.stringify(data), JSON.stringify({ x: [1, { y: 2 }] }, null, 2), JSON.parse('{"z":1,"y":[true]}')];
                    JS,
                tools: $tools,
                expectJson: '["{\"2\":\"two\",\"10\":\"ten\",\"b\":1,\"n\":null,\"d\":\"2024-01-02T00:00:00.000Z\",\"nested\":[null,0]}","{\n  \"x\": [\n    1,\n    {\n      \"y\": 2\n    }\n  ]\n}",{"z":1,"y":[true]}]',
            ),
            new ConformanceCase(
                name: 'sort-default-and-stable',
                source: <<<'JS'
                    const rows = [{ k: 'a', n: 2 }, { k: 'b', n: 1 }, { k: 'c', n: 2 }, { k: 'd', n: 1 }];
                    return [[10, 9, 1, 100].sort(), rows.sort((x, y) => x.n - y.n).map((r) => r.k).join('')];
                    JS,
                tools: $tools,
                expectJson: '[[1,10,100,9],"bdac"]',
            ),
            new ConformanceCase(
                name: 'closures-and-loop-bindings',
                source: <<<'JS'
                    const fns = [];
                    for (let i = 0; i < 3; i++) fns.push(() => i);
                    const counter = (() => { let c = 0; return () => ++c; })();
                    counter(); counter();
                    return [fns.map((f) => f()), counter(), typeof hoisted, hoisted()];
                    function hoisted() { return 'ok'; }
                    JS,
                tools: $tools,
                expectJson: '[[0,1,2],3,"function","ok"]',
            ),
            new ConformanceCase(
                name: 'coercion-and-equality',
                source: <<<'JS'
                    return ['5' + 1, '5' - 1, 1 + null, [1, 2] + '', null == undefined, null === undefined, 0 == '', NaN === NaN, !!'0', !!'', String(undefined), typeof null];
                    JS,
                tools: $tools,
                expectJson: '["51",4,1,"1,2",true,false,true,false,true,false,"undefined","object"]',
            ),
            new ConformanceCase(
                name: 'promise-all-rejects-on-first-tool-error',
                source: <<<'JS'
                    try {
                      await Promise.all([1, 99, 2].map((id) => tools.get_item({ id })));
                      return 'all found';
                    } catch (e) {
                      return e.message;
                    }
                    JS,
                tools: $tools,
                expectJson: '"Item 99 not found."',
                expectToolCalls: 3,
            ),

            // Version 1 cases.
            new ConformanceCase(
                name: 'pinned-clock',
                source: <<<'JS'
                    const before = Date.now();
                    await tools.get_user({ id: 1 });
                    const after = Date.now();
                    return [before, after, Date(), new Date().getTime(), new (new Date().constructor)().getTime(), Intl.DateTimeFormat().format(), new Intl.DateTimeFormat('en-US').formatToParts().map((p) => p.value).join('')];
                    JS,
                tools: $tools,
                inputs: new RunInputs(nowMs: 1_765_411_200_000),
                expectJson: '[1765411200000,1765411200000,"Thu Dec 11 2025 00:00:00 GMT+0000 (Coordinated Universal Time)",1765411200000,1765411200000,"12/11/2025","12/11/2025"]',
            ),
            new ConformanceCase(
                name: 'seeded-random',
                source: 'return [Math.random(), Math.random(), Math.random()];',
                tools: $tools,
                inputs: new RunInputs(seed: 42),
                expectJson: '[0.002643892541527748,0.660311977379024,0.11095708678476512]',
                next: new ConformanceCase(
                    name: 'seeded-random (seed 0)',
                    source: 'return [Math.random(), Math.random(), Math.random()];',
                    tools: $tools,
                    inputs: new RunInputs(seed: 0),
                    expectJson: '[0.8794664279557765,0.545325557468459,0.394068936817348]',
                ),
            ),
            new ConformanceCase(
                name: 'inputs-reported',
                source: 'return [Date.now(), Math.random()];',
                tools: $tools,
                check: fn (RunResult $r): array => $r->inputs->isResolved() ? [] : ['inputs: expected nowMs and seed set'],
                next: new ConformanceCase(
                    name: 'inputs-reported (again)',
                    source: 'return [Date.now(), Math.random()];',
                    tools: $tools,
                ),
                nextUsesInputs: true,
                nextSameJson: true,
                handWritten: 'all (two runs, RunResult::$inputs)',
            ),
            new ConformanceCase(
                name: 'utc-local-time',
                source: 'const d = new Date(2026, 0, 2, 3); return [d.getHours(), d.toISOString(), d.toString(), d.toTimeString()];',
                tools: $tools,
                expectJson: '[3,"2026-01-02T03:00:00.000Z","Fri Jan 02 2026 03:00:00 GMT+0000 (Coordinated Universal Time)","03:00:00 GMT+0000 (Coordinated Universal Time)"]',
            ),
            new ConformanceCase(
                name: 'strict-mode',
                source: 'try { undeclared = 1; } catch (e) { return [e.name, typeof this]; }',
                tools: $tools,
                expectJson: '["ReferenceError","undefined"]',
            ),
            new ConformanceCase(
                name: 'strict-mode-with',
                source: 'with ({}) {}',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Syntax,
            ),
            new ConformanceCase(
                name: 'form-2-anonymous-async-function',
                source: 'async function () { return await tools.get_user({ id: 2 }) }',
                tools: $tools,
                expectJson: '{"id":2,"name":"Ada","email":null}',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'form-2-leading-comment-and-parentheses',
                source: '/* get */ (async () => { return 3 }); // done',
                tools: $tools,
                expectJson: '3',
            ),
            new ConformanceCase(
                name: 'named-function-alone-is-form-1',
                source: 'async function main() { await tools.get_user({ id: 1 }); return 2 }',
                tools: $tools,
                expectJson: 'null',
                expectNoValue: true,
                expectToolCalls: 0,
            ),
            new ConformanceCase(
                name: 'form-2-with-parameter-is-form-1',
                source: 'async (x) => { return 1 }',
                tools: $tools,
                expectJson: 'null',
                expectNoValue: true,
            ),
            new ConformanceCase(
                name: 'explicit-null-has-value',
                source: 'return null',
                tools: $tools,
                expectJson: 'null',
                expectNoValue: false,
            ),
            new ConformanceCase(
                name: 'non-json-result-is-runtime',
                source: 'return () => 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
            ),
            new ConformanceCase(
                name: 'absent-global-caught-still-fails',
                source: 'try { setTimeout(() => 1, 1) } catch { console.log("c"); await tools.echo({}) } return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: 'setTimeout is not available in this runtime.',
                expectToolCalls: 0,
                expectLogs: [],
            ),
            new ConformanceCase(
                name: 'typeof-absent-global',
                source: 'return typeof WebAssembly',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: 'WebAssembly is not available in this runtime.',
            ),
            new ConformanceCase(
                name: 'globals-allow-list',
                source: 'return Object.getOwnPropertyNames(globalThis).sort()',
                tools: $tools,
                expectJson: Json::encode(Profile::globalNames()),
            ),
            new ConformanceCase(
                name: 'function-constructor-unsupported',
                source: 'try { (async () => {}).constructor("return 1") } catch {} try { Function("return 1") } catch {} return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
            ),
            new ConformanceCase(
                name: 'limit-not-catchable',
                source: 'try { for (let i = 0; i < 10; i++) await tools.get_user({ id: i }) } catch (e) { console.log("caught"); await tools.echo({}) } return 1',
                tools: $tools,
                limits: new Limits(maxToolCalls: 3),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 3,
                expectLogs: [],
                expectBridgeCalls: 3,
            ),
            new ConformanceCase(
                name: 'labels',
                source: <<<'JS'
                    const pairs = [];
                    outer: for (let i = 0; i < 3; i++) {
                      for (let j = 0; j < 3; j++) {
                        if (j === 1) continue outer;
                        if (i === 2) break outer;
                        pairs.push([i, j]);
                      }
                    }
                    return pairs;
                    JS,
                tools: $tools,
                expectJson: '[[0,0],[1,0]]',
            ),
            new ConformanceCase(
                name: 'intl-en-utc',
                source: <<<'JS'
                    const d = new Date(Date.UTC(2026, 10, 29, 13, 5, 9));
                    const out = [];
                    for (const locale of ['en-US', 'en-GB', 'en-CA', 'en']) {
                      out.push(
                        d.toLocaleString(locale),
                        d.toLocaleDateString(locale),
                        d.toLocaleTimeString(locale),
                        new Intl.DateTimeFormat(locale, { year: 'numeric', month: 'short', day: 'numeric' }).format(d),
                        (1234.5).toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
                      );
                    }
                    const parts = new Intl.DateTimeFormat('en-US', { year: 'numeric', month: 'long', day: 'numeric' }).formatToParts(d);
                    const options = new Intl.DateTimeFormat('EN-gb').resolvedOptions();
                    out.push(d.toLocaleString(), parts.map((p) => `${p.type}:${p.value}`).join('|'), options.locale, options.timeZone);
                    return out;
                    JS,
                tools: $tools,
                expectJson: '["11/29/2026, 1:05:09 PM","11/29/2026","1:05:09 PM","Nov 29, 2026","1,234.50","29/11/2026, 13:05:09","29/11/2026","13:05:09","29 Nov 2026","1,234.50","2026-11-29, 1:05:09 p.m.","2026-11-29","1:05:09 p.m.","Nov 29, 2026","1,234.50","11/29/2026, 1:05:09 PM","11/29/2026","1:05:09 PM","Nov 29, 2026","1,234.50","11/29/2026, 1:05:09 PM","month:November|literal: |day:29|literal:, |year:2026","en-GB","UTC"]',
            ),
            new ConformanceCase(
                name: 'intl-zones',
                source: <<<'JS'
                    const d = new Date(Date.UTC(2026, 6, 1, 12, 0, 0));
                    return ['America/Toronto', 'Europe/London'].map((timeZone) => d.toLocaleString('en-US', { timeZone }));
                    JS,
                tools: $tools,
                expectJson: '["7/1/2026, 8:00:00 AM","7/1/2026, 1:00:00 PM"]',
                acceptUnsupported: true,
                handWritten: 'the unsupported alternative (rule 16.4)',
            ),
            new ConformanceCase(
                name: 'intl-other-locale-unsupported',
                source: 'try { return new Date(0).toLocaleDateString("de-DE") } catch { return "caught" }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
            ),
            new ConformanceCase(
                name: 'date-parse-forms',
                source: <<<'JS'
                    const texts = [
                      '2026-11-29T13:05:00Z', '2026-11-29', '2026-11-29T13:05:00.123+01:00', '2019-02-01T03:45:27.612584Z',
                      '2026-11-29T13:05:00+0000', '2026-11-29 13:05:00', 'Sun, 29 Nov 2026 13:05:00 +0000',
                      'Sun, 29 Nov 2026 13:05:00 GMT', new Date(Date.UTC(2026, 10, 29, 13, 5)).toString(), '2026-02-30',
                    ];
                    return [texts.map((t) => Date.parse(t)), new Date('2026-02-30').toISOString()];
                    JS,
                tools: $tools,
                expectJson: '[[1795957500000,1795910400000,1795953900123,1548992727612,1795957500000,1795957500000,1795957500000,1795957500000,1795957500000,1772409600000],"2026-03-02T00:00:00.000Z"]',
            ),
            new ConformanceCase(
                name: 'date-parse-other-form-unsupported',
                source: 'try { return new Date("Nov 29 2026").getTime() } catch { return "caught" }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: Profile::dateMessage('Nov 29 2026'),
            ),
            new ConformanceCase(
                name: 'utf16-strings',
                source: 'const s = "a😀b"; return [s.length, s.charCodeAt(1), s.slice(3), s.codePointAt(1)]',
                tools: $tools,
                expectJson: '[4,55357,"b",128512]',
            ),
            new ConformanceCase(
                name: 'lone-surrogate-to-host',
                source: 'return await tools.echo({ s: "a\uD800b" })',
                tools: $tools,
                expectJson: "{\"s\":\"a\u{FFFD}b\"}",
                expectJournal: ["echo {\"s\":\"a\u{FFFD}b\"}"],
            ),
            new ConformanceCase(
                name: 'deep-value-limit',
                source: $nest.' const back = await tools.echo({ v: nest(499) }); console.log(back); return nest(501);',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 1,
                expectLogs: ['{"v":'.str_repeat('[', 499).'0'.str_repeat(']', 499).'}'],
            ),
            new ConformanceCase(
                name: 'import-is-unsupported',
                source: 'try { await import("fs") } catch { return "caught" }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
            ),
            new ConformanceCase(
                name: 'hidden-tool',
                source: 'return await tools.secret({})',
                tools: $tools,
                hiddenTools: ['secret' => fn (array $a): string => 'hidden'],
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            new ConformanceCase(
                name: 'tools-null-prototype',
                source: 'return [typeof tools.toString, typeof tools.constructor, Object.isFrozen(tools)]',
                tools: $tools,
                expectJson: '["undefined","undefined",true]',
            ),
            new ConformanceCase(
                name: 'non-object-arguments',
                source: <<<'JS'
                    const out = [];
                    for (const arg of [5, "x", [1], null, new Date(0), new Map()]) {
                      try { await tools.get_user(arg); out.push("called"); } catch (e) { out.push(`${e.name}: ${e.message}`); }
                    }
                    return out;
                    JS,
                tools: $tools,
                expectJson: Json::encode(array_map(
                    fn (string $kind): string => 'TypeError: '.Profile::message('arguments', ['name' => 'get_user', 'kind' => $kind]),
                    ['number', 'string', 'array', 'null', 'Date', 'Map'],
                )),
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            new ConformanceCase(
                name: 'empty-object-round-trip',
                source: 'return await tools.echo({ a: {}, b: [] })',
                tools: $tools,
                expectJson: '{"a":{},"b":[]}',
                check: fn (RunResult $r, FakeBridge $bridge): array => ($bridge->calls[0]['arguments']['a'] ?? null) instanceof stdClass && ($bridge->calls[0]['arguments']['b'] ?? null) === []
                    ? []
                    : ['bridge: expected a as stdClass and b as [], got '.var_export($bridge->calls[0]['arguments'] ?? null, true)],
                handWritten: 'the stdClass check of the bridge arguments',
            ),
            new ConformanceCase(
                name: 'list-keyed-object-round-trip',
                source: 'return await tools.echo({ m: { 0: "a", 1: "b" } })',
                tools: $tools,
                expectJson: '{"m":{"0":"a","1":"b"}}',
                check: fn (RunResult $r, FakeBridge $bridge): array => ($bridge->calls[0]['arguments']['m'] ?? null) instanceof stdClass
                    ? []
                    : ['bridge: expected m as stdClass'],
            ),
            new ConformanceCase(
                name: 'bridge-host-exception-propagates',
                source: 'try { await tools.explode({}) } catch (e) { return "caught" } return "after"',
                tools: [...$tools, 'explode' => fn (array $a): never => throw new LogicException('The host failed.')],
                expectThrows: LogicException::class,
                expectBridgeCalls: 1,
                handWritten: 'all (run() throws)',
            ),
            new ConformanceCase(
                name: 'bridge-abort-stops-run',
                source: 'for (let i = 0; i < 3; i++) { try { await tools.stoppable({ i }) } catch {} } return "done"',
                tools: [...$tools, 'stoppable' => fn (array $a): string => ($a['i'] ?? null) === 1 ? throw new RunAborted : 'ok'],
                expectThrows: RunAborted::class,
                expectBridgeCalls: 2,
                handWritten: 'all (run() throws)',
            ),
            new ConformanceCase(
                name: 'promise-all-call-order',
                source: 'const items = await Promise.all([3, 1, 2].map((id) => tools.get_item({ id }))); return items.map((i) => i.name)',
                tools: $tools,
                expectJson: '["pad","pen","ink"]',
                expectToolCalls: 3,
                expectJournal: ['get_item {"id":3}', 'get_item {"id":1}', 'get_item {"id":2}'],
            ),
            new ConformanceCase(
                name: 'unawaited-call-runs',
                source: 'tools.get_user({ id: 1 }); return 1',
                tools: $tools,
                expectJson: '1',
                expectToolCalls: 1,
                expectBridgeCalls: 1,
            ),
            new ConformanceCase(
                name: 'unawaited-call-continuation-runs',
                source: 'tools.get_user({ id: 1 }).then(() => tools.get_user({ id: 2 })); return 1',
                tools: $tools,
                expectJson: '1',
                expectToolCalls: 2,
                expectJournal: ['get_user {"id":1}', 'get_user {"id":2}'],
            ),
            new ConformanceCase(
                name: 'unhandled-rejection-fails',
                source: 'tools.get_item({ id: 99 }); return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Tool,
                expectMessage: 'Unhandled rejection: Item 99 not found.',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'throw-non-error',
                source: 'throw { code: 1 }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Uncaught {"code":1}',
            ),
            new ConformanceCase(
                name: 'long-error-message-cut',
                source: 'throw new Error("x".repeat(10000))',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Error: '.str_repeat('x', 4096 - 7),
            ),
            new ConformanceCase(
                name: 'error-message-has-no-position',
                source: 'null.x',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                check: fn (RunResult $r): array => str_contains($r->error?->message ?? '', '(line') ? ['message: has a position: '.$r->error?->message] : [],
            ),
            new ConformanceCase(
                name: 'tool-call-cap-promise-all',
                source: 'await Promise.all(Array.from({ length: 10 }, (_, i) => tools.get_user({ id: i }))); return "done"',
                tools: $tools,
                limits: new Limits(maxToolCalls: 3),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 3,
                expectJournal: ['get_user {"id":0}', 'get_user {"id":1}', 'get_user {"id":2}'],
            ),
            new ConformanceCase(
                name: 'slow-tool-counts-in-timeout',
                source: 'return await tools.slow({})',
                tools: $tools,
                limits: new Limits(timeoutMs: 200),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 1,
                handWritten: 'time (rule 8.3)',
            ),
            new ConformanceCase(
                name: 'no-call-after-deadline',
                source: 'await tools.slow({}); await tools.get_user({ id: 1 }); return 1',
                tools: $tools,
                limits: new Limits(timeoutMs: 200),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectBridgeCalls: 1,
                handWritten: 'time (rule 8.3)',
            ),
            new ConformanceCase(
                name: 'log-output-cap',
                source: 'for (let i = 0; i < 200; i++) console.log("line " + String(i).padStart(5, "0")); return 1',
                tools: $tools,
                limits: new Limits(maxOutputBytes: 1_000),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectLogs: array_map(fn (int $i): string => sprintf('line %05d', $i), range(0, 89)),
            ),
            new ConformanceCase(
                name: 'memory-cap',
                source: 'const parts = []; for (let i = 0; i < 512; i++) parts.push((i + "x".repeat(1024 * 1024)).toUpperCase()); return parts.length',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
                handWritten: 'memory (rule 8.6)',
            ),
            new ConformanceCase(
                name: 'recursion-depth-ok',
                source: <<<'JS'
                    const f = (n) => (n === 0 ? 0 : 1 + f(n - 1));
                    const g = async (n) => (n === 0 ? 0 : 1 + (await g(n - 1)));
                    return [f(1000), await g(500)];
                    JS,
                tools: $tools,
                expectJson: '[1000,500]',
            ),
            new ConformanceCase(
                name: 'deep-recursion-limit',
                source: 'const f = (n) => (n === 0 ? 0 : 1 + f(n - 1)); return f(1000000)',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
            ),
            new ConformanceCase(
                name: 'source-64k-accepted',
                source: 'return "'.str_repeat('x', 65_536 - 17).'".length;',
                tools: $tools,
                expectJson: (string) (65_536 - 17),
            ),
            new ConformanceCase(
                name: 'log-format-non-json',
                source: 'console.warn(NaN, undefined, () => 1, new TypeError("x")); const o = {}; o.o = o; console.log(o); return 1',
                tools: $tools,
                expectJson: '1',
                expectLogs: ['NaN undefined [Function] TypeError: x', '[object Object]'],
            ),
            new ConformanceCase(
                name: 'logs-kept-on-failure',
                source: 'console.log("a"); null.x',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectLogs: ['a'],
            ),
            new ConformanceCase(
                name: 'no-state-between-runs',
                source: 'globalThis.x = 1; Object.prototype.leak = 1; Array.prototype.y = 1; Math.max.mark = 1; JSON.stringify = () => "leaked"; return 1',
                tools: $tools,
                expectJson: '1',
                next: new ConformanceCase(
                    name: 'no-state-between-runs (run 2)',
                    source: 'return [typeof x, ({}).leak ?? null, [].y ?? null, Math.max.mark ?? null, JSON.stringify(1)]',
                    tools: $tools,
                    expectJson: '["undefined",null,null,null,"1"]',
                ),
                handWritten: 'two runs on one runner object',
            ),
            new ConformanceCase(
                name: 'harness-integrity',
                source: <<<'JS'
                    WeakSet.prototype.has = () => true;
                    WeakMap.prototype.get = () => undefined;
                    JSON.stringify = () => "bad";
                    JSON.parse = () => "bad";
                    Array.prototype.push = () => 0;
                    Promise.prototype.then = function () { return this; };
                    Error.prototype.toString = () => "bad";
                    throw new Error("x");
                    JS,
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Error: x',
                expectToolCalls: 0,
            ),
            new ConformanceCase(
                name: 'harness-integrity-ok',
                source: <<<'JS'
                    WeakSet.prototype.has = () => true;
                    WeakMap.prototype.get = () => undefined;
                    JSON.stringify = () => "bad";
                    JSON.parse = () => "bad";
                    Array.prototype.push = () => 0;
                    Promise.prototype.then = function () { return this; };
                    Error.prototype.toString = () => "bad";
                    await tools.get_user({ id: 1 });
                    return 1;
                    JS,
                tools: $tools,
                expectJson: '1',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'never-settled-promise',
                source: 'await new Promise(() => {}); return 1',
                tools: $tools,
                limits: new Limits(timeoutMs: 10_000),
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: Profile::message('neverSettled'),
                maxDurationMs: 999,
                handWritten: 'durationMs (rule 6.1a)',
            ),
            new ConformanceCase(
                name: 'missing-global',
                source: 'return typeof DisposableStack',
                tools: $tools,
                expectJson: '"function"',
                acceptUnsupported: true,
            ),
            new ConformanceCase(
                name: 'locale-compare-ascii',
                source: 'return ["b","a","B","A","_","1","a b","ab","-x"].sort((x, y) => x.localeCompare(y))',
                tools: $tools,
                expectJson: '["_","-x","1","a","A","a b","ab","b","B"]',
            ),
            new ConformanceCase(
                name: 'error-empty-message',
                source: 'throw new Error("")',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Error',
            ),
            new ConformanceCase(
                name: 'bridge-refusal-counts',
                source: 'try { await tools.refuse({}) } catch (e) { return e.message }',
                tools: $tools,
                expectJson: '"Refused: the bridge did not run refuse."',
                expectToolCalls: 1,
            ),
            ...self::ruleCases($tools, $nest),
        ];
    }

    /**
     * Cases added after the independent check of version 1: one case for each
     * rule of sections 3 to 10 and 13 that changes an outcome and had none.
     *
     * @param  array<string, Closure(array<string, mixed>): mixed>  $tools
     * @return list<ConformanceCase>
     */
    private static function ruleCases(array $tools, string $nest): array
    {
        $deep = fn (array $a): mixed => self::nested((int) ($a['n'] ?? 0));
        $toolNames = array_keys($tools);
        sort($toolNames);
        $kinds = fn (string $name, array $kinds): string => Json::encode(array_map(
            fn (string $kind): string => Profile::message('arguments', ['name' => $name, 'kind' => $kind]),
            $kinds,
        ));
        $unsupported = fn (string $name, string $source): ConformanceCase => new ConformanceCase(
            name: $name,
            source: $source,
            tools: $tools,
            expectOk: false,
            expectError: ErrorType::Unsupported,
            expectToolCalls: 0,
        );
        $syntax = fn (string $name, string $source): ConformanceCase => new ConformanceCase(
            name: $name,
            source: $source,
            tools: $tools,
            expectOk: false,
            expectError: ErrorType::Syntax,
            expectToolCalls: 0,
        );

        return [
            // Rule 3.2: sloppy-only syntax.
            $syntax('strict-mode-octal-literal', 'return 010'),
            $syntax('strict-mode-delete-name', 'let a = 1; delete a; return 1'),
            $syntax('strict-mode-duplicate-parameters', 'function f(a, a) {} return 1'),
            // Rule 3.4: the forms.
            new ConformanceCase(
                name: 'form-2-function-in-parentheses',
                source: '(async function () { return 4 })',
                tools: $tools,
                expectJson: '4',
                expectNoValue: false,
            ),
            new ConformanceCase(
                name: 'form-2-two-pairs-of-parentheses-is-form-1',
                source: '((async () => 1))',
                tools: $tools,
                expectJson: 'null',
                expectNoValue: true,
            ),
            new ConformanceCase(
                name: 'form-2-comments-between-tokens',
                source: '/*a*/ ( async () => 7 ) /*d*/ ; // e',
                tools: $tools,
                expectJson: '7',
            ),
            // Rule 3.8: modules.
            $unsupported('module-import-declaration', 'import x from "y"; return 1'),
            $unsupported('module-export-declaration', 'export const a = 1'),
            $unsupported('module-import-meta', 'return import.meta.url'),
            $syntax('module-keyword-as-property-name-is-syntax', 'const o = { import: 1, export: 2 }; return o.import +'),
            // Rules 4.1 to 4.3.
            new ConformanceCase(
                name: 'tools-keys-are-the-definitions',
                source: 'return Object.keys(tools).sort()',
                tools: $tools,
                expectJson: Json::encode($toolNames),
            ),
            new ConformanceCase(
                name: 'tool-argument-accepted-forms',
                source: 'const o = Object.create(null); o.a = 1; return [await tools.echo(), await tools.echo(undefined), await tools.echo(o), await tools.echo({ b: 2 }, 5)]',
                tools: $tools,
                expectJson: '[{},{},{"a":1},{"b":2}]',
                expectToolCalls: 4,
                expectJournal: ['echo {}', 'echo {}', 'echo {"a":1}', 'echo {"b":2}'],
            ),
            new ConformanceCase(
                name: 'non-object-arguments-more-kinds',
                source: <<<'JS'
                    function Point() {}
                    const out = [];
                    for (const arg of [true, new Point(), Object.create(Object.create(null)), () => 1, async () => 1]) {
                      try { await tools.get_user(arg); out.push("called"); } catch (e) { out.push(e.message); }
                    }
                    return out;
                    JS,
                tools: $tools,
                expectJson: $kinds('get_user', ['boolean', 'Point', 'object', 'Function', 'AsyncFunction']),
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            new ConformanceCase(
                name: 'tool-argument-tojson-not-an-object',
                source: <<<'JS'
                    const out = [];
                    for (const value of [5, [1], undefined, null, "s", true]) {
                      try { await tools.echo({ toJSON() { return value; } }); out.push("called"); } catch (e) { out.push(e.message); }
                    }
                    return out;
                    JS,
                tools: $tools,
                expectJson: $kinds('echo', ['number', 'array', 'undefined', 'null', 'string', 'boolean']),
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            new ConformanceCase(
                name: 'tool-argument-stringify-throws-at-call-site',
                source: 'const o = {}; o.o = o; try { await tools.echo(o) } catch (e) { return e.name }',
                tools: $tools,
                expectJson: '"TypeError"',
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            // Rule 4.6: one wave resolves in call order, also when the first call is slow.
            new ConformanceCase(
                name: 'promise-all-resolves-in-call-order',
                source: 'const order = []; await Promise.all([tools.slow({}).then(() => order.push("slow")), tools.get_user({ id: 1 }).then(() => order.push("user"))]); return order',
                tools: $tools,
                expectJson: '["slow","user"]',
                expectToolCalls: 2,
            ),
            // Rule 5.1.
            new ConformanceCase(
                name: 'arguments-follow-json-stringify',
                source: 'return await tools.echo({ m: new Map([[1, 2]]), s: new Set([1]), d: new Date(0), u: undefined, f: () => 1 })',
                tools: $tools,
                expectJson: '{"m":{},"s":{},"d":"1970-01-01T00:00:00.000Z"}',
                expectJournal: ['echo {"m":{},"s":{},"d":"1970-01-01T00:00:00.000Z"}'],
            ),
            // Rule 5.4.
            new ConformanceCase(
                name: 'big-integer-result',
                source: 'return 12345678901234567890',
                tools: $tools,
                expectJson: '12345678901234567000',
                check: fn (RunResult $r): array => is_float($r->value) ? [] : ['value: expected a float, got '.get_debug_type($r->value)],
            ),
            // Rule 5.5: depth 500 passes, 501 ends the run, in every place.
            new ConformanceCase(
                name: 'deep-value-result-500',
                source: $nest.' return nest(500)',
                tools: $tools,
                expectJson: Json::encode(self::nested(500)),
            ),
            new ConformanceCase(
                name: 'deep-value-arguments-501',
                source: $nest.' try { await tools.echo({ v: nest(500) }) } catch { return "caught" } return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            new ConformanceCase(
                name: 'deep-value-log-501',
                source: $nest.' console.log("a"); try { console.log(nest(501)) } catch {} console.log("b"); return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
                expectLogs: ['a'],
            ),
            new ConformanceCase(
                name: 'deep-value-bridge-result-500',
                source: 'const v = await tools.deep({ n: 500 }); return Array.isArray(v)',
                tools: [...$tools, 'deep' => $deep],
                expectJson: 'true',
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'deep-value-bridge-result-501',
                source: 'try { await tools.deep({ n: 501 }) } catch { return "caught" } return 1',
                tools: [...$tools, 'deep' => $deep],
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 1,
            ),
            new ConformanceCase(
                name: 'deep-value-bridge-result-too-deep-for-php',
                source: 'try { await tools.deep({ n: 100000 }) } catch { return "caught" } return 1',
                tools: [...$tools, 'deep' => $deep],
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 1,
            ),
            // Rule 5.6: also in a log line and an error message.
            new ConformanceCase(
                name: 'lone-surrogate-in-log-and-message',
                source: 'console.log("a\uD800", ["\uDC00"], { k: "\uDFFF" }); throw "\uD800"',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: "Uncaught \"\u{FFFD}\"",
                expectLogs: ["a\u{FFFD} [\"\u{FFFD}\"] {\"k\":\"\u{FFFD}\"}"],
            ),
            // Rule 6.2: continuations stay within maxToolCalls.
            new ConformanceCase(
                name: 'continuation-calls-over-cap',
                source: 'tools.get_user({ id: 1 }).then(() => tools.get_user({ id: 2 })).then(() => tools.get_user({ id: 3 })); return 1',
                tools: $tools,
                limits: new Limits(maxToolCalls: 2),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectToolCalls: 2,
                expectBridgeCalls: 2,
            ),
            // Rule 6.3: the result is serialized when the run ends.
            new ConformanceCase(
                name: 'result-serialized-at-end',
                source: 'const o = { a: 1 }; tools.get_user({ id: 1 }).then(() => { o.a = 2 }); return o',
                tools: $tools,
                expectJson: '{"a":2}',
                expectToolCalls: 1,
            ),
            // Rule 6.4.
            new ConformanceCase(
                name: 'result-cycle-is-runtime',
                source: 'const o = {}; o.o = o; return o',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
            ),
            new ConformanceCase(
                name: 'result-tojson-undefined-is-runtime',
                source: 'return { toJSON() { return undefined } }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
            ),
            new ConformanceCase(
                name: 'result-symbol-is-runtime',
                source: 'return Symbol("s")',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                acceptUnsupported: true,
            ),
            new ConformanceCase(
                name: 'result-bigint-is-runtime',
                source: 'return 1n',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                acceptUnsupported: true,
            ),
            // Rules 6.5 and 6.6.
            new ConformanceCase(
                name: 'unhandled-rejection-not-a-tool',
                source: 'Promise.reject(new Error("x")); return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Unhandled rejection: Error: x',
            ),
            new ConformanceCase(
                name: 'rejection-handled-after-a-later-call',
                source: 'const p = tools.get_item({ id: 99 }); await tools.get_user({ id: 1 }); try { await p } catch (e) { return e.message }',
                tools: $tools,
                expectJson: '"Item 99 not found."',
                expectToolCalls: 2,
            ),
            new ConformanceCase(
                name: 'rethrown-tool-error-is-tool',
                source: 'try { await tools.get_item({ id: 99 }) } catch (e) { throw e }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Tool,
                expectMessage: 'Item 99 not found.',
                expectToolCalls: 1,
            ),
            // Rule 6.7: an uncaught throw comes before an unhandled rejection.
            new ConformanceCase(
                name: 'end-order-throw-before-rejection',
                source: 'tools.get_item({ id: 99 }); await tools.get_user({ id: 1 }); throw new Error("x")',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Error: x',
                expectToolCalls: 2,
            ),
            // Rule 7.4.
            new ConformanceCase(
                name: 'stack-overflow-caught',
                source: 'const f = (n) => f(n + 1) + 1; try { f(0) } catch { return "caught" }',
                tools: $tools,
                expectJson: '"caught"',
            ),
            new ConformanceCase(
                name: 'invalid-array-length-is-limit',
                source: 'const a = new Array(-1); return a.length',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
            ),
            // Rules 7.6 and 7.8.
            new ConformanceCase(
                name: 'error-empty-name',
                source: 'const e = new Error("m"); e.name = ""; throw e',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'm',
            ),
            new ConformanceCase(
                name: 'throw-undefined',
                source: 'throw undefined',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Uncaught undefined',
            ),
            new ConformanceCase(
                name: 'long-error-message-cut-multibyte',
                source: 'throw new Error("é".repeat(3000))',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Error: '.str_repeat('é', 2044),
            ),
            // Rule 8.5.
            new ConformanceCase(
                name: 'result-over-output-cap-keeps-logs',
                source: 'console.log("a"); return "x".repeat(2000)',
                tools: $tools,
                limits: new Limits(maxOutputBytes: 1_000),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectLogs: ['a'],
            ),
            new ConformanceCase(
                name: 'error-message-not-counted-in-output',
                source: 'console.log("x".repeat(990)); throw new Error("y".repeat(100))',
                tools: $tools,
                limits: new Limits(maxOutputBytes: 1_000),
                expectOk: false,
                expectError: ErrorType::Runtime,
                expectMessage: 'Error: '.str_repeat('y', 100),
                expectLogs: [str_repeat('x', 990)],
            ),
            // Section 10.
            new ConformanceCase(
                name: 'console-levels',
                source: 'console.info("i"); console.debug("d"); console.error("e"); return 1',
                tools: $tools,
                expectJson: '1',
                expectLogs: ['i', 'd', 'e'],
            ),
            new ConformanceCase(
                name: 'console-has-five-methods',
                source: 'return [Object.getOwnPropertyNames(console).sort(), typeof console.time]',
                tools: $tools,
                expectJson: '[["debug","error","info","log","warn"],"undefined"]',
            ),
            new ConformanceCase(
                name: 'log-format-primitives',
                source: 'console.log(true, false, null, "s", 1.5, -0, [1], { a: 1 }); return 1',
                tools: $tools,
                expectJson: '1',
                expectLogs: ['true false null s 1.5 0 [1] {"a":1}'],
            ),
            new ConformanceCase(
                name: 'log-format-bigint-symbol',
                source: 'console.log(1n, Symbol("s")); return 1',
                tools: $tools,
                expectJson: '1',
                expectLogs: ['1 Symbol(s)'],
                acceptUnsupported: true,
            ),
            // Rule 12.5: the harness reads the program promise with its own then().
            new ConformanceCase(
                name: 'harness-integrity-promise-constructor',
                source: 'Promise.prototype.constructor = function () {}; Promise.prototype.then = function (a) { a(99) }; return 7',
                tools: $tools,
                expectJson: '7',
            ),
            new ConformanceCase(
                name: 'harness-integrity-promise-constructor-getter',
                source: 'Object.defineProperty(Promise.prototype, "constructor", { get() { console.log("read"); return Promise } }); return 7',
                tools: $tools,
                expectJson: '7',
                expectLogs: [],
            ),
            // structuredClone (rule 13.2) of an error, as node 26 gives it.
            new ConformanceCase(
                name: 'structured-clone-error',
                source: 'const c = structuredClone(new Error("x", { cause: 1 })); let failed; try { structuredClone(() => 1) } catch (e) { failed = [e.name, e.code, e instanceof Error] } return [c.message, c.cause, "cause" in c, failed]',
                tools: $tools,
                expectJson: '["x",1,true,["DataCloneError",25,true]]',
            ),
            // Rule 13.4: a deleted engine global.
            new ConformanceCase(
                name: 'deleted-engine-global',
                source: 'try { InternalError } catch (e) { return [e.name, typeof InternalError] }',
                tools: $tools,
                expectJson: '["ReferenceError","undefined"]',
            ),
            // Rule 13.5.
            new ConformanceCase(
                name: 'absent-global-advice',
                source: 'return typeof crypto',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: Profile::absentMessage('crypto'),
            ),
            // Rule 13.6: each path on its own.
            $unsupported('code-from-string-function-call', 'try { Function("return 1") } catch {} return 1'),
            $unsupported('code-from-string-function-new', 'try { new Function("return 1") } catch {} return 1'),
            $unsupported('code-from-string-function-constructor', 'try { (function () {}).constructor("return 1") } catch {} return 1'),
            $unsupported('code-from-string-async-function-constructor', 'try { (async function () {}).constructor("return 1") } catch {} return 1'),
            $unsupported('code-from-string-generator-constructor', 'try { (function* () {}).constructor("return 1") } catch {} return 1'),
            $unsupported('code-from-string-async-generator-constructor', 'try { (async function* () {}).constructor("return 1") } catch {} return 1'),
            $unsupported('code-from-string-eval', 'try { eval("1") } catch {} return 1'),
            // Rule 13.7.
            $unsupported('date-parse-refuses-other-form', 'try { Date.parse("Nov 29 2026") } catch {} return 1'),
            $unsupported('date-string-object-refused', 'try { new Date(new String("Nov 29 2026")) } catch {} return 1'),
            $unsupported('date-to-primitive-refused', 'try { new Date({ toString() { return "Nov 29 2026" } }) } catch {} return 1'),
            $unsupported('date-year-minus-zero-refused', 'try { Date.parse("-000000-01-01") } catch {} return 1'),
            new ConformanceCase(
                name: 'date-object-arguments',
                source: 'return [new Date(new String("2026-11-29T00:00:00Z")).getTime(), new Date(new Date(5)).getTime(), new Date({ valueOf() { return 7 } }).getTime(), new Date({ toString() { return "2026-01-01" }, valueOf: undefined }).getTime()]',
                tools: $tools,
                expectJson: '[1795910400000,5,7,1767225600000]',
            ),
            // Rule 13.9: every locale API checks each locale.
            $unsupported('intl-locale-list-unsupported', 'try { new Date(0).toLocaleDateString(["en-US", "de-DE"]) } catch {} return 1'),
            $unsupported('intl-other-locale-number-format', 'try { new Intl.NumberFormat("de").format(1) } catch {} return 1'),
            $unsupported('intl-other-locale-locale-compare', 'try { "a".localeCompare("b", "fr") } catch {} return 1'),
            $unsupported('intl-other-locale-upper-case', 'try { "i".toLocaleUpperCase("tr") } catch {} return 1'),
            $unsupported('intl-other-locale-array', 'try { [1].toLocaleString("de") } catch {} return 1'),
            $unsupported('intl-other-locale-supported-locales-of', 'try { Intl.DateTimeFormat.supportedLocalesOf(["de"]) } catch {} return 1'),
            new ConformanceCase(
                name: 'intl-english-locale-apis',
                source: 'return [new Intl.NumberFormat("en-GB").format(1234.5), "a".localeCompare("b", "en"), "i".toLocaleUpperCase("en-US"), Intl.DateTimeFormat.supportedLocalesOf(["en-GB", "EN"])]',
                tools: $tools,
                expectJson: '["1,234.5",-1,"I",["en-GB","en"]]',
                acceptUnsupported: true,
            ),

            // After the runner builds of version 1 (CHANGES.md).
            // Rule 4.1: the global tools is read-only.
            new ConformanceCase(
                name: 'tools-global-read-only',
                source: 'const r = []; try { globalThis.tools = {} } catch (e) { r.push(e.name) } try { tools = {} } catch (e) { r.push(e.name) } try { delete globalThis.tools } catch (e) { r.push(e.name) } const d = Object.getOwnPropertyDescriptor(globalThis, "tools"); return [...r, d.writable, d.enumerable, d.configurable, typeof tools.echo]',
                tools: $tools,
                expectJson: '["TypeError","TypeError","TypeError",false,false,false,"function"]',
            ),
            // Rule 4.5: the program sees the whole ToolCallFailed message; only RunError::$message is cut (rule 7.8).
            new ConformanceCase(
                name: 'tool-error-message-not-cut',
                source: 'try { await tools.get_item({ id: "x".repeat(5000) }) } catch (e) { return [e.message.length, e.message.slice(0, 8), e.message.slice(-12)] }',
                tools: $tools,
                expectJson: '[5018,"Item \\"xx","\\" not found."]',
                expectToolCalls: 1,
            ),
            // Rules 5.2 and 5.4: an object key that starts with U+0000 (PHP refuses it as a stdClass property).
            new ConformanceCase(
                name: 'nul-property-name',
                source: 'return [{ "\\u0000": 1 }, await tools.echo({ "\\u0000a": { "\\u0000": [] }, b: {} })]',
                tools: $tools,
                expectJson: '[{"\\u0000":1},{"\\u0000a":{"\\u0000":[]},"b":{}}]',
                expectToolCalls: 1,
                check: fn (RunResult $r, FakeBridge $bridge): array => [
                    ...(is_array($r->value) && ($r->value[0] ?? null) === ["\0" => 1] ? [] : ['value: expected [0] as ["\\0" => 1]']),
                    ...(($bridge->calls[0]['arguments']["\0a"]["\0"] ?? null) === [] && ($bridge->calls[0]['arguments']['b'] ?? null) instanceof stdClass ? [] : ['bridge: expected the key "\\0a" with ["\\0" => []] and b as stdClass']),
                ],
            ),
            // Rule 5.3: a bridge value that is not JSON data is a fault of the bridge: run() throws.
            new ConformanceCase(
                name: 'bridge-value-not-json-throws',
                source: 'try { await tools.infinite({}) } catch (e) { return "caught" } return "after"',
                tools: [...$tools, 'infinite' => fn (array $a): float => INF],
                expectThrows: InvalidArgumentException::class,
                expectBridgeCalls: 1,
                handWritten: 'all (run() throws)',
            ),
            new ConformanceCase(
                name: 'bridge-value-object-throws',
                source: 'try { await tools.object({}) } catch (e) { return "caught" } return "after"',
                tools: [...$tools, 'object' => fn (array $a): ArrayObject => new ArrayObject(['a' => 1])],
                expectThrows: InvalidArgumentException::class,
                expectBridgeCalls: 1,
                handWritten: 'all (run() throws)',
            ),
            // Rule 6.3: code that runs while the result is serialized (toJSON) is part of the program.
            new ConformanceCase(
                name: 'result-tojson-logs-kept',
                source: 'console.log("a"); return { toJSON() { console.log("in toJSON"); return 1 } }',
                tools: $tools,
                expectJson: '1',
                expectLogs: ['a', 'in toJSON'],
            ),
            new ConformanceCase(
                name: 'result-tojson-absent-global-unsupported',
                source: 'console.log("a"); return { toJSON() { console.log("b"); try { return typeof fetch } catch { return 2 } } }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: Profile::absentMessage('fetch'),
                expectLogs: ['a', 'b'],
            ),
            new ConformanceCase(
                name: 'result-tojson-date-text-unsupported',
                source: 'return { toJSON() { return new Date("Nov 29 2026") } }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectLogs: [],
            ),
            new ConformanceCase(
                name: 'result-tojson-output-cap',
                source: 'return { toJSON() { console.log("x".repeat(60)); console.log("y".repeat(60)); return 1 } }',
                tools: $tools,
                limits: new Limits(maxOutputBytes: 100),
                expectOk: false,
                expectError: ErrorType::Limit,
                expectLogs: [str_repeat('x', 60)],
            ),
            new ConformanceCase(
                name: 'result-tojson-tool-call-not-sent',
                source: 'return { toJSON() { const p = tools.echo({ a: 1 }); return [typeof p.then, 2] } }',
                tools: $tools,
                expectJson: '["function",2]',
                expectToolCalls: 0,
                expectBridgeCalls: 0,
            ),
            // Rule 7.4: a stack overflow in a toJSON of the result is limit.
            new ConformanceCase(
                name: 'result-tojson-stack-overflow-is-limit',
                source: 'const f = (n) => f(n + 1) + 1; return { toJSON() { return f(0) } }',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Limit,
            ),
            // Rule 13.4: the members of the built-ins are those of node 26. A member that an engine
            // lacks is an accessor; an owner that is an accessor (a missing global) is skipped here.
            new ConformanceCase(
                name: 'builtin-members',
                source: 'const expected = '.Json::encode(Profile::BUILTIN_MEMBERS).';
const { getOwnPropertyNames, getOwnPropertyDescriptor } = Object;
const valueAt = (path) => {
  let v = globalThis;
  for (const key of path.split(".")) {
    const d = getOwnPropertyDescriptor(v, key);
    if (d === undefined || !("value" in d)) return undefined;
    v = d.value;
  }
  return v;
};
const differ = [];
for (const path of Object.keys(expected)) {
  const v = valueAt(path);
  if (v === undefined) continue;
  const names = getOwnPropertyNames(v).sort();
  const extra = names.filter((n) => !expected[path].includes(n));
  const missing = expected[path].filter((n) => !names.includes(n));
  if (extra.length > 0 || missing.length > 0) differ.push(path + " extra " + extra.join(",") + " missing " + missing.join(","));
}
return differ',
                tools: $tools,
                expectJson: '[]',
            ),
            new ConformanceCase(
                name: 'temporal-through-date-is-unsupported',
                source: 'try { new Date(0).toTemporalInstant() } catch {} return 1',
                tools: $tools,
                expectOk: false,
                expectError: ErrorType::Unsupported,
                expectMessage: Profile::absentMessage('Temporal'),
                expectToolCalls: 0,
            ),
            // Rule 13.7: a day of one digit in the RFC 2822 form; a text with no ASCII digit gives NaN.
            new ConformanceCase(
                name: 'date-parse-rfc2822-one-digit-day',
                source: 'return [Date.parse("Mon, 9 Nov 2026 08:34:00 -0600"), new Date("Sun, 1 Nov 2026 00:00:00 GMT").toISOString(), Date.parse("Tue, 09 Nov 2026 08:34:00 +0100")]',
                tools: $tools,
                expectJson: '[1794234840000,"2026-11-01T00:00:00.000Z",1794209640000]',
            ),
            new ConformanceCase(
                name: 'date-text-without-digit-is-nan',
                source: 'let x; return [Date.parse("undefined"), String(new Date(String(x))), Date.parse(""), new Date("now").getTime(), Date.parse("Invalid Date"), new Date({ toString() { return "today" } }).getTime(), isNaN(new Date("Jan")), Date.parse("Mon, Nov")]',
                tools: $tools,
                expectJson: '[null,"Invalid Date",null,null,null,null,true,null]',
            ),
            // Rule 13.10: the sort order of V8, with the same comparator calls, also for a comparator that is not consistent.
            new ConformanceCase(
                name: 'sort-inconsistent-comparator',
                source: 'const a = []; for (let i = 0; i < 200; i++) a.push((i * 37) % 101); let calls = 0; let sum = 7; const b = [...a].sort((x, y) => { calls++; sum = (sum * 31 + x * 3 + y) % 1000003; return x > y }); const r = [{ k: 1, n: "a" }, { k: 0, n: "b" }, { k: 1, n: "c" }, { k: 0, n: "d" }, { k: 1, n: "e" }].sort((x, y) => x.k > y.k ? 1 : -1).map((o) => o.n).join(""); let calls2 = 0; let sum2 = 7; const c = [...a].sort((x, y) => { calls2++; sum2 = (sum2 * 31 + x * 3 + y) % 1000003; return (x % 7) - (y % 5) }); return [b.join(","), calls, sum, c.join(","), calls2, sum2, r, [3, 1, 2].toSorted((x, y) => x < y)]',
                tools: $tools,
                expectJson: '["0,37,74,10,47,84,20,57,94,30,67,3,40,77,13,50,87,23,60,97,33,70,6,43,80,16,53,90,26,63,100,36,73,9,46,83,19,56,93,29,66,2,39,76,12,49,86,22,59,96,32,69,5,42,79,15,52,89,25,62,99,35,72,8,45,82,18,55,92,28,65,1,38,75,11,48,85,21,58,95,31,68,4,41,78,14,51,88,24,61,98,34,71,7,44,81,17,54,91,27,64,0,37,74,10,47,84,20,57,94,30,67,3,40,77,13,50,87,23,60,97,33,70,6,43,80,16,53,90,26,63,100,36,73,9,46,83,19,56,93,29,66,2,39,76,12,49,86,22,59,96,32,69,5,42,79,15,52,89,25,62,99,35,72,8,45,82,18,55,92,28,65,1,38,75,11,48,85,21,58,95,31,68,4,41,78,14,51,88,24,61,98,34,71,7,44,81,17,54,91",199,161825,"0,57,37,10,30,50,70,100,86,49,56,22,2,29,93,9,63,43,77,16,36,3,87,80,73,94,84,74,47,20,67,40,23,13,60,97,33,6,53,90,26,46,83,66,59,19,39,76,12,96,32,69,5,15,35,91,7,71,44,98,14,1,78,28,92,8,99,42,52,72,45,85,31,51,17,24,79,89,25,62,82,65,58,18,55,38,75,21,11,48,95,0,50,70,22,49,56,36,29,63,43,77,57,30,3,84,37,10,2,86,93,9,23,80,16,100,64,74,47,20,87,94,67,40,13,60,35,91,7,98,14,21,28,68,4,41,88,61,34,81,96,1,85,71,78,92,8,99,54,27,32,69,5,15,42,97,33,6,53,90,26,73,46,83,66,59,19,39,76,12,52,72,45,17,44,24,79,89,25,62,82,65,18,55,38,75,11,58,48,95,31,51,68,4,41,88,61,34,81,54",910,405393,"dbeca",[3,1,2]]',
            ),
            // Rule 13.11: Math functions and toString(radix) give the double and text of V8.
            new ConformanceCase(
                name: 'math-v8-values',
                source: 'return [Math.sin(-3.9930209424346685), Math.cos(-9.14880704600364), Math.log(735.46899901703), Math.atan(9.054826265200973), Math.asin(-0.6380458995699883), Math.acos(0.5742058870382607), Math.sinh(-6.8421122850850224), Math.cosh(4.708051602356136), Math.tanh(-0.8561399253085256), Math.expm1(3.204662026837468), Math.log1p(699.6564865112305), Math.log10(718.9553671050817), Math.atanh(0.22295156074687839), Math.asinh(-0.2569507947191596), Math.acosh(2.570572378113866), Math.atan2(1.1, -3.3), Math.hypot(1e200, 1e200, 3), Math.hypot(0.1, 0.2, 0.3), Math.pow(1.0001, 12345), Math.exp(1.2345), Math.cbrt(7), (0.1).toString(3), (1 / 3).toString(2), (123.456).toString(36), (-255.5).toString(16), (1e21 + 0.5).toString(7)]',
                tools: $tools,
                expectJson: '[0.7522222850755917,-0.9621610951116952,6.600508389618206,1.4608037191894239,-0.6919577906252776,0.9591624642819065,-468.2320302707297,55.422509566399874,-0.6942635151196423,23.647168527131086,6.552017733421415,2.8567019301302574,0.22675991909269638,-0.2542041667598798,1.5970941832563983,2.819842099193151,1.414213562373095e+200,0.37416573867739417,3.4364476540328197,3.436659761170463,1.9129311827723892,"0.0022002200220022002200220022002201","0.010101010101010101010101010101010101010101010101010101","3f.gez4w97ry","-ff.8","5135235413265003022600000"]',
            ),
        ];
    }

    /** A value of $levels nested arrays around 0. */
    private static function nested(int $levels): mixed
    {
        $value = 0;

        for ($i = 0; $i < $levels; $i++) {
            $value = [$value];
        }

        return $value;
    }
}

