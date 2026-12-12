<?php

/*
 * The night server A is hacked, for real, on the demo:
 *
 *   php demo/attack.php
 *
 * Server A backs up to db-backups with the backup-agent key. Someone breaks in, finds that key and
 * empties the bucket with it — every dump and snapshot deleted through the S3 API, as an attacker
 * would. Then Johnny does what it does on a server: the activity check sees the bucket lose its
 * files, the mirror runs and freezes its history instead of following the deletion, and the backup
 * checks fail. Every alert comes from the panel's own code; open the bell, the Mirror tab of
 * db-backups and the history of db-backups-mirror to see what is left.
 */

use App\Activity\ActivityMonitor;
use App\Checks\BackupChecker;
use App\Mirror\MirrorRunner;
use App\Models\BackupCheck;
use App\Models\BucketMirror;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use Aws\S3\S3Client;
use Illuminate\Contracts\Console\Kernel;

putenv('APP_ENV=demo');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'demo';
require __DIR__.'/../panel/vendor/autoload.php';
$app = require __DIR__.'/../panel/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['services.garage.internal_endpoint' => config('services.garage.endpoint')]);

$bucket = 'db-backups';
$cli = app(JohnnyCliService::class);

// What the bucket holds before the night: the activity check remembers it. A demo run before this one
// may have said it already: say it again.
Notifier::clear('activity.bucket.'.$bucket);
app(ActivityMonitor::class)->check();

// The key server A uses, as the attacker finds it in its .env.
$info = (string) $cli->runJohnny(['key', 'info', '--show-secret', 'backup-agent']);
preg_match('/^\s*Key ID:\s*(\S+)/mi', $info, $id);
preg_match('/^\s*Secret key:\s*(\S+)/mi', $info, $secret);
if (! $id || ! $secret) {
    fwrite(STDERR, "The backup-agent key was not found: is the demo seeded?\n");
    exit(1);
}

$s3 = new S3Client([
    'version' => 'latest',
    'region' => config('services.garage.region', 'johnny'),
    'endpoint' => config('services.garage.endpoint'),
    'use_path_style_endpoint' => true,
    'credentials' => ['key' => $id[1], 'secret' => $secret[1]],
]);

$deleted = 0;
foreach ($s3->getPaginator('ListObjectsV2', ['Bucket' => $bucket]) as $page) {
    foreach ($page['Contents'] ?? [] as $object) {
        $s3->deleteObject(['Bucket' => $bucket, 'Key' => $object['Key']]);
        $deleted++;
    }
}
echo "attacker: {$deleted} objects deleted from {$bucket} with the backup-agent key".PHP_EOL;

// Johnny, the same night. Garage counts a bucket's objects a moment after the deletions: wait for it.
for ($i = 0; $i < 60 && ($cli->bucketUsage($bucket)['objects'] ?? 0) > 0; $i++) {
    sleep(1);
}
foreach (app(ActivityMonitor::class)->check() as $alert) {
    echo "alert: {$alert}".PHP_EOL;
}

$mirror = BucketMirror::query()->where('bucket', $bucket)->first();
if ($mirror) {
    app(MirrorRunner::class)->run($mirror, 7);
    $mirror->refresh();
    echo 'mirror: '.$mirror->message.($mirror->frozen_at ? ' — frozen' : '').PHP_EOL;
}

// Where last night's dumps are now: the newest run kept in the mirror's history.
$panel = new S3Client([
    'version' => 'latest', 'region' => config('services.garage.region', 'johnny'), 'endpoint' => config('services.garage.endpoint'),
    'use_path_style_endpoint' => true, 'credentials' => ['key' => config('services.garage.key'), 'secret' => config('services.garage.secret')],
]);
$runs = array_column($panel->listObjectsV2(['Bucket' => $bucket.'-mirror', 'Prefix' => 'history/', 'Delimiter' => '/'])['CommonPrefixes'] ?? [], 'Prefix');
sort($runs);
if ($runs !== []) {
    echo 'history: '.end($runs).PHP_EOL;
}

foreach (BackupCheck::query()->where('bucket', $bucket)->get() as $check) {
    Notifier::clear('backup-check.failed.'.$check->id);
    app(BackupChecker::class)->run($check);
    echo "check {$check->name}: {$check->fresh()->status} — {$check->fresh()->message}".PHP_EOL;
}
