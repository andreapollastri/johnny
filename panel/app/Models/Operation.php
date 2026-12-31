<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Long work on the objects of a bucket, run by the queue worker and followed from any page.
 *
 * @property int $id
 * @property string $type
 * @property string $bucket
 * @property ?int $user_id
 * @property array<string, mixed> $payload what to work on, by type
 * @property string $status
 * @property ?string $message
 * @property int $items_done
 * @property ?int $items_total
 * @property int $bytes_done
 * @property ?int $bytes_total
 * @property ?array<string, mixed> $result
 * @property ?string $lease
 * @property int $attempts
 * @property ?Carbon $queued_at
 * @property ?Carbon $started_at
 * @property ?Carbon $heartbeat_at
 * @property ?Carbon $cancel_requested_at
 * @property ?Carbon $finished_at
 * @property ?Carbon $expires_at
 * @property ?Carbon $dismissed_at
 * @property ?Carbon $mirrored_at
 * @property Carbon $created_at
 */
#[Fillable(['type', 'bucket', 'user_id', 'payload', 'status', 'message', 'items_total', 'bytes_total', 'queued_at', 'expires_at'])]
class Operation extends Model
{
    /** Every object of a bucket, deleted from Settings → Danger zone (or the command). */
    public const string EMPTY = 'empty';

    /** The mirror of a bucket that was deleted, or no longer mirrored: its objects, then the bucket itself. */
    public const string MIRROR = 'mirror';

    /** Files and folders selected in the file browser. */
    public const string DELETE = 'delete';

    /** A folder, a selection or a whole bucket as a ZIP to download. */
    public const string ZIP = 'zip';

    /** An uploaded ZIP, unpacked into a folder. */
    public const string EXTRACT = 'extract';

    public const string QUEUED = 'queued';

    public const string RUNNING = 'running';

    public const string COMPLETED = 'completed';

    public const string FAILED = 'failed';

    public const string CANCELLED = 'cancelled';

