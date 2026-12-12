<?php

namespace App\Metrics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Size, objects and S3 calls of each bucket over time: a row every 5 minutes kept 3 days, a row
 * every hour kept 30 days. The charts of a bucket read them for the last 24 hours, 3, 7 or 30 days.
 */
class BucketMetrics
{
    public const FINE = '5m';

    public const HOURLY = '1h';

    public const KEEP_FINE_DAYS = 3;

    public const KEEP_HOURLY_DAYS = 30;

    public const COUNTERS = ['reads', 'writes', 'deletes', 'lists', 'errors', 'bytes_in', 'bytes_out'];

    /** range => [label, seconds, resolution read, seconds per point] */
    public const RANGES = [
        '24h' => ['24 hours', 86400, self::FINE, 900],
        '3d' => ['3 days', 3 * 86400, self::FINE, 3600],
        '7d' => ['7 days', 7 * 86400, self::HOURLY, 2 * 3600],
        '30d' => ['30 days', 30 * 86400, self::HOURLY, 8 * 3600],
    ];

    public static function slot(Carbon $at): Carbon
    {
        $at = $at->copy()->utc();

        return $at->setTime($at->hour, intdiv($at->minute, 5) * 5, 0);
    }

    public function recordUsage(string $bucket, ?int $bytes, ?int $objects, Carbon $at): void
    {
        $slot = self::slot($at);
        $this->row($bucket, self::FINE, $slot);
        DB::table('bucket_metrics')
            ->where(['bucket' => $bucket, 'resolution' => self::FINE, 'at' => $slot])
            ->update(['bytes' => $bytes, 'objects' => $objects]);
    }

    /**
     * @param  array<string, int>  $counts  reads, writes, deletes, lists, errors, bytes_in, bytes_out
     */
    public function addCalls(string $bucket, Carbon $at, array $counts): void
    {
        $slot = self::slot($at);
        $this->row($bucket, self::FINE, $slot);

        $increments = array_filter(array_intersect_key($counts, array_flip(self::COUNTERS)));
        if ($increments === []) {
            return;
        }

        $update = [];
        foreach ($increments as $column => $value) {
            $update[$column] = DB::raw($column.' + '.(int) $value);
        }

        DB::table('bucket_metrics')
            ->where(['bucket' => $bucket, 'resolution' => self::FINE, 'at' => $slot])
            ->update($update);
    }

    /**
     * Hourly rows from the 5-minute ones, for the last few hours (again: it is idempotent), then
     * the rows past their days go.
     */
    public function rollupAndPrune(Carbon $now): void
    {
        $from = $now->copy()->utc()->subHours(3)->startOfHour();
        $rows = DB::table('bucket_metrics')
            ->where('resolution', self::FINE)
            ->where('at', '>=', $from)
            ->orderBy('at')
            ->get();

        $hours = [];
        foreach ($rows as $row) {
            $hour = Carbon::parse($row->at, 'UTC')->startOfHour()->toDateTimeString();
            $key = $row->bucket.'|'.$hour;
            $hours[$key] ??= ['bucket' => $row->bucket, 'at' => $hour, 'bytes' => null, 'objects' => null] + array_fill_keys(self::COUNTERS, 0);
            foreach (self::COUNTERS as $counter) {
                $hours[$key][$counter] += (int) $row->{$counter};
            }
            // The size of an hour is the last one seen in it.
            if ($row->bytes !== null) {
                $hours[$key]['bytes'] = (int) $row->bytes;
                $hours[$key]['objects'] = $row->objects === null ? null : (int) $row->objects;
            }
        }

        foreach ($hours as $hour) {
            DB::table('bucket_metrics')->updateOrInsert(
                ['bucket' => $hour['bucket'], 'resolution' => self::HOURLY, 'at' => $hour['at']],
                array_diff_key($hour, ['bucket' => 1, 'at' => 1]),
            );
        }

        DB::table('bucket_metrics')->where('resolution', self::FINE)->where('at', '<', $now->copy()->utc()->subDays(self::KEEP_FINE_DAYS))->delete();
        DB::table('bucket_metrics')->where('resolution', self::HOURLY)->where('at', '<', $now->copy()->utc()->subDays(self::KEEP_HOURLY_DAYS + 1))->delete();
    }

    /**
     * The points of a chart: one per step over the range, oldest first. Calls are summed over the
     * step; the size is the last one known by then.
     *
     * @return array{label: string, step: int, points: list<array<string, mixed>>, totals: array<string, int>, has_calls: bool}
     */
    public function series(string $bucket, string $range, Carbon $now): array
    {
        [$label, $seconds, $resolution, $step] = self::RANGES[$range] ?? self::RANGES['24h'];
        $end = (int) (floor($now->copy()->utc()->timestamp / $step) * $step) + $step;
        $start = $end - $seconds;

        $rows = DB::table('bucket_metrics')
            ->where('bucket', $bucket)
            ->where('resolution', $resolution)
            ->where('at', '>=', Carbon::createFromTimestampUTC($start))
            ->orderBy('at')
            ->get();

        // The last size before the range, so a quiet start is not drawn as empty.
        $before = DB::table('bucket_metrics')->where('bucket', $bucket)->whereNotNull('bytes')
            ->where('at', '<', Carbon::createFromTimestampUTC($start))->orderByDesc('at')->first();

        $points = [];
        for ($t = $start; $t < $end; $t += $step) {
            $points[$t] = ['t' => $t, 'bytes' => null, 'objects' => null] + array_fill_keys(self::COUNTERS, 0);
        }
        foreach ($rows as $row) {
            $t = (int) (floor(Carbon::parse($row->at, 'UTC')->timestamp / $step) * $step);
            if (! isset($points[$t])) {
                continue;
            }
            foreach (self::COUNTERS as $counter) {
                $points[$t][$counter] += (int) $row->{$counter};
            }
            if ($row->bytes !== null) {
                $points[$t]['bytes'] = (int) $row->bytes;
                $points[$t]['objects'] = $row->objects === null ? null : (int) $row->objects;
            }
        }

        // Carry the size forward over the points with no sample, from the first one known.
        $last = $before === null ? null : ['bytes' => (int) $before->bytes, 'objects' => $before->objects === null ? null : (int) $before->objects];
        foreach ($points as $t => $point) {
            if ($point['bytes'] !== null) {
                $last = ['bytes' => $point['bytes'], 'objects' => $point['objects']];
            } elseif ($last !== null && $t <= $now->timestamp) {
                $points[$t]['bytes'] = $last['bytes'];
                $points[$t]['objects'] = $last['objects'];
            }
        }

        $totals = array_fill_keys(self::COUNTERS, 0);
        foreach ($points as $point) {
            foreach (self::COUNTERS as $counter) {
                $totals[$counter] += $point[$counter];
            }
        }

        return [
            'label' => $label,
            'step' => $step,
            'points' => array_values($points),
            'totals' => $totals,
            'has_calls' => DB::table('bucket_metrics')->where('bucket', $bucket)->where(fn ($q) => $q->where('reads', '>', 0)->orWhere('writes', '>', 0)->orWhere('lists', '>', 0)->orWhere('deletes', '>', 0))->exists(),
        ];
    }

    private function row(string $bucket, string $resolution, Carbon $at): void
    {
        DB::table('bucket_metrics')->insertOrIgnore(['bucket' => $bucket, 'resolution' => $resolution, 'at' => $at]);
    }
}
