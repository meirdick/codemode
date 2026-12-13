<?php

declare(strict_types=1);

// The agent of each execute_code call in flight (CodeMode::$agents). The
// InvokingTool listener sets an entry, and handle() removes it. When a later
// InvokingTool listener throws, handle() never runs: the entry must not keep
// the agent alive, and the map must not grow without bound.

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Agents\ShopAgent;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Responses\Data\ToolCall;

/** A CodeMode that shows the size of its map of agents. */
function countingCodeMode(): CodeMode
{
    return new class(tools: [new GetCustomer]) extends CodeMode
    {
        public function inFlight(): int
        {
            return count($this->agents);
        }
    };
}

it('keeps no agent alive when a later InvokingTool listener throws and handle() never runs', function (): void {
    $codeMode = countingCodeMode();
    Event::listen(InvokingTool::class, function (InvokingTool $event): void {
        throw new RuntimeException('A later listener failed.');
    });

    $agent = new ShopAgent([$codeMode]);
    $reference = WeakReference::create($agent);

    // laravel/ai fires InvokingTool before it calls handle(). The listener of
    // CodeModeServiceProvider runs first and sets the entry.
    expect(fn () => event(new InvokingTool('inv_1', 'tool_1', $agent, $codeMode, ['code' => 'return 1;'])))
        ->toThrow(RuntimeException::class, 'A later listener failed.')
        ->and($codeMode->inFlight())->toBe(1);

    unset($agent);
    gc_collect_cycles();

    expect($reference->get())->toBeNull();

    // The next call removes the dead entry.
    $next = new ShopAgent;
    $codeMode->invokedBy('tool_2', $next);

    expect($codeMode->inFlight())->toBe(1);
});

it('removes the dead entries when it sets a new one', function (): void {
    $codeMode = countingCodeMode();

    foreach (range(1, 20) as $i) {
        $codeMode->invokedBy("id_{$i}", new ShopAgent);
    }

    $live = new ShopAgent;
    $codeMode->invokedBy('id_live', $live);

    expect($codeMode->inFlight())->toBe(1);
});

it('keeps at most MAX_IN_FLIGHT entries for agents that stay alive', function (): void {
    $codeMode = countingCodeMode();
    $agent = new ShopAgent;

    foreach (range(1, CodeMode::MAX_IN_FLIGHT + 10) as $i) {
        $codeMode->invokedBy("id_{$i}", $agent);
    }

    expect($codeMode->inFlight())->toBe(CodeMode::MAX_IN_FLIGHT);
});

it('removes the entry of a call when handle() ends', function (): void {
    $codeMode = countingCodeMode();
    ShopAgent::fake([new ToolCall('call_1', 'execute_code', ['code' => 'return 1;']), 'Done.']);

    (new ShopAgent([$codeMode]))->prompt('Go');

    expect($codeMode->inFlight())->toBe(0);
});
