<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/**
 * An encrypted object opened for download. Its decrypted copy is on the panel's disk until it
 * expires (an hour after it is ready) or its owner deletes it.
 *
 * @property string $id
 * @property int $user_id
 * @property string $bucket
 * @property string $key
 * @property string $format
 * @property string $status
 * @property ?string $message
 * @property ?string $path
 * @property ?string $name
 * @property ?int $size
 * @property ?Carbon $expires_at
 */
#[Fillable(['user_id', 'bucket', 'key', 'format', 'status', 'message', 'path', 'name', 'size', 'expires_at'])]
class DecryptedFile extends Model
{
    use HasUuids;

    public const RUNNING = 'running';

    public const READY = 'ready';

    public const FAILED = 'failed';

    /** How long the decrypted copy waits to be downloaded. */
    public const KEEP_MINUTES = 60;

    protected function casts(): array
    {
        return ['size' => 'integer', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function directory(): string
    {
        return storage_path('app/private/decrypted/'.$this->id);
    }

    public function isReady(): bool
    {
        return $this->status === self::READY && $this->path !== null && is_file($this->path) && ($this->expires_at?->isFuture() ?? false);
    }

    /** Delete the decrypted copy; the row stays as a record unless $row. */
    public function discard(bool $row = true): void
    {
        File::deleteDirectory($this->directory());

        if ($row) {
            $this->delete();
        } else {
            $this->forceFill(['path' => null])->save();
        }
    }
}
