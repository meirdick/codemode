<?php

declare(strict_types=1);

use CodeMode\Contracts\CodeRunner;
use CodeMode\Contracts\ToolBridge;
use CodeMode\ErrorType;
use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Limits;
use CodeMode\RunError;
use CodeMode\RunInputs;
use CodeMode\RunResult;
use CodeMode\Testing\ConformanceCase;
use CodeMode\Testing\ConformanceCases;
use CodeMode\Testing\FakeBridge;

/** A runner that gives fixed results, one per run, and calls the bridge first. */
function scriptedRunner(array $results, array $calls = []): CodeRunner
{
    return new class($results, $calls) implements CodeRunner
    {
        public int $runs = 0;

        public function __construct(private array $results, private array $calls) {}

        public function run(string $source, ToolBridge $bridge, ?Limits $limits = null, ?RunInputs $inputs = null, mixed $input = null): RunResult
        {
            foreach ($this->calls as [$name, $arguments]) {
                try {
                    $bridge->call($name, $arguments);
                } catch (ToolCallFailed) {
                    // A tool error is the program's.
                }
            }

            $result = $this->results[$this->runs++];

            return $result instanceof Throwable ? throw $result : $result;
        }
    };
}

it('compares json with ===', function (): void {
    $case = new ConformanceCase(name: 'c', source: '', expectJson: '{"a":1}');

    expect($case->failures(okResult('{"a":1}')))->toBe([])
        ->and($case->failures(okResult('{"a":1.0}')))->toHaveCount(1)
        ->and($case->failures(okResult('{"a": 1}')))->toHaveCount(1);
});

it('checks ok, type, message, prefix, noValue, toolCalls, logs and duration', function (): void {
    $case = new ConformanceCase(
        name: 'c', source: '', expectOk: false, expectError: ErrorType::Tool, expectMessage: 'Item 9 not found.',
        expectMessagePrefix: 'Item', expectToolCalls: 1, expectLogs: ['a'], maxDurationMs: 10,
    );
    $good = RunResult::failure(new RunError(ErrorType::Tool, 'Item 9 not found.'), inputs(), ['a'], 1, 5);
    $bad = RunResult::failure(new RunError(ErrorType::Runtime, 'Error: x'), inputs(), [], 2, 50);

    expect($case->failures($good))->toBe([])
        ->and($case->failures($bad))->toHaveCount(6)
        ->and((new ConformanceCase(name: 'n', source: '', expectNoValue: true))->failures(okResult('null')))->toHaveCount(1);
});

it('accepts unsupported only when the case says so (rule 16.4)', function (): void {
    $unsupported = RunResult::failure(new RunError(ErrorType::Unsupported, 'Intl is not available.'), inputs());

    expect((new ConformanceCase(name: 'c', source: '', expectJson: '"x"', acceptUnsupported: true))->failures($unsupported))->toBe([])
        ->and((new ConformanceCase(name: 'c', source: '', expectJson: '"x"'))->failures($unsupported))->not->toBe([]);
});

it('checks the inputs that the case passed (rule 2.7)', function (): void {
    $case = new ConformanceCase(name: 'c', source: '', inputs: new RunInputs(5, 7));

    expect($case->failures(okResult('1')))->toBe(['inputs: expected nowMs 5, got 1765411200000', 'inputs: expected seed 7, got 42']);
});

it('checks the journal and the calls that the bridge saw', function (): void {
    $case = new ConformanceCase(name: 'c', source: '', tools: ConformanceCases::tools(), expectJson: '1', expectJournal: ['get_item {"id":3}'], expectBridgeCalls: 1);

    expect($case->check(scriptedRunner([okResult('1')], [['get_item', ['id' => 3]]])))->toBe([])
        ->and($case->check(scriptedRunner([okResult('1')], [['get_item', ['id' => 1]], ['get_user', []]])))->toBe([
            'bridge: expected 1 calls, saw 2 ["get_item","get_user"]',
            'journal: expected ["get_item {\"id\":3}"], got ["get_item {\"id\":1}","get_user {}"]',
        ]);
});

