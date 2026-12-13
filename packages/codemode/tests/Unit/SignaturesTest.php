<?php

declare(strict_types=1);

use CodeMode\Tools\Signatures;
use CodeMode\ToolDefinition;

function signature(array $input, ?array $output = null, string $description = 'Does a thing.', bool $describeOutput = true): string
{
    return (new Signatures($describeOutput))->generate([new ToolDefinition('do_thing', $description, $input, $output)]);
}

it('writes a declaration with JSDoc and optional input', function (): void {
    expect(signature(['type' => 'object', 'properties' => ['q' => ['type' => 'string', 'description' => 'Search text.']]]))->toBe(<<<'TS'
        declare const tools: {
          /** Does a thing. */
          do_thing(input?: {
            /** Search text. */
            q?: string;
          }): Promise<unknown>;
        };

        TS);
});

it('marks required properties and returns the output type', function (): void {
    $input = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']];
    $output = ['type' => 'object', 'properties' => ['total' => ['type' => 'number']], 'required' => ['total']];

    expect(signature($input, $output))->toContain('do_thing(input: {', 'id: number;', '}): Promise<{', 'total: number;');
});

it('maps the schema subset to types', function (array $schema, string $type): void {
    expect((new Signatures)->type($schema))->toBe($type);
})->with([
    'string' => [['type' => 'string'], 'string'],
    'integer' => [['type' => 'integer'], 'number'],
    'boolean' => [['type' => 'boolean'], 'boolean'],
    'null' => [['type' => 'null'], 'null'],
    'enum' => [['type' => 'string', 'enum' => ['a', 'b']], '"a" | "b"'],
    'const' => [['const' => 7], '7'],
    'nullable keyword' => [['type' => 'string', 'nullable' => true], 'string | null'],
    'type list from laravel nullable()' => [['type' => ['string', 'null']], 'string | null'],
    'anyOf with null from laravel anyOf' => [['anyOf' => [['type' => 'integer'], ['type' => 'null']]], 'number | null'],
    'oneOf' => [['oneOf' => [['type' => 'string'], ['type' => 'integer']]], 'string | number'],
    'array' => [['type' => 'array', 'items' => ['type' => 'string']], 'string[]'],
    'array of nullable' => [['type' => 'array', 'items' => ['type' => ['string', 'null']]], '(string | null)[]'],
    'array without items' => [['type' => 'array'], 'unknown[]'],
    'empty object' => [['type' => 'object'], 'Record<string, unknown>'],
    'closed object' => [['type' => 'object', 'additionalProperties' => false], '{}'],
    'map' => [['type' => 'object', 'additionalProperties' => ['type' => 'integer']], '{ [key: string]: number }'],
    'empty schema' => [[], 'unknown'],
    'float const' => [['const' => 2.0], '2'],
]);

it('puts a union of objects in parentheses before []', function (): void {
    $type = (new Signatures)->type(['type' => 'array', 'items' => ['type' => ['object', 'null'], 'properties' => ['a' => ['type' => 'string']]]]);

    expect($type)->toBe("({\n  a?: string;\n} | null)[]");
});

it('writes nested objects with indentation and constraints as comments', function (): void {
    $input = ['type' => 'object', 'properties' => [
        'filter' => ['type' => 'object', 'description' => 'Filters.', 'properties' => [
            'from' => ['type' => 'string', 'format' => 'date'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20, 'description' => 'Page size.'],
        ], 'required' => ['from']],
    ]];

    expect(signature($input))->toContain(<<<'TS'
            /** Filters. */
            filter?: {
              /** Format: YYYY-MM-DD. */
              from: string;
              /** Page size. Min 1, max 50. Default: 20. */
              limit?: number;
            };
        TS);
});

it('writes a union for oneOf alternatives that only require keys', function (): void {
    $input = ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'sku' => ['type' => 'string']], 'oneOf' => [['required' => ['id']], ['required' => ['sku']]]];

    expect(signature($input))->toContain("do_thing(input: {\n    id: number;\n  } | {\n    sku: string;\n  }): Promise<unknown>;");
});

it('leaves out output descriptions in the compact form', function (): void {
    $output = ['type' => 'object', 'properties' => ['at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'When.']]];

    expect(signature(['type' => 'object'], $output))->toContain('/** When. Format: ISO 8601 date-time, UTC. */')
        ->and(signature(['type' => 'object'], $output, describeOutput: false))->not->toContain('When.');
});

it('escapes comment ends and quotes keys that are not identifiers', function (): void {
    $input = ['type' => 'object', 'properties' => ['first-name' => ['type' => 'string', 'description' => 'Ends */ here.']]];

    expect(signature($input, description: "Line one.\nLine two."))->toContain(
        "  /**\n   * Line one.\n   * Line two.\n   */",
        '/** Ends *\/ here. */',
        '"first-name"?: string;',
    );
});

it('drops field descriptions for the description budget (rule 14.29)', function (): void {
    $input = ['type' => 'object', 'properties' => ['q' => ['type' => 'string', 'description' => 'Search text.']]];
    $text = (new Signatures(describeFields: false))->generate([new ToolDefinition('find', 'Finds.', $input)]);

    expect($text)->toContain('/** Finds. */', 'q?: string;')->not->toContain('Search text.');
});

it('writes an enum of more values than the cap as its base type', function (): void {
    $many = ['type' => 'string', 'enum' => array_map(fn (int $i): string => "v{$i}", range(1, 21))];
    $few = ['type' => 'string', 'enum' => ['a', 'b']];
    $signatures = new Signatures(maxEnumValues: 20);

    expect($signatures->type($many))->toBe('string')
        ->and($signatures->type($few))->toBe('"a" | "b"')
        ->and($signatures->type(['enum' => range(1, 21)]))->toBe('unknown')
        ->and((new Signatures)->type($many))->toContain('"v21"');
});

it('returns Promise<unknown> without an output schema (rule 14.33)', function (): void {
    expect((new Signatures)->method(new ToolDefinition('ping')))->toBe('  ping(input?: Record<string, unknown>): Promise<unknown>;');
});
