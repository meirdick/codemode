<?php

declare(strict_types=1);

namespace CodeMode\Ai;

use CodeMode\Exceptions\RunAborted;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\Laravel\Bridge\HostBridge;
use CodeMode\Laravel\Bridge\HostTools;
use CodeMode\Tools\ToolResult;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Gateway\ParentInvocation;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Laravel\Ai\Tools\ToolNameResolver;
use Laravel\Mcp\Client\Primitives\Tool as McpClientTool;
use Laravel\Mcp\Client\Schema\ToolResult as McpClientResult;
use LogicException;
use ReflectionMethod;
use Throwable;

/**
 * The bridge of one execute_code run: the tools of one CodeMode, called as
 * laravel/ai calls a direct tool (InvokesTools::executeTool()).
 *
 * The shared HostBridge does the name check, null_as_absent, the schema
 * check, the approval refusal and the JSON check. This class adds the
 * laravel/ai part:
 *
 * - the tool list with program names and JSON schemas;
 * - the tool events of a direct call for each nested call (InvokingTool,
 *   ToolInvoked, ToolFailed), under the agent invocation, with each nested
 *   call as the parent of an agent that it prompts;
 * - the exception map of rule 14.23: a ValidationException is ToolCallFailed
 *   with the validation texts; any other Throwable from handle() is
 *   ToolCallFailed with its message, and report(); a RunAborted stops the run;
 * - the result rule of rule 14.21: the text that a direct call gives the
 *   model; for an MCP client tool (McpTool) the client result itself
 *   (content, structured content, isError); for a laravel/mcp server tool
 *   (McpServerTool) the wrapper text, where "MCP tool error: ..." is ToolCallFailed.
 *
 * A Throwable from an event listener is a host fault (rule 4.8).
 */
class AgentBridge extends HostBridge
{
    /** @var HostTools<Tool>|null */
    protected ?HostTools $hostTools = null;

    /**
     * @param  list<Tool>  $agentTools  resolved tools, each with its own name
     */
    public function __construct(
        protected array $agentTools,
        protected ?Agent $agent = null,
        protected ?string $invocationId = null,
        protected ?string $toolCallId = null,
    ) {}

    /**
     * The JSON Schema of a tool's arguments: the form that ObjectSchema builds
     * for the provider (rule 14.19).
     *
     * ObjectSchema closes every object (additionalProperties false), at every
     * depth, for every tool, #[Strict] or not. So the bridge refuses an
     * unknown key at every depth. A tool with an empty schema gets
     * {"type":"object"}: laravel/ai builds no ObjectSchema for it either.
     *
     * @return array<string, mixed>
     */
    public static function inputSchema(Tool $tool): array
    {
        $schema = $tool->schema(new JsonSchemaTypeFactory);

        if ($schema === []) {
            return ['type' => 'object'];
        }

        return (new ObjectSchema($schema))->toSchema();
    }

    /**
     * The JSON Schema of a tool's result. Only an MCP tool can declare one.
     *
     * @return array<string, mixed>|null
     */
    public static function outputSchema(Tool $tool): ?array
    {
        if (! $tool instanceof McpServerTool && ! $tool instanceof McpTool) {
            return null;
        }

        try {
            // The wrappers keep the MCP primitive in a protected property, as McpTool itself reads ObjectType.
            $primitive = (fn (): object => $this->tool)->call($tool);

            $schema = $tool instanceof McpServerTool
                ? JsonSchema::object($primitive->outputSchema(...))->toArray()
                : $primitive->outputSchema;
        } catch (Throwable) {
            return null;
        }

        return is_array($schema) && isset($schema['properties']) ? $schema : null;
    }

    protected function tools(): array
    {
        return $this->hostTools()->definitions();
    }