it('expects run() to throw when the case says so', function (): void {
    $case = new ConformanceCase(name: 'c', source: '', expectThrows: RunAborted::class);

    expect($case->check(scriptedRunner([new RunAborted])))->toBe([])
        ->and($case->check(scriptedRunner([okResult('1')])))->toBe(['run() returned (ok), expected it to throw '.RunAborted::class])
        ->and((new ConformanceCase(name: 'c', source: ''))->check(scriptedRunner([new LogicException('boom')])))->toBe(['run() threw LogicException: boom']);
});

it('runs a second case on the same runner object with the inputs and json of the first', function (): void {
    $second = new ConformanceCase(name: 'c2', source: '');
    $case = new ConformanceCase(name: 'c', source: '', next: $second, nextUsesInputs: true, nextSameJson: true);
    $runner = scriptedRunner([okResult('[1,2]'), okResult('[1,3]')]);

    expect($case->check($runner))->toBe(['run 2: json: expected the json of run 1, [1,2], got [1,3]'])
        ->and($runner->runs)->toBe(2);
});

it('makes the runner from a closure once per case', function (): void {
    $made = 0;
    $case = new ConformanceCase(name: 'c', source: '', expectJson: '1', next: new ConformanceCase(name: 'c2', source: '', expectJson: '2'));
    $runner = scriptedRunner([okResult('1'), okResult('2')]);

    expect($case->check(function () use (&$made, $runner) {
        $made++;

        return $runner;
    }))->toBe([])->and($made)->toBe(1);
});

it('gives a FakeBridge with listed and hidden tools, and refuses other names', function (): void {
    $bridge = new FakeBridge(['a' => fn (array $x): int => 1], ['h' => fn (array $x): int => 2]);

    expect(array_map(fn ($d) => $d->name, $bridge->definitions()))->toBe(['a'])
        ->and($bridge->call('h', []))->toBe(2)
        ->and(fn () => $bridge->call('zzz', []))->toThrow(ToolCallFailed::class, 'Unknown tool [zzz].')
        ->and($bridge->names())->toBe(['h', 'zzz']);
});

it('has unique case names, every case of SPEC.md section 16.6, and a dataset', function (): void {
    $names = array_map(fn (ConformanceCase $c): string => $c->name, ConformanceCases::all());
    $spec = (string) file_get_contents(dirname(__DIR__, 2).'/SPEC.md');
    preg_match('/^## 16\. Conformance.*?^## 17\./ms', $spec, $section);
    preg_match_all('/^\| ([a-z0-9-]+(?:, [a-z0-9-]+)*)(?: \(changed\))? \|/m', $section[0], $rows);
    $listed = array_merge(...array_map(fn (string $row): array => explode(', ', $row), $rows[1]));

    expect($names)->toBe(array_values(array_unique($names)))
        ->and(array_values(array_diff($listed, $names)))->toBe([])
        ->and(array_values(array_diff($names, $listed)))->toBe([])
        ->and(ConformanceCases::dataset())->toHaveCount(count($names));
});

it('lists the hand-written parts of rule 16.6', function (): void {
    $hand = array_map(fn (ConformanceCase $c): string => $c->name, array_filter(ConformanceCases::all(), fn (ConformanceCase $c): bool => $c->handWritten !== ''));

    expect(array_values($hand))->toBe([
        'infinite-loop-hits-limit', 'inputs-reported', 'intl-zones', 'empty-object-round-trip', 'bridge-host-exception-propagates',
        'bridge-abort-stops-run', 'slow-tool-counts-in-timeout', 'no-call-after-deadline', 'memory-cap', 'no-state-between-runs',
        'never-settled-promise', 'bridge-value-not-json-throws', 'bridge-value-object-throws',
    ]);
});
