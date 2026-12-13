<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Agents;

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\ListOrders;
use CodeMode\Laravel\Facades\Runner;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * The agent of the README: CodeMode is its only tool, with #[MaxSteps(5)].
 */
#[MaxSteps(5)]
class SupportAgent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): string
    {
        return 'You answer questions about orders.';
    }

    public function tools(): iterable
    {
        $tools = [new ListOrders, new GetCustomer];

        return Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools;
    }
}
