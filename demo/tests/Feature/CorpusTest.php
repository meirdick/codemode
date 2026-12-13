<?php

use App\Demo\Corpus;
use App\Demo\McpCall;
use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\RunInputs;
use CodeMode\RunResult;

/**
 * The 90 corpus programs through the corpus route, on each runner of
 * DEMO_TEST_RUNNERS (default: interpreter and process, the two runners
 * that need no service) and on the reference harness of the contract.
 * Same clock for both, pinned with Carbon (rule 14.13). A runner that cannot
 * run here fails the test; it is never skipped. codemode:matrix runs all five.
 */
function referenceAnswer(string $id, string $source): McpCall
{
    static $cache = [];

    if (! isset($cache[$id])) {
        config(['codemode.default' => 'reference']);
        $cache[$id] = executeCode($source);
    }

    return $cache[$id];
}

$runners = array_values(array_filter(explode(',', (string) (getenv('DEMO_TEST_RUNNERS') ?: 'interpreter,process'))));

it('gives the reference outcome', function (string $runner, string $id): void {
    $this->travelTo(Corpus::NOW);
    $source = (string) file_get_contents(Corpus::programs()[$id]);

    $reference = referenceAnswer($id, $source);
    config(['codemode.default' => $runner]);
    $call = executeCode($source);

    [$class, $cause] = Corpus::compare($reference, $call);

    expect($reference->outcome())->not->toBe('protocol')
        ->and($class)->toBe('same', "{$runner} {$id}: {$class}: {$cause}");
})->with($runners)->with(function (): array {
    // The ids before the app boots: the same glob as Corpus::programs().
    $root = getenv('DEMO_CORPUS') ?: dirname(__DIR__, 3).'/packages/laravel-mcp/tests/Fixtures/shop';
    $ids = array_map(fn (string $f): string => 'gold-'.basename($f, '.js'), glob("{$root}/toolsets/shop/gold/t*.js") ?: []);
    foreach (glob("{$root}/programs/shop/*/*/t*.js") ?: [] as $file) {
        $ids[] = str_replace('/', '-', substr($file, strlen("{$root}/programs/shop/"), -3));
    }

    return $ids;
});

/** An answer as the client gets it, with the journal of the run when one is given. */
function answerOf(string $text, ?array $toolNames = null): McpCall
{
    $call = McpCall::parse(1, 200, 'application/json', (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['content' => [['type' => 'text', 'text' => $text]]]]), 0.0);
    $call->executed = $toolNames === null ? null : new ProgramExecuted('x', '', RunResult::success('1', new RunInputs(0, 1)), $toolNames);

    return $call;
}

it('counts a fault on both sides as different, not as same', function (string $text): void {
    [$class] = Corpus::compare(answerOf($text), answerOf($text));

    expect($class)->toBe('different');
})->with([
    'unavailable' => '{"ok":false,"error":{"type":"unavailable","reason":"lost","message":"The code runner stopped during the program. Use execute_tools."},"toolCalls":0}',
    'host' => '{"ok":false,"error":{"type":"host","message":"The server failed while it ran tools.get_order."},"toolCalls":1}',
    'aborted' => '{"ok":false,"error":{"type":"aborted","message":"The run was stopped."},"toolCalls":0}',
]);

it('counts another journal as different', function (): void {
    $text = '{"ok":true,"result":1,"logs":[],"toolCalls":2}';

    expect(Corpus::compare(answerOf($text, ['get_order', 'get_customer']), answerOf($text, ['get_order', 'get_customer']))[0])->toBe('same')
        ->and(Corpus::compare(answerOf($text, ['get_order', 'get_customer']), answerOf($text, ['get_customer', 'get_order']))[0])->toBe('different');
});
