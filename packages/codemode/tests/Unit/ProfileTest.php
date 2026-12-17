<?php

declare(strict_types=1);

use CodeMode\Profile;

it('agrees with reference/profile.json', function (): void {
    $json = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/reference/profile.json'), true, 512, JSON_THROW_ON_ERROR);

    expect($json)->toBe(Profile::toArray());
});

it('has 66 globals and 34 absent globals, apart', function (): void {
    expect(Profile::GLOBALS)->toHaveCount(66)
        ->and(Profile::ABSENT_GLOBALS)->toHaveCount(34)
        ->and(array_intersect(Profile::GLOBALS, Profile::ABSENT_GLOBALS))->toBe([])
        ->and(Profile::GLOBALS)->toContain('structuredClone', 'tools', 'input', 'console', 'DisposableStack')
        ->and(Profile::globalNames())->toHaveCount(100);
});

it('is the node 26 vm list minus the absent names, plus structuredClone and tools (rule 13.4)', function (): void {
    $names = json_decode((string) shell_exec("node -e 'console.log(JSON.stringify(require(\"node:vm\").runInContext(\"Object.getOwnPropertyNames(globalThis)\", require(\"node:vm\").createContext({}))))'"), true);

    expect($names)->toHaveCount(68)
        ->and([...array_values(array_diff($names, Profile::ABSENT_GLOBALS)), 'structuredClone', 'tools', 'input'])->toBe(Profile::GLOBALS);
});

it('accepts the date texts of rule 13.7 and refuses others', function (string $text, bool $accepted): void {
    expect(Profile::acceptsDateText($text))->toBe($accepted);
})->with([
    ['2026-11-29T13:05:00Z', true],
    ['2026-11-29', true],
    ['2026', true],
    ['2026-11', true],
    ['+002026-11-29T13:05:00Z', true],
    ['2026-11-29T13:05', true],
    ['2026-11-29T13:05:00.1Z', true],
    ['2019-02-01T03:45:27.612584Z', true],
    ['2026-11-29T13:05:00.123456789+01:00', true],
    ['2026-11-29T13:05:00+0000', true],
    ['2026-11-29 13:05:00', true],
    ['Sun, 29 Nov 2026 13:05:00 +0000', true],
    ['Sun, 29 Nov 2026 13:05:00 GMT', true],
    ['Sun Nov 29 2026 13:05:00 GMT+0000 (Coordinated Universal Time)', true],
    ['Sun Nov 29 2026 13:05:00 GMT+0000', true],
    ['2026-02-30', true],
    ['+000000-01-01T00:00:00Z', true],
    ['-000001-01-01T00:00:00Z', true],
    ['-000000-01-01', false],
    ['Sat, 01 Jan 10000 00:00:00 GMT', false],
    ['Nov 29 2026', false],
    ['29/11/2026', false],
    ['2026-11-29T13:05:00.1234567890Z', false],
    [' 2026-11-29', false],
    ['2026-11-29t13:05:00z', false],
    ['Sun, 29 Nov 2026 13:05:00 UTC', false],
    ["2026-11-29\n", false],
    // Rule 13.7: a day of one digit (RFC 5322); a text with no ASCII digit is accepted and gives NaN.
    ['Mon, 9 Nov 2026 08:34:00 -0600', true],
    ['Mon, 123 Nov 2026 08:34:00 -0600', false],
    ['', true],
    ['undefined', true],
    ['Invalid Date', true],
    ['now', true],
    ['today 9', false],
]);

it('lists the members of the built-ins for rule 13.4', function (): void {
    expect(Profile::BUILTIN_MEMBERS['console'])->toBe(['debug', 'error', 'info', 'log', 'warn'])
        ->and(Profile::BUILTIN_MEMBERS['Date.prototype'])->toContain('toTemporalInstant')
        ->and(Profile::BUILTIN_MEMBERS)->toHaveKeys(['Math', 'Intl', 'Intl.Locale.prototype', 'Iterator.prototype', 'Function.prototype'])
        ->and(Profile::BUILTIN_MEMBERS)->not->toHaveKeys(['tools', 'globalThis', 'fetch', 'Temporal']);

    foreach (Profile::BUILTIN_MEMBERS as $names) {
        $sorted = $names;
        sort($sorted, SORT_STRING);
        expect($names)->toBe($sorted);
    }
});

it('writes the fixed messages', function (): void {
    expect(Profile::absentMessage('crypto'))->toBe('crypto is not available in this runtime. Use Math.random().')
        ->and(Profile::absentMessage('fetch'))->toBe('fetch is not available in this runtime.')
        ->and(Profile::message('arguments', ['name' => 'get_user', 'kind' => 'number']))->toBe('tools.get_user() takes one object, got number. Call it as tools.get_user({ ... }).')
        ->and(Profile::message('neverSettled'))->toBe('The program never finished: a promise is never settled.')
        ->and(Profile::message('icuDiffers', ['what' => 'Intl.supportedValuesOf("currency")']))->toBe('Intl.supportedValuesOf("currency") is not available in this runtime: its text differs from the reference.')
        ->and(Profile::dateMessage(str_repeat('é', 50)))->toBe('new Date("'.str_repeat('é', 40).'"): this date text is not supported. Use ISO 8601, for example 2026-11-29T13:05:00Z, or Date.UTC().');
});

it('accepts the four English locales in any case (rule 13.9)', function (): void {
    expect(Profile::acceptsLocale('en-US'))->toBeTrue()
        ->and(Profile::acceptsLocale('EN-gb'))->toBeTrue()
        ->and(Profile::acceptsLocale('en'))->toBeTrue()
        ->and(Profile::acceptsLocale('de-DE'))->toBeFalse()
        ->and(Profile::acceptsLocale('en-AU'))->toBeFalse()
        ->and(Profile::acceptsLocale('en-US-u-ca-buddhist'))->toBeFalse();
});
