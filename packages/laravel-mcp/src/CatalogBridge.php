<?php

declare(strict_types=1);

namespace CodeMode\Mcp;

use CodeMode\Laravel\Bridge\HostBridge;
use CodeMode\Laravel\Bridge\HostTools;
use CodeMode\Tools\ToolResult;
use Illuminate\Support\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * The bridge of one execute_code run over a CodeCatalog (SPEC.md rules
 * 14.18 to 14.24 and 14.36). One object serves one run.
 *
 * tools(): the CodeMode::class tools that the current request may see
 * (shouldRegister), with program names over the whole catalog. HostBridge
 * checks each call: the name, the schema, approval (laravel/mcp has no
 * approval, so no call needs it), then invoke().
 *
 * invoke(): the call goes through ToolSearch::invokeTool(), as a call of
 * execute_tools does. An error result of laravel/mcp (a validation error, an
 * exception of the tool's handle(), Response::error()) is ToolCallFailed
 * with its text. A Throwable from the dispatcher itself is a host fault.
 */
class CatalogBridge extends HostBridge
{
    /** @var HostTools<Tool>|null */
    private ?HostTools $hostTools = null;

    /** @var array<string, array<string, mixed>> program name => MCP annotations */
    private array $annotations = [];

    /** @var list<Tool> the catalog tools outside the scope, for otherTools() */
    private array $outside = [];

    /** @var array<int, Response> */
    private array $notifications = [];

    private int $index = 0;

    public function __construct(
        protected CodeCatalog $catalog,
        protected Request $request,
    ) {}

    protected function tools(): array
    {
        [$all, $scope] = $this->catalog->resolve();

        $hostTools = new HostTools($all->map(fn (Tool $tool): string => $tool->name())->all());

        foreach ($scope as $tool) {
            if (! $tool->eligibleForRegistration()) {
                continue;
            }

            $definition = $tool->toArray();

            $program = $hostTools->add(
                $tool->name(),
                $tool,
                (string) ($definition['description'] ?? ''),
                is_array($definition['inputSchema'] ?? null) ? $definition['inputSchema'] : ['type' => 'object'],
                is_array($definition['outputSchema'] ?? null) ? $definition['outputSchema'] : null,
            );

            $this->annotations[$program] = $tool->annotations();
        }

        $this->hostTools = $hostTools;
        $this->outside = array_values(array_filter($all->all(), fn (Tool $tool): bool => ! in_array($tool, $scope, true)));

        return $hostTools->definitions();
    }

    /**
     * The MCP annotations of the tools of this run (#[IsReadOnly] and the
     * others), by program name.
     */
    public function annotations(): array
    {
        $this->definitions();

        return $this->annotations;
    }

    /**
     * The catalog tools outside the CodeMode::class scope that the current
     * request may see: execute_tools runs them, a program cannot. Program
     * name => MCP name. The unknown-tool hint uses them (rule 14.27).
     */
    public function otherTools(): array
    {
        $this->definitions();
        $other = [];

        foreach ($this->outside as $tool) {
            $name = $this->hostTools?->programName($tool->name());

            if ($name !== null && $tool->eligibleForRegistration()) {
                $other[$name] = $tool->name();
            }
        }

        return $other;
    }

    protected function invoke(string $name, array $arguments): mixed
    {
        $tool = $this->hostTools?->tool($name);
        $hostName = $this->hostTools?->hostName($name);

        if (! $tool instanceof Tool || $hostName === null) {
            throw new LogicException("The bridge has no tool for the program name [{$name}].");
        }

        $invocation = $this->catalog->run(new Collection([$tool]), $hostName, $arguments, $this->request, $this->index++);

        array_push($this->notifications, ...$invocation['notifications']);

        return ToolResult::value($hostName, $invocation['result']);
    }

    /**
     * The notifications that the tools sent during the run, in order.
     *
     * @return array<int, Response>
     */
    public function notifications(): array
    {
        return $this->notifications;
    }
}
