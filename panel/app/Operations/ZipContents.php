<?php

namespace App\Operations;

use App\Support\Format;
use UnexpectedValueException;
use ZipArchive;

/**
 * An uploaded ZIP, checked before anything is written: every name, the number of entries and what
 * they weigh once extracted.
 */
final class ZipContents
{
    /**
     * @param  array<int, string>  $keys  the object each entry becomes, by its position in the ZIP
     */
    private function __construct(public readonly array $keys, public readonly int $bytes) {}

    /**
     * @throws UnexpectedValueException with what is wrong with the ZIP
     */
    public static function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnexpectedValueException('Cannot open this ZIP archive.');
        }

        return $zip;
    }

    /**
     * @throws UnexpectedValueException with what is wrong with the ZIP
     */
    public static function read(ZipArchive $zip, string $prefix): self
    {
        $maxEntries = max(1, (int) config('services.johnny.operations.zip_max_entries', 100000));
        $maxBytes = max(1, (int) config('services.johnny.operations.zip_max_bytes', 50 * 1024 ** 3));

        if ($zip->numFiles > $maxEntries) {
            throw new UnexpectedValueException('A ZIP can contain at most '.number_format($maxEntries).' entries.');
        }

        $keys = [];
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (! $stat || $stat['encryption_method'] !== ZipArchive::EM_NONE) {
                throw new UnexpectedValueException('Unreadable or password-protected ZIP entry.');
            }
            if ($stat['size'] < 0 || $stat['size'] > $maxBytes - $bytes) {
                throw new UnexpectedValueException('The extracted ZIP exceeds '.Format::bytes($maxBytes).'.');
            }
            $bytes += $stat['size'];

            $name = str_replace('\\', '/', $stat['name']);
            if (! mb_check_encoding($name, 'UTF-8') || preg_match('~^/|^[a-z]:|[\x00-\x1f\x7f]|(?:^|/)\.\.(?:/|$)~i', $name)) {
                throw new UnexpectedValueException('The ZIP contains an unsafe path.');
            }
            $parts = array_filter(explode('/', $name), fn ($part) => $part !== '' && $part !== '.');
            if (! $parts) {
                continue;
            }
            $key = $prefix.implode('/', $parts).(str_ends_with($name, '/') ? '/' : '');
            if (strlen($key) > 1024) {
                throw new UnexpectedValueException('A ZIP path exceeds the 1,024-byte object key limit.');
            }
            $keys[$i] = $key;
        }

        if (! $keys) {
            throw new UnexpectedValueException('The ZIP is empty.');
        }

        return new self($keys, $bytes);
    }

    /** @return array{entries: int, bytes: int} */
    public function summary(): array
    {
        return ['entries' => count($this->keys), 'bytes' => $this->bytes];
    }
}
