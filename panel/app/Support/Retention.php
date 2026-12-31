<?php

namespace App\Support;

/**
 * A length of time as a number and a unit, for people: hours inside. The history of a mirror that runs
 * every week is kept for some months, and the newest backup is at most a day old: one fixed unit would
 * make them do the sums.
 */
final class Retention
{
    /** A month is 30 days: something is kept for a time, not until a date. */
    public const UNITS = ['hours' => 1, 'days' => 24, 'weeks' => 168, 'months' => 720];

    /**
     * The largest unit that says it with a number people use: 26 hours, 7 days, 2 months.
     *
     * @return array{0: int, 1: string}
     */
    public static function split(int $hours): array
    {
        if ($hours % 24 !== 0) {
            return [$hours, 'hours'];
        }
        $days = intdiv($hours, 24);

        return $days >= 60 && $days % 30 === 0 ? [intdiv($days, 30), 'months'] : [$days, 'days'];
    }

    /** "26 hours", "1 day", "2 months". */
    public static function words(int $hours): string
    {
        [$number, $unit] = self::split($hours);

        return $number.' '.($number === 1 ? rtrim($unit, 's') : $unit);
    }

    /** Null when they do not make a time. */
    public static function hours(mixed $number, mixed $unit): ?int
    {
        $size = self::UNITS[is_string($unit) ? $unit : ''] ?? null;

        return $size === null || ! is_numeric($number) || (int) $number != $number || (int) $number < 1 ? null : (int) $number * $size;
    }
}
