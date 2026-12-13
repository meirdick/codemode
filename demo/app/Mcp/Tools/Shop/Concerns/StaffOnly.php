<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop\Concerns;

use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;

/**
 * A tool that changes orders. ShopServer lists it only under
 * ToolSearch::class, so it is never in the execute_code description and a
 * program cannot call it (rule 14.35). Only a signed-in user with the
 * "manage-orders" ability finds it with search_tools and runs it with
 * execute_tools. A request with no user does not see it (fail closed).
 */
trait StaffOnly
{
    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && Gate::forUser($user)->allows('manage-orders');
    }
}
