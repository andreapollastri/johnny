<?php

namespace App\Operations;

use App\Audit\Audit;
use App\Jobs\RunOperation;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Models\User;
use App\Services\JohnnyCliService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

/**
 * Long work on the objects of a bucket, done by the queue workers: starting it, stopping it, and
 * putting it back on the queue when a worker is lost.
 */
class Operations
{
    /** Finished operations stay in the list this long. */
    public const int KEEP_DAYS = 30;

    /** An operation waiting this long with an empty queue lost its job. */
    private const int ORPHAN_SECONDS = 60;

    /**
     * Delete every object of a bucket. One at a time per bucket: asking again returns the one under way.
     *
     * @throws Failure when the bucket is protected or a mirror
     */
    public function emptyBucket(string $bucket, ?User $user, bool $dispatch = true): Operation
    {
        self::refuseUnlessEmptiable($bucket);

        return Cache::lock('johnny.operations.empty.'.$bucket, 10)->block(5, function () use ($bucket, $user, $dispatch): Operation {
            $active = Operation::query()->active()->where('type', Operation::EMPTY)->where('bucket', $bucket)->whereNull('cancel_requested_at')->first();

            // What is uploaded from now on stays.
            return $active ?? $this->start(Operation::EMPTY, $bucket, ['before' => now()->getTimestamp()], $user, $dispatch);
        });
    }

    /** Empty a mirror and delete its bucket. Asking again returns the one under way. */
    public function deleteMirror(BucketMirror $mirror, ?User $user): Operation
    {
        $bucket = $mirror->mirror_bucket;

        return Cache::lock('johnny.operations.mirror.'.$bucket, 10)->block(5, function () use ($mirror, $bucket, $user): Operation {
            $active = Operation::query()->active()->where('type', Operation::MIRROR)->where('bucket', $bucket)->whereNull('cancel_requested_at')->first();

            return $active ?? $this->start(Operation::MIRROR, $bucket, ['of' => $mirror->bucket], $user);
        });
    }

    /**
     * @param  list<string>  $folders  prefixes, each with everything inside it
     * @param  list<string>  $keys
     */
    public function delete(string $bucket, string $prefix, array $folders, array $keys, ?User $user): Operation
    {
        return $this->start(Operation::DELETE, $bucket, [
            'prefix' => $prefix, 'folders' => $folders, 'keys' => $keys, 'before' => now()->getTimestamp(),
        ], $user);
    }

    /**
     * Prepare a ZIP of a folder (or of the names in it that start with `$search`), or of a selection.
     *
     * @param  list<string>  $folders
     * @param  list<string>  $keys
     */
    public function zip(string $bucket, string $prefix, string $search, array $folders, array $keys, ?User $user): Operation
    {
        $payload = ['prefix' => $prefix, 'q' => $search, 'folders' => $folders, 'keys' => $keys];

        // A second click does not make the same ZIP twice.
        $same = Operation::query()->active()->where('type', Operation::ZIP)->where('bucket', $bucket)
            ->where('user_id', $user?->getKey())->whereNull('cancel_requested_at')->get()
            ->first(fn (Operation $operation) => $operation->payload == $payload);

        return $same ?? $this->start(Operation::ZIP, $bucket, $payload, $user);
    }

    /**
     * Extract an uploaded ZIP into a folder. The file is moved: the operation owns it from now on.
     *
     * @param  array{entries: int, bytes: int}  $contents  as ZipContents read them
     */
    public function extract(string $bucket, string $prefix, string $name, string $path, array $contents, ?User $user): Operation
    {
        $operation = $this->create(Operation::EXTRACT, $bucket, ['prefix' => $prefix, 'name' => $name], $user);
        $operation->update(['items_total' => $contents['entries'], 'bytes_total' => $contents['bytes']]);

        File::ensureDirectoryExists($operation->directory(), 0750);
        if (! File::move($path, $operation->archivePath())) {
            $operation->delete();

            throw new Failure('The ZIP could not be kept on the server. Check the disk space.');
        }

        $this->dispatch($operation);

        return $operation->refresh();
    }

    /** Stop it: at once when it is waiting, at its next step (a couple of seconds) when it runs. */
    public function cancel(Operation $operation): void
    {
        Operation::query()->whereKey($operation->id)->active()->whereNull('cancel_requested_at')->update(['cancel_requested_at' => now()]);

        // Waiting, and never started: nobody else will write the end of it.
        $stopped = Operation::query()->whereKey($operation->id)->where('status', Operation::QUEUED)->whereNull('started_at')
            ->update(['status' => Operation::CANCELLED, 'finished_at' => now(), 'message' => 'Cancelled before it started.']);
        if ($stopped > 0) {
            File::deleteDirectory($operation->directory());
        }

        $operation->refresh();
    }

