<?php

namespace App\Checks;

use App\Models\BackupCheck;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\GarageS3;
use App\Support\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Runs a backup check: resolves the date in the path, finds what it points to in the bucket and
 * checks it. A folder (path ending in /) counts all the files inside; a path with * or ? takes
 * the newest match; otherwise it is one object. An archive is downloaded to a temporary file,
 * tested and deleted.
 */
class BackupChecker
{
    /** Files listed under a folder or wildcard, at most. */
    public const LIST_LIMIT = 50000;

    public function __construct(
        private GarageS3 $garage,
        private ArchiveTester $archives,
    ) {}

    public function run(BackupCheck $check, ?Carbon $now = null): bool
    {
        $now ??= now();
        $check->forceFill(['status' => BackupCheck::RUNNING])->save();

        try {
            [$problems, $details] = $this->inspect($check, $now);
        } catch (\Throwable $e) {
            [$problems, $details] = [['Johnny could not read the bucket: '.Str::limit($e->getMessage(), 300)], []];
        }

        $ok = $problems === [];
        $wasFailing = $check->failing_since !== null;
        $message = $ok ? $this->summary($details) : implode(' ', array_map(fn ($p) => rtrim($p, '.').'.', $problems));

        $check->forceFill([
            'status' => $ok ? BackupCheck::OK : BackupCheck::FAILED,
            'message' => $message,
            'details' => $details,
            'last_run_at' => $now,
            'failing_since' => $ok ? null : ($check->failing_since ?? $now),
        ])->save();

        $key = 'backup-check.failed.'.$check->id;
        if ($ok) {
            Notifier::clear($key);
            if ($wasFailing) {
                Notifier::send(new Alert('backup-check.failed', "Backup check \"{$check->name}\" passes again", $message, route('backup-checks.index', [], false), bucket: $check->bucket));
            }
        } else {
            // Once a day while it keeps failing.
            Notifier::once($key, 86400, new Alert(
                'backup-check.failed',
                "Backup check \"{$check->name}\" failed",
                "{$check->bucket}/{$details['path']}: {$message}",
                route('backup-checks.index', [], false),
                ['check' => $check->id, 'path' => $details['path'] ?? null],
                $check->bucket,
            ));
        }

        return $ok;
    }

    /**
     * @return array{0: list<string>, 1: array<string, mixed>}
     */
    public function inspect(BackupCheck $check, Carbon $now): array
    {
        $date = $now->copy()->setTimezone((string) config('app.timezone', 'UTC'))->subDays($check->day_offset);
        $path = ltrim(PathPattern::resolve($check->path, $date), '/');
        $details = ['path' => $path];
        $problems = [];

        if ($check->isFolder()) {
            $listing = $this->garage->listAll($check->bucket, $path, self::LIST_LIMIT);
            $files = $listing['files'];
            $target = $this->newest($files);
            if ($files === []) {
                return [["The folder {$path} is missing or empty"], $details];
            }
        } elseif (PathPattern::hasWildcard($path)) {
            $listing = $this->garage->listAll($check->bucket, PathPattern::prefix($path), self::LIST_LIMIT);
            $files = array_values(array_filter($listing['files'], fn ($file) => PathPattern::matches($path, $file['key'])));
            $target = $this->newest($files);
            if ($files === []) {
                return [["Nothing matches {$path}"], $details];
            }
        } else {
            try {
                $head = $this->garage->headObject($check->bucket, $path);
            } catch (\Throwable) {
                return [["{$path} is missing"], $details];
            }
            $target = ['key' => $path, 'size' => (int) $head['size'], 'last_modified' => $head['last_modified']];
            $files = [$target];
        }

        $total = array_sum(array_column($files, 'size'));
        $details += ['files' => count($files), 'bytes' => $total, 'newest' => $target['key'], 'newest_at' => $target['last_modified']];

        if ($check->min_files !== null && count($files) < $check->min_files) {
            $problems[] = sprintf('%d %s, at least %d expected', count($files), count($files) === 1 ? 'file' : 'files', $check->min_files);
        }

        // A folder or wildcard: the size of all of it; one object: its size.
        if ($check->min_bytes !== null && $total < $check->min_bytes) {
            $problems[] = Format::bytes($total).', at least '.Format::bytes($check->min_bytes).' expected';
        }

        if ($check->max_age_hours !== null && $target['last_modified'] !== null) {
            $age = Carbon::parse($target['last_modified'])->diffInHours($now);
            if ($age > $check->max_age_hours) {
                $problems[] = "The newest file ({$target['key']}) is ".(int) floor($age)." hours old, at most {$check->max_age_hours} expected";
            }
        }

        if ($check->test_archive) {
            $archive = $this->newestArchive($files);
            if ($archive === null) {
                $problems[] = 'No archive to test (zip, tar, gz, 7z…)';
            } elseif ($error = $this->testArchive($check->bucket, $archive)) {
                $problems[] = "{$archive['key']} does not open: {$error}";
            } else {
                $details['archive'] = $archive['key'];
            }
        }

        return [$problems, $details];
    }

    /**
     * Download, test and delete an archive. Null when it opens.
     *
     * @param  array{key: string, size: int}  $archive
     */
    private function testArchive(string $bucket, array $archive): ?string
    {
        $max = (int) config('services.johnny.checks.archive_max_bytes', 50 * 1024 ** 3);
        if ($archive['size'] > $max) {
            return 'it is larger than the '.Format::bytes($max).' Johnny tests';
        }

        $directory = storage_path('app/private/checks');
        File::ensureDirectoryExists($directory, 0700);

        $free = @disk_free_space($directory);
        if ($free !== false && $free < $archive['size'] + 512 * 1024 ** 2) {
            return 'not enough free disk space on the server to test it ('.Format::bytes($archive['size']).')';
        }

        $kind = (string) ArchiveTester::kindOf($archive['key']);
        $file = $directory.'/'.Str::random(24).$kind;

        try {
            $this->garage->downloadTo($bucket, $archive['key'], $file);

            return $this->archives->test($file, $kind);
        } catch (\Throwable $e) {
            return 'it could not be downloaded: '.Str::limit($e->getMessage(), 200);
        } finally {
            File::delete($file);
        }
    }

    /**
     * @param  list<array{key: string, size: int, last_modified: ?string}>  $files
     * @return array{key: string, size: int, last_modified: ?string}|null
     */
    private function newest(array $files): ?array
    {
        usort($files, fn ($a, $b) => strcmp((string) $b['last_modified'], (string) $a['last_modified']) ?: strcmp($b['key'], $a['key']));

        return $files[0] ?? null;
    }

    /**
     * @param  list<array{key: string, size: int, last_modified: ?string}>  $files
     * @return array{key: string, size: int, last_modified: ?string}|null
     */
    private function newestArchive(array $files): ?array
    {
        return $this->newest(array_values(array_filter($files, fn ($file) => ArchiveTester::kindOf($file['key']) !== null)));
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function summary(array $details): string
    {
        $summary = sprintf('%s: %d %s, %s.', $details['path'], $details['files'], $details['files'] === 1 ? 'file' : 'files', Format::bytes((int) $details['bytes']));

        return isset($details['archive']) ? $summary.' '.$details['archive'].' opens.' : $summary;
    }
}
