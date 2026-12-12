<?php

namespace App\Console\Commands;

use App\Checks\BackupChecker;
use App\Models\BackupCheck;
use Illuminate\Console\Command;

/**
 * Every minute from the scheduler: the backup checks that are due. --check runs one now.
 */
class RunBackupChecks extends Command
{
    protected $signature = 'johnny:backup-checks {--check= : Run this check now, whatever its schedule}';

    protected $description = 'Run the backup checks that are due';

    public function handle(BackupChecker $checker): int
    {
        $checks = $this->option('check')
            ? BackupCheck::query()->whereKey((int) $this->option('check'))->get()
            : BackupCheck::query()->where('enabled', true)->orderBy('id')->get()->filter(fn (BackupCheck $check) => $check->isDue());

        $status = self::SUCCESS;
        foreach ($checks as $check) {
            if (! $this->option('check')) {
                $check->forceFill(['last_due_at' => now()])->save();
            }

            $ok = $checker->run($check);
            $this->line(($ok ? 'OK    ' : 'FAIL  ').$check->name.': '.$check->message);
            $status = $ok ? $status : self::FAILURE;
        }

        return $status;
    }
}
