<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Mcp;

use Laravel\Mcp\Client;
use Laravel\Mcp\Client\Primitives\Tool;
use Laravel\Mcp\Client\Schema\ToolResult;

/**
 * An MCP client with no transport. callTool() answers with the given results.
 */
class FakeMcpClient extends Client
{
    /** @var list<array{string, array<string, mixed>}> */
    public array $calls = [];

    /**
     * @param  array<string, array<string, mixed>>  $results  tool name => tools/call result
     */
    public function __construct(protected array $results) {}

    public function callTool(Tool|string $tool, array $arguments = []): ToolResult
    {
        $name = $tool instanceof Tool ? $tool->name : $tool;

        $this->calls[] = [$name, $arguments];

        return ToolResult::from($this->results[$name]);
    }

    public function connected(): bool
    {
        return false;
    }

    public function __destruct() {}
}
