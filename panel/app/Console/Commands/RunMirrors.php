<?php

namespace App\Console\Commands;

use App\Audit\Audit;
use App\Mirror\MirrorRunner;
use App\Models\BucketMirror;
use App\Notify\Alert;
use App\Notify\Notifier;
use Illuminate\Console\Command;

/**
 * Every minute from the scheduler: run the mirrors whose rules are due. From the panel: run one
 * now (--bucket --now), or delete a mirror (--remove).
 */
class RunMirrors extends Command
{
    protected $signature = 'johnny:mirrors
        {--bucket= : Only the mirror of this bucket}
        {--now : Run it now, whatever its rules say}
        {--remove= : Delete the mirror of this bucket, with its copy and history}';

    protected $description = 'Run the bucket mirrors that are due';

    public function handle(MirrorRunner $runner): int
    {
        if ($bucket = $this->option('remove')) {
            return $this->remove($runner, (string) $bucket);
        }

        $mirrors = BucketMirror::query()
            ->where('status', '!=', BucketMirror::REMOVING)
            ->when($this->option('bucket'), fn ($query, $bucket) => $query->where('bucket', $bucket))
            ->orderBy('id')
            ->get();

        $status = self::SUCCESS;
        foreach ($mirrors as $mirror) {
            $due = $mirror->dueRules();

            if ($due === [] && ! $this->option('now')) {
                continue;
            }

            // The history of a run is kept as long as the longest rule that called it.
            $rules = $due !== [] ? $due : $mirror->rules;
            $keep = max(array_map(fn (array $rule) => (int) $rule['keep_days'], $rules ?: BucketMirror::DEFAULT_RULES));

            if ($due !== []) {
                $mirror->forceFill(['last_due_at' => now()])->save();
            }

            $this->line("Mirroring {$mirror->bucket} into {$mirror->mirror_bucket} (history kept {$keep} days)…");
            if (! $runner->run($mirror, $keep)) {
                $this->error($mirror->fresh()?->message ?? 'Already running.');
                $status = self::FAILURE;
            }
        }

        return $status;
    }

    private function remove(MirrorRunner $runner, string $bucket): int
    {
        $mirror = BucketMirror::query()->where('bucket', $bucket)->first();
        if ($mirror === null) {
            return self::SUCCESS;
        }

        try {
            $runner->remove($mirror);
            Audit::action('mirrors.deleted', null, ['bucket' => $bucket, 'mirror' => $mirror->mirror_bucket]);
            $this->info("The mirror of {$bucket} is deleted.");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $mirror->forceFill(['status' => BucketMirror::FAILED, 'message' => 'The mirror could not be deleted: '.$e->getMessage()])->save();
            Notifier::send(new Alert('mirror.failed', "The mirror of {$bucket} could not be deleted", $e->getMessage(), route('buckets.show', $bucket, false)));
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
