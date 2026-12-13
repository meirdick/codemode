<?php

declare(strict_types=1);

use CodeMode\Source\SourceNormalizer;

it('removes one Markdown fence and reports the line offset (rule 14.15)', function (string $source, string $body, int $offset): void {
    $normalized = (new SourceNormalizer)->normalize($source);

    expect($normalized->source)->toBe($body)
        ->and($normalized->lineOffset)->toBe($offset)
        ->and($normalized->fenceRemoved)->toBeTrue();
})->with([
    'js' => ["```js\nreturn 1;\n```", 'return 1;', 1],
    'javascript' => ["```javascript\nreturn 1;\n```\n", 'return 1;', 1],
    'ts' => ["```ts\nreturn 1;\n```", 'return 1;', 1],
    'bare' => ["```\nreturn 1;\n```", 'return 1;', 1],
    'padding and case' => ["  \n```JS \r\nreturn 1;\r\n```  ", 'return 1;', 2],
    'blank lines before' => ["\n\n```js\nconst a = 1;\nreturn a;\n```", "const a = 1;\nreturn a;", 3],
    'empty body' => ["```js\n```", '', 1],
]);

it('leaves a source without one outer fence', function (string $source): void {
    $normalized = (new SourceNormalizer)->normalize($source);

    expect($normalized->source)->toBe($source)
        ->and($normalized->lineOffset)->toBe(0)
        ->and($normalized->fenceRemoved)->toBeFalse();
})->with([
    'plain' => ['return 1;'],
    'fence inside' => ["const s = `\n```js\nx\n```\n`;\nreturn s;"],
    'text before the fence' => ["Here is it:\n```js\nreturn 1;\n```"],
    'typescript tag' => ["```typescript\nreturn 1;\n```"],
    'no closing fence' => ["```js\nreturn 1;"],
]);

it('makes no other change: no return is added (rule 14.17)', function (): void {
    expect((new SourceNormalizer)->normalize("```js\nconst x = 2;\nx + 1\n```")->source)->toBe("const x = 2;\nx + 1");
});
