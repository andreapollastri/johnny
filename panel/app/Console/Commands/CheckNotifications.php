<?php

namespace App\Console\Commands;

use App\Http\Controllers\DashboardController;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use App\Services\JohnnyUpdates;
use App\Support\Format;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * What no request of the panel sees happen: the disk filling up, buckets near their size limit,
 * a new version, an update or a nightly backup that failed. Every ten minutes (routes/console.php).
 * Each condition is said once, and again only after it was over.
 */
class CheckNotifications extends Command
{
    protected $signature = 'johnny:notifications:check';

    protected $description = 'Notify about the disk, bucket limits, updates and the nightly backup.';

    /** The share of the disk, or of a bucket's limit, that is worth a word. */
    public const float THRESHOLD = 90.0;

    public function handle(JohnnyUpdates $updates, JohnnyCliService $johnny, GarageS3 $garage): int
    {
        foreach (['disk' => fn () => $this->disk(), 'quotas' => fn () => $this->quotas($johnny, $garage), 'updates' => fn () => $this->updates($updates), 'backup' => fn () => $this->backup()] as $check => $run) {
            try {
                $run();
            } catch (Throwable $e) {
                $this->warn("{$check}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function disk(): void
    {
        $path = (string) config('services.garage.data_dir', '/var/lib/johnny/data');
        $path = @is_dir($path) ? $path : '/';
        $total = (int) (@disk_total_space($path) ?: 0);
        $free = (int) (@disk_free_space($path) ?: 0);
        if ($total <= 0) {
            return;
        }

        $percent = ($total - $free) / $total * 100;
        if ($percent < self::THRESHOLD) {
            Notifier::clear('disk.low');

            return;
        }

        Notifier::once('disk.low', 7 * 86400, new Alert(
            'disk.low',
            sprintf('The disk is %.0f%% full', $percent),
            Format::bytes($free).' free of '.Format::bytes($total).' on '.$path.'. Uploads stop when it is full.',
            route('dashboard'),
            ['percent' => round($percent, 1), 'free' => $free, 'total' => $total],
        ));
    }

    private function quotas(JohnnyCliService $johnny, GarageS3 $garage): void
    {
        foreach ($garage->listBuckets() as $bucket) {
            $usage = $johnny->bucketUsage($bucket['name']);
            $max = $usage['max_size'] ?? null;
            if (! is_int($max) || $max <= 0 || ! is_int($usage['size'] ?? null)) {
                continue;
            }

            $percent = $usage['size'] / $max * 100;
            $key = 'bucket.quota:'.$bucket['name'];
            if ($percent < self::THRESHOLD) {
                Notifier::clear($key);

                continue;
            }

            Notifier::once($key, 7 * 86400, new Alert(
                'bucket.quota',
                sprintf('%s is at %.0f%% of its size limit', $bucket['name'], $percent),
                Format::bytes($usage['size']).' of '.Format::bytes($max).'. Uploads that go over the limit are refused.',
                route('buckets.show', ['bucket' => $bucket['name'], 'tab' => 'settings']),
                ['percent' => round($percent, 1), 'size' => $usage['size'], 'max_size' => $max],
                $bucket['name'],
            ));
        }

        Cache::forget(DashboardController::CACHE_KEY);
    }

    private function updates(JohnnyUpdates $updates): void
    {
        if (($version = $updates->available()) !== null) {
            Notifier::once('update.available:'.$version, 90 * 86400, new Alert(
                'update.available',
                "Johnny {$version} is available",
                'This server runs '.$updates->version().'.',
                route('updates.show'),
                ['version' => $version, 'current' => $updates->version()],
            ));
        }

        foreach (['johnny' => $updates->state(), 'server' => $updates->systemState()] as $what => $state) {
            $finished = (string) ($state['finished_at'] ?? '');
            if ($finished === '' || ! in_array($state['status'] ?? null, ['failed', 'ok'], true)) {
                continue;
            }

            if ($state['status'] === 'failed') {
                Notifier::once("update.failed:{$what}:{$finished}", 90 * 86400, new Alert(
                    'update.failed',
                    $what === 'johnny' ? 'The update of Johnny failed' : 'The update of the server packages failed',
                    (string) ($state['message'] ?? ''),
                    route('updates.show'),
                    ['finished_at' => $finished],
                ));
            } elseif ($what === 'johnny' && filled($state['current'] ?? null) && ($state['previous'] ?? null) !== ($state['current'] ?? null)) {
                Notifier::once("update.installed:{$state['current']}", 90 * 86400, new Alert(
                    'update.installed',
                    'Johnny was updated to '.$state['current'],
                    (string) ($state['message'] ?? ''),
                    route('updates.show'),
                    ['version' => (string) $state['current'], 'previous' => (string) ($state['previous'] ?? '')],
                ));
            }
        }
    }

    /** The state the nightly backup leaves (scripts/johnny-nightly-backup.py). */
    private function backup(): void
    {
        $path = (string) config('services.johnny.backup_state', '/var/lib/johnny-backup/state.json');
        if (! is_file($path) || ! is_readable($path)) {
            return;
        }

        $state = json_decode((string) file_get_contents($path), true);
        if (! is_array($state) || ($state['ok'] ?? true) === true || blank($state['finished_at'] ?? null)) {
            return;
        }

        $failures = array_slice(array_map(strval(...), (array) ($state['failures'] ?? [])), 0, 10);

        Notifier::once('backup.failed:'.$state['finished_at'], 90 * 86400, new Alert(
            'backup.failed',
            'The nightly backup failed',
            $failures === [] ? (string) ($state['message'] ?? 'See /var/log/johnny-nightly.log.') : implode('; ', $failures).'. See /var/log/johnny-nightly.log.',
            null,
            ['finished_at' => (string) $state['finished_at']],
        ));
    }
}
