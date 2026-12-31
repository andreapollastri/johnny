<?php

namespace App\Operations\Tasks;

use App\Activity\PanelDeletes;
use App\Models\Operation;
use App\Models\PublicBucket;
use App\Operations\Operations;
use App\Operations\Progress;
use App\Operations\Task;
use App\Public\PublicBuckets;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use Illuminate\Support\Str;

/**
 * Every object of a bucket, the folder markers and the uploads never finished. The bucket, its keys
 * and its settings stay.
 */
class EmptyBucket implements Task
{
    public function __construct(private GarageS3 $garage, private JohnnyCliService $johnny, private PublicBuckets $publics) {}

    public function run(Operation $operation, Progress $progress): string
    {
        // It may have become a mirror while the operation was waiting.
        Operations::refuseUnlessEmptiable($operation->bucket);

        $garage = $this->garage->internal();
        $before = (int) $operation->payload['before'];

        // Garage's own counter: how much there is, without listing it. Only for the progress bar.
        $objects = rescue(fn () => $this->johnny->bucketUsage($operation->bucket)['objects'], null, false);
        $progress->totals($objects === null ? null : $operation->items_done + $objects, itemsDone: $operation->items_done);

        // These delete calls are wanted: the alerts on bursts of them leave them out.
        $calls = new PanelDeletes($garage);
        $progress->onSave($calls->record(...));

        try {
            $newer = Sweep::clear($garage, $operation->bucket, '', $before, $progress);
            $uploads = $garage->abortUploads($operation->bucket, $before);
        } finally {
            $calls->record(all: true);
            // A public bucket would go on serving from its cache what is no longer there.
            if ($operation->items_done > 0 && PublicBucket::query()->where('bucket', $operation->bucket)->exists()) {
                $this->publics->purge($operation->bucket);
            }
        }

        $message = $operation->items_done === 0
            ? 'There was nothing to delete.'
            : number_format($operation->items_done).' '.Str::plural('object', $operation->items_done).' deleted.';
        if ($uploads > 0) {
            $message .= ' '.number_format($uploads).' unfinished '.Str::plural('upload', $uploads).' removed.';
        }
        if ($newer > 0) {
            $message .= ' '.number_format($newer).' uploaded in the meantime '.($newer === 1 ? 'was' : 'were').' kept.';
        }

        return $message;
    }
}
