<?php

namespace App\Console\Commands;

use App\Models\DecryptedFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PruneDecryptedFiles extends Command
{
    protected $signature = 'johnny:decrypted:prune';

    protected $description = 'Delete decrypted copies that were not downloaded in time';

    public function handle(): int
    {
        $gone = 0;
        DecryptedFile::query()
            ->where(fn ($query) => $query->where('expires_at', '<', now())
                ->orWhere(fn ($query) => $query->where('status', DecryptedFile::RUNNING)->where('created_at', '<', now()->subHours(12)))
                ->orWhere(fn ($query) => $query->where('status', DecryptedFile::FAILED)->where('created_at', '<', now()->subDay())))
            ->get()
            ->each(function (DecryptedFile $file) use (&$gone) {
                $file->discard();
                $gone++;
            });

        // Folders left by a run that died with its process.
        foreach (File::directories(storage_path('app/private/decrypted')) as $directory) {
            if (! DecryptedFile::query()->whereKey(basename($directory))->exists()) {
                File::deleteDirectory($directory);
            }
        }

        $this->line("{$gone} decrypted copies deleted.");

        return self::SUCCESS;
    }
}
