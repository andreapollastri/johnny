<?php

namespace App\Support;

/**
 * Small charts drawn on the server as SVG: no script, no library, and the colours of the theme
 * through CSS classes. Each bar and point carries a <title>, the browser's own tooltip.
 */
class SvgChart
{
    private const W = 720;

    private const H = 180;

    private const PAD_LEFT = 56;

    private const PAD_BOTTOM = 22;

    private const PAD_TOP = 8;

    /**
     * A line with its area: the size of a bucket over time.
     *
     * @param  list<array<string, mixed>>  $points  each with 't' and the key
     * @param  callable(int|float): string  $format
     * @param  callable(int): string  $time
     */
    public static function area(array $points, string $key, callable $format, callable $time, string $label): string
    {
        $values = array_map(fn ($p) => $p[$key], $points);
        $known = array_filter($values, fn ($v) => $v !== null);
        if ($known === []) {
            return self::empty('No size measured yet: it is taken every five minutes.');
        }

        $max = self::niceMax(max($known));
        $n = count($points);
        $x = fn (int $i) => self::PAD_LEFT + ($n <= 1 ? 0 : $i * (self::W - self::PAD_LEFT) / ($n - 1));
        $y = fn ($v) => self::PAD_TOP + (self::H - self::PAD_TOP - self::PAD_BOTTOM) * (1 - ($max > 0 ? $v / $max : 0));

        $line = '';
        $area = '';
        $dots = '';
        $segments = [];
        $current = [];
        foreach ($points as $i => $p) {
            if ($p[$key] === null) {
                if ($current !== []) {
                    $segments[] = $current;
                }
                $current = [];

                continue;
            }
            $current[] = [$x($i), $y($p[$key]), $p];
        }
        if ($current !== []) {
            $segments[] = $current;
        }

        foreach ($segments as $segment) {
            $path = implode(' ', array_map(fn ($pt, $j) => ($j === 0 ? 'M' : 'L').round($pt[0], 1).' '.round($pt[1], 1), $segment, array_keys($segment)));
            $line .= '<path class="chart-line" d="'.$path.'"/>';
            $first = $segment[0];
            $last = $segment[count($segment) - 1];
            $base = round($y(0), 1);
            $area .= '<path class="chart-area" d="'.$path.' L'.round($last[0], 1).' '.$base.' L'.round($first[0], 1).' '.$base.' Z"/>';
            foreach ($segment as $pt) {
                $dots .= '<circle class="chart-hit" cx="'.round($pt[0], 1).'" cy="'.round($pt[1], 1).'" r="5"><title>'.e($time($pt[2]['t']).' — '.$format($pt[2][$key])).'</title></circle>';
            }
        }

        return self::frame($label, self::grid($max, $format).$area.$line.$dots.self::xLabels($points, $time, $x));
    }

    /**
     * Stacked bars: the calls of each step, by kind.
     *
     * @param  list<array<string, mixed>>  $points
     * @param  array<string, string>  $series  key => label, bottom first
     * @param  callable(int): string  $time
     */
    public static function bars(array $points, array $series, callable $time, string $label): string
    {
        $totals = array_map(fn ($p) => array_sum(array_map(fn ($k) => (int) $p[$k], array_keys($series))), $points);
        if (array_sum($totals) === 0) {
            return self::empty('No calls in this period.');
        }

        $max = self::niceMax(max($totals));
        $n = count($points);
        $slot = (self::W - self::PAD_LEFT) / max(1, $n);
        $width = max(1.0, $slot * 0.72);
        $plot = self::H - self::PAD_TOP - self::PAD_BOTTOM;
        $bars = '';

        foreach ($points as $i => $p) {
            $x = self::PAD_LEFT + $i * $slot + ($slot - $width) / 2;
            $bottom = self::PAD_TOP + $plot;
            $tip = [$time($p['t'])];
            foreach ($series as $key => $name) {
                $value = (int) $p[$key];
                if ($value === 0) {
                    continue;
                }
                $h = $plot * $value / $max;
                $bottom -= $h;
                $bars .= '<rect class="chart-bar chart-'.$key.'" x="'.round($x, 1).'" y="'.round($bottom, 1).'" width="'.round($width, 1).'" height="'.round($h, 1).'"/>';
                $tip[] = number_format($value).' '.$name;
            }
            if ($totals[$i] > 0) {
                $bars .= '<rect class="chart-hit" x="'.round(self::PAD_LEFT + $i * $slot, 1).'" y="'.self::PAD_TOP.'" width="'.round($slot, 1).'" height="'.$plot.'"><title>'.e(implode("\n", $tip)).'</title></rect>';
            }
        }

        $x = fn (int $i) => self::PAD_LEFT + $i * $slot + $slot / 2;

        return self::frame($label, self::grid($max, fn ($v) => number_format($v)).$bars.self::xLabels($points, $time, $x));
    }

    private static function frame(string $label, string $body): string
    {
        return '<svg class="chart" viewBox="0 0 '.self::W.' '.self::H.'" role="img" aria-label="'.e($label).'" preserveAspectRatio="none">'.$body.'</svg>';
    }

    private static function grid(float $max, callable $format): string
    {
        $out = '';
        foreach ([0, 0.5, 1] as $f) {
            $y = round(self::PAD_TOP + (self::H - self::PAD_TOP - self::PAD_BOTTOM) * (1 - $f), 1);
            $out .= '<line class="chart-grid" x1="'.self::PAD_LEFT.'" x2="'.self::W.'" y1="'.$y.'" y2="'.$y.'"/>';
            $out .= '<text class="chart-axis" x="'.(self::PAD_LEFT - 6).'" y="'.($y + 4).'" text-anchor="end">'.e($format($max * $f)).'</text>';
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $points
     */
    private static function xLabels(array $points, callable $time, callable $x): string
    {
        $n = count($points);
        $out = '';
        foreach (array_unique([0, intdiv($n - 1, 2), $n - 1]) as $i) {
            $anchor = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
            $out .= '<text class="chart-axis" x="'.round($x($i), 1).'" y="'.(self::H - 4).'" text-anchor="'.$anchor.'">'.e($time($points[$i]['t'])).'</text>';
        }

        return $out;
    }

    private static function empty(string $message): string
    {
        return '<div class="chart-empty">'.e($message).'</div>';
    }

    /** 1, 2, 2.5 or 5 times a power of ten, at or above the value. */
    public static function niceMax(float $value): float
    {
        if ($value <= 0) {
            return 1;
        }
        $power = 10 ** floor(log10($value));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($value <= $step * $power) {
                return $step * $power;
            }
        }

        return 10 * $power;
    }
}
