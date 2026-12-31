<?php

namespace App\Operations\Tasks;

use App\Operations\Failure;
use App\Operations\Progress;
use App\Services\GarageS3;
use App\Services\ObjectsNotDeleted;

/**
 * Deletes everything under a prefix that was there at a given moment. What was uploaded later stays,
 * so an application that keeps writing never makes it last for ever. It can be stopped and started
 * again at any point: what is deleted is not listed any more.
 */
final class Sweep
{
    /** Times the listing is walked: the last one must find nothing left to delete. */
    private const int PASSES = 4;

    /** @return int how many newer objects were found and left */
    public static function clear(GarageS3 $garage, string $bucket, string $prefix, int $before, Progress $progress): int
    {
        for ($pass = 1; $pass <= self::PASSES; $pass++) {
            $newer = 0;
            $found = 0;
            $after = null;

            do {
                $page = $garage->recursivePage($bucket, $prefix, null, $after);
                $old = [];
                foreach ($page['Contents'] ?? [] as $object) {
                    $after = (string) $object['Key'];
                    if (isset($object['LastModified']) && $object['LastModified']->getTimestamp() > $before) {
                        $newer++;
                    } else {
                        $old[] = $after;
                    }
                }

                if ($old !== []) {
                    $found += count($old);
                    $progress->advance(self::delete($garage, $bucket, $old, $progress));
                }
                $progress->tick();
            } while (! empty($page['IsTruncated']));

            if ($found === 0) {
                return $newer;
            }
        }

        throw new Failure('Some objects are still listed after being deleted. Check the storage nodes, then try again.');
    }

    /** @param list<string> $keys */
    public static function delete(GarageS3 $garage, string $bucket, array $keys, Progress $progress): int
    {
        try {
            return $garage->deleteObjects($bucket, $keys);
        } catch (ObjectsNotDeleted $e) {
            $progress->operation->items_done += $e->deleted;

            throw $e;
        }
    }
}
