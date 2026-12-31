<?php

namespace App\Mirror;

use App\Audit\Audit;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Models\User;
use App\Operations\Operations;
use App\Services\JohnnyCliService;
use App\Support\Retention;
use App\Support\RuleSchedule;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Turning mirrors on and off, from the bucket page and from the API. Runs go to `php artisan
 * johnny:mirrors`, detached, because they take as long as the bucket is big; removals are operations
 * of the queue workers.
 */
class Mirrors
{
    public function __construct(private JohnnyCliService $johnny, private MirrorRunner $runner, private Operations $operations) {}

    /**
     * @param  list<array{every: string, at: string, day: int, keep_days: int}>  $rules
     *
     * @throws ValidationException
     */
    public function enable(string $bucket, array $rules): BucketMirror
    {
        if (BucketMirror::isMirrorBucket($bucket)) {
            throw ValidationException::withMessages(['mirror' => 'This is a mirror: a mirror is not mirrored again.']);
        }

        $blocker = $this->blocker($bucket);
        if ($blocker !== null) {
            throw ValidationException::withMessages(['mirror' => $blocker]);
        }

        $mirror = BucketMirror::query()->create([
            'bucket' => $bucket,
            'mirror_bucket' => BucketMirror::mirrorNameFor($bucket),
            'rules' => $rules,
            'status' => BucketMirror::IDLE,
            ...BucketMirror::starting(),
        ]);

        // The first copy starts now, without waiting for the first rule.
        $this->launch(['--bucket='.$bucket, '--now']);

        return $mirror;
    }

    /** Why the bucket cannot be mirrored: the mirror needs a name of its own. Null when it can. */
    public function blocker(string $bucket): ?string
    {
        $name = BucketMirror::mirrorNameFor($bucket);

        return match (true) {
            strlen($name) > 63 => "The mirror would be called {$name}, longer than the 63 characters a bucket name can have.",
            in_array($name, $this->johnny->listAllBucketNamesFromGarage(), true) => "A bucket called {$name} already exists: rename or delete it first, the mirror needs that name.",
            default => null,
        };
    }

    public function runNow(BucketMirror $mirror): void
    {
        $mirror->forceFill(BucketMirror::starting())->save();
        $this->launch(['--bucket='.$mirror->bucket, '--now']);
    }

    public function unlock(BucketMirror $mirror): void
    {
        Audit::action('mirrors.unlocked', $mirror, ['reason' => $mirror->frozen_reason]);
        $mirror->forceFill(['frozen_at' => null, 'frozen_reason' => null])->save();
    }

    /**
     * Turn the mirror off: its bucket goes, with the copy and the history. At once when it is empty;
     * otherwise it is emptied in the background, and this returns the operation to follow.
     */
    public function disable(BucketMirror $mirror, ?User $user = null): ?Operation
    {
        // No run starts from here on, and one under way stops.
        $mirror->forceFill(['status' => BucketMirror::REMOVING, 'message' => null])->save();

        // Garage refuses to delete a bucket that has files; when it does not answer, the worker asks again.
        if (! $this->runner->isCopying($mirror) && rescue(fn () => $this->johnny->deleteBucket($mirror->mirror_bucket)->successful()
            || $this->johnny->bucketIsGone($mirror->mirror_bucket), false)) {
            $this->deleted($mirror, $user);

            return null;
        }

        return $this->operations->deleteMirror($mirror, $user);
    }

    /** The bucket of the mirror is gone. */
    public function deleted(BucketMirror $mirror, ?User $user): void
    {
        $mirror->delete();
        $this->operations->bucketDeleted($mirror->mirror_bucket);
        Audit::action('mirrors.deleted', null, ['bucket' => $mirror->bucket, 'mirror' => $mirror->mirror_bucket], $user);
    }

    /**
     * After the bucket itself was deleted.
     *
     * @return ?string what happens to its mirror, when it had one
     */
    public function bucketDeleted(string $bucket, ?User $user = null): ?string
    {
        $mirror = BucketMirror::query()->where('bucket', $bucket)->first();
        if ($mirror === null) {
            return null;
        }

        Audit::action('mirrors.removed-with-bucket', $mirror);

        return $this->disable($mirror, $user) === null
            ? "Its mirror, {$mirror->mirror_bucket}, was deleted with it."
            : "Its mirror, {$mirror->mirror_bucket}, is being emptied and deleted in the background.";
    }

    /**
     * Mirrors being deleted by nobody: the process that did it before 2.6.1 died, or the operation was
     * never written. One that failed or was stopped has its operation, and waits for "Try again".
     */
    public function resumeRemovals(): int
    {
        $resumed = 0;
        foreach (BucketMirror::query()->where('status', BucketMirror::REMOVING)->where('updated_at', '<', now()->subMinute())->get() as $mirror) {
            if (Operation::query()->where('type', Operation::MIRROR)->where('bucket', $mirror->mirror_bucket)->where('created_at', '>=', $mirror->created_at)->doesntExist()) {
                $this->operations->deleteMirror($mirror, null);
                $resumed++;
            }
        }

        return $resumed;
    }

    /**
     * @param  list<string>  $options
     */
    private function launch(array $options): void
    {
        $php = (string) (config('services.johnny.transfers.php') ?: (new PhpExecutableFinder)->find(false) ?: 'php');

        Process::path(base_path())->run(['sh', '-c', sprintf(
            'nohup %s %s johnny:mirrors %s >/dev/null 2>&1 </dev/null &',
            escapeshellarg($php),
            escapeshellarg(base_path('artisan')),
            implode(' ', array_map('escapeshellarg', $options)),
        )]);
    }

    /**
     * Validation rules for the rules of a mirror, as the form and the API send them.
     *
     * @return array<string, mixed>
     */
    public static function validationRules(): array
    {
        return [
            'rules' => ['required', 'array', 'min:1', 'max:'.BucketMirror::MAX_RULES],
            ...RuleSchedule::validation('rules.*.'),
            'rules.*.keep_days' => ['required', 'integer', 'between:1,'.BucketMirror::MAX_KEEP_DAYS],
        ];
    }

    /**
     * The form sends empty rows too: keep the ones with a frequency, as the API would send them. The
     * minute of an hourly rule becomes its time, a number and a unit become days.
     *
     * @param  array<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    public static function filledRows(array $rows): array
    {
        return array_values(array_map(function (array $row): array {
            if (array_key_exists('keep', $row)) {
                $hours = Retention::hours($row['keep'], $row['unit'] ?? 'days');
                $row['keep_days'] = $hours === null ? null : (int) ceil($hours / 24);
            }

            return RuleSchedule::fromForm($row);
        }, array_filter($rows, fn ($row) => is_array($row) && filled($row['every'] ?? null))));
    }

    /**
     * @param  list<array<string, mixed>>  $rows  validated
     * @return list<array{every: string, at: string, day: int, keep_days: int}>
     */
    public static function normalize(array $rows): array
    {
        return array_map(fn (array $row) => [
            'every' => (string) $row['every'],
            'at' => (string) $row['at'],
            'day' => (int) ($row['day'] ?? 1),
            'keep_days' => (int) $row['keep_days'],
        ], $rows);
    }
}