    /** A running operation that has not reported for this long lost its worker: it is started again. */
    public const int STALE_AFTER_SECONDS = 300;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'items_done' => 'integer',
            'items_total' => 'integer',
            'bytes_done' => 'integer',
            'bytes_total' => 'integer',
            'attempts' => 'integer',
            'queued_at' => 'datetime',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
            'dismissed_at' => 'datetime',
            'mirrored_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Operation $operation) => File::deleteDirectory($operation->directory()));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<Operation> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', [self::QUEUED, self::RUNNING]);
    }

    /**
     * An admin sees every operation; a user, those they started on buckets they still have.
     *
     * @param  Builder<Operation>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isAdmin()) {
            $query->where('user_id', $user->getKey())->whereIn('bucket', $user->bucketNames() ?? []);
        }
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->isAdmin() || ($this->user_id === $user->getKey() && $user->canUseBucket($this->bucket));
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    public function isDeletion(): bool
    {
        return in_array($this->type, [self::EMPTY, self::MIRROR, self::DELETE], true);
    }

    /** On a whole bucket: only an admin starts it, or starts it again. */
    public function isForAdmins(): bool
    {
        return in_array($this->type, [self::EMPTY, self::MIRROR], true);
    }

    /** Can be started again: it stopped before the end, and what it works on is still there. */
    public function canRetry(): bool
    {
        return in_array($this->status, [self::FAILED, self::CANCELLED], true)
            && ($this->type !== self::EXTRACT || is_file($this->archivePath()));
    }

    /** The files of this operation on the panel's disk: the ZIP being made, or the one to extract. */
    public function directory(): string
    {
        return storage_path('app/private/operations/'.$this->id);
    }

    public function zipPath(): string
    {
        return $this->directory().'/download.zip';
    }

    /** The uploaded ZIP to extract. */
    public function archivePath(): string
    {
        return $this->directory().'/archive.zip';
    }

    public function isDownloadable(): bool
    {
        return $this->type === self::ZIP && $this->status === self::COMPLETED
            && ($this->expires_at?->isFuture() ?? false) && is_file($this->zipPath());
    }

    /** Whether its bucket is still there to be opened, as far as the operation knows. */
    public function hasBucket(): bool
    {
        return $this->type !== self::MIRROR || $this->status !== self::COMPLETED;
    }

    /** "media" or "media/docs/": where it works. */
    public function location(): string
    {
        $prefix = (string) ($this->payload['prefix'] ?? '');

        return $prefix === '' ? $this->bucket : $this->bucket.'/'.$prefix;
    }

    public function title(): string
    {
        $folders = $this->payload['folders'] ?? [];
        $keys = $this->payload['keys'] ?? [];
        $count = count($folders) + count($keys);
        $what = $count === 1 ? basename((string) ($folders[0] ?? $keys[0])).($folders ? '/' : '') : $count.' items';

        return match ($this->type) {
            self::EMPTY => "Empty {$this->bucket}",
            self::MIRROR => "Delete {$this->bucket}",
            self::DELETE => "Delete {$what} from {$this->location()}",
            self::ZIP => 'ZIP of '.($count > 0 ? "{$what} from {$this->location()}" : $this->location()),
            self::EXTRACT => 'Extract '.($this->payload['name'] ?? 'a ZIP')." into {$this->location()}",
            default => ucfirst($this->type)." {$this->bucket}",
        };
    }

    public function statusLabel(): string
    {
        if ($this->isActive() && $this->cancel_requested_at !== null) {
            return 'cancelling';
        }

        return match ($this->status) {
            self::QUEUED => $this->started_at === null ? 'waiting' : 'resuming',
            self::COMPLETED => match (true) {
                $this->type !== self::ZIP => 'done',
                $this->isDownloadable() => 'ready',
                default => 'expired',
            },
            default => $this->status,
        };
    }

    /** 0–100; null when how much there is to do is not known (yet). */
    public function percent(): ?float
    {
        if ($this->status === self::COMPLETED) {
            return 100.0;
        }

        [$done, $total] = $this->bytes_total > 0 ? [$this->bytes_done, $this->bytes_total] : [$this->items_done, $this->items_total];

        return $total > 0 ? min(100.0, round($done / $total * 100, 1)) : null;
    }

    /** "12,000 of 50,000 objects deleted", "120 of 300 files, 1.20 GB of 3.50 GB". */
    public function progressLine(): string
    {
        $unit = $this->isDeletion() ? 'object' : 'file';
        $line = number_format($this->items_done);
        if ($this->items_total !== null && $this->items_total >= $this->items_done) {
            $line .= ' of '.number_format($this->items_total);
        }
        $line .= ' '.Str::plural($unit, $this->items_total ?? $this->items_done);

        if ($this->isDeletion()) {
            return $line.' deleted';
        }

        return $this->bytes_total > 0 ? $line.', '.Format::bytes($this->bytes_done).' of '.Format::bytes($this->bytes_total) : $line;
    }

    /**
     * What the pages poll while an operation runs.
     *
     * @return array<string, mixed>
     */
    public function toStatus(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'bucket' => $this->bucket,
            'title' => $this->title(),
            'status' => $this->status,
            'label' => $this->statusLabel(),
            'active' => $this->isActive(),
            'cancelling' => $this->isActive() && $this->cancel_requested_at !== null,
            'percent' => $this->percent(),
            'progress' => $this->progressLine(),
            'message' => $this->message,
            'download' => $this->isDownloadable() ? route('operations.download', $this) : null,
            // No room on the server for this ZIP: the browser can still receive it while it is made.
            'stream' => $this->status === self::FAILED && ($this->result['stream'] ?? false) ? $this->streamUrl() : null,
            'retry' => $this->canRetry(),
        ];
    }

    public function streamUrl(): string
    {
        return route('objects.archive', array_filter([
            'bucket' => $this->bucket,
            'prefix' => $this->payload['prefix'] ?? '',
            'q' => $this->payload['q'] ?? '',
        ]));
    }
}
