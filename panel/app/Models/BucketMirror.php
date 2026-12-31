<?php

namespace App\Models;

use App\Mirror\MirrorProgress;
use App\Support\Retention;
use App\Support\RuleSchedule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A mirrored bucket. Johnny copies the bucket into `<bucket>-mirror`: `current/` is the latest
 * copy, and each run moves what it would delete or overwrite there into `history/<time>/`, which
 * is kept for the days of the rule that ran. No key but Johnny's own mirror key can write to it.
 * Not audited row by row (every run updates it): the controller and the runner log what matters.
 *
 * Rules: when a run happens (every hour, 6 hours, 12 hours, day or week, at a time) and how long
 * the history of that run is kept.
 *
 * @property int $id
 * @property string $bucket
 * @property string $mirror_bucket
 * @property list<array{every: string, at: string, day: int, keep_days: int}> $rules
 * @property string $status
 * @property ?Carbon $last_due_at
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 * @property ?Carbon $heartbeat_at
 * @property ?string $message
 * @property ?array<string, int|float|list<string>> $stats
 * @property ?array<string, int|string> $progress
 * @property ?Carbon $frozen_at
 * @property ?string $frozen_reason
 */
#[Fillable(['bucket', 'mirror_bucket', 'rules', 'status', 'last_due_at', 'started_at', 'finished_at', 'heartbeat_at', 'message', 'stats', 'progress', 'frozen_at', 'frozen_reason'])]
class BucketMirror extends Model
{
    public const SUFFIX = '-mirror';

    public const IDLE = 'idle';

    public const RUNNING = 'running';

    public const OK = 'ok';

    public const FAILED = 'failed';

    public const REMOVING = 'removing';

    /** How often a rule runs => its label. */
    public const EVERY = RuleSchedule::EVERY;

    public const DAYS = RuleSchedule::DAYS;

    /** Every 24 hours at 04:00, history kept 7 days. */
    public const DEFAULT_RULES = [['every' => 'daily', 'at' => '04:00', 'day' => 1, 'keep_days' => 7]];

    public const MAX_RULES = 6;

    public const MAX_KEEP_DAYS = 3650;

    /** A run that would delete or overwrite more than this share of the copy freezes the history. */
    public const FREEZE_RATIO = 0.25;

    /** …when the copy holds at least this many files (or the bucket was emptied). */
    public const FREEZE_MIN_FILES = 4;

    /** A running mirror silent for this long lost its process. */
    public const STALE_AFTER_SECONDS = 900;

    /** How long a run that was asked for may take to say it is there. */
    private const int STARTING_SECONDS = 60;

    /** @var array<string, string>|null mirror bucket => bucket, for this request */
    private static ?array $names = null;

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'stats' => 'array',
            'progress' => 'array',
            'last_due_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'frozen_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$names = null);
        static::deleted(fn () => self::$names = null);
    }

    public static function mirrorNameFor(string $bucket): string
    {
        return $bucket.self::SUFFIX;
    }

    /**
     * Mirror buckets => the bucket each one copies.
     *
     * @return array<string, string>
     */
    public static function mirrorBuckets(): array
    {
        if (self::$names === null) {
            try {
                self::$names = self::query()->pluck('bucket', 'mirror_bucket')->all();
            } catch (\Throwable) {
                return []; // the table is not there yet
            }
        }

        return self::$names;
    }

    public static function isMirrorBucket(string $bucket): bool
    {
        return array_key_exists($bucket, self::mirrorBuckets());
    }

    public static function forgetNames(): void
    {
        self::$names = null;
    }

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    public function isRunning(): bool
    {
        return $this->status === self::RUNNING
            && $this->heartbeat_at !== null
            && $this->heartbeat_at->gt(now()->subSeconds(self::STALE_AFTER_SECONDS));
    }

    /** A run was asked for a moment ago: its process is on its way. */
    public function isStarting(): bool
    {
        return ! $this->isRunning() && $this->status !== self::REMOVING
            && ($this->progress['step'] ?? null) === MirrorProgress::STARTING
            && (int) ($this->progress['at'] ?? 0) > now()->subSeconds(self::STARTING_SECONDS)->getTimestamp();
    }

    /**
     * What a run that was just asked for leaves on the row, until it takes over. Not the heartbeat:
     * a run that was cut short would look alive, and the new one would not start.
     *
     * @return array{progress: array{step: string, at: int}}
     */
    public static function starting(): array
    {
        return ['progress' => ['step' => MirrorProgress::STARTING, 'at' => now()->getTimestamp()]];
    }

    /** A run that never said how it ended: its process went away, with the server perhaps. */
    public function isInterrupted(): bool
    {
        return $this->status === self::RUNNING && ! $this->isRunning();
    }

    /** Whether a run went well once: from then on the mirror has a copy. */
    public function hasCopy(): bool
    {
        return $this->stats !== null;
    }

    public static function cronOf(array $rule): string
    {
        return RuleSchedule::cron($rule);
    }

    /**
     * The rules whose time has come since the last run (one run catches up on missed times).
     *
     * @return list<array{every: string, at: string, day: int, keep_days: int}>
     */
    public function dueRules(?Carbon $now = null): array
    {
        $now ??= now();
        $since = $this->last_due_at ?? $this->created_at ?? $now;

        return array_values(array_filter($this->rules ?? [], fn (array $rule) => RuleSchedule::dueSince($rule, $since, $now)));
    }

    /** When the next run happens. */
    public function nextRunAt(?Carbon $now = null): ?Carbon
    {
        $now ??= now();
        $next = null;
        foreach ($this->rules ?? [] as $rule) {
            $at = RuleSchedule::next($rule, $now);
            $next = $next === null || $at->lt($next) ? $at : $next;
        }

        return $next;
    }

    /**
     * "every day at 04:00 and every Sunday at 05:00". js/mirror.js says the same while the rules are typed.
     *
     * @param  list<array{every: string, at: string, day: int, keep_days: int}>  $rules
     */
    public static function describeWhen(array $rules): string
    {
        return collect($rules)->map(fn (array $rule) => RuleSchedule::describe($rule))->unique()->join(', ', ' and ');
    }

    /**
     * "7 days", or "7 days to 2 months" when the rules differ.
     *
     * @param  list<array{every: string, at: string, day: int, keep_days: int}>  $rules
     */
    public static function describeKeep(array $rules): string
    {
        $days = array_map(fn (array $rule) => (int) $rule['keep_days'], $rules) ?: [0];
        [$least, $most] = [Retention::split(min($days) * 24), Retention::split(max($days) * 24)];
        $words = Retention::words(max($days) * 24);

        return match (true) {
            $least === $most => $words,
            $least[1] === $most[1] => $least[0].' to '.$words,
            default => Retention::words(min($days) * 24).' to '.$words,
        };
    }

    public static function describeRule(array $rule): string
    {
        return RuleSchedule::describe($rule).', history kept '.Retention::words((int) $rule['keep_days'] * 24);
    }
}
