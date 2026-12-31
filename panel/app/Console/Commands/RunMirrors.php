<?php

namespace App\Console\Commands;

use App\Mirror\MirrorRunner;
use App\Models\BucketMirror;
use Illuminate\Console\Command;

/**
 * Every minute from the scheduler: run the mirrors whose rules are due. From the panel: run one
 * now (--bucket --now).
 */
class RunMirrors extends Command
{
    protected $signature = 'johnny:mirrors
        {--bucket= : Only the mirror of this bucket}
        {--now : Run it now, whatever its rules say}';

    protected $description = 'Run the bucket mirrors that are due';

    public function handle(MirrorRunner $runner): int
    {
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
}
