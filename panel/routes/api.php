<?php

use App\Http\Controllers\Api\ApiDocsController;
use App\Http\Controllers\Api\BucketApiController;
use App\Http\Controllers\Api\BucketKeyApiController;
use App\Http\Controllers\Api\BucketSettingsApiController;
use App\Http\Controllers\Api\ConnectionApiController;
use App\Http\Controllers\Api\KeyApiController;
use App\Http\Controllers\Api\MirrorApiController;
use App\Http\Controllers\Api\ProvisionBucketController;
use App\Http\Controllers\Api\PublicBucketApiController;
use App\Http\Controllers\Api\UsageApiController;
use App\Http\Controllers\Api\ScopeApiController;
use App\Http\Controllers\Api\SyncApiController;
use App\Http\Controllers\Api\TransferApiController;
use App\Http\Controllers\Api\UserApiController;
use Illuminate\Support\Facades\Route;

Route::get('/docs', [ApiDocsController::class, 'index'])->name('api.docs');
Route::get('/openapi.yaml', [ApiDocsController::class, 'spec'])->name('api.openapi');

// The API is for admins: a user's token is refused everywhere.
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    // Users reach the buckets assigned to them (`bucket`); the key and bucket lists are filtered in the controllers.
    Route::post('/buckets/provision', ProvisionBucketController::class)->middleware('admin')->name('api.buckets.provision');

    Route::post('/buckets/{bucket}/keys', [BucketKeyApiController::class, 'store'])
        ->where('bucket', '[a-z0-9][a-z0-9._-]{1,254}')
        ->middleware('bucket')
        ->name('api.buckets.keys.store');
    Route::delete('/buckets/{bucket}/keys/{keyId}', [BucketKeyApiController::class, 'destroy'])
        ->where('bucket', '[a-z0-9][a-z0-9._-]{1,254}')
        ->where('keyId', 'GK[0-9a-fA-F]+')
        ->middleware('bucket')
        ->name('api.buckets.keys.destroy');

    // Bucket settings: quotas, CORS, expiry rules.
    Route::controller(BucketSettingsApiController::class)->prefix('/buckets/{bucket}')->where(['bucket' => '[a-z0-9][a-z0-9._-]{1,254}'])->middleware('bucket')->group(function () {
        Route::get('/settings', 'show')->name('api.buckets.settings');
        Route::put('/quotas', 'quotas')->middleware(['admin', 'not-mirror'])->name('api.buckets.quotas');
        Route::put('/cors', 'cors')->middleware('not-mirror')->name('api.buckets.cors');
        Route::put('/lifecycle', 'lifecycle')->middleware('not-mirror')->name('api.buckets.lifecycle');
    });

    // Accounts: admins and users, and the buckets of each user.
    Route::get('/users', [UserApiController::class, 'index'])->name('api.users.index');
    Route::post('/users', [UserApiController::class, 'store'])->name('api.users.store');
    Route::get('/users/{user}', [UserApiController::class, 'show'])->whereNumber('user')->name('api.users.show');
    Route::patch('/users/{user}', [UserApiController::class, 'update'])->whereNumber('user')->name('api.users.update');
    Route::put('/users/{user}/buckets', [UserApiController::class, 'buckets'])->whereNumber('user')->name('api.users.buckets');
    Route::post('/users/{user}/reset-link', [UserApiController::class, 'resetLink'])->whereNumber('user')->middleware('throttle:6,1')->name('api.users.reset-link');
    Route::delete('/users/{user}', [UserApiController::class, 'destroy'])->whereNumber('user')->name('api.users.destroy');

    // The usage of a bucket over time: ?range=24h|3d|7d|30d.
    Route::get('/buckets/{bucket}/usage', UsageApiController::class)->where('bucket', '[a-z0-9][a-z0-9._-]{1,254}')->name('api.buckets.usage');

    // Public buckets: read by anyone over HTTPS, on Johnny's address or a domain of their own.
    Route::get('/public-buckets', [PublicBucketApiController::class, 'index'])->name('api.public.index');
    Route::controller(PublicBucketApiController::class)->prefix('/buckets/{bucket}/public')->where(['bucket' => '[a-z0-9][a-z0-9._-]{1,254}'])->middleware('not-mirror')->group(function () {
        Route::get('/', 'show')->name('api.public.show');
        Route::put('/', 'update')->name('api.public.update');
        Route::post('/purge', 'purge')->name('api.public.purge');
        Route::delete('/', 'destroy')->name('api.public.destroy');
    });

    // Mirrors: a copy of a bucket with its history, that no key can change.
    Route::get('/mirrors', [MirrorApiController::class, 'index'])->name('api.mirrors.index');
    Route::controller(MirrorApiController::class)->prefix('/buckets/{bucket}/mirror')->where(['bucket' => '[a-z0-9][a-z0-9._-]{1,254}'])->middleware('not-mirror')->group(function () {
        Route::get('/', 'show')->name('api.mirrors.show');
        Route::post('/', 'store')->name('api.mirrors.store');
        Route::put('/', 'update')->name('api.mirrors.update');
        Route::post('/run', 'run')->name('api.mirrors.run');
        Route::post('/unlock', 'unlock')->name('api.mirrors.unlock');
        Route::delete('/', 'destroy')->name('api.mirrors.destroy');
    });

    // Scopes, and keys that reach all buckets.
    Route::get('/scopes', ScopeApiController::class)->name('api.scopes');
    Route::put('/keys/{keyId}/all-buckets', [KeyApiController::class, 'allBuckets'])->middleware('admin')->where('keyId', 'GK[0-9a-fA-F]+')->name('api.keys.all-buckets');
    Route::delete('/keys/{keyId}/all-buckets', [KeyApiController::class, 'forgetAllBuckets'])->middleware('admin')->where('keyId', 'GK[0-9a-fA-F]+')->name('api.keys.all-buckets.destroy');

    // Other S3 providers, one-off transfers and scheduled syncs: for admins only.
    Route::middleware('admin')->group(function () {
        Route::get('/providers', [ConnectionApiController::class, 'providers'])->name('api.providers');
        Route::post('/connections/{connection}/check', [ConnectionApiController::class, 'check'])->whereNumber('connection')->name('api.connections.check');
        Route::get('/connections/{connection}/buckets', [ConnectionApiController::class, 'buckets'])->whereNumber('connection')->name('api.connections.buckets');
        Route::post('/transfers/{transfer}/cancel', [TransferApiController::class, 'cancel'])->whereNumber('transfer')->name('api.transfers.cancel');
        Route::post('/transfers/{transfer}/retry', [TransferApiController::class, 'retry'])->whereNumber('transfer')->name('api.transfers.retry');
        Route::post('/syncs/{sync}/run', [SyncApiController::class, 'run'])->whereNumber('sync')->name('api.syncs.run');
    });

    // Prefix route names with api.* — apiResource() would otherwise collide with web routes (buckets.index, keys.store, …).
    Route::name('api.')->group(function () {
        Route::apiResource('buckets', BucketApiController::class)->only(['index', 'show'])
            ->where(['bucket' => '[a-z0-9][a-z0-9._-]{1,254}'])->middleware('bucket');
        Route::apiResource('buckets', BucketApiController::class)->only(['store', 'destroy'])
            ->where(['bucket' => '[a-z0-9][a-z0-9._-]{1,254}'])->middleware(['admin', 'not-mirror']);
        Route::apiResource('keys', KeyApiController::class)->only(['index', 'store', 'show', 'destroy'])
            ->parameters(['keys' => 'keyId'])
            ->where(['keyId' => 'GK[0-9a-fA-F]+']);
        Route::middleware('admin')->group(function () {
            Route::apiResource('connections', ConnectionApiController::class)->whereNumber('connection');
            Route::apiResource('transfers', TransferApiController::class)->only(['index', 'store', 'show', 'destroy'])->whereNumber('transfer');
            Route::apiResource('syncs', SyncApiController::class)->whereNumber('sync');
        });
    });
});
