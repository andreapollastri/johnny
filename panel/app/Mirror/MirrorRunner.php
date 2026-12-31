<?php

namespace App\Mirror;

use App\Activity\ActivitySettings;
use App\Audit\Audit;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * One run of a mirror, with rclone and the mirror key:
 *
 *   rclone sync J:<bucket> J:<bucket>-mirror/current --backup-dir J:<bucket>-mirror/history/<time>-keep<N>d
 *
 * New and changed files are copied; what the run would delete or overwrite in current/ is moved
 * to history/ first, so nothing that reached the mirror is lost before its history expires.
 * History folders past their days are removed, unless the mirror is frozen: a run that deletes or
 * overwrites more than a quarter of the copy looks like an attack (or a mistake), so the history is
 * kept until an admin unlocks it.
 */
class MirrorRunner
{
    public const HISTORY = 'history';

    public const CURRENT = 'current';

    public function __construct(
        private JohnnyCliService $johnny,
        private MirrorKey $key,
    ) {}

    /**
     * Run a mirror now. `$keepDays` is how long the history of this run is kept.
     */
    public function run(BucketMirror $mirror, int $keepDays): bool
    {
        $lock = Cache::lock('johnny.mirror.'.$mirror->id, 86400);
        if (! $lock->get()) {
            return false; // already running
        }

        $mirror->forceFill(['status' => BucketMirror::RUNNING, 'started_at' => now(), 'heartbeat_at' => now(), 'message' => null])->save();

        try {
            $stats = $this->sync($mirror, $keepDays);

            $mirror->forceFill([
                'status' => BucketMirror::OK,
                'finished_at' => now(),
                'heartbeat_at' => now(),
                'stats' => $stats,
                'message' => $this->summary($stats, $mirror->isFrozen()),
            ])->save();

            Notifier::clear('mirror.failed.'.$mirror->id);

            return true;
        } catch (\Throwable $e) {
            $mirror->forceFill(['status' => BucketMirror::FAILED, 'finished_at' => now(), 'message' => mb_substr($e->getMessage(), 0, 2000)])->save();

            Notifier::once('mirror.failed.'.$mirror->id, 6 * 3600, new Alert(
                'mirror.failed',
                "The mirror of {$mirror->bucket} failed",
                mb_substr($e->getMessage(), 0, 500),
                route('buckets.show', $mirror->bucket, false),
            ));

            return false;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, int|float|string>
     */
    private function sync(BucketMirror $mirror, int $keepDays): array
    {
        $this->prepare($mirror);

        $source = 'J:'.$mirror->bucket;
        $current = 'J:'.$mirror->mirror_bucket.'/'.self::CURRENT;

        // What the run will do, before doing it.
        $listedAt = now();
        $from = $this->listing($source);
        $to = $this->listing($current);
        $deleted = count(array_diff_key($to, $from));
        $changed = 0;
        foreach (array_intersect_key($to, $from) as $path => $file) {
            if ($file !== $from[$path]) {
                $changed++;
            }
        }
        $added = count(array_diff_key($from, $to));

        // Files deleted by emptying the bucket from the panel were deleted on purpose: they go to the
        // history as always, but only the others can look like an attack.
        $emptied = Operation::query()->where('type', Operation::EMPTY)->where('bucket', $mirror->bucket)
            ->whereNotNull('started_at')->whereNull('mirrored_at')->get();
        $asked = $emptied->contains(fn (Operation $operation) => $operation->isActive()) ? $deleted : min($deleted, (int) $emptied->sum('items_done'));
        $unasked = $deleted - $asked;
        $touched = $unasked + $changed;

        $suspicious = count($to) > 0 && $touched > 0 && (
            (count($from) === 0)
            || (count($to) >= BucketMirror::FREEZE_MIN_FILES && $touched / count($to) > BucketMirror::FREEZE_RATIO)
        );

        if ($suspicious && ! $mirror->isFrozen()) {
            $share = (int) round($touched / count($to) * 100);
            $mirror->forceFill([
                'frozen_at' => now(),
                'frozen_reason' => "{$unasked} files deleted and {$changed} overwritten in {$mirror->bucket} ({$share}% of the copy) since the last run.",
            ])->save();
            Audit::action('mirrors.frozen', $mirror, ['deleted' => $deleted, 'overwritten' => $changed, 'files' => count($to)]);
            Notifier::send(new Alert(
                'mirror.frozen',
                "The mirror of {$mirror->bucket} is frozen",
                "{$mirror->frozen_reason} The history of the mirror is kept, nothing in it expires, until an admin unlocks it. Check the bucket before you do.",
                route('buckets.show', $mirror->bucket, false),
            ));
        }

        // Below the freeze, still a lot: an alert, the history keeps expiring.
        $settings = ActivitySettings::get();
        if (! $suspicious && $settings['enabled'] && count($to) >= BucketMirror::FREEZE_MIN_FILES && $touched / count($to) * 100 >= $settings['mirror_percent']) {
            Notifier::once('activity.mirror.'.$mirror->id, 6 * 3600, new Alert(
                'activity.deletions',
                "Many files deleted or overwritten in {$mirror->bucket}",
                sprintf('%d deleted and %d overwritten since the last mirror run, %d%% of the copy. Their previous versions are in the history of %s.', $unasked, $changed, (int) round($touched / count($to) * 100), $mirror->mirror_bucket),
                route('buckets.show', $mirror->bucket, false),
                ['deleted' => $unasked, 'overwritten' => $changed],
            ));
        }

        $stamp = now()->utc()->format('Ymd\THis\Z');
        $history = 'J:'.$mirror->mirror_bucket.'/'.self::HISTORY.'/'.$stamp.'-keep'.$keepDays.'d';

        $result = $this->rclone(['sync', $source, $current, '--backup-dir', $history, '--s3-no-check-bucket', '--fast-list', '--retries', '3', '--stats', '0']);
        if (! $result->successful()) {
            throw new RuntimeException('rclone sync: '.$this->errorOf($result));
        }

        $mirror->forceFill(['heartbeat_at' => now()])->save();
        // Accounted for: from the next run, a deletion is again just a deletion.
        Operation::query()->whereKey($emptied->filter(fn (Operation $operation) => $operation->finished_at?->lt($listedAt) ?? false)->modelKeys())
            ->update(['mirrored_at' => now()]);
        $pruned = $mirror->isFrozen() ? 0 : $this->prune($mirror);

        return [
            'files' => count($from),
            'bytes' => array_sum(array_map(fn ($file) => (int) explode('|', $file)[0], $from)),
            'added' => $added,
            'changed' => $changed,
            'deleted' => $deleted,
            'pruned' => $pruned,
            'history' => count($this->historyFolders($mirror)),
            'keep_days' => $keepDays,
        ];
    }

    /**
     * The mirror bucket exists and only the mirror key writes to it; the panel and backup keys read.
     */
    public function prepare(BucketMirror $mirror): void
    {
        $credentials = $this->key->credentials();

        if (! in_array($mirror->mirror_bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            $result = $this->johnny->createBucket($mirror->mirror_bucket);
            if (! $result->successful()) {
                throw new RuntimeException($this->johnny->errorDetail($result, "The bucket {$mirror->mirror_bucket} could not be created."));
            }
        }

        $this->johnny->bucketAllow($mirror->mirror_bucket, $credentials['id'], true, true, true);
        $this->johnny->bucketAllow($mirror->bucket, $credentials['id'], true, false, false);
        // Read only: the guard in bucketAllow takes write away from every other key.
        $this->johnny->ensureDefaultSystemKeysOnBucket($mirror->mirror_bucket);
        // No size limit on a mirror.
        $this->johnny->setBucketQuotas($mirror->mirror_bucket, null, null);
    }

    /**
     * Remove history folders whose days are over. Returns how many went.
     */
    public function prune(BucketMirror $mirror): int
    {
        $pruned = 0;

        foreach ($this->historyFolders($mirror) as $folder => $expires) {
            if ($expires->isPast()) {
                $result = $this->rclone(['purge', 'J:'.$mirror->mirror_bucket.'/'.self::HISTORY.'/'.$folder]);
                $pruned += $result->successful() ? 1 : 0;
            }
        }

        return $pruned;
    }

    /**
     * History folders => when each one expires.
     *
     * @return array<string, Carbon>
     */
    public function historyFolders(BucketMirror $mirror): array
    {
        $result = $this->rclone(['lsf', '--dirs-only', 'J:'.$mirror->mirror_bucket.'/'.self::HISTORY]);
        if (! $result->successful()) {
            return [];
        }

        $folders = [];
        foreach (preg_split('/\R/', trim($result->output())) as $line) {
            if (preg_match('#^((\d{8}T\d{6}Z)-keep(\d+)d)/?$#', trim($line), $m)) {
                $folders[$m[1]] = Carbon::createFromFormat('Ymd\THis\Z', $m[2], 'UTC')->addDays((int) $m[3]);
            }
        }

        return $folders;
    }

    /**
     * Empty the mirror bucket and delete it: when the mirror is turned off, or its bucket deleted.
     */
    public function remove(BucketMirror $mirror): void
    {
        $this->key->credentials();

        if (in_array($mirror->mirror_bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            $purge = $this->rclone(['purge', 'J:'.$mirror->mirror_bucket]);
            // purge also removes the bucket; when it could not, delete it from the CLI.
            if (in_array($mirror->mirror_bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
                $result = $this->johnny->deleteBucket($mirror->mirror_bucket);
                if (! $result->successful()) {
                    throw new RuntimeException($purge->successful()
                        ? $this->johnny->errorDetail($result, "The bucket {$mirror->mirror_bucket} could not be deleted.")
                        : 'rclone purge: '.$this->errorOf($purge));
                }
            }
        }

        $mirror->delete();
    }

    /**
     * path => "size|modtime" of every file under a remote path.
     *
     * @return array<string, string>
     */
    private function listing(string $path): array
    {
        $result = $this->rclone(['lsjson', '-R', '--files-only', '--no-mimetype', '--fast-list', $path]);

        if (! $result->successful()) {
            // A new mirror has no current/ yet.
            if (str_contains($result->errorOutput(), 'directory not found')) {
                return [];
            }
            throw new RuntimeException('rclone lsjson: '.$this->errorOf($result));
        }

        $files = [];
        foreach (json_decode($result->output(), true) ?: [] as $file) {
            $files[(string) $file['Path']] = ((int) ($file['Size'] ?? 0)).'|'.substr((string) ($file['ModTime'] ?? ''), 0, 19);
        }

        return $files;
    }

    /**
     * @param  list<string>  $args
     */
    private function rclone(array $args): ProcessResult
    {
        $credentials = $this->key->credentials();
        $prefix = 'RCLONE_CONFIG_J_';

        return Process::forever()->env([
            $prefix.'TYPE' => 's3',
            $prefix.'PROVIDER' => 'Other',
            $prefix.'ENV_AUTH' => 'false',
            $prefix.'ACCESS_KEY_ID' => $credentials['id'],
            $prefix.'SECRET_ACCESS_KEY' => $credentials['secret'],
            $prefix.'ENDPOINT' => (string) (config('services.garage.internal_endpoint') ?: config('services.garage.endpoint')),
            $prefix.'REGION' => (string) config('services.garage.region', 'johnny'),
            $prefix.'FORCE_PATH_STYLE' => 'true',
            // Nothing of the environment's own AWS settings: a CA bundle there breaks rclone's S3.
            'AWS_CA_BUNDLE' => false,
            'AWS_PROFILE' => false,
            'AWS_ACCESS_KEY_ID' => false,
            'AWS_SECRET_ACCESS_KEY' => false,
            'AWS_SESSION_TOKEN' => false,
        ])->run([(string) config('services.johnny.transfers.rclone', 'rclone'), ...$args]);
    }

    private function errorOf(ProcessResult $result): string
    {
        $lines = array_values(array_filter(preg_split('/\R/', trim($result->errorOutput() ?: $result->output()))));

        return mb_substr(implode(' ', array_slice($lines, -3)) ?: 'exit code '.$result->exitCode(), 0, 1000);
    }

    /**
     * @param  array<string, int|float|string>  $stats
     */
    private function summary(array $stats, bool $frozen): string
    {
        $summary = sprintf(
            '%d files copied, %d updated, %d deleted (their old versions are in the history).',
            $stats['added'], $stats['changed'], $stats['deleted'],
        );

        return $frozen ? $summary.' The history is frozen: nothing in it expires.' : $summary;
    }
}
