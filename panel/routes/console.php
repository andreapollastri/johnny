<?php

use App\Models\AuditLog;
use Illuminate\Support\Facades\Schedule;

// Run by `php artisan schedule:run`, which /etc/cron.d/johnny-panel calls every minute.

// Scheduled syncs can repeat as often as every minute.
Schedule::command('johnny:syncs:run')->everyMinute()->withoutOverlapping(10);

// Keys that reach all buckets also get the buckets created outside the panel (CLI, S3 clients).
Schedule::command('johnny:keys:apply')->everyFiveMinutes()->withoutOverlapping(10);

// The audit log keeps entries for AUDIT_RETENTION_DAYS (365 by default): older ones go every night.
Schedule::command('model:prune', ['--model' => [AuditLog::class]])->dailyAt('03:30');

// The disk, the size limits of buckets, updates and the nightly backup: notifications.
Schedule::command('johnny:notifications:check')->everyTenMinutes()->withoutOverlapping(10);

// Mirrored buckets: each one runs when one of its rules is due (every day at 04:00 by default).
Schedule::command('johnny:mirrors')->everyMinute()->runInBackground()->withoutOverlapping(1440);

// Backup checks: is last night's backup there, big enough, and does it open?
Schedule::command('johnny:backup-checks')->everyMinute()->runInBackground()->withoutOverlapping(720);

// Unusual activity: buckets losing many files, bursts of delete or write calls.
Schedule::command('johnny:activity:check')->everyFiveMinutes()->withoutOverlapping(10);

// Decrypted copies wait an hour to be downloaded.
Schedule::command('johnny:decrypted:prune')->everyTenMinutes();

// The usage charts of the buckets: S3 calls from Caddy's access log, hourly rows, 30 days kept.
Schedule::command('johnny:metrics:collect')->everyFiveMinutes()->withoutOverlapping(10);
