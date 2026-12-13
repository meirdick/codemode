<?php

declare(strict_types=1);

namespace CodeMode\Tools;

use CodeMode\Profile;

/**
 * Maps host tool names to program names (SPEC.md rule 14.20), so that a
 * program can write tools.get_order() for a tool named "get-order".
 *
 * Each character (code point) other than A-Z, a-z, 0-9, _ or $ becomes one
 * _. A name that is empty or starts with a digit gets _ in front. A reserved
 * word or __proto__ gets _ after it. A host name that is already a valid
 * program name keeps it. The other names get _2, _3, ... on a collision over
 * the whole catalog, in catalog order, skipping every name in use.
 */
final class ToolNames
{
    /** @var array<string, string> program name => host name */
    private array $names = [];

    /**
     * Give every tool of the catalog, not only the visible ones, so that a
     * program name does not change with the user.
     *
     * @param  iterable<string>  $hostNames  in catalog order
     */
    public function __construct(iterable $hostNames)
    {
        $order = [];

        foreach ($hostNames as $hostName) {
            $order[$hostName] ??= count($order);
        }

        // First pass: a host name that is a valid program name keeps it.
        $names = [];

        foreach ($order as $hostName => $position) {
            $hostName = (string) $hostName;

            if (self::identifier($hostName) === $hostName) {
                $names[$hostName] = $hostName;
            }
        }

        // Second pass: the other names, with _2, _3, ... after a name in use.
        foreach ($order as $hostName => $position) {
            $hostName = (string) $hostName;

            if (isset($names[$hostName]) && $names[$hostName] === $hostName) {
                continue;
            }

            $name = $base = self::identifier($hostName);

            for ($i = 2; isset($names[$name]); $i++) {
                $name = "{$base}_{$i}";
            }

            $names[$name] = $hostName;
        }

        uasort($names, fn (string $a, string $b): int => $order[$a] <=> $order[$b]);
        $this->names = $names;
    }

    /**
     * The program name for one host name, before collisions.
     */
    public static function identifier(string $hostName): string
    {
        // One _ for each character; for text that is not valid UTF-8, one _ for each byte.
        $name = preg_replace('/[^A-Za-z0-9_$]/u', '_', $hostName) ?? (string) preg_replace('/[^A-Za-z0-9_$]/', '_', $hostName);

        if ($name === '' || ctype_digit($name[0])) {
            $name = "_{$name}";
        }

        return $name === '__proto__' || in_array($name, Profile::RESERVED_WORDS, true) ? "{$name}_" : $name;
    }

    /**
     * The host name for a program name, or null when no tool has it.
     */
    public function hostName(string $programName): ?string
    {
        return $this->names[$programName] ?? null;
    }

    /**
     * The program name for a host name, or null when the catalog does not have it.
     */
    public function programName(string $hostName): ?string
    {
        $name = array_search($hostName, $this->names, true);

        return $name === false ? null : $name;
    }

    /**
     * @return array<string, string> program name => host name, in catalog order
     */
    public function all(): array
    {
        return $this->names;
    }
}
