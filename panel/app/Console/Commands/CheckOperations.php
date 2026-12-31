<?php

namespace App\Console\Commands;

use App\Mirror\Mirrors;
use App\Operations\Operations;
use Illuminate\Console\Command;

class CheckOperations extends Command
{
    protected $signature = 'johnny:operations:check';

    protected $description = 'Put back on the queue the operations whose worker was lost, and delete the ZIPs nobody came for';

    public function handle(Operations $operations, Mirrors $mirrors): int
    {
        $recovered = $operations->recover() + $mirrors->resumeRemovals();
        if ($recovered > 0) {
            $this->info("{$recovered} operation(s) put back on the queue.");
        }

        $operations->prune();

        return self::SUCCESS;
    }
}
