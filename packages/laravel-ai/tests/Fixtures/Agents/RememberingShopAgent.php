<?php

declare(strict_types=1);

namespace CodeMode\Ai\Tests\Fixtures\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Conversational;

/**
 * laravel/ai pauses a run for approval only in a conversational agent.
 */
class RememberingShopAgent extends ShopAgent implements Conversational
{
    use RemembersConversations;
}