    /** Start it again: what was already done is not done twice. */
    public function retry(Operation $operation): bool
    {
        if (! $operation->canRetry()) {
            return false;
        }

        $values = [
            'status' => Operation::QUEUED, 'message' => null, 'attempts' => 0, 'queued_at' => now(),
            'cancel_requested_at' => null, 'finished_at' => null, 'dismissed_at' => null, 'expires_at' => null,
        ];
        // An emptied bucket is emptied of what is there now, not of what was there the first time.
        if ($operation->type === Operation::EMPTY) {
            self::refuseUnlessEmptiable($operation->bucket);
            $values['payload'] = json_encode(['before' => now()->getTimestamp()] + $operation->payload);
        }

        $again = Operation::query()->whereKey($operation->id)->whereIn('status', [Operation::FAILED, Operation::CANCELLED])->update($values);
        if ($again > 0) {
            $this->dispatch($operation);
        }
        $operation->refresh();

        return $again > 0;
    }

    public function dispatch(Operation $operation, int $delay = 0): void
    {
        $job = new RunOperation($operation->id);
        dispatch($delay > 0 ? $job->delay($delay) : $job);
    }

    /**
     * Operations whose worker died without a word go back to the queue, and so do those whose job
     * is gone. Returns how many.
     */
    public function recover(): int
    {
        $recovered = 0;

        foreach (Operation::query()->where('status', Operation::RUNNING)->where('heartbeat_at', '<', now()->subSeconds(Operation::STALE_AFTER_SECONDS))->get() as $operation) {
            $lost = Operation::query()->whereKey($operation->id)->where('lease', $operation->lease)->where('status', Operation::RUNNING)
                ->update(['status' => Operation::QUEUED, 'lease' => null, 'queued_at' => now(), 'attempts' => $operation->attempts + 1]);
            if ($lost > 0) {
                $this->dispatch($operation);
                $recovered++;
            }
        }

        $waiting = Operation::query()->where('status', Operation::QUEUED)->where('queued_at', '<', now()->subSeconds(self::ORPHAN_SECONDS))->get();
        if ($waiting->isNotEmpty() && $this->queueIsEmpty()) {
            foreach ($waiting as $operation) {
                $operation->update(['queued_at' => now()]);
                $this->dispatch($operation);
                $recovered++;
            }
        }

        return $recovered;
    }

    /** ZIPs nobody came for, uploads that failed long ago, and old entries of the list. */
    public function prune(): void
    {
        Operation::query()->whereNotNull('expires_at')->where('expires_at', '<', now())->get()->each(function (Operation $operation): void {
            File::deleteDirectory($operation->directory());
            $operation->update(['expires_at' => null]);
        });

        Operation::query()->whereNotNull('finished_at')->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))
            ->whereNotIn('id', $this->unfinishedMirrors()->select('id'))->get()->each->delete();
    }

    /**
     * Mirrors whose deletion failed or was stopped, and are still there: the entry stays in the list,
     * since "Try again" is the way to finish. Nothing starts them again by itself.
     *
     * @return Builder<Operation>
     */
    public function unfinishedMirrors(): Builder
    {
        return Operation::query()->where('type', Operation::MIRROR)->whereIn('status', [Operation::FAILED, Operation::CANCELLED])
            ->whereIn('bucket', BucketMirror::query()->where('status', BucketMirror::REMOVING)->select('mirror_bucket'));
    }

    /** The bucket is gone: so are the copies of its files waiting to be downloaded. */
    public function bucketDeleted(string $bucket): void
    {
        Operation::query()->where('bucket', $bucket)->whereNotNull('finished_at')->get()->each->delete();
    }

    /** @param array<string, mixed> $payload */
    private function start(string $type, string $bucket, array $payload, ?User $user, bool $dispatch = true): Operation
    {
        $operation = $this->create($type, $bucket, $payload, $user);
        if ($dispatch) {
            $this->dispatch($operation);
        }

        return $operation->refresh();
    }

    /** @param array<string, mixed> $payload */
    private function create(string $type, string $bucket, array $payload, ?User $user): Operation
    {
        $operation = Operation::query()->create([
            'type' => $type, 'bucket' => $bucket, 'user_id' => $user?->getKey(), 'payload' => $payload,
            'status' => Operation::QUEUED, 'queued_at' => now(),
        ]);
        Audit::action("operations.{$type}", null, ['bucket' => $bucket, 'operation' => $operation->id] + array_filter([
            'prefix' => $payload['prefix'] ?? '',
            'q' => $payload['q'] ?? '',
            'name' => $payload['name'] ?? '',
            'folders' => array_slice($payload['folders'] ?? [], 0, 20),
            'keys' => array_slice($payload['keys'] ?? [], 0, 20),
        ]), $user);

        return $operation;
    }

    private function queueIsEmpty(): bool
    {
        return Queue::connection((string) config('services.johnny.operations.connection'))->pendingSize() === 0;
    }

    /** @throws Failure */
    public static function refuseUnlessEmptiable(string $bucket): void
    {
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{1,254}\z/', $bucket)
            || in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true)
            || BucketMirror::query()->where('mirror_bucket', $bucket)->exists()) {
            throw new Failure('Only regular, unprotected buckets can be emptied.');
        }
    }
}
