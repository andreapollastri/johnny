<?php

/*
 * Sample transfers for the screenshots of the Transfers pages:
 *
 *   php demo/showcase.php transfers   connections to four providers, syncs, a history, one import at work
 *   php demo/showcase.php clean       removes them again
 *
 * A laptop has no DigitalOcean Spaces, Cloudflare R2 or office NAS to move data with, so these rows are
 * written straight into the panel's database: what the pages show is the panel's own rendering of them.
 * No sync is due while they exist (the scheduler would try to reach those providers), and the import
 * "at work" reports a fresh heartbeat; demo/screenshots.mjs stages them, takes its pictures and cleans up.
 */

use App\Models\RemoteConnection;
use App\Models\Sync;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;

putenv('APP_ENV=demo');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'demo';
require __DIR__.'/../panel/vendor/autoload.php';
$app = require __DIR__.'/../panel/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

const NAMES = ['Spaces production', 'R2 archive', 'AWS legacy', 'Office NAS'];

function clean(): void
{
    $ids = RemoteConnection::query()->whereIn('name', NAMES)->pluck('id');
    Transfer::withoutEvents(fn () => Transfer::query()->whereIn('remote_connection_id', $ids)->delete());
    Sync::query()->whereIn('remote_connection_id', $ids)->delete();
    RemoteConnection::query()->whereIn('id', $ids)->delete();
}

/** @param array<string, mixed> $values */
function transfer(RemoteConnection $c, array $values): Transfer
{
    $t = new Transfer;
    $t->forceFill($values + [
        'remote_connection_id' => $c->id, 'connection_name' => $c->name, 'provider' => $c->provider,
        'direction' => Transfer::IMPORT, 'mode' => Transfer::COPY, 'prefix' => '', 'dry_run' => false,
        'user_id' => User::query()->where('email', 'demo@johnny.test')->value('id'),
    ]);
    Transfer::withoutEvents(fn () => $t->save());

    return $t;
}

$what = $argv[1] ?? '';
if ($what === 'clean') {
    clean();
    echo 'showcase: removed'.PHP_EOL;
    exit(0);
}
if ($what !== 'transfers') {
    fwrite(STDERR, "usage: php demo/showcase.php transfers|clean\n");
    exit(1);
}

clean();
$now = Carbon::now();
$ago = fn (string $unit, int $n) => $now->copy()->{'sub'.$unit}($n);
$gb = 1024 ** 3;
$mb = 1024 ** 2;

$spaces = RemoteConnection::query()->create(['name' => 'Spaces production', 'provider' => 'spaces', 'endpoint' => 'https://fra1.digitaloceanspaces.com', 'region' => 'us-east-1', 'access_key_id' => 'DO00SAMPLEKEY4XYZ', 'secret_access_key' => 'sample', 'path_style' => false, 'checked_at' => $ago('Minutes', 12)]);
$r2 = RemoteConnection::query()->create(['name' => 'R2 archive', 'provider' => 'r2', 'endpoint' => 'https://4f2a9c1b7d.r2.cloudflarestorage.com', 'region' => 'auto', 'access_key_id' => 'sample', 'secret_access_key' => 'sample', 'path_style' => true, 'checked_at' => $ago('Minutes', 40)]);
$aws = RemoteConnection::query()->create(['name' => 'AWS legacy', 'provider' => 'aws', 'endpoint' => null, 'region' => 'eu-central-1', 'access_key_id' => 'AKIASAMPLE', 'secret_access_key' => 'sample', 'path_style' => false, 'checked_at' => $ago('Days', 3), 'check_error' => 'SignatureDoesNotMatch: the secret key was changed at AWS.']);
$nas = RemoteConnection::query()->create(['name' => 'Office NAS', 'provider' => 'sftp', 'endpoint' => 'sftp://nas.example.com:22', 'region' => null, 'access_key_id' => 'backup', 'secret_access_key' => 'sample', 'path_style' => false, 'checked_at' => $ago('Hours', 2)]);

// A one-off import from three days ago that failed: the old AWS key.
transfer($aws, ['local_bucket' => 'old-assets', 'remote_bucket' => 'Old-Assets', 'status' => Transfer::FAILED,
    'message' => 'Failed to copy: SignatureDoesNotMatch — the request signature we calculated does not match.', 'errors' => 209,
    'bytes_done' => (int) (11.44 * $mb), 'bytes_total' => (int) (76.29 * $mb), 'files_done' => 31, 'files_total' => 240,
    'log' => ['ERROR : img/hero.png: Failed to copy: SignatureDoesNotMatch'],
    'launched_at' => $ago('Days', 3), 'started_at' => $ago('Days', 3), 'finished_at' => $ago('Days', 3)->addMinutes(2), 'created_at' => $ago('Days', 3)]);

