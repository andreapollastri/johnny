<?php

namespace App\Services;

use App\Operations\ZipWriter;
use Aws\Result;

/**
 * A ZIP sent to the browser while it is made, without touching the disk: for the folders too large
 * for the server to prepare one (see App\Operations\Tasks\BuildZip).
 */
class BucketZipDownload
{
    public function __construct(private GarageS3 $garage) {}

    public function stream(string $bucket, string $prefix, string $search, Result $page): void
    {
        $zip = new ZipWriter;
        while (true) {
            foreach ($page['Contents'] ?? [] as $object) {
                $key = $object['Key'];
                if ($key === $prefix) {
                    continue;
                }

                $name = substr($key, strlen($prefix));
                $modified = isset($object['LastModified']) ? $object['LastModified']->getTimestamp() : 0;
                if (str_ends_with($key, '/')) {
                    $zip->folder($name, $modified);

                    continue;
                }

                $result = $this->garage->streamObject($bucket, $key);
                try {
                    $zip->file($name, $result['Body'], (int) $result['ContentLength'], $modified);
                } finally {
                    $result['Body']->close();
                }
            }

            if (empty($page['IsTruncated'])) {
                break;
            }
            $page = $this->garage->recursivePage($bucket, $prefix.$search, $page['NextContinuationToken']);
        }
        $zip->finish();
    }
}
