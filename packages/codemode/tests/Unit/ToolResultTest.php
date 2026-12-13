<?php

declare(strict_types=1);

use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Json;
use CodeMode\Profile;
use CodeMode\Tools\ToolResult;

function textItems(string ...$texts): array
{
    return array_map(fn (string $text): array => ['type' => 'text', 'text' => $text], $texts);
}

it('uses structured content first', function (): void {
    expect(ToolResult::value('t', ['content' => textItems('ignored'), 'isError' => false, 'structuredContent' => ['a' => 1]]))->toBe(['a' => 1]);
});

it('decodes text that starts with { or [ and keeps empty objects as objects', function (): void {
    $value = ToolResult::value('t', ['content' => textItems(' {"a":{},"b":[],"c":{"x":1}}'), 'isError' => false]);

    expect($value['a'])->toBeInstanceOf(stdClass::class)
        ->and($value['b'])->toBe([])
        ->and($value['c'])->toBe(['x' => 1])
        ->and(ToolResult::fromText("\n[1,2]"))->toBe([1, 2]);
});

it('keeps all other text as a string (rule 14.21)', function (string $text): void {
    expect(ToolResult::fromText($text))->toBe($text);
})->with([['42'], ['true'], ['null'], ['1.10'], ['"quoted"'], ['not json'], ['{not json'], ['[1,'], ['']]);

it('joins text items with a newline', function (): void {
    expect(ToolResult::value('t', ['content' => textItems('line one', 'line two'), 'isError' => false]))->toBe("line one\nline two")
        ->and(ToolResult::value('t', ['content' => textItems('[1,', '2]')]))->toBe([1, 2])
        ->and(ToolResult::value('t', ['content' => []]))->toBe('');
});

it('throws the error text', function (array $result, string $message): void {
    expect(fn () => ToolResult::value('t', $result))->toThrow(ToolCallFailed::class, $message);
})->with([
    'text' => [['content' => textItems('Order 9 not found.'), 'isError' => true], 'Order 9 not found.'],
    'structured' => [['content' => [], 'isError' => true, 'structuredContent' => ['code' => 'gone']], '{"code":"gone"}'],
    'empty' => [['content' => [], 'isError' => true], 'Tool t failed.'],
]);

it('refuses content that a program cannot read', function (string $kind): void {
    $result = ['content' => [...textItems('a'), ['type' => $kind, 'data' => 'aGk=']], 'isError' => false];

    expect(fn () => ToolResult::value('get_chart', $result))
        ->toThrow(ToolCallFailed::class, "Tool get_chart returned {$kind} content, which a program cannot read.");
})->with(['image', 'audio', 'resource']);

it('gives a value deeper than 500 levels for valid JSON text that PHP cannot decode (rules 5.5, 14.21)', function (string $text): void {
    $value = ToolResult::fromText($text);
    $limit = str_repeat('[', Profile::MAX_DEPTH + 1).str_repeat(']', Profile::MAX_DEPTH + 1);

    expect($value)->not->toBeString()
        ->and(Json::encode($value))->toBe($limit);
})->with([
    '512 levels' => [str_repeat('[', 512).str_repeat(']', 512)],
    '513 levels' => [str_repeat('[', 513).str_repeat(']', 513)],
    '600 levels of objects' => [str_repeat('{"a":', 600).'1'.str_repeat('}', 600)],
    '100000 levels' => [str_repeat('[', 100000).str_repeat(']', 100000)],
    '600 levels with values and space' => [' '.str_repeat('[1, "x\\"]", {"k": [true, null, -1.5e3]}, ', 600).'0'.str_repeat(']', 600)."\n"],
]);

it('keeps deep text that is not JSON as a string', function (string $text): void {
    expect(ToolResult::fromText($text))->toBe($text);
})->with([
    'not closed' => [str_repeat('[', 600)],
    'a bad token inside' => [str_repeat('[', 600).'x'.str_repeat(']', 600)],
    'a trailing comma' => [str_repeat('[', 600).'1,'.str_repeat(']', 600)],
    'text after the value' => [str_repeat('[', 600).str_repeat(']', 600).' x'],
    'a wrong closer' => [str_repeat('[', 600).str_repeat('}', 600)],
    'a key that is not a string' => [str_repeat('{"a":', 599).'{1:2}'.str_repeat('}', 599)],
    'invalid UTF-8' => [str_repeat('[', 600)."\"\xff\"".str_repeat(']', 600)],
]);
