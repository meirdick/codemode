<?php

declare(strict_types=1);

use CodeMode\Json;

it('decodes objects to arrays, except empty and list-keyed objects (rule 5.2)', function (): void {
    $value = Json::decodeValue('{"a":{"x":1},"e":{},"l":[],"k":{"0":"a","1":"b"},"o":{"1":"a","0":"b"},"n":[{"0":1}]}');

    expect($value['a'])->toBe(['x' => 1])
        ->and($value['e'])->toEqual(new stdClass)
        ->and($value['l'])->toBe([])
        ->and($value['k'])->toEqual((object) ['0' => 'a', '1' => 'b'])
        ->and($value['o'])->toBe([1 => 'a', 0 => 'b'])
        ->and($value['n'][0])->toBeInstanceOf(stdClass::class);
});

it('decodes scalars and big integers as JSON.parse does (rule 5.4)', function (): void {
    expect(Json::decodeValue('null'))->toBeNull()
        ->and(Json::decodeValue('"x"'))->toBe('x')
        ->and(Json::decodeValue('1.0'))->toBe(1.0)
        ->and(Json::decodeValue('12345678901234567890'))->toBe(1.2345678901234567E+19);
});

it('gives the top level of arguments as an array, also for {} (rule 5.2)', function (): void {
    expect(Json::decodeArguments('{}'))->toBe([])
        ->and(Json::decodeArguments('{"id":3,"f":{}}')['f'])->toBeInstanceOf(stdClass::class)
        ->and(Json::decodeArguments('{"0":"a"}'))->toBe([0 => 'a'])
        ->and(fn () => Json::decodeArguments('[1]'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Json::decodeArguments('{bad'))->toThrow(JsonException::class);
});

it('round trips {} and [] and list-keyed objects', function (string $json): void {
    expect(Json::encode(Json::decodeValue($json)))->toBe($json);
})->with([
    ['{"a":{},"b":[]}'],
    ['{"m":{"0":"a","1":"b"}}'],
    ['{"m":{"1":"a","0":"b"}}'],
    ['[[],{},[{}]]'],
    ['{"s":"a/b é"}'],
]);

it('encodes a bridge value as rule 5.3 says', function (): void {
    expect(Json::encode([]))->toBe('[]')
        ->and(Json::encode(new stdClass))->toBe('{}')
        ->and(Json::encode([1 => 'a']))->toBe('{"1":"a"}')
        ->and(Json::encode(['a', 'b']))->toBe('["a","b"]')
        ->and(Json::encode("bad \xB1 utf8"))->toBe("\"bad \u{FFFD} utf8\"")
        ->and(Json::encode(-0.0))->toBe('-0.0');
});

it('refuses a value that is not JSON data with InvalidArgumentException (rule 5.3)', function (mixed $value, string $text): void {
    expect(fn () => Json::encode($value))->toThrow(InvalidArgumentException::class, $text);
})->with([
    'NAN' => [NAN, 'NAN has no JSON form'],
    'INF deep inside' => [['a' => [1, [-INF]]], 'INF has no JSON form'],
    'a resource' => [STDIN, 'got resource (stream)'],
    'an object other than stdClass' => [new ArrayObject([]), 'got ArrayObject'],
    'a cycle of objects' => [(function (): stdClass {
        $o = new stdClass;
        $o->self = $o;

        return $o;
    })(), 'a cycle of objects'],
]);

it('encodes the same stdClass twice when it is not a cycle', function (): void {
    $o = new stdClass;
    $o->a = 1;

    expect(Json::encode(['x' => $o, 'y' => [$o]]))->toBe('{"x":{"a":1},"y":[{"a":1}]}');
});

it('keeps object keys that start with U+0000, which PHP refuses as properties', function (): void {
    $value = Json::decodeValue('{"\\u0000":1,"a":{"\\u0000b":"x\\u0000y","\\\\u0000":{}},"l":{"0":"\\u0000"}}');

    expect($value)->toEqual(["\0" => 1, 'a' => ["\0b" => "x\0y", '\\u0000' => new stdClass], 'l' => (object) ['0' => "\0"]])
        ->and(Json::decodeArguments('{"\\u0000a":{}}'))->toEqual(["\0a" => new stdClass])
        ->and(Json::encode($value))->toBe('{"\\u0000":1,"a":{"\\u0000b":"x\\u0000y","\\\\u0000":{}},"l":{"0":"\\u0000"}}')
        ->and(Json::isValid('{"\\u0000":1}'))->toBeTrue();
});

it('decodes 511 levels with depth 512 and refuses 512', function (): void {
    expect(Json::decodeValue(str_repeat('[', 511).str_repeat(']', 511)))->toBeArray()
        ->and(fn () => Json::decodeValue(str_repeat('[', 512).str_repeat(']', 512)))->toThrow(JsonException::class);
});

it('encodes a value deeper than 500 levels as 501 levels, so that the engine gives limit (rule 5.5)', function (int $levels, int $expected): void {
    $value = 0;

    for ($i = 0; $i < $levels; $i++) {
        $value = [$value];
    }

    $json = Json::encode($value);

    expect(substr_count($json, '['))->toBe($expected)
        ->and(substr_count($json, ']'))->toBe($expected);
})->with([
    '500 levels' => [500, 500],
    // Rule 2.11: deeper than 500 levels gives the 501-level text, without recursion (PHP 8.2 has no stack guard).
    '501 levels' => [501, 501],
    '600 levels' => [600, 501],
    'too deep for PHP: 501 levels' => [100_000, 501],
]);

it('checks JSON text without json_validate()', function (): void {
    expect(Json::isValid('{"a":1}'))->toBeTrue()
        ->and(Json::isValid('{a:1}'))->toBeFalse()
        ->and(Json::isValid(''))->toBeFalse();
});
