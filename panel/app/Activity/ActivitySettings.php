<?php

namespace App\Activity;

use Illuminate\Support\Facades\DB;

/**
 * The thresholds of the alerts on unusual activity, set in Settings → Notifications.
 */
class ActivitySettings
{
    private const KEY = 'activity.thresholds';

    public const DEFAULTS = [
        'enabled' => true,
        // Looked at over the last N minutes.
        'window' => 60,
        // A bucket losing this share of its objects (and at least min_objects), or of its bytes.
        'deleted_percent' => 20,
        'min_objects' => 50,
        // Calls to the S3 API across all buckets, from Garage's metrics.
        'delete_calls' => 1000,
        'write_calls' => 10000,
        // A mirror run that sees this share of its copy deleted or overwritten (below the freeze).
        'mirror_percent' => 10,
    ];

    /** @return array{enabled: bool, window: int, deleted_percent: int, min_objects: int, delete_calls: int, write_calls: int, mirror_percent: int} */
    public static function get(): array
    {
        try {
            $saved = json_decode((string) DB::table('settings')->where('key', self::KEY)->value('value'), true);
        } catch (\Throwable) {
            $saved = null;
        }

        return array_merge(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }

    public static function save(array $values): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode(array_intersect_key($values, self::DEFAULTS) + self::DEFAULTS),
            'updated_at' => now(),
            'created_at' => now(),
        ]);
    }
}
