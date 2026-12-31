<?php

namespace App\Mirror;

use App\Activity\ActivitySettings;
use App\Audit\Audit;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use App\Services\Transfers\RcloneProgress;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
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

    /** Seconds between two looks at a run under way, and without one before it counts as dead. */
    private const int LOOK_EVERY = 5;

    /** The same while files are copied, and somebody may be watching. */
    private const int LOOK_EVERY_COPYING = 2;

    /** The newest history folders written with the stats, for the page to open. */
    private const int LATEST = 5;

    private const int SILENCE_SECONDS = 120;

    private ?BucketMirror $running = null;

    public function __construct(
        private JohnnyCliService $johnny,
        private MirrorKey $key,
    ) {}

    /**
     * Run a mirror now. `$keepDays` is how long the history of this run is kept.
     */
    public function run(BucketMirror $mirror, int $keepDays): bool
    {
        $lock = Cache::lock(self::lockName($mirror), 86400);
        if (! $lock->get()) {
            return false; // already running
        }

        try {
            if (! $this->record($mirror, ['status' => BucketMirror::RUNNING, 'started_at' => now(), 'heartbeat_at' => now(), 'message' => null, 'progress' => ['step' => MirrorProgress::PREPARING]])) {
                return false; // being deleted
            }
            $this->running = $mirror;
            $stats = $this->sync($mirror, $keepDays);

            $this->record($mirror, [
                'status' => BucketMirror::OK,
                'finished_at' => now(),
                'heartbeat_at' => now(),
                'stats' => $stats,
                'progress' => null,
                'message' => $this->summary($stats, $mirror->isFrozen()),
            ]);

            Notifier::clear('mirror.failed.'.$mirror->id);

            return true;
        } catch (\Throwable $e) {
            if (! $this->record($mirror, ['status' => BucketMirror::FAILED, 'finished_at' => now(), 'progress' => null, 'message' => mb_substr($e->getMessage(), 0, 2000)])) {
                return false; // stopped, because the mirror is being deleted
            }

            Notifier::once('mirror.failed.'.$mirror->id, 6 * 3600, new Alert(
                'mirror.failed',
                "The mirror of {$mirror->bucket} failed",
                mb_substr($e->getMessage(), 0, 500),
                route('buckets.show', $mirror->bucket, false),
            ));

            return false;
        } finally {
            $this->running = null;
            $lock->release();
        }
    }

    /**
     * @return array<string, int|float|string|list<string>>
     */
    private function sync(BucketMirror $mirror, int $keepDays): array
    {
        $this->prepare($mirror);

        $source = 'J:'.$mirror->bucket;
        $current = 'J:'.$mirror->mirror_bucket.'/'.self::CURRENT;

        // What the run will do, before doing it.
        $this->goOn(['progress' => ['step' => MirrorProgress::COMPARING]]);
        $listedAt = now();
        $from = $this->listing($source);
        $to = $this->listing($current);
        $deleted = count(array_diff_key($to, $from));
        $overwritten = array_filter(array_intersect_key($from, $to), fn (string $file, string $path) => $file !== $to[$path], ARRAY_FILTER_USE_BOTH);
        $new = array_diff_key($from, $to);
        $changed = count($overwritten);
        $added = count($new);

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

        $progress = new RcloneProgress;
        $result = $this->rclone(
            ['sync', $source, $current, '--backup-dir', $history, '--s3-no-check-bucket', '--fast-list', '--retries', '3', '--use-json-log', '--stats', '2s', '--stats-log-level', 'NOTICE'],
            $progress,
            ['step' => MirrorProgress::COPYING, 'files_total' => $added + $changed, 'bytes_total' => self::size($new) + self::size($overwritten), 'deleted' => $deleted],
        );
        if (! $result->successful()) {
            throw new RuntimeException('rclone sync: '.mb_substr($progress->lastError ?? $this->errorOf($result), 0, 1000));
        }

        // Accounted for: from the next run, a deletion is again just a deletion.
        Operation::query()->whereKey($emptied->filter(fn (Operation $operation) => $operation->finished_at?->lt($listedAt) ?? false)->modelKeys())
            ->update(['mirrored_at' => now()]);
        $this->goOn(['progress' => ['step' => MirrorProgress::EXPIRING]]);
        $pruned = $mirror->isFrozen() ? 0 : $this->prune($mirror);
        $folders = array_keys($this->historyFolders($mirror));
        rsort($folders);

        return [
            'files' => count($from),
            'bytes' => self::size($from),
            'added' => $added,
            'changed' => $changed,
            'deleted' => $deleted,
            'pruned' => $pruned,
            'history' => count($folders),
            'latest' => array_slice($folders, 0, self::LATEST),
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
            $folder = rtrim(trim($line), '/');
            $dates = self::datesOf($folder);
            if ($dates !== null) {
                $folders[$folder] = $dates['expires'];
            }
        }

        return $folders;
    }

    /**
     * "20261212T040000Z-keep7d" => when that run was, and when its history expires.
     *
     * @return array{at: Carbon, expires: Carbon}|null
     */
    public static function datesOf(string $folder): ?array
    {
        if (! preg_match('#^(\d{8}T\d{6}Z)-keep(\d+)d$#', $folder, $m)) {
            return null;
        }
        $at = Carbon::createFromFormat('Ymd\THis\Z', $m[1], 'UTC');

        return ['at' => $at, 'expires' => $at->copy()->addDays((int) $m[2])];
    }

    /** Whether a run is writing to the mirror now: it holds the lock, and was heard of lately. */
    public function isCopying(BucketMirror $mirror): bool
    {
        $lock = Cache::lock(self::lockName($mirror), 10);
        if ($lock->get()) {
            $lock->release();

            return false;
        }

        // A run killed with the server leaves its lock behind.
        return $mirror->refresh()->heartbeat_at?->gt(now()->subSeconds(self::SILENCE_SECONDS)) ?? false;
    }

    private static function lockName(BucketMirror $mirror): string
    {
        return 'johnny.mirror.'.$mirror->id;
    }

    /**
     * Write how the run goes, unless the mirror is being deleted meanwhile (or is gone).
     *
     * @param  array<string, mixed>  $values
     */
    private function record(BucketMirror $mirror, array $values): bool
    {
        $mirror->forceFill($values);
        $written = BucketMirror::query()->whereKey($mirror->id)->where('status', '!=', BucketMirror::REMOVING);
        // MySQL counts the rows that changed: without a change, ask.
        $ok = $written->clone()->update($mirror->getDirty()) > 0 || $written->exists();
        $mirror->syncOriginal();

        return $ok;
    }

    /**
     * The bytes of a listing.
     *
     * @param  array<string, string>  $files
     */
    private static function size(array $files): int
    {
        return (int) array_sum(array_map(fn (string $file) => (int) explode('|', $file)[0], $files));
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
     * @param  ?RcloneProgress  $progress  reads rclone's own log, for a run somebody may be watching
     * @param  array<string, int|string>  $doing  what is written with it on the row
     */
    private function rclone(array $args, ?RcloneProgress $progress = null, array $doing = []): ProcessResult
    {
        $report = fn (): array => $progress === null ? [] : ['progress' => [...$doing, 'files' => $progress->transfers, 'bytes' => $progress->bytes]];
        $this->goOn($report());
        $credentials = $this->key->credentials();
        $prefix = 'RCLONE_CONFIG_J_';

        $process = Process::forever()->env([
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
        ])->start([(string) config('services.johnny.transfers.rclone', 'rclone'), ...$args]);

        $read = 0;
        $follow = function (string $log) use ($progress, &$read): void {
            $progress?->feed(substr($log, $read));
            $read = strlen($log);
        };
        $lookEvery = $progress === null ? self::LOOK_EVERY : self::LOOK_EVERY_COPYING;
        $lookedAt = microtime(true);
        while ($process->running()) {
            // A long listing is read as fast as it comes.
            Sleep::for($process->latestOutput() === '' ? 100 : 1)->milliseconds();
            if (microtime(true) - $lookedAt >= $lookEvery) {
                $lookedAt = microtime(true);
                $follow($process->errorOutput());
                try {
                    $this->goOn($report());
                } catch (RuntimeException $e) {
                    $process->signal(SIGTERM);
                    $process->wait();
                    throw $e;
                }
            }
        }

        $result = $process->wait();
        $follow($result->errorOutput());
        $progress?->finish();

        return $result;
    }

    /**
     * The run is alive; it ends here when the mirror is being deleted meanwhile.
     *
     * @param  array<string, mixed>  $more
     */
    private function goOn(array $more = []): void
    {
        if ($this->running !== null && ! $this->record($this->running, ['heartbeat_at' => now(), ...$more])) {
            throw new RuntimeException('Stopped: the mirror is being deleted.');
        }
    }

    private function errorOf(ProcessResult $result): string
    {
        $lines = array_values(array_filter(preg_split('/\R/', trim($result->errorOutput() ?: $result->output()))));

        return mb_substr(implode(' ', array_slice($lines, -3)) ?: 'exit code '.$result->exitCode(), 0, 1000);
    }

    /**
     * What a run did: "3 new files copied, 1 file overwritten, 2 files deleted. The old versions are in the history."
     *
     * @param  array<string, int|float|string|list<string>>  $stats
     */
    private function summary(array $stats, bool $frozen): string
    {
        $count = fn (string $what, string $one, string $did) => $stats[$what] > 0
            ? number_format($stats[$what]).' '.($stats[$what] === 1 ? $one : $one.'s').' '.$did : null;
        $did = array_filter([$count('added', 'new file', 'copied'), $count('changed', 'file', 'overwritten'), $count('deleted', 'file', 'deleted')]);
        $summary = $did === [] ? 'Nothing had changed since the run before.'
            : implode(', ', $did).'.'.($stats['changed'] + $stats['deleted'] > 0 ? ' The old versions are in the history.' : '');

        return $frozen ? $summary.' The history is frozen: nothing in it expires.' : $summary;
    }
}
