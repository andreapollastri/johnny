<?php

namespace App\Operations;

use App\Audit\Audit;
use App\Http\Controllers\DashboardController;
use App\Models\Operation;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Operations\Tasks\BuildZip;
use App\Operations\Tasks\DeleteMirror;
use App\Operations\Tasks\DeleteObjects;
use App\Operations\Tasks\EmptyBucket;
use App\Operations\Tasks\ExtractZip;
use App\Support\Format;
use Aws\Exception\AwsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs one operation from the queue to its end, and says how it went.
 */
class OperationRunner
{
    /** Tries in a row without any progress before an error is final. */
    private const int MAX_ATTEMPTS = 5;

    /** Seconds before each new try: Garage restarting takes a moment. */
    private const array RETRY_AFTER = [5, 15, 30, 60];

    private const array TASKS = [
        Operation::EMPTY => EmptyBucket::class,
        Operation::MIRROR => DeleteMirror::class,
        Operation::DELETE => DeleteObjects::class,
        Operation::ZIP => BuildZip::class,
        Operation::EXTRACT => ExtractZip::class,
    ];

    private ?Progress $progress = null;

    public function __construct(private Operations $operations) {}

    /** The worker has to stop: the operation goes back to the queue at its next step. */
    public function interrupt(): void
    {
        $this->progress?->interrupt();
    }

    public function run(int $id): void
    {
        // Taken by exactly one worker, however many times the job is delivered.
        $lease = (string) Str::uuid();
        $taken = Operation::query()->whereKey($id)->where('status', Operation::QUEUED)
            ->update(['status' => Operation::RUNNING, 'lease' => $lease, 'heartbeat_at' => now()]);
        $operation = $taken > 0 ? Operation::query()->find($id) : null;
        if ($operation === null) {
            return;
        }

        $this->progress = $progress = new Progress($operation, $lease);
        $itemsBefore = $operation->items_done;

        try {
            if ($operation->attempts >= self::MAX_ATTEMPTS) {
                throw new Failure('Its worker stopped several times without a word. Look at /var/log/johnny-worker.log.');
            }
            if ($operation->started_at === null) {
                $progress->write(['started_at' => now()]);
                $this->started($operation);
            }
            // Asked to stop while it was waiting to go on.
            if ($operation->cancel_requested_at !== null) {
                throw new Cancelled;
            }

            $message = app(self::TASKS[$operation->type])->run($operation, $progress);
            $this->finish($progress, Operation::COMPLETED, $message);
        } catch (Cancelled) {
            $this->finish($progress, Operation::CANCELLED, $this->stoppedAt($operation));
        } catch (Interrupted $e) {
            if (! $e->lost) {
                $this->requeue($progress, $operation->attempts, 0);
            }
        } catch (Throwable $e) {
            $this->failed($progress, $e, $itemsBefore);
        } finally {
            $this->progress = null;
        }
    }

    private function failed(Progress $progress, Throwable $e, int $itemsBefore): void
    {
        $operation = $progress->operation;
        $message = $this->reason($e);

        if ($e instanceof Failure) {
            $operation->result = $e->result + ($operation->result ?? []);
        } elseif ($this->isWorthRetrying($e)) {
            // One more try, or the first again when it went further than the last time.
            $attempts = $operation->items_done > $itemsBefore ? 1 : $operation->attempts + 1;
            if ($attempts < self::MAX_ATTEMPTS) {
                Log::warning("Operation {$operation->id} ({$operation->title()}) will be tried again: {$e->getMessage()}");
                $this->requeue($progress, $attempts, self::RETRY_AFTER[$attempts - 1], 'Trying again: '.$message);

                return;
            }
        }

        if (! $e instanceof Failure) {
            Log::error("Operation {$operation->id} ({$operation->title()}) failed.", ['exception' => $e]);
        }
        $this->finish($progress, Operation::FAILED, $message);
    }

