<?php

declare(strict_types=1);

use CodeMode\Laravel\Facades\Runner;
use CodeMode\Mcp\Tools\ExecuteCode;
use Workbench\App\Mcp\Servers\ShopServer;
use Workbench\App\Shop\ShopData;

/*
 * The 133 programs of the corpus tool set "shop": 123 model-written (80
 * Claude, 43 open-weight) and the 10 hand-written gold programs. Each runs
 * through execute_code on the workbench server (the PHP port of the shop
 * tools), on the interpreter runner and on the process runner, and is
 * compared with the contract 1 reference outcome (tests/Fixtures/reference/
 * shop.json: the reference harness of codemode/codemode on node 26 with the
 * JavaScript fakes of the tool set, nowMs 2026-12-01T00:00:00Z, seed 1).
 *
 * A run that succeeds must give the reference JSON byte for byte and the
 * same noValue. A failed run must have the same error type. Both must make
 * the same number of tool calls.
 *
 * The programs are in tests/Fixtures/shop/, the shop data in
 * workbench/data/shop.json: copies of the corpus of the code mode project.
 */
dataset('shop programs', function (): array {
    $cases = [];

    foreach (json_decode((string) file_get_contents(__DIR__.'/../Fixtures/reference/shop.json'), true, 512, JSON_THROW_ON_ERROR) as $case) {
        $cases[$case['id']] = [$case, dirname(__DIR__)."/Fixtures/shop/{$case['path']}"];
    }

    return $cases;
});

/*
 * The programs whose successful run gets a hint of rule 14.27 in the note.
 * Every other program has a note only when it returns no value. t07 returns
 * the whole result of get_coupon_report as one value of its result.
 */
const SHOP_RESULT_HINTS = [
    'claude/shop/haiku/a/t07' => 'The result holds the whole result of tools.get_coupon_report (3241 bytes). Return only the fields and numbers that the answer needs. Calculate counts and sums in the program.',
];

beforeEach(function (): void {
    $this->app->forgetInstance(ShopData::class);
    $this->travelTo('2026-12-01T00:00:00Z');
});

afterEach(function (): void {
    Runner::purge();
});

it('gives the reference outcome', function (string $runner, array $reference, string $file): void {
    if ($runner === 'process' && ! is_executable(dirname(__DIR__, 2).'/vendor/codemode/runner-process/bin/codemode-engine')) {
        $this->markTestSkipped('No codemode-engine binary in codemode/runner-process.');
    }

    config(['codemode.default' => $runner]);

    expect($file)->toBeReadableFile();

    $source = (string) file_get_contents($file);

    $text = answerText(ShopServer::tool(ExecuteCode::class, ['code' => $source]));
    $answer = json_decode($text, false, 512, JSON_THROW_ON_ERROR);

    $php = $answer->ok ? 'ok' : $answer->error->type;
    $node = $reference['ok'] ? 'ok' : $reference['error'];

    expect($php)->toBe($node, "{$reference['id']}: node {$node}, php {$php}".($answer->ok ? '' : ": {$answer->error->message}"))
        ->and($answer->toolCalls)->toBe($reference['toolCalls'], "{$reference['id']}: tool calls");

    if ($reference['ok']) {
        expect(str_starts_with($text, '{"ok":true,"result":'.$reference['json'].',"logs":'))->toBeTrue("{$reference['id']}: result")
            ->and(isset($answer->note))->toBe($reference['noValue'] || isset(SHOP_RESULT_HINTS[$reference['id']]), "{$reference['id']}: note");

        if (isset(SHOP_RESULT_HINTS[$reference['id']])) {
            expect($answer->note)->toBe(SHOP_RESULT_HINTS[$reference['id']]);
        }
    }
})->with(['interpreter', 'process'])->with('shop programs');

it('holds the 133 shop programs: 80 Claude, 43 open-weight, 10 gold', function (): void {
    $groups = array_count_values(array_map(
        fn (array $case): string => explode('/', $case['id'])[0],
        json_decode((string) file_get_contents(__DIR__.'/../Fixtures/reference/shop.json'), true, 512, JSON_THROW_ON_ERROR),
    ));
    ksort($groups);

    expect($groups)->toBe(['claude' => 80, 'gold' => 10, 'openweight' => 43]);
});

it('has the same programs and data as the corpus in CODEMODE_CORPUS', function (): void {
    $corpus = (string) getenv('CODEMODE_CORPUS');

    if ($corpus === '' || ! is_dir("{$corpus}/toolsets/shop")) {
        $this->markTestSkipped('CODEMODE_CORPUS is not set to a corpus folder. The copies in tests/Fixtures/shop/ are not compared.');
    }

    expect(sha1_file(ShopData::path()))->toBe(sha1_file("{$corpus}/toolsets/shop/data.json"));

    foreach (json_decode((string) file_get_contents(__DIR__.'/../Fixtures/reference/shop.json'), true, 512, JSON_THROW_ON_ERROR) as $case) {
        expect(sha1_file(dirname(__DIR__)."/Fixtures/shop/{$case['path']}"))->toBe(sha1_file("{$corpus}/{$case['path']}"), $case['id']);
    }
});
