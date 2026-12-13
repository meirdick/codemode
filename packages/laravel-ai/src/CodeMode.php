<?php

declare(strict_types=1);

namespace CodeMode\Ai;

use CodeMode\Laravel\Host;
use CodeMode\Laravel\HostOptions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Gateway\ParentInvocation;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Providers\Tools\ToolSearch;
use Laravel\Ai\Tools\AgentTool;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use WeakReference;

/**
 * One tool, execute_code, over the given tools (SPEC.md rules 14.38 to 14.41).
 *
 *     public function tools(): iterable
 *     {
 *         return [new CodeMode(tools: [new ListOrders, new GetOrder])];
 *     }
 *
 * The model writes one JavaScript program that calls the tools as
 * tools.<name>({...}). The program runs on the runner of config/codemode.php.
 * Only the result of the program goes back to the model.
 */
class CodeMode implements Tool
{
    /**
     * The tools that a program can call, resolved as laravel/ai resolves an agent's tools.
     *
     * @var list<Tool>
     */
    public readonly array $tools;

    /**
     * The most entries of $agents. A nested call of the same tool object adds
     * one entry for each level, so this is far above a real depth.
     */
    public const MAX_IN_FLIGHT = 100;

    /**
     * The agent of each execute_code call in flight, keyed by its tool invocation id.
     *
     * The InvokingTool listener of CodeModeServiceProvider sets it, and
     * handle() removes it. The bridge fires the tool events of each nested
     * call for this agent. When a later InvokingTool listener throws,
     * handle() does not run and the entry stays. So the map holds weak
     * references: it never keeps an agent alive. invokedBy() removes the
     * dead entries, and keeps at most MAX_IN_FLIGHT entries.
     *
     * @var array<string, WeakReference<Agent>>
     */
    protected array $agents = [];

    /**
     * The names of the tools in $tools that the agent also lists directly.
     * The description names them as the exception to "You cannot call them
     * directly" (rule 14.28).
     *
     * @var list<string>
     */
    public readonly array $direct;

    /**
     * @param  iterable<mixed>  $tools  Tool, Agent, laravel/mcp server tool or MCP client tool instances
     * @param  iterable<mixed>  $direct  the entries that the agent also lists directly, outside CodeMode; only those that are also in $tools count
     *
     * @throws InvalidArgumentException for a ProviderTool, a ToolSearch, another value, or two tools with one name
     */
    public function __construct(iterable $tools = [], iterable $direct = [])
    {
        $resolved = [];
        $names = [];

        foreach ($tools as $tool) {
            $tool = static::resolve($tool);
            $name = ToolNameResolver::resolve($tool);

            if (isset($names[$name])) {
                throw new InvalidArgumentException("CodeMode has two tools with the name [{$name}]. Give each tool its own name.");
            }

            $names[$name] = true;
            $resolved[] = $tool;
        }

        $this->tools = $resolved;

        $both = [];

        foreach ($direct as $tool) {
            $name = ToolNameResolver::resolve(static::resolve($tool));

            if (isset($names[$name])) {
                $both[$name] = true;
            }
        }

        $this->direct = array_map(strval(...), array_keys($both));
    }

    /**
     * Resolve one nested entry as laravel/ai resolves an agent tool (GeneratesText::resolveTool()).
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(mixed $tool): Tool
    {
        return match (true) {
            $tool instanceof ToolSearch => throw new InvalidArgumentException('A ToolSearch cannot be inside CodeMode. Put the ToolSearch next to CodeMode in the agent\'s tools().'),
            $tool instanceof ProviderTool => throw new InvalidArgumentException('The provider tool ['.$tool::class.'] cannot be inside CodeMode: the provider runs it, so a program cannot call it. Put it next to CodeMode in the agent\'s tools().'),
            $tool instanceof Agent => new AgentTool($tool),
            $tool instanceof Tool => $tool,
            McpTool::supports($tool) => new McpTool($tool),
            McpServerTool::supports($tool) => new McpServerTool($tool),
            default => throw new InvalidArgumentException('CodeMode takes laravel/ai tools, agents and MCP tools. Got '.get_debug_type($tool).'.'),
        };
    }

    /**
     * Get the name of the tool.
     */
    public function name(): string
    {
        return 'execute_code';
    }

    /**
     * Get the description of the tool's purpose: the program rules, the limits and the signatures of the tools.
     *
     * With code mode off it is "Code mode is off on this server.".
     */
    public function description(): string
    {
        return app(Host::class)->description($this->bridge(), HostOptions::ai($this->direct));
    }

    /**
     * Get the tool's schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'code' => $schema->string()->description('The JavaScript program: the body of an async function. End it with return <answer>.')->required(),
        ];
    }

    /**
     * Run the program and return the JSON answer of rule 14.25.
     *
     * Every row (a result, a program error, a runner fault, a host fault, a
     * stop) is a tool result, so the agent run goes on, as after a failed
     * direct tool call. A code argument that is missing or is not a string
     * gets the syntax row of Host::MISSING_CODE. With code mode off it
     * returns "Code mode is off on this server.".
     */
    public function handle(Request $request): string
    {
        $toolInvocationId = $request->toolInvocationId();
        $invocationId = ParentInvocation::current()[0];

        try {
            $bridge = $this->bridge(
                $toolInvocationId === null ? null : ($this->agents[$toolInvocationId] ?? null)?->get(),
                $invocationId,
                $request->toolCallId(),
            );

            // The code argument as the model sent it: Host::execute() gives the syntax row when it is not a string.
            return app(Host::class)->execute(
                $request->all()['code'] ?? null,
                $bridge,
                HostOptions::ai($this->direct),
                $invocationId,
                $toolInvocationId,
            )->text;
        } finally {
            if ($toolInvocationId !== null) {
                unset($this->agents[$toolInvocationId]);
            }
        }
    }

    /**
     * Record the agent that calls this tool. The InvokingTool listener calls it.
     *
     * @internal
     */
    public function invokedBy(string $toolInvocationId, Agent $agent): void
    {
        foreach ($this->agents as $id => $reference) {
            if ($reference->get() === null) {
                unset($this->agents[$id]);
            }
        }

        unset($this->agents[$toolInvocationId]);

        // The oldest entries go first: a call in flight that old is most
        // likely one whose handle() never ran.
        while (count($this->agents) >= self::MAX_IN_FLIGHT) {
            unset($this->agents[array_key_first($this->agents)]);
        }

        $this->agents[$toolInvocationId] = WeakReference::create($agent);
    }

    /**
     * A new bridge for one run, or for the description.
     */
    protected function bridge(?Agent $agent = null, ?string $invocationId = null, ?string $toolCallId = null): AgentBridge
    {
        return new AgentBridge($this->tools, $agent, $invocationId, $toolCallId);
    }
}
