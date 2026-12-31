<?php

namespace App\Console\Commands;

use App\Models\Operation;
use App\Operations\Failure;
use App\Operations\OperationRunner;
use App\Operations\Operations;
use Illuminate\Console\Command;

class EmptyBucket extends Command
{
    protected $signature = 'johnny:bucket-empty {bucket} {--force : Skip the bucket name prompt}';

    protected $description = 'Permanently delete all objects and folders while keeping the bucket';

    public function handle(Operations $operations, OperationRunner $runner): int
    {
        $bucket = $this->argument('bucket');
        if (! $this->option('force') && $this->ask("Type {$bucket} to permanently delete all its objects") !== $bucket) {
            $this->error('Bucket name did not match. Nothing was deleted.');

            return self::FAILURE;
        }

        // The same operation as in the panel, visible there while it runs, but done by this command.
        try {
            $operation = $operations->emptyBucket($bucket, null, dispatch: false);
        } catch (Failure $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->trap(fn () => [SIGINT, SIGTERM], fn () => $operations->cancel($operation));
        if ($operation->wasRecentlyCreated || $operation->status === Operation::QUEUED) {
            $runner->run($operation->id);
        }

        return $this->report($operation->refresh());
    }

    private function report(Operation $operation): int
    {
        if ($operation->status === Operation::COMPLETED) {
            $this->info("Bucket {$operation->bucket} is empty. {$operation->message}");

            return self::SUCCESS;
        }

        if ($operation->isActive()) {
            $this->warn('The panel is emptying this bucket in the background: follow it in Operations. '.$operation->message);

            return self::SUCCESS;
        }

        $this->error('Stopped. Check the bucket before retrying. '.$operation->message);

        return self::FAILURE;
    }
}
