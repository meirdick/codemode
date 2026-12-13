<?php

declare(strict_types=1);

namespace CodeMode\Mcp;

use CodeMode\Tools\ToolNames;
use Illuminate\Container\Container;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;

/**
 * The catalog of a server with code mode (SPEC.md rules 14.34 and 14.35).
 *
 * It holds the whole ToolSearch group, so that program names are the same
 * for every request and every user, and the scope: the entries of the
 * CodeMode::class key, the only tools that a program can call.
 *
 * A program's tool call runs through the protected ToolSearch::invokeTool()
 * of laravel/mcp, the dispatcher of execute_tools: a nested tools/call
 * request, a second shouldRegister check, and the error results of
 * laravel/mcp.
 */
class CodeCatalog extends ToolSearch
{
    /**
     * @var list<int> the positions in $this->tools of the CodeMode::class entries
     */
    protected array $scope = [];

    /**
     * @var list<Tool|string> the plain tool entries of the server (listed directly)
     */
    protected array $direct = [];

    /**
     * @param  iterable<Tool|string>  $catalog  every tool of the ToolSearch group, in catalog order
     * @param  iterable<Tool|string>  $scope  the CodeMode::class entries; each is an entry of $catalog
     * @param  iterable<Tool|string>  $direct  the plain tool entries of the server, outside the groups
     *
     * @throws InvalidArgumentException when an entry is not a tool, or a scope entry is not in the catalog
     */
    public function __construct(iterable $catalog, iterable $scope = [], iterable $direct = [])
    {
        parent::__construct($catalog);

        foreach ($direct as $tool) {
            if ($tool instanceof Tool || (is_string($tool) && is_subclass_of($tool, Tool::class))) {
                $this->direct[] = $tool;
            }
        }

        foreach ($scope as $tool) {
            $position = array_search($tool, $this->tools, true);

            if ($position === false) {
                throw new InvalidArgumentException('Each CodeMode::class entry must be an entry of the catalog.');
            }

            if (! in_array($position, $this->scope, true)) {
                $this->scope[] = $position;
            }
        }
    }

    /**
     * A new bridge for one run, or for one description.
     */
    public function bridge(Request $request): CatalogBridge
    {
        return new CatalogBridge($this, $request);
    }

    /**
     * Every catalog tool, resolved through the container, and the tools of
     * the scope among them. The duplicate-name check of laravel/mcp applies.
     *
     * @return array{0: Collection<int, Tool>, 1: list<Tool>}
     */
    public function resolve(): array
    {
        $tools = $this->resolvedTools();

        return [$tools, array_map(fn (int $position): Tool => $tools[$position], $this->scope)];
    }

    /**
     * The MCP names of the scope tools that the server also lists directly
     * and that the current request may see. The description names them
     * (rule 14.28).
     *
     * @return list<string>
     */
    public function directNames(): array
    {
        if ($this->direct === []) {
            return [];
        }

        [, $scope] = $this->resolve();
        $scopeNames = [];

        foreach ($scope as $tool) {
            if ($tool->eligibleForRegistration()) {
                $scopeNames[] = $tool->name();
            }
        }

        $names = [];

        foreach ($this->direct as $entry) {
            $tool = is_string($entry) ? Container::getInstance()->make($entry) : $entry;

            if ($tool instanceof Tool && in_array($tool->name(), $scopeNames, true) && $tool->eligibleForRegistration()) {
                $names[] = $tool->name();
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * A catalog tool that the current request may see, by its MCP name or
     * its program name: its MCP name, its program name, and whether it is
     * in the scope. Null when there is none.
     *
     * @return array{host: string, program: string, scope: bool}|null
     */
    public function find(string $name): ?array
    {
        [$all, $scope] = $this->resolve();
        $names = new ToolNames($all->map(fn (Tool $tool): string => $tool->name())->all());

        foreach ($all as $tool) {
            $program = $names->programName($tool->name());

            if (($tool->name() === $name || $program === $name) && $program !== null && $tool->eligibleForRegistration()) {
                return ['host' => $tool->name(), 'program' => $program, 'scope' => in_array($tool, $scope, true)];
            }
        }

        return null;
    }

    /**
     * Run one tool as execute_tools does. The result is the MCP result array.
     *
     * @param  Collection<int, Tool>  $tools
     * @param  array<array-key, mixed>  $arguments
     * @return array{notifications: array<int, Response>, result: array<string, mixed>}
     */
    public function run(Collection $tools, string $name, array $arguments, Request $parentRequest, int $index): array
    {
        return $this->invokeTool($tools, $name, $arguments, $parentRequest, $index);
    }
}
