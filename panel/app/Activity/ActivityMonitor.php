<?php

namespace App\Activity;

use App\Metrics\BucketMetrics;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Unusual activity: a bucket that loses many objects or much of its size in a short time, or a
 * burst of delete or write calls on the S3 API. What a stolen key does, or a script gone wrong.
 */
class ActivityMonitor
{
    /** Samples are kept this long. */
    public const KEEP_HOURS = 48;

    /** Garage's counters follow the deletions of an emptied bucket after a moment. */
    private const SETTLE_SECONDS = 120;

    /** The same alert is not repeated for this long. */
    public const QUIET_SECONDS = 6 * 3600;

    public function __construct(
        private JohnnyCliService $johnny,
        private BucketMetrics $metrics,
    ) {}

    /**
     * Take a sample of every bucket and of the request counters, then compare with the window.
     *
     * @return list<string> the alerts sent
     */
    public function check(?Carbon $now = null): array
    {
        $now ??= now();
        $settings = ActivitySettings::get();
        $sent = [];

        $mirrors = BucketMirror::mirrorBuckets();
        foreach ($this->johnny->listAllBucketNamesFromGarage() as $bucket) {
            $usage = $this->johnny->bucketUsage($bucket);
            if (! ($usage['known'] ?? false) || $usage['objects'] === null) {
                continue;
            }

            // The usage chart of the bucket.
            $this->metrics->recordUsage($bucket, $usage['size'], $usage['objects'], $now);

            // A mirror shrinks when its history expires: that is not an alert.
            if (isset($mirrors[$bucket])) {
                continue;
            }

            $this->sample('bucket:'.$bucket, ['objects' => $usage['objects'], 'bytes' => $usage['size']], $now);

            if ($settings['enabled'] && ($alert = $this->bucketDrop($bucket, (int) $usage['objects'], (int) ($usage['size'] ?? 0), $settings, $now))) {
                Notifier::once('activity.bucket.'.$bucket, self::QUIET_SECONDS, $alert);
                $sent[] = $alert->title;
            }
        }

        if (($counters = $this->requestCounters()) !== null) {
            $this->sample('requests', $counters, $now);

            if ($settings['enabled']) {
                foreach ($this->requestBursts($counters, $settings, $now) as $key => $alert) {
                    Notifier::once('activity.requests.'.$key, self::QUIET_SECONDS, $alert);
                    $sent[] = $alert->title;
                }
            }
        }

        DB::table('activity_samples')->where('taken_at', '<', $now->copy()->subHours(self::KEEP_HOURS))->delete();

        return $sent;
    }

    private function bucketDrop(string $bucket, int $objects, int $bytes, array $settings, Carbon $now): ?Alert
    {
        $since = $now->copy()->subMinutes($settings['window']);

        // Emptied from the panel: those deletions were asked for (and announced), so what the bucket
        // held before says nothing any more. The comparison starts again from there.
        $emptying = Operation::query()->where('type', Operation::EMPTY)->where('bucket', $bucket)->whereNotNull('started_at');
        if ($emptying->clone()->active()->exists()) {
            return null;
        }
        $emptied = $emptying->max('finished_at');
        if ($emptied !== null) {
            $since = $since->max(Carbon::parse($emptied)->addSeconds(self::SETTLE_SECONDS));
        }

        $peak = DB::table('activity_samples')
            ->where('scope', 'bucket:'.$bucket)
            ->where('taken_at', '>=', $since)
            ->selectRaw('max(objects) as objects, max(bytes) as bytes')
            ->first();

        $peakObjects = (int) ($peak->objects ?? 0);
        $peakBytes = (int) ($peak->bytes ?? 0);
        $goneObjects = $peakObjects - $objects;
        $goneBytes = $peakBytes - $bytes;
        $share = $settings['deleted_percent'] / 100;

        $manyObjects = $peakObjects > 0 && $goneObjects >= $settings['min_objects'] && $goneObjects / $peakObjects >= $share;
        // Bytes only count past 100 MB: a bucket of a few files changes size by a lot all the time.
        $muchSize = $peakBytes > 0 && $goneBytes >= 100 * 1024 ** 2 && $goneBytes / $peakBytes >= $share;

        if (! $manyObjects && ! $muchSize) {
            return null;
        }

        $body = sprintf(
            '%s lost %s objects (%d%%) and %s (%d%%) in the last %d minutes: from %s objects, %s to %s, %s. If nobody meant to, revoke the keys that can write to it and check its mirror, if it has one.',
            $bucket,
            number_format(max(0, $goneObjects)), $peakObjects > 0 ? (int) round(max(0, $goneObjects) / $peakObjects * 100) : 0,
            Format::bytes(max(0, $goneBytes)), $peakBytes > 0 ? (int) round(max(0, $goneBytes) / $peakBytes * 100) : 0,
            $settings['window'],
            number_format($peakObjects), Format::bytes($peakBytes), number_format($objects), Format::bytes($bytes),
        );

        return new Alert('activity.deletions', "Many files deleted from {$bucket}", $body, route('buckets.show', $bucket, false), ['bucket' => $bucket, 'objects_deleted' => $goneObjects, 'bytes_deleted' => $goneBytes], $bucket);
    }

