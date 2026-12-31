<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupCheckController;
use App\Http\Controllers\Admin\BucketPreferencesController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\EmailSettingsController;
use App\Http\Controllers\Admin\NotificationChannelController;
use App\Http\Controllers\Admin\SsoProviderController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\EmailCodeController;
use App\Http\Controllers\Auth\PasskeyChallengeController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\BucketController;
use App\Http\Controllers\BucketSettingsController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecryptController;
use App\Http\Controllers\KeyController;
use App\Http\Controllers\MirrorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ObjectController;
use App\Http\Controllers\OperationController;
use App\Http\Controllers\PublicBucketController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UpdateController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Single sign-on through an OpenID Connect provider (also used by someone signed in, to confirm it is still them).
Route::middleware('throttle:30,1')->group(function (): void {
    Route::get('/auth/sso/{provider}', [SsoController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/{provider}/callback', [SsoController::class, 'callback'])->name('sso.callback');
});

Route::middleware('guest')->group(function (): void {
    // The second step with a code by email.
    Route::middleware('throttle:20,1')->group(function (): void {
        Route::get('/email-code', [EmailCodeController::class, 'show'])->name('email-code.show');
        Route::post('/email-code', [EmailCodeController::class, 'store'])->name('email-code.store');
        Route::post('/email-code/resend', [EmailCodeController::class, 'resend'])->name('email-code.resend');
    });

    // The second step with a passkey or a security key of the same account.
    Route::middleware('throttle:two-factor')->group(function (): void {
        Route::get('/two-factor-challenge/passkey/options', [PasskeyChallengeController::class, 'options'])->name('two-factor.passkey.options');
        Route::post('/two-factor-challenge/passkey', [PasskeyChallengeController::class, 'store'])->name('two-factor.passkey');
    });
});

// Where password managers find how to add and manage the passkeys of Johnny.
Route::get('/.well-known/passkey-endpoints', fn () => response()->json([
    'enroll' => route('settings.show', ['section' => 'security']),
    'manage' => route('settings.show', ['section' => 'security']),
]))->name('well-known.passkeys');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::permanentRedirect('/security', '/settings');
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
    Route::post('/settings/tokens', [SettingsController::class, 'storeToken'])->name('settings.tokens.store');
    Route::delete('/settings/tokens/{tokenId}', [SettingsController::class, 'destroyToken'])->whereNumber('tokenId')->name('settings.tokens.destroy');

    // Codes by email as a second factor: a code proves the mailbox before they are switched on.
    Route::middleware(['password.confirm', 'throttle:12,1'])->group(function (): void {
        Route::post('/settings/email-codes', [SettingsController::class, 'sendEmailCode'])->name('settings.email-codes.send');
        Route::put('/settings/email-codes', [SettingsController::class, 'enableEmailCodes'])->name('settings.email-codes.enable');
        Route::delete('/settings/email-codes', [SettingsController::class, 'disableEmailCodes'])->name('settings.email-codes.disable');
    });
    Route::delete('/settings/sign-ins/{identity}', [SettingsController::class, 'destroyIdentity'])->whereNumber('identity')->name('settings.identities.destroy');

    // The bell: what Johnny told this account.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'show'])->whereUuid('id')->name('notifications.show');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::delete('/notifications', [NotificationController::class, 'clear'])->name('notifications.clear');

    // Everything below until the buckets is for admins only.
    Route::middleware('admin')->group(function (): void {
        // Where notifications go, and which.
        Route::get('/settings/notifications', [NotificationChannelController::class, 'index'])->name('notification-channels.index');
        Route::post('/settings/notifications', [NotificationChannelController::class, 'store'])->name('notification-channels.store');
        Route::put('/settings/notifications/activity', [NotificationChannelController::class, 'activity'])->name('notification-channels.activity');
        Route::put('/settings/notifications/{channel}', [NotificationChannelController::class, 'update'])->whereNumber('channel')->name('notification-channels.update');
        Route::delete('/settings/notifications/{channel}', [NotificationChannelController::class, 'destroy'])->whereNumber('channel')->name('notification-channels.destroy');
        Route::post('/settings/notifications/{channel}/test', [NotificationChannelController::class, 'test'])->whereNumber('channel')->middleware('throttle:12,1')->name('notification-channels.test');

        // Who can sign in: admins, and users of some buckets.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/settings/users/new', [UserController::class, 'create'])->name('users.create');
            Route::post('/settings/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/settings/users/{user}', [UserController::class, 'edit'])->whereNumber('user')->name('users.edit');
            Route::put('/settings/users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
            Route::post('/settings/users/{user}/reset-link', [UserController::class, 'sendResetLink'])->whereNumber('user')->middleware('throttle:6,1')->name('users.reset-link');
            Route::delete('/settings/users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
        });

        // Single sign-on: the OpenID Connect providers people can sign in with.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/sso', [SsoProviderController::class, 'index'])->name('sso.providers.index');
            Route::put('/settings/sso/only', [SsoProviderController::class, 'only'])->name('sso.providers.only');
            Route::post('/settings/sso', [SsoProviderController::class, 'store'])->name('sso.providers.store');
            Route::put('/settings/sso/{provider}', [SsoProviderController::class, 'update'])->name('sso.providers.update');
            Route::delete('/settings/sso/{provider}', [SsoProviderController::class, 'destroy'])->name('sso.providers.destroy');
        });
        Route::post('/settings/sso/{slug}/test', [SsoProviderController::class, 'test'])->middleware('throttle:12,1')->name('sso.providers.test');

        // How the panel sends email (password resets, codes by email), over panel/.env.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/email', [EmailSettingsController::class, 'show'])->name('email-settings.show');
            Route::put('/settings/email', [EmailSettingsController::class, 'update'])->name('email-settings.update');
            Route::post('/settings/email/test', [EmailSettingsController::class, 'test'])->middleware('throttle:6,1')->name('email-settings.test');
            Route::delete('/settings/email', [EmailSettingsController::class, 'destroy'])->name('email-settings.destroy');
        });

        // The domains of the S3 API and of the panel: moved by the root tool, `johnny domains`.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/settings/domains', [DomainController::class, 'show'])->name('domains.show');
            Route::put('/settings/domains', [DomainController::class, 'update'])->middleware('throttle:12,1')->name('domains.update');
        });
        Route::get('/settings/domains/status', [DomainController::class, 'status'])->name('domains.status');

        // How the buckets are listed: the default bucket shown or not.
        Route::get('/settings/buckets', [BucketPreferencesController::class, 'show'])->name('bucket-preferences.show');
        Route::put('/settings/buckets', [BucketPreferencesController::class, 'update'])->name('bucket-preferences.update');

        // Backup checks: what should be in the buckets, and when to look.
        Route::get('/settings/backup-checks', [BackupCheckController::class, 'index'])->name('backup-checks.index');
        Route::get('/settings/backup-checks/new', [BackupCheckController::class, 'create'])->name('backup-checks.create');
        Route::post('/settings/backup-checks', [BackupCheckController::class, 'store'])->name('backup-checks.store');
        Route::get('/settings/backup-checks/{check}', [BackupCheckController::class, 'edit'])->whereNumber('check')->name('backup-checks.edit');
        Route::put('/settings/backup-checks/{check}', [BackupCheckController::class, 'update'])->whereNumber('check')->name('backup-checks.update');
        Route::post('/settings/backup-checks/{check}/run', [BackupCheckController::class, 'run'])->whereNumber('check')->name('backup-checks.run');
        Route::delete('/settings/backup-checks/{check}', [BackupCheckController::class, 'destroy'])->whereNumber('check')->name('backup-checks.destroy');

        // Who signed in, who tried, and who changed what.
        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('/audit-log/export', [AuditLogController::class, 'export'])->middleware('throttle:12,1')->name('audit.export');
    });

    // Buckets: users see the ones assigned to them; creating, deleting and quotas are for admins.
    Route::get('/buckets', [BucketController::class, 'index'])->name('buckets.index');
    Route::post('/buckets', [BucketController::class, 'store'])->middleware('admin')->name('buckets.store');
    Route::delete('/buckets/{bucket}', [BucketController::class, 'destroy'])->middleware(['admin', 'not-mirror'])->name('buckets.destroy');
    Route::delete('/buckets/{bucket}/settings/contents', [BucketController::class, 'emptyBucket'])->middleware(['admin', 'not-mirror'])->name('buckets.empty');
    Route::post('/buckets/{bucket}/settings/quotas', [BucketSettingsController::class, 'quotas'])->middleware(['admin', 'not-mirror'])->name('buckets.quotas');

    // Public buckets: anyone reads them over HTTPS, on Johnny's address or a domain of their own. For admins.
    Route::middleware(['admin', 'not-mirror'])->group(function (): void {
        Route::get('/ready-pages/{page}', [PublicBucketController::class, 'preview'])->whereIn('page', ['index', 'error'])->name('public.preview');
        Route::put('/buckets/{bucket}/public', [PublicBucketController::class, 'update'])->name('public.update');
        Route::post('/buckets/{bucket}/public/purge', [PublicBucketController::class, 'purge'])->middleware('throttle:30,1')->name('public.purge');
        Route::delete('/buckets/{bucket}/public', [PublicBucketController::class, 'destroy'])->middleware('password.confirm')->name('public.destroy');
    });

    // Mirrors: a copy of the bucket with its history, that no key can change. For admins.
    Route::middleware(['admin', 'not-mirror'])->group(function (): void {
        Route::post('/buckets/{bucket}/mirror', [MirrorController::class, 'store'])->name('mirrors.store');
        Route::put('/buckets/{bucket}/mirror', [MirrorController::class, 'update'])->name('mirrors.update');
        Route::get('/buckets/{bucket}/mirror/status', [MirrorController::class, 'status'])->name('mirrors.status');
        Route::post('/buckets/{bucket}/mirror/run', [MirrorController::class, 'run'])->name('mirrors.run');
        Route::post('/buckets/{bucket}/mirror/unlock', [MirrorController::class, 'unlock'])->middleware('password.confirm')->name('mirrors.unlock');
        Route::delete('/buckets/{bucket}/mirror', [MirrorController::class, 'destroy'])->middleware('password.confirm')->name('mirrors.destroy');
    });

    Route::middleware('bucket')->group(function (): void {
        Route::get('/buckets/{bucket}', [BucketController::class, 'show'])->name('buckets.show');
        Route::post('/buckets/{bucket}/allow', [BucketController::class, 'allow'])->name('buckets.allow');
        Route::post('/buckets/{bucket}/deny', [BucketController::class, 'deny'])->name('buckets.deny');
        Route::post('/buckets/{bucket}/keys', [BucketController::class, 'storeKey'])->name('buckets.keys.store');

        Route::post('/buckets/{bucket}/settings/lifecycle', [BucketSettingsController::class, 'lifecycle'])->middleware('not-mirror')->name('buckets.lifecycle');
        Route::post('/buckets/{bucket}/settings/cors', [BucketSettingsController::class, 'cors'])->middleware('not-mirror')->name('buckets.cors');

        Route::post('/buckets/{bucket}/objects', [ObjectController::class, 'store'])->middleware('not-mirror')->name('objects.store');
        Route::post('/buckets/{bucket}/objects/chunks', [ObjectController::class, 'chunk'])->middleware('not-mirror')->name('objects.chunk');
        Route::post('/buckets/{bucket}/folders', [ObjectController::class, 'storeFolder'])->middleware('not-mirror')->name('objects.folder');
        Route::post('/buckets/{bucket}/objects/zip', [ObjectController::class, 'zip'])->middleware('throttle:60,1')->name('objects.zip');
        Route::get('/buckets/{bucket}/objects/archive', [ObjectController::class, 'archive'])->name('objects.archive');
        Route::get('/buckets/{bucket}/objects/download', [ObjectController::class, 'download'])->name('objects.download');
        Route::post('/buckets/{bucket}/objects/decrypt', [DecryptController::class, 'store'])->middleware('throttle:20,1')->name('objects.decrypt');
        Route::get('/buckets/{bucket}/objects/info', [ObjectController::class, 'info'])->name('objects.info');
        Route::get('/buckets/{bucket}/objects/preview', [ObjectController::class, 'preview'])->name('objects.preview');
        Route::post('/buckets/{bucket}/objects/share', [ObjectController::class, 'share'])->name('objects.share');
        Route::post('/buckets/{bucket}/objects/move', [ObjectController::class, 'move'])->middleware('not-mirror')->name('objects.move');
        Route::post('/buckets/{bucket}/objects/delete', [ObjectController::class, 'destroyMany'])->middleware('not-mirror')->name('objects.destroy-many');
        Route::delete('/buckets/{bucket}/objects', [ObjectController::class, 'destroy'])->middleware('not-mirror')->name('objects.destroy');
    });

    // Long work on buckets, done in the background: emptying, deleting folders, ZIPs.
    Route::get('/operations', [OperationController::class, 'index'])->name('operations.index');
    Route::get('/operations/status', [OperationController::class, 'status'])->name('operations.status');
    Route::get('/operations/{operation}/download', [OperationController::class, 'download'])->whereNumber('operation')->name('operations.download');
    Route::post('/operations/{operation}/cancel', [OperationController::class, 'cancel'])->whereNumber('operation')->name('operations.cancel');
    Route::post('/operations/{operation}/retry', [OperationController::class, 'retry'])->whereNumber('operation')->name('operations.retry');
    Route::post('/operations/{operation}/dismiss', [OperationController::class, 'dismiss'])->whereNumber('operation')->name('operations.dismiss');
    Route::delete('/operations/{operation}', [OperationController::class, 'destroy'])->whereNumber('operation')->name('operations.destroy');

    // Encrypted files opened for download, for whoever asked.
    Route::get('/decrypted/{file}', [DecryptController::class, 'show'])->whereUuid('file')->name('decrypted.show');
    Route::get('/decrypted/{file}/download', [DecryptController::class, 'download'])->whereUuid('file')->name('decrypted.download');
    Route::delete('/decrypted/{file}', [DecryptController::class, 'destroy'])->whereUuid('file')->name('decrypted.destroy');

    Route::get('/keys', [KeyController::class, 'index'])->name('keys.index');
    Route::post('/keys', [KeyController::class, 'store'])->name('keys.store');
    Route::delete('/keys', [KeyController::class, 'destroy'])->name('keys.destroy');
    Route::get('/keys/{keyId}', [KeyController::class, 'show'])->where('keyId', 'GK[0-9A-Fa-f]+')->name('keys.show');
    Route::post('/keys/{keyId}/all-buckets', [KeyController::class, 'allBuckets'])->middleware('admin')->where('keyId', 'GK[0-9A-Fa-f]+')->name('keys.all-buckets');
    Route::post('/keys/{keyId}/grant', [KeyController::class, 'grant'])->where('keyId', 'GK[0-9A-Fa-f]+')->name('keys.grant');

    // Transfers, syncs, connections and updates: for admins only.
    Route::middleware('admin')->group(function (): void {
        // Imports from and exports to other S3 providers (rclone, in the background).
        Route::get('/transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::get('/transfers/new', [TransferController::class, 'create'])->name('transfers.create');
        Route::get('/transfers/status', [TransferController::class, 'status'])->name('transfers.status');
        Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::get('/transfers/{transfer}', [TransferController::class, 'show'])->whereNumber('transfer')->name('transfers.show');
        Route::get('/transfers/{transfer}/status', [TransferController::class, 'statusOf'])->whereNumber('transfer')->name('transfers.status-of');
        Route::post('/transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->whereNumber('transfer')->name('transfers.cancel');
        Route::post('/transfers/{transfer}/retry', [TransferController::class, 'retry'])->whereNumber('transfer')->name('transfers.retry');
        Route::delete('/transfers/{transfer}', [TransferController::class, 'destroy'])->whereNumber('transfer')->name('transfers.destroy');

        // Transfers that repeat on an interval. They are created by the new transfer form.
        Route::get('/syncs/{sync}', [SyncController::class, 'show'])->whereNumber('sync')->name('syncs.show');
        Route::put('/syncs/{sync}', [SyncController::class, 'update'])->whereNumber('sync')->name('syncs.update');
        Route::post('/syncs/{sync}/toggle', [SyncController::class, 'toggle'])->whereNumber('sync')->name('syncs.toggle');
        Route::post('/syncs/{sync}/run', [SyncController::class, 'run'])->whereNumber('sync')->name('syncs.run');
        Route::delete('/syncs/{sync}', [SyncController::class, 'destroy'])->whereNumber('sync')->name('syncs.destroy');

        Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
        Route::get('/connections/{connection}', [ConnectionController::class, 'show'])->whereNumber('connection')->name('connections.show');
        Route::put('/connections/{connection}', [ConnectionController::class, 'update'])->whereNumber('connection')->name('connections.update');
        Route::delete('/connections/{connection}', [ConnectionController::class, 'destroy'])->whereNumber('connection')->name('connections.destroy');
        Route::post('/connections/{connection}/check', [ConnectionController::class, 'check'])->whereNumber('connection')->name('connections.check');
        Route::post('/connections/{connection}/import', [TransferController::class, 'storeMany'])->whereNumber('connection')->name('connections.import');

        // Updates.
        Route::get('/updates', [UpdateController::class, 'show'])->name('updates.show');
        Route::get('/updates/status', [UpdateController::class, 'status'])->name('updates.status');
        Route::post('/updates/check', [UpdateController::class, 'check'])->name('updates.check');
        Route::post('/updates/start', [UpdateController::class, 'start'])->name('updates.start');
        Route::post('/updates/channel', [UpdateController::class, 'channel'])->name('updates.channel');
        Route::post('/updates/auto', [UpdateController::class, 'auto'])->name('updates.auto');
        Route::post('/updates/system/start', [UpdateController::class, 'systemStart'])->name('updates.system.start');
        Route::post('/updates/system/auto', [UpdateController::class, 'systemAuto'])->name('updates.system.auto');
    });
});
