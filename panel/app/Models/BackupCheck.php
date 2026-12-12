<?php

namespace App\Models;

use App\Audit\Audited;
use App\Support\RuleSchedule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A check on the backups in a bucket: that an object or folder named after the date is there,
 * holds enough files, is big enough, recent enough, and opens as an archive.
 *
 * @property int $id
 * @property string $name
 * @property string $bucket
 * @property string $path
 * @property int $day_offset
 * @property ?int $min_bytes
 * @property ?int $min_files
 * @property ?int $max_age_hours
 * @property bool $test_archive
 * @property string $every
 * @property string $at
 * @property int $day
 * @property bool $enabled
 * @property string $status
 * @property ?string $message
 * @property ?array<string, mixed> $details
 * @property ?Carbon $last_due_at
 * @property ?Carbon $last_run_at
 * @property ?Carbon $failing_since
 */
#[Fillable(['name', 'bucket', 'path', 'day_offset', 'min_bytes', 'min_files', 'max_age_hours', 'test_archive', 'every', 'at', 'day', 'enabled'])]
class BackupCheck extends Model
{
    use Audited;

    public const PENDING = 'pending';

    public const RUNNING = 'running';

    public const OK = 'ok';

    public const FAILED = 'failed';

    /** The result of each run is not audited; changes to the check are. */
    public function auditExcept(): array
    {
        return ['status', 'message', 'details', 'last_due_at', 'last_run_at', 'failing_since'];
    }

    protected function casts(): array
    {
        return [
            'day_offset' => 'integer',
            'min_bytes' => 'integer',
            'min_files' => 'integer',
            'max_age_hours' => 'integer',
            'test_archive' => 'boolean',
            'day' => 'integer',
            'enabled' => 'boolean',
            'details' => 'array',
            'last_due_at' => 'datetime',
            'last_run_at' => 'datetime',
            'failing_since' => 'datetime',
        ];
    }

    /** @return array{every: string, at: string, day: int} */
    public function rule(): array
    {
        return ['every' => $this->every, 'at' => $this->at, 'day' => $this->day];
    }

    public function isDue(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->enabled && RuleSchedule::dueSince($this->rule(), $this->last_due_at ?? $this->created_at ?? $now, $now);
    }

    public function nextRunAt(?Carbon $now = null): ?Carbon
    {
        return $this->enabled ? RuleSchedule::next($this->rule(), $now ?? now()) : null;
    }

    public function isFolder(): bool
    {
        return str_ends_with($this->path, '/');
    }
}
