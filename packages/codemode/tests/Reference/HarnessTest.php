<?php

declare(strict_types=1);

use CodeMode\Exceptions\RunnerUnavailable;
use CodeMode\RunnerFault;
use CodeMode\Testing\FakeBridge;
use CodeMode\Testing\ReferenceRunner;

it('runs a program from stdin with the tool fakes and gives the outcome as one JSON line', function (): void {
    $run = reference('const u = await tools.get_user({ id: 1 }); console.log(u.name); return u', ['--now-ms', '1000', '--seed', '7']);

    expect($run['status'])->toBe(0)
        ->and($run['outcome'])->toMatchArray([
            'type' => 'outcome', 'ok' => true, 'json' => '{"id":1,"name":"Ada","email":null}', 'noValue' => false, 'error' => null,
            'logs' => ['Ada'], 'toolCalls' => 1, 'inputs' => ['nowMs' => 1000, 'seed' => 7],
        ])
        ->and($run['outcome']['journal'])->toBe([['name' => 'get_user', 'arguments' => ['id' => 1], 'result' => ['id' => 1, 'name' => 'Ada', 'email' => null]]])
        ->and($run['outcome']['durationMs'])->toBeFloat();
});

it('keeps a hidden fake out of tools', function (): void {
    $run = reference('return Object.keys(tools)');

    expect(json_decode($run['outcome']['json']))->not->toContain('secret')->toContain('echo');
});

it('takes the limits on the command line', function (): void {
    $run = reference('for (let i = 0; i < 5; i++) await tools.get_user({ id: i }); return 1', ['--max-tool-calls', '2']);

    expect($run['outcome']['error']['type'])->toBe('limit')
        ->and($run['outcome']['error']['message'])->toBe('Tool call limit exceeded: a run can make at most 2 tool calls.')
        ->and($run['outcome']['toolCalls'])->toBe(2);
});

it('sets TZ and LANG itself when the environment differs (rule 1.3)', function (): void {
    $env = [...getenv(), 'TZ' => 'America/Toronto', 'LANG' => 'de_DE.UTF-8', 'LC_ALL' => 'de_DE.UTF-8'];
    $run = reference('return [new Date(0).toString(), new Intl.DateTimeFormat().resolvedOptions().locale]', [], $env);

    expect($run['outcome']['json'])->toBe('["Thu Jan 01 1970 00:00:00 GMT+0000 (Coordinated Universal Time)","en-US"]');
});

it('refuses bad options with status 2', function (array $options, string $text): void {
    $run = reference('return 1', $options);

    expect($run['status'])->toBe(2)->and($run['stderr'])->toContain($text);
})->with([
    'unknown option' => [['--max-steps', '5'], 'unknown option --max-steps'],
    'not a number' => [['--timeout-ms', 'soon'], '--timeout-ms takes an integer'],
    'no tool call (rule 2.4)' => [['--max-tool-calls', '0'], '--max-tool-calls takes an integer of 1 or more'],
    'timeout below 100 ms (rule 2.4)' => [['--timeout-ms', '5'], '--timeout-ms takes an integer of 100 or more'],
    'negative seed (rule 2.4)' => [['--seed', '-1'], '--seed takes an integer of 0 to 4294967295'],
]);

it('fixes the faults of the version 0 harness', function (string $source, string $json): void {
    expect(reference($source)['outcome']['json'])->toBe($json);
})->with([
    'strict code, not a sloppy wrapper' => ['try { x = 1 } catch (e) { return e.name }', '"ReferenceError"'],
    'a text result is not parsed as JSON' => ['const t = await tools.echo({ t: "42" }); return typeof t.t', '"string"'],
    'the journal is in call order' => ['await Promise.all([tools.slow({}), tools.get_user({ id: 2 })]); return 1', '1'],
    'the run does not end at the first settle' => ['tools.get_user({ id: 1 }).then(() => tools.get_user({ id: 2 })); return 1', '1'],
]);

it('sends one call at a time in call order, also when an earlier call is slow (rule 4.6)', function (): void {
    $run = reference('await Promise.all([tools.slow({}), tools.get_user({ id: 2 })]); return 1');

    expect(array_column($run['outcome']['journal'], 'name'))->toBe(['slow', 'get_user']);
});

it('gives the line and column of an error in the source it received (rule 3.7)', function (): void {
    expect(reference("const a = 1;\n\n  null.x")['outcome']['error'])->toMatchArray(['type' => 'runtime', 'line' => 3, 'column' => 8])
        ->and(reference("const a = 1;\nconst = ;")['outcome']['error'])->toMatchArray(['type' => 'syntax', 'line' => 2, 'column' => 7]);
});

it('puts an error at the end of the input on the last line of the source (rule 3.7)', function (string $source, int $line, int $column): void {
    expect(reference($source)['outcome']['error'])->toMatchArray(['type' => 'syntax', 'line' => $line, 'column' => $column]);
})->with([
    'open template' => ['`', 1, 2],
    'open call on line 2' => ["const a = 1;\nreturn (1", 2, 10],
]);

it('does not send an argument whose toJSON gives no object to the tool fakes (rule 4.3)', function (): void {
    $run = reference('try { await tools.echo({ toJSON() { return [1, 2] } }) } catch (e) { return e.name }');

    expect($run['outcome']['json'])->toBe('"TypeError"')
        ->and($run['outcome']['journal'])->toBe([]);
});

