<?php

namespace App\Console\Commands;

use App\Services\BucketEmptier;
use Illuminate\Console\Command;

class EmptyBucket extends Command
{
    protected $signature = 'johnny:bucket-empty {bucket} {--force : Skip the bucket name prompt}';

    protected $description = 'Permanently delete all objects and folders while keeping the bucket';

    public function handle(BucketEmptier $emptier): int
    {
        $bucket = $this->argument('bucket');
        if (! $this->option('force') && $this->ask("Type {$bucket} to permanently delete all its objects") !== $bucket) {
            $this->error('Bucket name did not match. Nothing was deleted.');

            return self::FAILURE;
        }

        $total = 0;
        try {
            do {
                $batch = $emptier->batch($bucket);
                $total += $batch['deleted'];
            } while (! $batch['empty']);
        } catch (\Throwable $e) {
            $this->error('Stopped. Check the bucket before retrying. '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Bucket {$bucket} is empty. Deleted {$total} objects.");

        return self::SUCCESS;
    }
}
