<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Mcp\Tools\Shop\GetCustomer;
use App\Mcp\Tools\Shop\GetOrder;
use App\Mcp\Tools\Shop\ListOrderItems;
use App\Mcp\Tools\Shop\ListOrders;
use CodeMode\Ai\CodeMode;
use CodeMode\Laravel\Facades\Runner;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * A laravel/ai agent in code mode. Its one tool, execute_code, runs a
 * program over four shop tools. The tools are the laravel/mcp tools of the
 * shop server: laravel/ai wraps them, so one tool class serves both.
 */
#[MaxSteps(5)]
class ShopAgent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): string
    {
        return 'You answer questions about the orders of an online shop. Money is in integer cents. Today is 2026-12-01.';
    }

    public function tools(): iterable
    {
        $tools = [new ListOrders, new GetOrder, new ListOrderItems, new GetCustomer];

        // With CODEMODE_ENABLED=false or 0 the model gets the direct tools.
        // Runner::enabled() reads the value as the runner manager does: a
        // blank CODEMODE_ENABLED= is unset (true); false, 0, "0" and "false"
        // are off.
        return Runner::enabled() ? [new CodeMode(tools: $tools)] : $tools;
    }
}
