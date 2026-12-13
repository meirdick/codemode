<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Shop\Concerns;

use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;

/**
 * A read tool for staff with the "view-sales" ability. It is under
 * CodeMode::class, so a program can call it, but only for a user who may
 * see it (rule 14.36): another user does not find it in search_tools or in
 * the execute_code description, a program of that user gets the TypeError
 * of rule 4.4, and the host bridge refuses a call that reaches it (rule
 * 14.18). A request with no user does not see it (fail closed).
 */
trait SalesStaffOnly
{
    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && Gate::forUser($user)->allows('view-sales');
    }
}
