<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Agents;

use CodeMode\Ai\CodeMode;
use CodeMode\Ai\Tests\Fixtures\Tools\GetCustomer;
use CodeMode\Ai\Tests\Fixtures\Tools\ListOrders;
use CodeMode\Ai\Tests\Fixtures\Tools\Weather;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

class ShopAgent implements Agent, HasTools
{
    use Promptable;

    /**
     * @param  list<mixed>|null  $tools
     */
    public function __construct(public ?array $tools = null) {}

    public function instructions(): string
    {
        return 'You help the staff of a shop.';
    }

    public function tools(): iterable
    {
        return $this->tools ?? [new CodeMode(tools: [new ListOrders, new GetCustomer, new Weather])];
    }
}
