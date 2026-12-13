<?php

declare(strict_types=1);

namespace App\Demo\Http;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo tooling only. The corpus route (/mcp/corpus) runs the corpus programs
 * as node ran them: with every tool. This middleware signs in a synthetic
 * admin for the request (not saved, no password, no token). routes/ai.php
 * registers that route only with DEMO_TOOLING=true, never in production,
 * and this middleware refuses a request that does not come from loopback.
 */
class ActAsCorpusAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->ip(), ['127.0.0.1', '::1'], true), 403, 'The corpus route takes requests from loopback only.');

        $user = new User(['name' => 'Corpus runner', 'email' => 'corpus@example.invalid', 'is_admin' => true]);
        $user->id = 0;

        Auth::setUser($user);

        return $next($request);
    }
}
