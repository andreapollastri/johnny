<?php

namespace App\Services;

use Aws\Result;
use ZipStream\ZipStream;

class BucketZipDownload
{
    public function __construct(private GarageS3 $garage) {}

    public function stream(string $bucket, string $prefix, string $search, Result $page): void
    {
        $zip = new ZipStream(defaultDeflateLevel: 1, sendHttpHeaders: false);
        while (true) {
            foreach ($page['Contents'] ?? [] as $object) {
                $key = $object['Key'];
                if ($key === $prefix) {
                    continue;
                }

                $name = $this->archivePath(substr($key, strlen($prefix)));
                if (str_ends_with($key, '/')) {
                    $zip->addDirectory($name);

                    continue;
                }

                $result = $this->garage->streamObject($bucket, $key);
                $stream = $result['Body'];
                try {
                    $zip->addFileFromPsr7Stream($name, $stream, exactSize: $result['ContentLength'] ?? null);
                } finally {
                    $stream->close();
                }
            }

            if (empty($page['IsTruncated'])) {
                break;
            }
            $page = $this->garage->recursivePage($bucket, $prefix.$search, $page['NextContinuationToken']);
        }
        $zip->finish();
    }

    // S3 keys can contain traversal segments or characters ZIP readers turn into separators.
    private function archivePath(string $relative): string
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
}
