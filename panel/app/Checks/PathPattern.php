<?php

namespace App\Checks;

use Illuminate\Support\Carbon;

/**
 * The path of a backup check, with the date in it: `db/{yyyy}-{mm}-{dd}.sql.gz`,
 * `sites/<dd>-<mm>-<aaaa>/`, `*.zip`. `{x}` and `<x>` both work; Italian names too (aaaa, aa, gg).
 */
class PathPattern
{
    /** variable => date format */
    public const VARIABLES = [
        'yyyy' => 'Y', 'aaaa' => 'Y',
        'yy' => 'y', 'aa' => 'y',
        'mm' => 'm',
        'dd' => 'd', 'gg' => 'd',
        'hh' => 'H',
        'date' => 'Y-m-d', 'data' => 'Y-m-d',
        'ymd' => 'Ymd',
    ];

    public static function resolve(string $pattern, Carbon $date): string
    {
        return (string) preg_replace_callback('/[{<]([a-z]+)[}>]/i', function (array $m) use ($date) {
            $format = self::VARIABLES[strtolower($m[1])] ?? null;

            return $format === null ? $m[0] : $date->format($format);
        }, $pattern);
    }

    /** The variables a pattern uses that are not known. */
    public static function unknown(string $pattern): array
    {
        preg_match_all('/[{<]([a-z]+)[}>]/i', $pattern, $m);

        return array_values(array_unique(array_filter($m[1], fn ($name) => ! isset(self::VARIABLES[strtolower($name)]))));
    }

    public static function hasWildcard(string $path): bool
    {
        return strpbrk($path, '*?[') !== false;
    }

    /** What to list: everything before the first wildcard. */
    public static function prefix(string $path): string
    {
        $cut = strcspn($path, '*?[');

        return substr($path, 0, $cut);
    }

    public static function matches(string $pattern, string $key): bool
    {
        // * does not cross folders; ** does.
        $regex = '';
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            if ($char === '*' && ($pattern[$i + 1] ?? '') === '*') {
                $regex .= '.*';
                $i++;
            } elseif ($char === '*') {
                $regex .= '[^/]*';
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '#');
            }
        }

        return preg_match('#^'.$regex.'$#u', $key) === 1;
    }
}