it('takes import and export as property names, not as module syntax (rule 3.8)', function (string $source, string $type): void {
    expect(reference($source)['outcome']['error']['type'])->toBe($type);
})->with([
    'property key, syntax error' => ['const o = { import: 1 }; const = ;', 'syntax'],
    'member and method, syntax error' => ['const o = { export: 1, import() {} }; return o.export +', 'syntax'],
    'declaration and syntax error' => ['import x from "y"; const = ;', 'unsupported'],
]);

it('ends the run with unsupported for modules (rule 3.8)', function (string $source): void {
    expect(reference($source)['outcome']['error']['type'])->toBe('unsupported');
})->with([['import x from "y"; return 1'], ['export const a = 1'], ['return import.meta.url'], ['return typeof require']]);

it('refuses a locale outside the profile in every locale API (rule 13.9)', function (string $source): void {
    expect(reference($source)['outcome']['error']['type'])->toBe('unsupported');
})->with([
    ['return new Intl.NumberFormat("de").format(1)'],
    ['return "a".localeCompare("b", "fr")'],
    ['return [1].toLocaleString("de")'],
    ['return (1).toLocaleString(["en", "ja"])'],
    ['return "i".toLocaleUpperCase("tr")'],
]);

it('clones the kinds a program has with structuredClone', function (): void {
    $run = reference('const o = { m: new Map([[1, new Set([new Date(0)])]]), r: /a/g }; o.o = o; const c = structuredClone(o); return [c.o === c, c.m.get(1).has(o.m.get(1).values().next().value), [...c.m.get(1)][0].getTime(), String(c.r), c.m !== o.m]');

    expect($run['outcome']['json'])->toBe('[true,false,0,"/a/g",true]');
});

it('gives a RunnerUnavailable when node is missing', function (): void {
    expect(fn () => (new ReferenceRunner('/nonexistent/node'))->run('return 1', new FakeBridge))
        ->toThrow(fn (RunnerUnavailable $e) => expect($e->reason)->toBe(RunnerFault::NotInstalled));
});

/**
 * Start the harness with the stdio bridge on a program that calls a tool,
 * wait for the call line, and give the owner of /proc/<pid>/status of the
 * node process that proc_open started. A process that cannot dump core
 * (PR_SET_DUMPABLE 0) has its /proc files owned by root.
 *
 * @param  array<string, string>  $env
 */
function harnessProcOwner(array $env): int
{
    $program = tempnam(sys_get_temp_dir(), 'codemode-harness-');
    file_put_contents($program, 'await tools.echo({}); return 1');
    $process = proc_open(
        ['node', ReferenceRunner::script(), $program, '--bridge', 'stdio', '--tool-names', 'echo'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        $env,
    );
    try {
        $line = (string) fgets($pipes[1]);
        expect($line)->toStartWith('{"type":"call"');
        $pid = proc_get_status($process)['pid'];
        $owner = fileowner("/proc/{$pid}/status");
        fwrite($pipes[0], "{\"ok\":true,\"json\":\"{}\"}\n");
        expect(json_decode((string) fgets($pipes[1]), true)['json'] ?? null)->toBe('1');
    } finally {
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }
        proc_close($process);
        unlink($program);
    }

    return (int) $owner;
}

it('turns core dumps off in its own process, so a crash leaves no copy of tool results', function (): void {
    $env = array_filter(getenv(), fn (string $key): bool => ! str_starts_with($key, 'LC_'), ARRAY_FILTER_USE_KEY);

    expect(harnessProcOwner([...$env, 'TZ' => 'UTC', 'LANG' => 'en_US.UTF-8']))->toBe(0)
        // The harness runs itself again for another TZ; the first process turns core dumps off too.
        ->and(harnessProcOwner([...$env, 'TZ' => 'America/Toronto', 'LANG' => 'en_US.UTF-8']))->toBe(0);
})->skip(! is_dir('/proc/self'), 'needs Linux /proc');

it('still gives the memory limit for a program that fills the heap', function (): void {
    $run = reference('const a = []; while (true) a.push({ x: a.length }); return 1');

    expect($run['outcome']['error'])->toBe(['type' => 'limit', 'message' => 'Memory limit exceeded: a run can use at most 67108864 bytes.', 'line' => null, 'column' => null]);
});

it('ends by SIGABRT with no core when V8 aborts on a full heap', function (): void {
    // V8 aborts the whole process for this program: no outcome, as before the core rule.
    // proc_close() gives 6 for SIGABRT; 134 would mean that the kernel wrote a core. TZ and LANG are
    // set, so the harness does not run itself again (that first process would exit with status 2).
    $env = array_filter(getenv(), fn (string $key): bool => ! str_starts_with($key, 'LC_'), ARRAY_FILTER_USE_KEY);
    $run = reference('const a = new Array(1e8).fill(0); return a.length', [], [...$env, 'TZ' => 'UTC', 'LANG' => 'en_US.UTF-8']);

    expect($run['outcome'])->toBeNull()
        ->and($run['status'])->toBe(6)
        ->and($run['stderr'])->toContain('JavaScript heap out of memory');
})->skip(PHP_OS_FAMILY !== 'Linux', 'the exit status of a signal is Linux');