// Syncs, none of them due while the showcase lasts.
$offsite = Sync::query()->create(['remote_connection_id' => $r2->id, 'direction' => Transfer::EXPORT, 'mode' => Transfer::COPY, 'local_bucket' => 'db-backups', 'remote_bucket' => 'johnny-db-backups', 'prefix' => '', 'interval_minutes' => 15, 'enabled' => true, 'last_run_at' => $ago('Minutes', 3), 'next_run_at' => $now->copy()->addMinutes(12)]);
$uploads = Sync::query()->create(['remote_connection_id' => $spaces->id, 'direction' => Transfer::IMPORT, 'mode' => Transfer::SYNC, 'local_bucket' => 'media-library', 'remote_bucket' => 'cernusco-media', 'prefix' => 'uploads/', 'interval_minutes' => 60, 'enabled' => true, 'last_run_at' => $ago('Minutes', 22), 'next_run_at' => $now->copy()->addMinutes(38)]);
$invoices = Sync::query()->create(['remote_connection_id' => $nas->id, 'direction' => Transfer::EXPORT, 'mode' => Transfer::SYNC, 'local_bucket' => 'invoices-2026', 'remote_bucket' => 'backups/invoices', 'prefix' => '', 'interval_minutes' => 1440, 'enabled' => true, 'last_run_at' => $ago('Hours', 7), 'next_run_at' => $now->copy()->addHours(17)]);
$assets = Sync::query()->create(['remote_connection_id' => $r2->id, 'direction' => Transfer::EXPORT, 'mode' => Transfer::COPY, 'local_bucket' => 'website-assets', 'remote_bucket' => 'assets-offsite', 'prefix' => '', 'interval_minutes' => 1440, 'enabled' => false, 'last_run_at' => $ago('Days', 2), 'next_run_at' => null]);

// Their runs, oldest first.
transfer($r2, ['sync_id' => $assets->id, 'direction' => Transfer::EXPORT, 'local_bucket' => 'website-assets', 'remote_bucket' => 'assets-offsite', 'status' => Transfer::FAILED,
    'message' => 'Failed to copy: AccessDenied — the R2 token is read only.', 'errors' => 1, 'log' => ['ERROR : css/app.4f2a91.css: Failed to copy: AccessDenied'],
    'launched_at' => $ago('Days', 2), 'started_at' => $ago('Days', 2), 'finished_at' => $ago('Days', 2)->addSeconds(4), 'created_at' => $ago('Days', 2)]);
transfer($nas, ['sync_id' => $invoices->id, 'direction' => Transfer::EXPORT, 'mode' => Transfer::SYNC, 'local_bucket' => 'invoices-2026', 'remote_bucket' => 'backups/invoices', 'status' => Transfer::COMPLETED,
    'bytes_done' => (int) (0.9 * $mb), 'bytes_total' => (int) (0.9 * $mb), 'files_done' => 6, 'files_total' => 6, 'checks_done' => 140, 'log' => ['140 files checked, 6 copied'],
    'launched_at' => $ago('Hours', 7), 'started_at' => $ago('Hours', 7), 'finished_at' => $ago('Hours', 7)->addSeconds(41), 'created_at' => $ago('Hours', 7)]);
foreach ([[63, 61.3, 1, null], [48, 0.0, 0, 'Failed to copy: connection reset by peer — tried again at the next run.'], [33, 1.14, 1, null], [18, 0.0, 0, null], [3, 46.0, 2, null]] as [$min, $mbs, $files, $error]) {
    transfer($r2, [
        'sync_id' => $offsite->id, 'direction' => Transfer::EXPORT, 'local_bucket' => 'db-backups', 'remote_bucket' => 'johnny-db-backups',
        'status' => $error ? Transfer::FAILED : Transfer::COMPLETED, 'message' => $error,
        'bytes_done' => (int) ($mbs * $mb), 'bytes_total' => (int) ($mbs * $mb), 'files_done' => $files, 'files_total' => $files, 'errors' => $error ? 1 : 0,
        'log' => [$files ? "{$files} file(s) copied" : 'There was nothing to transfer'],
        'launched_at' => $ago('Minutes', $min), 'started_at' => $ago('Minutes', $min), 'finished_at' => $ago('Minutes', $min)->addSeconds(7), 'created_at' => $ago('Minutes', $min),
    ]);
    if ($min === 33) {
        transfer($spaces, ['sync_id' => $uploads->id, 'mode' => Transfer::SYNC, 'local_bucket' => 'media-library', 'remote_bucket' => 'cernusco-media', 'prefix' => 'uploads/', 'status' => Transfer::COMPLETED,
            'bytes_done' => 212 * $mb, 'bytes_total' => 212 * $mb, 'files_done' => 64, 'files_total' => 64, 'log' => ['64 file(s) copied'],
            'launched_at' => $ago('Minutes', 22), 'started_at' => $ago('Minutes', 22), 'finished_at' => $ago('Minutes', 21), 'created_at' => $ago('Minutes', 22)]);
    }
}

// The import at work: a client's media moving in from DigitalOcean.
$log = [];
foreach (range(4205, 4212) as $i) {
    $log[] = sprintf('uploads/2026/%02d/photo-%05d.jpg: Copied (new)', 10 + $i % 2, $i);
}
$running = transfer($spaces, [
    'local_bucket' => 'media-library', 'remote_bucket' => 'cernusco-media', 'status' => Transfer::RUNNING,
    'bytes_done' => (int) (3.55 * $gb), 'bytes_total' => (int) (8.75 * $gb), 'files_done' => 4210, 'files_total' => 11870,
    'errors' => 0, 'speed' => (int) (17.55 * $mb), 'eta' => 252, 'log' => $log,
    'launched_at' => $ago('Minutes', 9), 'started_at' => $ago('Minutes', 9), 'heartbeat_at' => $now, 'created_at' => $ago('Minutes', 9),
]);

echo 'showcase: 4 connections, 4 syncs, '.Transfer::query()->whereNotNull('remote_connection_id')->count().' transfers; '
    ."spaces={$spaces->id} running={$running->id} sync={$offsite->id}".PHP_EOL;