    /**
     * @param  array{deletes: int, writes: int}  $now_counters
     * @return array<string, Alert>
     */
    private function requestBursts(array $counters, array $settings, Carbon $now): array
    {
        $oldest = DB::table('activity_samples')
            ->where('scope', 'requests')
            ->where('taken_at', '>=', $now->copy()->subMinutes($settings['window']))
            ->orderBy('taken_at')
            ->first();

        if ($oldest === null) {
            return [];
        }

        $alerts = [];
        // Without the calls the panel made to empty a bucket.
        $deletes = $counters['deletes'] - (int) $oldest->deletes
            - (int) DB::table('activity_samples')->where('scope', PanelDeletes::SCOPE)->where('taken_at', '>=', $oldest->taken_at)->sum('deletes');
        $writes = $counters['writes'] - (int) $oldest->writes;

        // A counter that went down means Garage restarted: nothing to compare.
        if ($deletes >= $settings['delete_calls']) {
            $alerts['deletes'] = new Alert('activity.deletions', 'Many delete calls on the S3 API',
                sprintf('%s delete calls in the last %d minutes, across all buckets (the alert is at %s). The audit log shows what the panel did; S3 clients act with their keys.', number_format($deletes), $settings['window'], number_format($settings['delete_calls'])),
                route('buckets.index', [], false), ['delete_calls' => $deletes]);
        }
        if ($writes >= $settings['write_calls']) {
            $alerts['writes'] = new Alert('activity.deletions', 'Many write calls on the S3 API',
                sprintf('%s uploads and copies in the last %d minutes, across all buckets (the alert is at %s): files may be being overwritten.', number_format($writes), $settings['window'], number_format($settings['write_calls'])),
                route('buckets.index', [], false), ['write_calls' => $writes]);
        }

        return $alerts;
    }

    /**
     * Garage's request counters: delete and write calls since it started. Null when the metrics
     * are not reachable (no token in panel/.env, or Garage is down).
     *
     * @return array{deletes: int, writes: int}|null
     */
    public function requestCounters(): ?array
    {
        $token = (string) config('services.garage.metrics_token');
        if ($token === '') {
            return null;
        }

        try {
            $response = Http::timeout(5)->withToken($token)->get((string) config('services.garage.metrics_url'));
        } catch (\Throwable) {
            return null;
        }

        return $response->successful() ? self::parseCounters($response->body()) : null;
    }

    /**
     * @return array{deletes: int, writes: int}
     */
    public static function parseCounters(string $metrics): array
    {
        $counters = ['deletes' => 0, 'writes' => 0];

        foreach (preg_split('/\R/', $metrics) as $line) {
            if (! preg_match('/^api_s3_request_counter\{([^}]*)\}\s+([0-9.eE+]+)/', $line, $m)
                || ! preg_match('/api_endpoint="([A-Za-z]+)"/', $m[1], $endpoint)) {
                continue;
            }

            $value = (int) (float) $m[2];
            match ($endpoint[1]) {
                'DeleteObject', 'DeleteObjects' => $counters['deletes'] += $value,
                'PutObject', 'CopyObject', 'CompleteMultipartUpload' => $counters['writes'] += $value,
                default => null,
            };
        }

        return $counters;
    }

    /**
     * @param  array<string, int|null>  $values
     */
    private function sample(string $scope, array $values, Carbon $now): void
    {
        DB::table('activity_samples')->insert(['scope' => $scope, 'taken_at' => $now] + $values);
    }
}
