<?php

namespace App\Console\Commands;

use App\Metrics\BucketMetrics;
use App\Metrics\S3AccessLog;
use App\Services\JohnnyCliService;
use Illuminate\Console\Command;

/**
 * Every five minutes: the calls of the S3 access log into the metrics of each bucket, the hourly
 * rows, and the rows past their days away. The size of each bucket is taken by
 * johnny:activity:check, which asks Garage for it anyway.
 */
class CollectMetrics extends Command
{
    protected $signature = 'johnny:metrics:collect';

    protected $description = 'Count the S3 calls of each bucket and keep the usage charts up to date';

    public function handle(S3AccessLog $log, BucketMetrics $metrics, JohnnyCliService $johnny): int
    {
        $lines = $log->collect($johnny->listAllBucketNamesFromGarage(), now());
        $metrics->rollupAndPrune(now());

        $this->line($lines === null
            ? 'The S3 access log ('.S3AccessLog::path().') cannot be read: only sizes are charted.'
            : "{$lines} calls counted.");

        return self::SUCCESS;
    }
}
