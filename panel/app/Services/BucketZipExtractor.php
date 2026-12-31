<?php

namespace App\Services;

use GuzzleHttp\Psr7\MimeType;
use RuntimeException;
use UnexpectedValueException;
use ZipArchive;

class BucketZipExtractor
{
    private const MAX_ENTRIES = 5000;

    private const MAX_BYTES = 2_147_483_648;

    public function __construct(private GarageS3 $garage) {}

    public function extract(string $bucket, string $prefix, string $path): int
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnexpectedValueException('Cannot open this ZIP archive.');
        }

        $uploaded = 0;
        try {
            // Validate every destination before overwriting any existing objects.
            $entries = $this->entries($zip, $prefix);
            foreach ($entries as $index => $key) {
                try {
                    if (str_ends_with($key, '/')) {
                        $this->garage->createFolder($bucket, $key);
                    } else {
                        $this->uploadEntry($zip, $index, $bucket, $key);
                    }
                    $uploaded++;
                } catch (\Throwable $e) {
                    $progress = $uploaded ? " Entries already saved: {$uploaded}." : '';
                    throw new RuntimeException("Failed to extract {$key}.{$progress} ".$e->getMessage(), 0, $e);
                }
            }

            return $uploaded;
        } finally {
            $zip->close();
        }
    }

    /** @return array<int, string> */
    private function entries(ZipArchive $zip, string $prefix): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new UnexpectedValueException('A ZIP can contain at most 5,000 entries.');
        }

        $entries = [];
        $remaining = self::MAX_BYTES;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (! $stat || $stat['encryption_method'] !== ZipArchive::EM_NONE) {
                throw new UnexpectedValueException('Unreadable or password-protected ZIP entry.');
            }
            if ($stat['size'] < 0 || $stat['size'] > $remaining) {
                throw new UnexpectedValueException('The extracted ZIP exceeds 2 GiB.');
            }
            $remaining -= $stat['size'];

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
            $entries[$i] = $key;
        }

        if (! $entries) {
            throw new UnexpectedValueException('The ZIP is empty.');
        }

        return $entries;
    }

    private function uploadEntry(ZipArchive $zip, int $index, string $bucket, string $key): void
    {
        // Use one anonymous temporary file at a time, never an archive-supplied local path.
        $stat = $zip->statIndex($index);
        $source = $zip->getStreamIndex($index);
        $file = tmpfile();
        try {
            if (! $source || ! $file || stream_copy_to_stream($source, $file, $stat['size'] + 1) !== $stat['size']) {
                throw new RuntimeException('Cannot read the complete ZIP entry.');
            }
            $path = stream_get_meta_data($file)['uri'];
            if (hash_file('crc32b', $path) !== sprintf('%08x', $stat['crc'])) {
                throw new RuntimeException('The ZIP entry is corrupt.');
            }
            $this->garage->uploadFile($bucket, $key, $path, MimeType::fromFilename($key));
        } finally {
            if ($source) {
                fclose($source);
            }
            if ($file) {
                fclose($file);
            }
        }
    }
}