    /** What went wrong, for the person who asked: the whole error is in the log. */
    private function reason(Throwable $e): string
    {
        $message = trim($e->getMessage()) ?: $e::class;
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException) {
                $said = trim((string) $cause->getAwsErrorMessage());
                $message = $said !== '' ? "Garage answered: {$said}" : 'Garage did not answer.';
                break;
            }
        }

        return mb_strimwidth($message, 0, 1000, '…');
    }

    /** Anything but a clear "no" from Garage: it may be restarting, or the connection was cut. */
    private function isWorthRetrying(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException) {
                $status = (int) $cause->getStatusCode();

                return $status < 400 || $status >= 500 || in_array($status, [408, 429], true);
            }
        }

        return true;
    }

    private function requeue(Progress $progress, int $attempts, int $delay, ?string $message = null): void
    {
        try {
            $progress->write(['status' => Operation::QUEUED, 'lease' => null, 'attempts' => $attempts, 'message' => $message, 'queued_at' => now()->addSeconds($delay)]);
        } catch (Interrupted) {
            return;
        }

        $this->operations->dispatch($progress->operation, $delay);
    }

    private function finish(Progress $progress, string $status, string $message): void
    {
        $operation = $progress->operation;
        $keepsFiles = match ($operation->type) {
            Operation::ZIP => $status === Operation::COMPLETED,
            Operation::EXTRACT => $status === Operation::FAILED,
            default => false,
        };
        if (! $keepsFiles) {
            File::deleteDirectory($operation->directory());
        }

        try {
            $progress->write([
                'status' => $status, 'message' => $message, 'lease' => null, 'finished_at' => now(),
                'expires_at' => $keepsFiles ? now()->addHours(max(1, (int) config('services.johnny.operations.zip_keep_hours', 24))) : null,
            ]);
        } catch (Interrupted) {
            return; // another worker has it
        }

        if ($operation->type !== Operation::ZIP) {
            Cache::forget(DashboardController::CACHE_KEY);
        }

        // A ZIP only reads: that it was asked for is in the audit log already.
        if ($operation->type !== Operation::ZIP) {
            Audit::action("operations.{$operation->type}.{$status}", null, [
                'bucket' => $operation->bucket, 'operation' => $operation->id, 'items' => $operation->items_done,
            ], $operation->user);
        }

        $this->ended($operation);
    }

    /** Emptying a bucket is announced to everyone who follows it; the rest, only at the end. */
    private function started(Operation $operation): void
    {
        if ($operation->type !== Operation::EMPTY) {
            return;
        }

        $by = $operation->user?->name;
        Notifier::send(new Alert(
            'bucket.emptying',
            "Emptying {$operation->bucket}",
            'Every object in it is being deleted'.($by ? ", as asked by {$by}" : ', as asked from the command line').'. A message follows when it ends.',
            $this->bucketUrl($operation->bucket),
            ['bucket' => $operation->bucket, 'operation' => $operation->id],
            $operation->bucket,
        ));
    }

    private function ended(Operation $operation): void
    {
        $context = ['bucket' => $operation->bucket, 'operation' => $operation->id, 'status' => $operation->status, 'items' => $operation->items_done];

        if ($operation->type === Operation::EMPTY && $operation->status !== Operation::FAILED) {
            $done = $operation->status === Operation::COMPLETED;
            Notifier::send(new Alert(
                'bucket.emptied',
                $done ? "{$operation->bucket} was emptied" : "Emptying {$operation->bucket} was stopped",
                $operation->message.($done ? ' It took '.Format::duration($operation->started_at->diffInSeconds($operation->finished_at, true)).'.' : ''),
                $this->bucketUrl($operation->bucket),
                $context,
                $operation->bucket,
            ));
        } elseif ($operation->status === Operation::FAILED) {
            // An emptying concerns whoever follows the bucket, a mirror every admin; the rest, who asked.
            $everyone = in_array($operation->type, [Operation::EMPTY, Operation::MIRROR], true) || $operation->user_id === null;
            Notifier::send(new Alert(
                'operation.failed', "Failed: {$operation->title()}", (string) $operation->message,
                route('operations.index', [], false), $context,
                $everyone ? $operation->bucket : null, $everyone ? null : $operation->user_id,
            ));
        } elseif ($operation->status === Operation::COMPLETED) {
            Notifier::send(new Alert(
                'operation.completed',
                $operation->type === Operation::ZIP ? "Ready: {$operation->title()}" : "Done: {$operation->title()}",
                (string) $operation->message,
                in_array($operation->type, [Operation::ZIP, Operation::MIRROR], true)
                    ? route('operations.index', [], false)
                    : route('buckets.show', array_filter(['bucket' => $operation->bucket, 'prefix' => $operation->payload['prefix'] ?? '']), false),
                $context, null, $operation->user_id,
            ));
        }
    }

    private function stoppedAt(Operation $operation): string
    {
        return $operation->items_done === 0 ? 'Stopped before anything was done.' : match ($operation->type) {
            Operation::ZIP => 'Stopped.',
            Operation::MIRROR => 'Stopped: '.number_format($operation->items_done).' '.Str::plural('object', $operation->items_done).' already deleted. The others are still in it, to be read only.',
            Operation::EXTRACT => 'Stopped: '.number_format($operation->items_done).' '.Str::plural('file', $operation->items_done).' already extracted stay in the bucket.',
            default => 'Stopped: '.number_format($operation->items_done).' '.Str::plural('object', $operation->items_done).' already deleted.',
        };
    }

    private function bucketUrl(string $bucket): string
    {
        return route('buckets.show', $bucket, false);
    }
}
