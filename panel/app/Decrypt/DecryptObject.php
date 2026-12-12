<?php

namespace App\Decrypt;

use App\Models\DecryptedFile;
use App\Services\GarageS3;
use App\Support\Format;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Download the encrypted object to the panel's disk, decrypt it and keep the result for an hour.
 * Runs after the response is sent, in the same PHP process: the password lives in memory only,
 * is never queued, logged or written, and is dropped when the run ends.
 */
class DecryptObject
{
    public function __construct(
        private string $id,
        #[\SensitiveParameter] private string $password,
        private array $options,
    ) {}

    public function __invoke(GarageS3 $garage, Decryptor $decryptor): void
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        // Once: only a file still waiting for its run, and only while the password is held.
        $file = DecryptedFile::query()->find($this->id);
        if ($file === null || $file->status !== DecryptedFile::RUNNING || $this->password === '') {
            return;
        }

        $directory = $file->directory();
        File::ensureDirectoryExists($directory, 0700);
        $encrypted = $directory.'/encrypted-'.Str::random(8);

        try {
            $garage->downloadTo($file->bucket, $file->key, $encrypted);
            $result = $decryptor->decrypt($encrypted, $file->key, $file->format, $this->password, $directory.'/out', $this->options);

            $file->forceFill([
                'status' => DecryptedFile::READY,
                'path' => $result['path'],
                'name' => $result['name'],
                'size' => filesize($result['path']) ?: 0,
                'message' => null,
                'expires_at' => now()->addMinutes(DecryptedFile::KEEP_MINUTES),
            ])->save();
        } catch (WrongPassword $e) {
            $this->fail($file, $e->getMessage());
        } catch (\Throwable $e) {
            // Messages are ours or the tools'; neither has the password.
            $this->fail($file, Str::limit($e->getMessage(), 500));
        } finally {
            File::delete($encrypted);
            $this->password = '';
        }
    }

    private function fail(DecryptedFile $file, string $message): void
    {
        File::deleteDirectory($file->directory());
        $file->forceFill(['status' => DecryptedFile::FAILED, 'message' => $message, 'path' => null])->save();
    }

    public static function maxBytes(): int
    {
        return (int) config('services.johnny.decrypt.max_bytes', 20 * 1024 ** 3);
    }

    public static function describeLimit(): string
    {
        return Format::bytes(self::maxBytes());
    }
}
