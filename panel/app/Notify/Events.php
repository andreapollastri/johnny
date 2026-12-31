<?php

namespace App\Notify;

/**
 * What Johnny can tell you about, by category. Each channel picks its events; the bell of the
 * panel has its own picks too.
 */
final class Events
{
    public const array CATEGORIES = [
        'errors' => 'Errors',
        'space' => 'Space and quotas',
        'operations' => 'Operations on files',
        'transfers' => 'Transfers',
        'updates' => 'Updates',
        'security' => 'Sign-ins and security',
    ];

    /**
     * key => [category, label, level, in the bell by default]
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public const array ALL = [
        'backup.failed' => ['errors', 'The nightly backup failed', 'error', true],
        'transfer.failed' => ['errors', 'A transfer failed', 'error', true],
        'sync.failed' => ['errors', 'A scheduled sync failed', 'error', true],
        'update.failed' => ['errors', 'An update failed', 'error', true],
        'backup-check.failed' => ['errors', 'A backup check did not pass', 'error', true],
        'mirror.failed' => ['errors', 'A bucket mirror run failed', 'error', true],
        'operation.failed' => ['errors', 'An operation on files failed (empty, delete, mirror, ZIP)', 'error', true],
        'disk.low' => ['space', 'The disk is almost full (90%)', 'warning', true],
        'bucket.quota' => ['space', 'A bucket is near its size limit (90%)', 'warning', true],
        'bucket.emptying' => ['operations', 'A bucket is being emptied', 'info', true],
        'bucket.emptied' => ['operations', 'A bucket was emptied (or the operation was stopped)', 'info', true],
        'operation.completed' => ['operations', 'A folder or a mirror was deleted, a ZIP is ready or was extracted', 'info', true],
        'transfer.started' => ['transfers', 'A transfer started', 'info', true],
        'transfer.completed' => ['transfers', 'A transfer finished (with or without errors)', 'info', true],
        'transfer.cancelled' => ['transfers', 'A transfer was cancelled', 'warning', true],
        'update.available' => ['updates', 'A new version of Johnny is available', 'info', true],
        'update.installed' => ['updates', 'Johnny was updated', 'info', true],
        'user.created' => ['security', 'A user was added', 'info', true],
        'key.created' => ['security', 'An access key was created', 'info', false],
        'admin.signed-in' => ['security', 'An admin signed in', 'info', false],
        'auth.lockout' => ['security', 'Too many failed sign-ins', 'warning', true],
        'activity.deletions' => ['security', 'Many files deleted or overwritten', 'error', true],
        'mirror.frozen' => ['security', 'A mirror froze its history after mass changes', 'error', true],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** @return list<string> */
    public static function bellDefaults(): array
    {
        return array_keys(array_filter(self::ALL, fn (array $event) => $event[3]));
    }

    /** @return array<string, array<string, string>> category label => [key => label] */
    public static function grouped(): array
    {
        $grouped = [];
        foreach (self::ALL as $key => [$category, $label]) {
            $grouped[self::CATEGORIES[$category]][$key] = $label;
        }

        return $grouped;
    }

    public static function level(string $event): string
    {
        return self::ALL[$event][2] ?? 'info';
    }

    public static function label(string $event): string
    {
        return self::ALL[$event][1] ?? $event;
    }
}
