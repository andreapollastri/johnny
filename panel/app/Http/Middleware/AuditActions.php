<?php

namespace App\Http\Middleware;

use App\Audit\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Buckets, keys and objects live in the storage engine, not in Johnny's database: every change a
 * person makes through the panel is written to the audit log here, by the name of its route and the
 * bucket, key or object it touched. Never the body of the request, so never a secret.
 */
class AuditActions
{
    /** Routes recorded elsewhere (access events, model changes) or that change nothing worth keeping. */
    private const array SKIP = ['login*', 'logout', 'two-factor*', 'password.*', 'passkey*', 'email-code*', 'user-password.*', 'user-profile-information.*', 'sso.*', 'domains.*', 'email-settings.*', 'users.*', 'notifications.*', 'notification-channels.*', 'audit.*', 'mirrors.*', 'public.*', 'bucket-preferences.*', 'backup-checks.*', 'settings.email-codes.*', 'settings.identities.*', 'objects.chunk', 'objects.decrypt', 'decrypted.*', 'operations.*', 'objects.zip', 'buckets.empty'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || $request->user() === null || $response->getStatusCode() >= 400) {
            return $response;
        }

        $route = $request->route();
        $name = $route?->getName();

        if ($name === null || $request->routeIs(...self::SKIP) || ($request->hasSession() && $request->session()->has('errors'))) {
            return $response;
        }

        $parameters = array_filter($route->parameters(), is_scalar(...));
        $target = array_filter($request->only(['path', 'paths', 'key', 'keys', 'bucket', 'key_id', 'scope', 'direction']), fn ($value): bool => is_scalar($value) || is_array($value));

        Audit::action($name, null, array_filter(['route' => $parameters, 'target' => $target]));

        return $response;
    }
}
