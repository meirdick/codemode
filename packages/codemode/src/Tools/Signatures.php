<?php

declare(strict_types=1);

namespace CodeMode\Tools;

use CodeMode\ToolDefinition;

/**
 * Writes the TypeScript declaration that the model reads (SPEC.md rule
 * 14.33): one method on "declare const tools" for each tool, with JSDoc from
 * the descriptions. A tool with no output schema returns Promise<unknown>.
 *
 * JSON Schema subset: type (also a list), object, array, string, number,
 * integer, boolean, null, enum, const, required, nullable, oneOf, anyOf,
 * additionalProperties, format, ranges, default and description.
 *
 * For the description budget (rule 14.29) a host first sets
 * $describeFields to false, then $maxEnumValues to 20.
 */
final class Signatures
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;

    /**
     * @param  bool  $describeOutput  write the JSDoc of output properties, not only their types
     * @param  bool  $describeFields  write the JSDoc of properties at all (input and output)
     * @param  int|null  $maxEnumValues  an enum with more values is written as its base type
     */
    public function __construct(
        private bool $describeOutput = true,
        private bool $describeFields = true,
        private ?int $maxEnumValues = null,
    ) {}

    /**
     * @param  iterable<ToolDefinition>  $tools
     */
    public function generate(iterable $tools): string
    {
        $methods = [];

        foreach ($tools as $tool) {
            $methods[] = $this->method($tool);
        }

        return $this->declaration($methods);
    }

    /**
     * @param  array<int, string>  $methods  from method()
     */
    public function declaration(array $methods): string
    {
        return "declare const tools: {\n".implode("\n\n", $methods)."\n};\n";
    }

    /**
     * The declaration of one tool: its JSDoc and its method signature.
     */
    public function method(ToolDefinition $tool): string
    {
        $lines = $this->comment($tool->description === '' ? [] : explode("\n", $tool->description), '  ');

        $optional = $this->hasRequired($tool->inputSchema) ? '' : '?';
        $input = $this->type($tool->inputSchema, 1, $this->describeFields);
        $output = $tool->outputSchema === null ? 'unknown' : $this->type($tool->outputSchema, 1, $this->describeFields && $this->describeOutput);

        $lines[] = "  {$this->key($tool->name)}(input{$optional}: {$input}): Promise<{$output}>;";

        return implode("\n", $lines);
    }

    /**
     * The TypeScript type of one schema.
     *
     * @param  array<string, mixed>|mixed  $schema
     */
    public function type(mixed $schema, int $indent = 0, bool $describe = true): string
    {
        if (! is_array($schema) || $schema === []) {
            return 'unknown';
        }

        $type = match (true) {
            array_key_exists('const', $schema) => $this->json($schema['const']),
            isset($schema['enum']) && is_array($schema['enum']) && ($this->maxEnumValues === null || count($schema['enum']) <= $this->maxEnumValues) => $this->union(array_map($this->json(...), $schema['enum'])),
            isset($schema['enum']) && ! isset($schema['type']) => 'unknown',
            is_array($schema['type'] ?? null) => $this->union(array_map(
                fn (mixed $type): string => $this->type([...$schema, 'type' => $type, 'nullable' => false], $indent, $describe),
                $schema['type'],
            )),
            ! isset($schema['type']) && is_array($schema['oneOf'] ?? $schema['anyOf'] ?? null) => $this->union(array_map(
                fn (mixed $alternative): string => $this->type($alternative, $indent, $describe),
                $schema['oneOf'] ?? $schema['anyOf'],
            )),
            default => match ($schema['type'] ?? null) {
                'string' => 'string',
                'number', 'integer' => 'number',
                'boolean' => 'boolean',
                'null' => 'null',
                'array' => $this->wrap($this->type($schema['items'] ?? [], $indent, $describe)).'[]',
                'object' => $this->objectType($schema, $indent, $describe),
                default => 'unknown',
            },
        };

        return ($schema['nullable'] ?? false) === true && $type !== 'unknown' && $type !== 'null' ? "{$type} | null" : $type;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function objectType(array $schema, int $indent, bool $describe): string
    {
        $alternatives = $schema['oneOf'] ?? $schema['anyOf'] ?? null;
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

        if (is_array($alternatives) && $alternatives !== [] && $this->requiredOnly($alternatives)) {
            return implode(' | ', array_map(fn (array $alternative): string => $this->objectBody(
                $schema, [...$required, ...$alternative['required']], $indent, $describe, isset($schema['oneOf']) ? $alternative['required'] : null,
            ), $alternatives));
        }

        return $this->objectBody($schema, $required, $indent, $describe, null);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<int, string>  $required
     * @param  array<int, string>|null  $only  for a oneOf variant: the keys of this variant
     */
    private function objectBody(array $schema, array $required, int $indent, bool $describe, ?array $only): string
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $exclusive = array_merge(...array_map(
            fn (mixed $alternative): array => is_array($alternative) && is_array($alternative['required'] ?? null) ? $alternative['required'] : [],
            is_array($schema['oneOf'] ?? null) ? $schema['oneOf'] : [],
        ));
        $names = array_filter(array_keys($properties), fn (int|string $name): bool => $only === null
            || in_array((string) $name, $only, true)
            || ! in_array((string) $name, $exclusive, true));
        $extra = $schema['additionalProperties'] ?? null;

        if ($names === []) {
            return match (true) {
                is_array($extra) => "{ [key: string]: {$this->type($extra, $indent, $describe)} }",
                $extra === false => '{}',
                default => 'Record<string, unknown>',
            };
        }

        $pad = str_repeat('  ', $indent + 1);
        $lines = ['{'];

        foreach ($names as $name) {
            $name = (string) $name;
            $property = is_array($properties[$name]) ? $properties[$name] : [];

            if ($describe) {
                array_push($lines, ...$this->comment($this->docLines($property), $pad));
            }

            $optional = in_array($name, $required, true) ? '' : '?';
            $lines[] = "{$pad}{$this->key($name)}{$optional}: {$this->type($property, $indent + 1, $describe)};";
        }

        if (is_array($extra)) {
            $lines[] = "{$pad}[key: string]: {$this->type($extra, $indent + 1, $describe)};";
        }

        $lines[] = str_repeat('  ', $indent).'}';

        return implode("\n", $lines);
    }

    /**
     * The JSDoc lines of one property: its description, then its constraints.
     *
     * @param  array<string, mixed>  $schema
     * @return array<int, string>
     */
    private function docLines(array $schema): array
    {
        $lines = is_string($schema['description'] ?? null) && $schema['description'] !== '' ? explode("\n", $schema['description']) : [];
        $notes = [];

        $notes[] = match ($schema['format'] ?? null) {
            'date' => 'Format: YYYY-MM-DD.',
            'date-time' => 'Format: ISO 8601 date-time, UTC.',
            default => null,
        };

        $ranges = array_filter([
            isset($schema['minimum']) ? 'min '.$this->number($schema['minimum']) : null,
            isset($schema['maximum']) ? 'max '.$this->number($schema['maximum']) : null,
            isset($schema['minLength']) ? 'min length '.$this->number($schema['minLength']) : null,
            isset($schema['maxLength']) ? 'max length '.$this->number($schema['maxLength']) : null,
            isset($schema['minItems']) ? 'min items '.$this->number($schema['minItems']) : null,
            isset($schema['maxItems']) ? 'max items '.$this->number($schema['maxItems']) : null,
            is_string($schema['pattern'] ?? null) ? 'pattern '.$schema['pattern'] : null,
        ]);

        $notes[] = $ranges === [] ? null : ucfirst(implode(', ', $ranges)).'.';
        $notes[] = array_key_exists('default', $schema) ? 'Default: '.$this->json($schema['default']).'.' : null;
        $notes = implode(' ', array_filter($notes));

        if ($notes !== '') {
            $lines === [] ? $lines[] = $notes : $lines[array_key_last($lines)] .= " {$notes}";
        }

        return $lines;
    }

    /**
     * A JSDoc comment. Every line end (CR, LF or CRLF) starts a new comment
     * line, so that tool text cannot start a line of the description.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    private function comment(array $lines, string $pad): array
    {
        $lines = array_map(
            fn (string $line): string => str_replace('*/', '*\/', $line),
            array_merge(...array_map(fn (string $line): array => preg_split('/\r\n|\r|\n/', $line) ?: [], $lines)),
        );

        return match (count($lines)) {
            0 => [],
            1 => ["{$pad}/** {$lines[0]} */"],
            default => ["{$pad}/**", ...array_map(fn (string $line): string => rtrim("{$pad} * {$line}"), $lines), "{$pad} */"],
        };
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function hasRequired(array $schema): bool
    {
        if (is_array($schema['required'] ?? null) && $schema['required'] !== []) {
            return true;
        }

        $alternatives = $schema['oneOf'] ?? $schema['anyOf'] ?? [];

        foreach (is_array($alternatives) ? $alternatives : [] as $alternative) {
            if (is_array($alternative) && ($alternative['required'] ?? []) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $alternatives
     */
    private function requiredOnly(array $alternatives): bool
    {
        foreach ($alternatives as $alternative) {
            if (! is_array($alternative) || ! is_array($alternative['required'] ?? null) || isset($alternative['type']) || isset($alternative['properties'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Put a union in parentheses before "[]". Only a "|" outside braces counts.
     */
    private function wrap(string $type): string
    {
        $depth = 0;
        $quoted = false;

        foreach (str_split($type) as $index => $char) {
            if ($char === '"' && ($index === 0 || $type[$index - 1] !== '\\')) {
                $quoted = ! $quoted;
            }

            if ($quoted) {
                continue;
            }

            $depth += match ($char) {
                '{', '(', '[', '<' => 1,
                '}', ')', ']', '>' => -1,
                default => 0,
            };

            if ($depth === 0 && ($char === '|' || $char === '&')) {
                return "({$type})";
            }
        }

        return $type;
    }

    /**
     * @param  array<int, string>  $types
     */
    private function union(array $types): string
    {
        return implode(' | ', array_values(array_unique($types)));
    }

    private function key(string $name): string
    {
        return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name) === 1 ? $name : $this->json($name);
    }

    private function json(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int) $value;
        }

        return (string) json_encode($value, self::JSON_FLAGS);
    }

    private function number(mixed $value): string
    {
        return is_string($value) ? $value : $this->json($value);
    }
}
