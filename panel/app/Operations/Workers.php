<?php

namespace App\Operations;

use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;

/**
 * Whether the queue workers supervisor keeps running are there. Each one says so while it waits for
 * work and while it works; without them the scheduler takes over (routes/console.php).
 */
final class Workers
{
    /** The name supervisor starts them with: scripts/lib/johnny-worker.sh. */
    public const string NAME = 'supervisor';

    private const string KEY = 'johnny.operations.worker';

    private const int EVERY = 20;

    /** Seconds without a word after which they are taken for gone. */
    private const int GONE_AFTER = 120;

    private static bool $supervised = false;

    private static int $beatAt = 0;

    public static function alive(): bool
    {
        return Cache::has(self::KEY);
    }

    public static function looping(Looping $event): void
    {
        if ($event->workerOptions?->name === self::NAME) {
            self::$supervised = true;
            self::beat();
        }
    }

    public static function beat(): void
    {
        if (self::$supervised && time() - self::$beatAt >= self::EVERY) {
            self::$beatAt = time();
            rescue(fn () => Cache::put(self::KEY, time(), self::GONE_AFTER), report: false);
        }
    }
}
