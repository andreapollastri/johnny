<?php

use App\Http\Middleware\AuditActions;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureBucketAccess;
use App\Http\Middleware\RefuseMirrorWrites;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Changes made through the panel to buckets, keys and objects: the audit log.
        $middleware->web(append: [AuditActions::class]);

        // The name of an object may begin or end with a space: trimmed, it is another object.
        $middleware->trimStrings(except: ['key', 'keys.*', 'folders.*', 'prefix']);

        // admin: for admins only. bucket: the bucket of the route is one the user may use.
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'bucket' => EnsureBucketAccess::class,
            'not-mirror' => RefuseMirrorWrites::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
