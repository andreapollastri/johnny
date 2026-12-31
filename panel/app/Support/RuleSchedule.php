<?php

namespace App\Support;

use Cron\CronExpression;
use Illuminate\Support\Carbon;

/**
 * Schedules written as rules an admin can read: every hour (at a minute), every 6 or 12 hours,
 * every day or every week, at a time. Mirrors and backup checks use them; the scheduler calls
 * their command every minute, and a rule is due when its time came since the last run.
 */
class RuleSchedule
{
    public const EVERY = [
        'hourly' => 'Every hour',
        '6h' => 'Every 6 hours',
        '12h' => 'Every 12 hours',
        'daily' => 'Every day',
        'weekly' => 'Every week',
    ];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * @param  array{every: string, at?: string, day?: int}  $rule
     */
    public static function cron(array $rule): string
    {
        [$hour, $minute] = array_map('intval', explode(':', $rule['at'] ?? '04:00') + [1 => 0]);

        return match ($rule['every']) {
            'hourly' => "{$minute} * * * *",
            '6h' => sprintf('%d %d,%d,%d,%d * * *', $minute, $hour % 6, $hour % 6 + 6, $hour % 6 + 12, $hour % 6 + 18),
            '12h' => sprintf('%d %d,%d * * *', $minute, $hour % 12, $hour % 12 + 12),
            'weekly' => sprintf('%d %d * * %d', $minute, $hour, ((int) ($rule['day'] ?? 1)) % 7),
            default => "{$minute} {$hour} * * *",
        };
    }

    /**
     * Whether the time of the rule came after $since (and by $now).
     */
    public static function dueSince(array $rule, Carbon $since, Carbon $now): bool
    {
        $previous = (new CronExpression(self::cron($rule)))->getPreviousRunDate($now->copy()->setTimezone(self::timezone()), 0, true);

        return Carbon::instance($previous)->gt($since);
    }

    public static function next(array $rule, Carbon $now): Carbon
    {
        return Carbon::instance((new CronExpression(self::cron($rule)))->getNextRunDate($now->copy()->setTimezone(self::timezone())));
    }

    public static function describe(array $rule): string
    {
        $at = $rule['at'] ?? '04:00';

        return match ($rule['every']) {
            'hourly' => 'every hour at :'.substr($at, 3, 2),
            '6h' => 'every 6 hours from '.$at,
            '12h' => 'every 12 hours from '.$at,
            'weekly' => 'every '.(self::DAYS[(int) ($rule['day'] ?? 1)] ?? 'Monday').' at '.$at,
            default => 'every day at '.$at,
        };
    }

    /**
     * What a form sends, as a rule: every hour it asks for a minute, and not for a time.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function fromForm(array $row): array
    {
        if (($row['every'] ?? null) === 'hourly' && isset($row['minute'])) {
            $minute = $row['minute'];
            $row['at'] = is_numeric($minute) && $minute >= 0 && $minute <= 59 ? sprintf('00:%02d', $minute) : 'none';
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    public static function validation(string $prefix): array
    {
        return [
            $prefix.'every' => ['required', 'in:'.implode(',', array_keys(self::EVERY))],
            $prefix.'at' => ['required', 'date_format:H:i'],
            $prefix.'day' => ['nullable', 'integer', 'between:1,7'],
        ];
    }

    private static function timezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }
}
