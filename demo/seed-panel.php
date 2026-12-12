<?php

/*
 * The 2.3/2.4 side of the demo, run by seed.sh inside the panel (APP_ENV=demo): users, a mirror that
 * really runs, a public bucket, backup checks that really run, notifications, and the usage history.
 *
 * Everything runs for real against the demo's Garage, except two things a laptop cannot do: the
 * public bucket's nginx and Caddy (its state is set as applied), and the 30 days of usage history,
 * which are generated (deterministic) up to now — from then on the panel measures as on a server.
 */

use App\Activity\ActivityMonitor;
use App\Checks\BackupChecker;
use App\Metrics\BucketMetrics;
use App\Mirror\MirrorRunner;
use App\Models\BackupCheck;
use App\Models\BucketMirror;
use App\Models\PublicBucket;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../panel/vendor/autoload.php';
$app = require __DIR__.'/../panel/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['services.garage.internal_endpoint' => config('services.garage.endpoint')]);
mt_srand(42);

// People: an agency colleague who works in two buckets, and a second admin.
$marta = User::query()->updateOrCreate(['email' => 'marta@agency.test'], ['name' => 'Marta Rossi', 'password' => bcrypt('johnny-demo'), 'role' => 'user']);
$marta->setBuckets(['website-assets', 'invoices-2026']);
User::query()->updateOrCreate(['email' => 'luca@johnny.test'], ['name' => 'Luca Bianchi', 'password' => bcrypt('johnny-demo'), 'role' => 'admin']);
$demo = User::query()->where('email', 'demo@johnny.test')->firstOrFail();
auth()->login($demo);

// A mirror of the database backups, run now.
$mirror = BucketMirror::query()->firstOrCreate(['bucket' => 'db-backups'], [
    'mirror_bucket' => 'db-backups-mirror',
    'rules' => [['every' => 'daily', 'at' => '04:00', 'day' => 1, 'keep_days' => 7], ['every' => 'weekly', 'at' => '05:00', 'day' => 7, 'keep_days' => 60]],
    'status' => BucketMirror::IDLE,
]);
BucketMirror::forgetNames();
app(MirrorRunner::class)->run($mirror, 7);
echo 'mirror: '.$mirror->fresh()->message.PHP_EOL;

// The website, public on its own domain (nginx and Caddy are a server's job: shown as applied).
$public = PublicBucket::query()->updateOrCreate(['bucket' => 'website-assets'], [
    'domain' => 'cdn.acme.test',
    'index_document' => 'index.html',
    'error_document' => '404.html',
    'cache_ttl' => 86400,
    'browser_ttl' => 3600,
    'max_size_mb' => 2048,
    'rules' => [
        ['match' => 'prefix', 'value' => '/css/', 'cache_ttl' => 31536000, 'browser_ttl' => 31536000],
        ['match' => 'prefix', 'value' => '/js/', 'cache_ttl' => 31536000, 'browser_ttl' => 31536000],
        ['match' => 'extension', 'value' => 'html', 'cache_ttl' => 300, 'browser_ttl' => 0],
    ],
]);
$public->forceFill(['status' => PublicBucket::APPLIED])->save();
app(JohnnyCliService::class)->runJohnnyResult(['bucket', 'website', '--allow', '--index-document', 'index.html', 'website-assets']);

// The website's bucket has room for 2.5 GB: the Usage and limits section shows how much is used.
app(JohnnyCliService::class)->setBucketQuotas('website-assets', (int) (2.5 * 1024 ** 3), 5000);

// Logs that clean up after themselves: nginx and Laravel logs go after 30 days, half-done uploads after 7.
app(GarageS3::class)->putLifecycle('app-logs', 30, 'nginx/', 7);

// Backup checks, run now: all three pass — until demo/attack.php empties db-backups.
$checks = [
    ['name' => 'Nightly Postgres dumps', 'bucket' => 'db-backups', 'path' => 'postgres/', 'min_files' => 7, 'min_bytes' => 300 * 1024 ** 2, 'max_age_hours' => 48],
    ['name' => 'Redis snapshot opens', 'bucket' => 'db-backups', 'path' => 'redis/*.rdb.gz', 'test_archive' => true],
    ['name' => 'October invoices archived', 'bucket' => 'invoices-2026', 'path' => '2026/10/', 'min_files' => 14],
];
foreach ($checks as $check) {
    $model = BackupCheck::query()->updateOrCreate(['name' => $check['name']], $check + ['every' => 'daily', 'at' => '08:00', 'day' => 1, 'enabled' => true, 'day_offset' => 0]);
    Notifier::clear('backup-check.failed.'.$model->id); // a fresh demo says it again
    app(BackupChecker::class)->run($model);
    echo "check {$model->name}: {$model->fresh()->status} — {$model->fresh()->message}".PHP_EOL;
}

