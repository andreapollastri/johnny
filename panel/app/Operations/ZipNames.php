<?php

namespace App\Operations;

use DateTimeImmutable;
use ZipStream\CompressionMethod;

/**
 * How objects are written in the ZIPs people download.
 */
final class ZipNames
{
    /** Formats already compressed: deflating them again costs time and saves nothing. */
    private const array COMPRESSED = [
        '7z', 'aac', 'age', 'apk', 'avif', 'br', 'bz2', 'cab', 'deb', 'dmg', 'docx', 'epub', 'flac', 'gif', 'gpg', 'gz', 'heic', 'jar',
        'jpeg', 'jpg', 'lz4', 'm4a', 'm4v', 'mkv', 'mov', 'mp3', 'mp4', 'mpeg', 'mpg', 'odt', 'ods', 'ogg', 'opus', 'pdf', 'png', 'pptx',
        'rar', 'rpm', 'tgz', 'txz', 'war', 'webm', 'webp', 'whl', 'woff', 'woff2', 'xlsx', 'xz', 'zip', 'zst',
    ];

    /** S3 keys can contain traversal segments or characters ZIP readers turn into separators. */
    public static function path(string $relative): string
    {
        $parts = explode('/', rtrim($relative, '/'));
        foreach ($parts as &$part) {
            $part = match ($part) {
                '' => '%00',
                '.' => '%2E',
                '..' => '%2E%2E',
                default => preg_replace_callback('/[\x00-\x1f\x7f%\\\\:*?"<>|]/', fn ($match) => rawurlencode($match[0]), $part),
            };
        }

        return implode('/', $parts);
    }

    public static function method(string $key): CompressionMethod
    {
        return in_array(strtolower(pathinfo($key, PATHINFO_EXTENSION)), self::COMPRESSED, true)
            ? CompressionMethod::STORE
            : CompressionMethod::DEFLATE;
    }

    /** ZIP dates start in 1980. */
    public static function date(int $timestamp): DateTimeImmutable
    {
        return (new DateTimeImmutable)->setTimestamp(max($timestamp, 315619200));
    }

    /** The file name of the ZIP of a folder: "media-photos.zip". */
    public static function file(string $bucket, string $prefix): string
    {
        return preg_replace('/[^a-zA-Z0-9._-]+/', '-', $prefix === '' ? $bucket : $bucket.'-'.basename($prefix)).'.zip';
    }
}
