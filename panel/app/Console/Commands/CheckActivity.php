<?php

namespace App\Console\Commands;

use App\Activity\ActivityMonitor;
use Illuminate\Console\Command;

class CheckActivity extends Command
{
    protected $signature = 'johnny:activity:check';

    protected $description = 'Sample the buckets and the S3 calls, and alert on mass deletions or bursts of writes';

    public function handle(ActivityMonitor $monitor): int
    {
        foreach ($monitor->check() as $alert) {
            $this->warn($alert);
        }

        return self::SUCCESS;
    }
}