    protected function invoke(string $name, array $arguments): mixed
    {
        /** @var Tool $tool */
        $tool = $this->hostTools()->tool($name);
        $hostName = $this->hostTools()->hostName($name) ?? $name;
        // Read before the call: a failure here is a host fault, not a tool error.
        $client = $tool instanceof McpTool ? static::mcpClientTool($tool) : null;
        $toolCallId = $this->toolCallId === null ? null : $this->toolCallId.'.'.(count($this->calls()) - 1);
        $toolInvocationId = (string) Str::uuid7();
        $clientResult = null;

        // A nested call is reported as a direct call is, and an agent that it prompts is its child.
        $result = ParentInvocation::within($this->invocationId, $toolInvocationId, function () use ($tool, $client, $arguments, $toolCallId, $toolInvocationId, &$clientResult): string {
            $this->dispatch(fn (Agent $agent, string $invocationId): object => new InvokingTool($invocationId, $toolInvocationId, $agent, $tool, $arguments));

            $startedAt = hrtime(true);

            try {
                if ($client !== null) {
                    // McpTool::handle() does this call and keeps only the text; the program needs the whole result.
                    $clientResult = $client->call($arguments);
                    $result = (fn (object $result): string => $this->convertResult($result))->call($tool, $clientResult);
                } else {
                    $result = $tool->handle(new Request($arguments, $toolCallId, $toolInvocationId));
                }
            } catch (RunAborted $e) {
                throw $e;
            } catch (ValidationException $e) {
                $message = implode(' ', $e->validator->errors()->all()) ?: $e->getMessage();

                $this->dispatch(fn (Agent $agent, string $invocationId): object => new ToolInvoked($invocationId, $toolInvocationId, $agent, $tool, $arguments, $message, $this->elapsed($startedAt)));

                throw new ToolCallFailed($message, previous: $e);
            } catch (Throwable $e) {
                $this->dispatch(fn (Agent $agent, string $invocationId): object => new ToolFailed($invocationId, $toolInvocationId, $agent, $tool, $arguments, $e, $this->elapsed($startedAt)));

                report($e);

                throw new ToolCallFailed($e->getMessage(), previous: $e);
            }

            $this->dispatch(fn (Agent $agent, string $invocationId): object => new ToolInvoked($invocationId, $toolInvocationId, $agent, $tool, $arguments, $result, $this->elapsed($startedAt)));

            return (string) $result;
        });

        // An MCP client result: content, structured content and isError, as in laravel/mcp (rule 14.21).
        if ($clientResult instanceof McpClientResult) {
            return ToolResult::value($hostName, [
                'content' => $clientResult->content,
                'structuredContent' => $clientResult->structuredContent,
                'isError' => $clientResult->isError,
            ]);
        }

        // A laravel/mcp server tool, or an McpTool subclass with its own handle(): only the wrapper text is known.
        if ($tool instanceof McpServerTool || $tool instanceof McpTool) {
            $this->ensureNotMcpError($hostName, $result);
        }

        return ToolResult::fromText($result);
    }

    /**
     * The MCP client tool primitive inside a McpTool, or null when a subclass
     * has its own handle(), so that handle() runs as in a direct call.
     *
     * McpTool keeps the primitive in its protected property $tool and makes
     * the text with its protected convertResult(). When an upstream change
     * removes either, the call is a host fault (LogicException), never a
     * value that differs from rule 14.21 in silence.
     *
     * @throws LogicException
     */
    protected static function mcpClientTool(McpTool $tool): ?McpClientTool
    {
        if ((new ReflectionMethod($tool, 'handle'))->getDeclaringClass()->getName() !== McpTool::class) {
            return null;
        }

        try {
            $primitive = (fn (): mixed => $this->tool)->call($tool);
        } catch (Throwable $e) {
            throw new LogicException('codemode/laravel-ai cannot read the MCP client tool of '.$tool::class.'. Check the laravel/ai version.', previous: $e);
        }

        if (! $primitive instanceof McpClientTool || ! method_exists($tool, 'convertResult')) {
            throw new LogicException('codemode/laravel-ai cannot read the MCP client tool of '.$tool::class.'. Check the laravel/ai version.');
        }

        return $primitive;
    }

    protected function needsApproval(string $name, array $arguments): bool
    {
        $tool = $this->hostTools()->tool($name);

        return $tool instanceof Approvable
            && $tool->shouldRequestApproval(new Request($arguments, $this->toolCallId === null ? null : $this->toolCallId.'.'.(count($this->calls()) - 1))) instanceof Approval;
    }

    /**
     * @return HostTools<Tool>
     */
    protected function hostTools(): HostTools
    {
        if ($this->hostTools !== null) {
            return $this->hostTools;
        }

        $tools = new HostTools(array_map(ToolNameResolver::resolve(...), $this->agentTools));

        foreach ($this->agentTools as $tool) {
            $tools->add(
                ToolNameResolver::resolve($tool),
                $tool,
                (string) $tool->description(),
                static::inputSchema($tool),
                static::outputSchema($tool),
            );
        }

        return $this->hostTools = $tools;
    }

    /**
     * Fail the call when the text is an MCP error result that the laravel/ai wrapper flattened.
     *
     * @throws ToolCallFailed
     */
    protected function ensureNotMcpError(string $name, string $text): void
    {
        if ($text === 'MCP tool error.') {
            throw new ToolCallFailed("Tool {$name} failed.");
        }

        if (str_starts_with($text, 'MCP tool error: ')) {
            throw new ToolCallFailed(substr($text, strlen('MCP tool error: ')));
        }
    }

    /**
     * Fire a tool event when the run knows its agent and its invocation.
     *
     * @param  callable(Agent, string): object  $event
     */
    protected function dispatch(callable $event): void
    {
        if ($this->agent !== null && $this->invocationId !== null) {
            app(Dispatcher::class)->dispatch($event($this->agent, $this->invocationId));
        }
    }

    protected function elapsed(int $startedAt): float
    {
        return (hrtime(true) - $startedAt) / 1_000_000;
    }
}
