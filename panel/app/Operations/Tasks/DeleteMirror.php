<?php

namespace App\Operations\Tasks;

use App\Activity\PanelDeletes;
use App\Mirror\MirrorKey;
use App\Mirror\MirrorRunner;
use App\Mirror\Mirrors;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Operations\Cancelled;
use App\Operations\Interrupted;
use App\Operations\Progress;
use App\Operations\Task;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A mirror to its end: the copy, the history, the bucket. With the mirror key, the only one that can
 * write there.
 */
class DeleteMirror implements Task
{
    public function __construct(private GarageS3 $garage, private JohnnyCliService $johnny, private MirrorKey $key, private MirrorRunner $runner, private Mirrors $mirrors) {}

    public function run(Operation $operation, Progress $progress): string
    {
        // Not one of the same name turned on since: an old "Try again" must not touch it.
        $mirror = BucketMirror::query()->where('mirror_bucket', $operation->bucket)->where('created_at', '<=', $operation->created_at)->first();
        // From here on no run of the mirror starts; one under way stops by itself.
        $mirror?->forceFill(['status' => BucketMirror::REMOVING, 'message' => null])->save();
        while ($mirror !== null && $this->runner->isCopying($mirror)) {
            $progress->tick();
            Sleep::for(500)->milliseconds();
        }

        if ($mirror === null) {
            return 'It was gone already.';
        }
        if ($this->johnny->bucketIsGone($operation->bucket)) {
            $this->mirrors->deleted($mirror, $operation->user);

            return $operation->items_done === 0 ? 'It was gone already.' : $this->summary($operation);
        }

        $credentials = $this->key->credentials();
        // The key may be newer than the mirror: the first one was lost.
        $this->done($this->johnny->bucketAllow($operation->bucket, $credentials['id'], true, true, true), 'The mirror key could not be given access.');
        $garage = $this->garage->internal($credentials);

        $objects = rescue(fn () => $this->johnny->bucketUsage($operation->bucket)['objects'], null, false);
        $progress->totals($objects === null ? null : $operation->items_done + $objects, itemsDone: $operation->items_done);

        // These delete calls are wanted: the alerts on bursts of them leave them out.
        $calls = new PanelDeletes($garage);
        $progress->onSave($calls->record(...));
        try {
            Sweep::clear($garage, $operation->bucket, '', PHP_INT_MAX, $progress);
            $garage->abortUploads($operation->bucket, PHP_INT_MAX);
            $this->done($this->johnny->deleteBucket($operation->bucket), 'The bucket could not be deleted.');
        } catch (Cancelled|Interrupted $e) {
            throw $e;
        } catch (RuntimeException $e) {
            // Somebody else was faster, such as the version before this one, still at it during the update.
            if (! $this->johnny->bucketIsGone($operation->bucket)) {
                throw $e;
            }
        } finally {
            $calls->record(all: true);
        }

        $this->mirrors->deleted($mirror, $operation->user);

        return $this->summary($operation);
    }

    private function done(ProcessResult $result, string $otherwise): void
    {
        if (! $result->successful()) {
            throw new RuntimeException($this->johnny->errorDetail($result, $otherwise));
        }
    }

    private function summary(Operation $operation): string
    {
        if ($operation->items_done === 0) {
            return 'It was empty: only the bucket had to be deleted.';
        }

        return number_format($operation->items_done).' '.Str::plural('object', $operation->items_done).' deleted, history included, and the bucket with them.';
    }
}
