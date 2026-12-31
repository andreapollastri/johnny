<?php

namespace App\Jobs;

use App\Operations\OperationRunner;
use Illuminate\Contracts\Queue\Interruptible;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One operation on the `operations` queue. The state is in its row: a job delivered twice, or late,
 * finds the operation taken or finished and does nothing.
 */
class RunOperation implements Interruptible, ShouldQueue
{
    use Queueable;

    /** The runner counts the attempts; the queue only delivers. */
    public int $tries = 0;

    public int $timeout = 0;

    public int $backoff = 30;

    private ?OperationRunner $runner = null;

    public function __construct(public readonly int $operationId)
    {
        $this->onConnection((string) config('services.johnny.operations.connection'));
    }

    public function handle(OperationRunner $runner): void
    {
        $this->runner = $runner;
        $runner->run($this->operationId);
    }

    /** The worker was told to stop: the operation goes back to the queue and the next worker goes on. */
    public function interrupted(int $signal): void
    {
        $this->runner?->interrupt();
    }
}
