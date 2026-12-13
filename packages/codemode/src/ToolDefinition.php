<?php

declare(strict_types=1);

namespace CodeMode;

use InvalidArgumentException;

/**
 * One tool that a program can call as tools.<name>() (SPEC.md rules 2.4, 4.9).
 */
final readonly class ToolDefinition
{
    /**
     * @param  string  $name  the program name: an identifier, not a reserved word, not __proto__
     * @param  array<string, mixed>  $inputSchema  JSON Schema of the arguments
     * @param  array<string, mixed>|null  $outputSchema  JSON Schema of the result, when the tool declares one
     *
     * @throws InvalidArgumentException for a name that rule 4.9 refuses
     */
    public function __construct(
        public string $name,
        public string $description = '',
        public array $inputSchema = ['type' => 'object'],
        public ?array $outputSchema = null,
    ) {
        if (! self::isValidName($name)) {
            throw new InvalidArgumentException(
                "Tool name [{$name}] is not a valid program name. Use letters, digits, _ and \$, not a reserved word and not __proto__. Tools\\ToolNames maps host names to program names."
            );
        }
    }

    /**
     * True when rule 4.9 accepts the name.
     */
    public static function isValidName(string $name): bool
    {
        return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/D', $name) === 1
            && $name !== '__proto__'
            && ! in_array($name, Profile::RESERVED_WORDS, true);
    }
}
