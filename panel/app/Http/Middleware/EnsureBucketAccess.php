<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A route about one bucket: admins reach every bucket, users the ones assigned to them. Not found
 * rather than forbidden, so that a user cannot tell which other buckets exist.
 */
class EnsureBucketAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $bucket = $request->route('bucket');
        $user = $request->user();

        if (is_string($bucket) && ($user === null || ! $user->canUseBucket($bucket))) {
            abort(404);
        }

        return $next($request);
    }
}
