<?php

namespace App\Support;

use App\Services\JohnnyCliService;
use Illuminate\Support\Facades\DB;

/**
 * Small switches of the panel, kept in the settings table.
 */
class PanelSettings
{
    private const SHOW_DEFAULT = 'buckets.show_default';

    /** Whether the `default` bucket (Johnny's own, protected) is listed. Hidden unless an admin shows it. */
    public static function showsDefaultBucket(): bool
    {
        try {
            return DB::table('settings')->where('key', self::SHOW_DEFAULT)->value('value') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function setShowsDefaultBucket(bool $show): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::SHOW_DEFAULT], ['value' => $show ? '1' : '0', 'updated_at' => now(), 'created_at' => now()]);
    }

    /**
     * @param  list<array<string, mixed>>  $buckets  each with a name
     * @return list<array<string, mixed>>
     */
    public static function withoutHidden(array $buckets): array
    {
        if (self::showsDefaultBucket()) {
            return $buckets;
        }

        return array_values(array_filter($buckets, fn (array $bucket) => ! in_array($bucket['name'], JohnnyCliService::PROTECTED_BUCKETS, true)));
    }
}
