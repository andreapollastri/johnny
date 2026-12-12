<?php

namespace App\Mirror;

use App\Audit\Audit;
use App\Models\BucketMirror;
use App\Services\JohnnyCliService;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Turning mirrors on and off, from the bucket page and from the API. Runs and removals go to
 * `php artisan johnny:mirrors`, detached, because they take as long as the bucket is big.
 */
class Mirrors
{
    public function __construct(private JohnnyCliService $johnny) {}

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

        $name = BucketMirror::mirrorNameFor($bucket);
        if (strlen($name) > 63) {
            throw ValidationException::withMessages(['mirror' => "The mirror would be called {$name}, longer than the 63 characters a bucket name can have."]);
        }
        if (in_array($name, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            throw ValidationException::withMessages(['mirror' => "A bucket called {$name} already exists: rename or delete it first, the mirror needs that name."]);
        }

        $mirror = BucketMirror::query()->create([
            'bucket' => $bucket,
            'mirror_bucket' => $name,
            'rules' => $rules,
            'status' => BucketMirror::IDLE,
        ]);

        // The first copy starts now, without waiting for the first rule.
        $this->launch(['--bucket='.$bucket, '--now']);

        return $mirror;
    }

    public function runNow(BucketMirror $mirror): void
    {
        $this->launch(['--bucket='.$mirror->bucket, '--now']);
    }

    public function unlock(BucketMirror $mirror): void
    {
        Audit::action('mirrors.unlocked', $mirror, ['reason' => $mirror->frozen_reason]);
        $mirror->forceFill(['frozen_at' => null, 'frozen_reason' => null])->save();
    }

    /**
     * Turn the mirror off: its bucket, current copy and history are deleted, in the background.
     */
    public function disable(BucketMirror $mirror): void
    {
        $mirror->forceFill(['status' => BucketMirror::REMOVING])->save();
        $this->launch(['--remove='.$mirror->bucket]);
    }

    /** After the bucket itself was deleted. */
    public function bucketDeleted(string $bucket): void
    {
        $mirror = BucketMirror::query()->where('bucket', $bucket)->first();

        if ($mirror !== null) {
            Audit::action('mirrors.removed-with-bucket', $mirror);
            $this->disable($mirror);
        }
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
            'rules.*.every' => ['required', 'in:'.implode(',', array_keys(BucketMirror::EVERY))],
            'rules.*.at' => ['required', 'date_format:H:i'],
            'rules.*.day' => ['nullable', 'integer', 'between:1,7'],
            'rules.*.keep_days' => ['required', 'integer', 'between:1,'.BucketMirror::MAX_KEEP_DAYS],
        ];
    }

    /**
     * The form sends empty rows too: keep the filled ones, typed.
     *
     * @param  array<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    public static function filledRows(array $rows): array
    {
        return array_values(array_filter($rows, fn ($row) => is_array($row) && filled($row['every'] ?? null) && filled($row['keep_days'] ?? null)));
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
