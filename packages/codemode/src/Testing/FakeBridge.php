<?php

declare(strict_types=1);

namespace CodeMode\Testing;

use Closure;
use CodeMode\Contracts\ToolBridge;
use CodeMode\Exceptions\ToolCallFailed;
use CodeMode\ToolDefinition;

/**
 * A bridge over PHP closures, for the conformance suite and for tests.
 *
 * A listed tool is in definitions(). A hidden tool can be called but is not
 * in definitions(): a runner must never send a call to it (rule 4.4). A
 * name that is neither is refused with ToolCallFailed, as a host bridge
 * does (rule 14.18). Every call is recorded with the arguments as the
 * runner passed them.
 */
final class FakeBridge implements ToolBridge
{
    /** @var list<array{name: string, arguments: array<string, mixed>}> */
    public array $calls = [];

    /**
     * @param  array<string, Closure(array<string, mixed>): mixed>  $tools  listed in definitions()
     * @param  array<string, Closure(array<string, mixed>): mixed>  $hidden  callable, not listed
     */
    public function __construct(
        private array $tools = [],
        private array $hidden = [],
    ) {}

    public function definitions(): array
    {
        return array_map(
            fn (string $name): ToolDefinition => new ToolDefinition($name, "Fake tool {$name}."),
            array_keys($this->tools),
        );
    }

    public function call(string $name, array $arguments): mixed
    {
        $this->calls[] = ['name' => $name, 'arguments' => $arguments];

        $tool = $this->tools[$name] ?? $this->hidden[$name] ?? null;

        if ($tool === null) {
            throw new ToolCallFailed("Unknown tool [{$name}].");
        }

        return $tool($arguments);
    }

    /**
     * The names of the calls in call order.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_column($this->calls, 'name');
    }
}
