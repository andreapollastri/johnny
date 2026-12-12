<?php

namespace App\Http\Middleware;

use App\Models\BucketMirror;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A mirror bucket is read only: no upload, move, delete, size limit, lifecycle, CORS or deletion
 * of the bucket. Only Johnny's mirror runs write to it; turning the mirror off deletes it.
 */
class RefuseMirrorWrites
{
    public const MESSAGE = 'This bucket is a mirror: only Johnny writes to it. Its content and the bucket are deleted when the mirror of %s is turned off, or %s is deleted.';

    public function handle(Request $request, Closure $next): Response
    {
        $bucket = $request->route('bucket');
        $mirrors = BucketMirror::mirrorBuckets();

        if (is_string($bucket) && isset($mirrors[$bucket])) {
            $message = sprintf(self::MESSAGE, $mirrors[$bucket], $mirrors[$bucket]);

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()->route('buckets.show', $bucket)->withErrors(['mirror' => $message]);
        }

        return $next($request);
    }
}
