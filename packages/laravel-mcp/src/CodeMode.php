<?php

declare(strict_types=1);

namespace CodeMode\Mcp;

use CodeMode\Laravel\Host;
use CodeMode\Mcp\Tools\ExecuteCode;
use Illuminate\Container\Container;
use InvalidArgumentException;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;

/**
 * The key of the code mode group in the $tools of a server (SPEC.md rules
 * 14.34 and 14.35). Use it with the HasCodeMode trait:
 *
 *     protected array $tools = [
 *         CodeMode::class => [ListOrders::class, GetOrder::class],   // search_tools, execute_tools and execute_code
 *         ToolSearch::class => [DeleteCustomer::class],              // search_tools and execute_tools only
 *     ];
 *
 * laravel/mcp knows only the ToolSearch::class group. The trait calls
 * CodeMode::rewrite() before laravel/mcp reads $tools.
 */
final class CodeMode
{
    private function __construct() {}

    /**
     * The $tools of a server as laravel/mcp reads them.
     *
     * - The entries of CodeMode::class and ToolSearch::class become one
     *   ToolSearch::class group, in the order of the keys. A tool in both
     *   lists is in the group once (the same class name or the same object).
     *   search_tools and execute_tools cover the whole group.
     * - With code mode on, an execute_code tool follows the group. It covers
     *   only the entries of CodeMode::class.
     * - With codemode.enabled false, CodeMode::class is a ToolSearch::class
     *   group and there is no execute_code (rule 14.8).
     * - Without a CodeMode::class key, the tools do not change.
     *
     * Each other entry keeps its place. A second call changes nothing.
     *
     * @param  array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>  $tools
     * @return array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>
     *
     * @throws InvalidArgumentException when a group is not a list of tools
     */
    public static function rewrite(array $tools): array
    {
        if (! array_key_exists(self::class, $tools)) {
            return $tools;
        }

        $codeMode = self::group($tools, self::class);
        $catalog = [];

        foreach (array_keys($tools) as $key) {
            if ($key === self::class || $key === ToolSearch::class) {
                foreach (self::group($tools, $key) as $tool) {
                    if (! self::contains($catalog, $tool)) {
                        $catalog[] = $tool;
                    }
                }
            }
        }

        $enabled = Container::getInstance()->make(Host::class)->enabled();
        $direct = array_values(array_filter($tools, fn (mixed $entry, int|string $key): bool => is_int($key) && ($entry instanceof Tool || is_string($entry)), ARRAY_FILTER_USE_BOTH));
        $rewritten = [];

        foreach ($tools as $key => $entry) {
            if ($key === self::class || $key === ToolSearch::class) {
                if (! array_key_exists(ToolSearch::class, $rewritten)) {
                    $rewritten[ToolSearch::class] = $catalog;

                    if ($enabled) {
                        $rewritten[] = new ExecuteCode(new CodeCatalog($catalog, $codeMode, $direct));
                    }
                }

                continue;
            }

            if (is_int($key)) {
                $rewritten[] = $entry;
            } else {
                $rewritten[$key] = $entry;
            }
        }

        return $rewritten;
    }

    /**
     * @param  array<int|string, mixed>  $tools
     * @return list<Tool|class-string<Tool>>
     */
    private static function group(array $tools, string $key): array
    {
        $group = $tools[$key];
        $name = $key === self::class ? 'CodeMode::class' : 'ToolSearch::class';

        if (! is_array($group)) {
            throw new InvalidArgumentException("The {$name} entry must contain an array of tools.");
        }

        foreach ($group as $tool) {
            if (! $tool instanceof Tool && (! is_string($tool) || ! is_subclass_of($tool, Tool::class))) {
                throw new InvalidArgumentException("{$name} entries must be tool instances or tool class names.");
            }
        }

        return array_values($group);
    }

    /**
     * @param  list<Tool|string>  $catalog
     */
    private static function contains(array $catalog, Tool|string $tool): bool
    {
        foreach ($catalog as $entry) {
            if ($entry === $tool) {
                return true;
            }
        }

        return false;
    }
}
