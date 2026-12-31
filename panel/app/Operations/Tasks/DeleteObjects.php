<?php

namespace App\Operations\Tasks;

use App\Models\Operation;
use App\Operations\Progress;
use App\Operations\Task;
use App\Services\GarageS3;
use Illuminate\Support\Str;

/**
 * The files and folders selected in the file browser, each folder with everything inside it.
 */
class DeleteObjects implements Task
{
    public function __construct(private GarageS3 $garage) {}

    public function run(Operation $operation, Progress $progress): string
    {
        $garage = $this->garage->internal();
        $payload = $operation->payload;

        if (! $progress->recall('keys_deleted')) {
            foreach (array_chunk($payload['keys'] ?? [], 1000) as $keys) {
                $progress->advance(Sweep::delete($garage, $operation->bucket, $keys, $progress));
            }
            $progress->remember('keys_deleted', true);
        }

        $newer = 0;
        foreach ($payload['folders'] ?? [] as $folder) {
            // A folder is never "": that would be the whole bucket.
            if ($folder !== '') {
                $newer += Sweep::clear($garage, $operation->bucket, $folder, (int) $payload['before'], $progress);
            }
        }

        return number_format($operation->items_done).' '.Str::plural('object', $operation->items_done).' deleted.'
            .($newer > 0 ? ' '.number_format($newer).' uploaded in the meantime '.($newer === 1 ? 'was' : 'were').' kept.' : '');
    }
}
