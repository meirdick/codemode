<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Agents;

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\OrderTotals;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * CodeMode over a laravel/ai tool, a laravel/mcp server tool and an agent.
 */
#[MaxSteps(5)]
class MixedAgent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): string
    {
        return 'You help the staff of a shop.';
    }

    public function tools(): iterable
    {
        return [new CodeMode(tools: [new GetCustomer, new OrderTotals, new SubShopAgent])];
    }
}
