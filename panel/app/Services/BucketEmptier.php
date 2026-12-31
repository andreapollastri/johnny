<?php

namespace App\Services;

use App\Http\Controllers\DashboardController;
use App\Models\BucketMirror;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class BucketEmptier
{
    public function __construct(private GarageS3 $garage) {}

    /** @return array{deleted: int, empty: bool} */
    public function batch(string $bucket): array
    {
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{1,254}\z/', $bucket)
            || in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true)
            || BucketMirror::query()->where('mirror_bucket', $bucket)->exists()) {
            throw new \DomainException('Only regular, unprotected buckets can be emptied.');
        }

        // Always start at the first remaining key. No delimiter: include nested keys and folder markers.
        $page = $this->garage->recursivePage($bucket);
        $keys = array_column($page['Contents'] ?? [], 'Key');
        if ($keys === [] && ! empty($page['IsTruncated'])) {
            throw new RuntimeException('Garage returned an incomplete listing. Check the bucket before retrying.');
        }

        if ($keys === []) {
            return ['deleted' => 0, 'empty' => true];
        }

        try {
            $deleted = $this->garage->deleteObjects($bucket, $keys);
        } finally {
            Cache::forget(DashboardController::CACHE_KEY);
        }

        $last = empty($page['IsTruncated']);
        if ($last) {
            // Verify once, without chasing new uploads after the last page.
            $check = $this->garage->recursivePage($bucket);
            if (! empty($check['Contents']) || ! empty($check['IsTruncated'])) {
                throw new RuntimeException('Objects remain. Pause uploads and syncs before retrying.');
            }
        }

        return ['deleted' => $deleted, 'empty' => $last];
    }
}
