<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For admins only: users, settings of the server, transfers, updates, the audit log, quotas.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isAdmin()) {
            abort(403, $request->is('api/*') ? 'The API is for the tokens of admins.' : 'This is for admins only.');
        }

        return $next($request);
    }
}