// What the bell has said lately.
Notifier::send(new Alert('transfer.completed', 'A transfer finished: Spaces production: cernusco-media to Johnny: media-library', '1,284 files, 4.20 GB copied.', '/transfers'));
Notifier::send(new Alert('update.installed', 'Johnny updated itself overnight', 'The newest release is installed; the previous build stays ready to roll back.', '/updates'));
Notifier::send(new Alert('user.created', 'Marta Rossi was added', 'A user, working in invoices-2026 and website-assets.', '/settings/users'));

// The sizes now, measured for real; then 30 days of history before them, generated.
app(ActivityMonitor::class)->check();
$profiles = [
    'website-assets' => [12_000, 2_000, 9, 4.0],
    'media-library' => [2_800, 160, 3, 2.5],
    'db-backups' => [40, 60, 2, 3.0],
    'invoices-2026' => [600, 140, 1, 0.2],
    'app-logs' => [300, 2_400, 3, 1.0],
    'customer-exports' => [220, 40, 2, 0.4],
    'tenant-acme' => [900, 120, 4, 0.3],
];
$metrics = app(BucketMetrics::class);
DB::table('bucket_metrics')->where('at', '<', now()->subMinutes(10))->delete();
foreach ($profiles as $bucket => [$reads, $writes, $lists, $growth]) {
    $now = DB::table('bucket_metrics')->where('bucket', $bucket)->whereNotNull('bytes')->orderByDesc('at')->first();
    $size = (int) ($now->bytes ?? 100_000_000);
    $objects = (int) ($now->objects ?? 100);
    // Hourly for 30 days, every 5 minutes for the last 3.
    for ($h = 30 * 24; $h >= 1; $h--) {
        $at = now()->subHours($h)->startOfHour();
        $daily = 0.55 + 0.45 * sin(($at->hour - 9) / 24 * 2 * M_PI) + ($at->isWeekend() ? -0.25 : 0);
        $factor = max(0.05, $daily) * (mt_rand(80, 120) / 100) * ((mt_rand(1, 60) === 1) ? 4 : 1);
        $shrink = 1 - $growth / 100 * $h / 24;
        $row = [
            'bytes' => (int) max(1, $size * $shrink),
            'objects' => (int) max(1, $objects * $shrink),
            'reads' => (int) ($reads / 24 * $factor),
            'writes' => (int) ($writes / 24 * $factor),
            'deletes' => (int) ($writes / 24 * $factor * 0.08),
            'lists' => (int) ($lists * $factor),
            'errors' => mt_rand(1, 30) === 1 ? mt_rand(1, 6) : 0,
            'bytes_in' => (int) ($writes / 24 * $factor * 240_000),
            'bytes_out' => (int) ($reads / 24 * $factor * 180_000),
        ];
        DB::table('bucket_metrics')->updateOrInsert(['bucket' => $bucket, 'resolution' => BucketMetrics::HOURLY, 'at' => $at], $row);
        if ($h <= 72) {
            for ($m = 0; $m < 60; $m += 5) {
                $five = array_map(fn ($v) => is_int($v) ? $v : $v, $row);
                foreach (['reads', 'writes', 'deletes', 'lists', 'errors', 'bytes_in', 'bytes_out'] as $k) {
                    $five[$k] = (int) round($row[$k] / 12 * (mt_rand(60, 140) / 100));
                }
                DB::table('bucket_metrics')->updateOrInsert(['bucket' => $bucket, 'resolution' => BucketMetrics::FINE, 'at' => $at->copy()->addMinutes($m)], $five);
            }
        }
    }
}
$metrics->rollupAndPrune(now());
echo 'usage: '.DB::table('bucket_metrics')->count().' rows'.PHP_EOL;
