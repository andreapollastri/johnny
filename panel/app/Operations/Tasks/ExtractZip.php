<?php

namespace App\Operations\Tasks;

use App\Models\Operation;
use App\Operations\Failure;
use App\Operations\Progress;
use App\Operations\Task;
use App\Operations\ZipContents;
use App\Services\GarageS3;
use GuzzleHttp\Psr7\MimeType;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use UnexpectedValueException;
use ZipArchive;

/**
 * An uploaded ZIP, unpacked into a folder of a bucket: small files several at a time from memory,
 * large ones one by one through the disk. Entries go in their order, so a stop loses nothing.
 */
class ExtractZip implements Task
{
    /** Entries up to this size go from memory, several at once. */
    private const int SMALL = 4 * 1024 * 1024;

    private const int TOGETHER = 8;

    private const int TOGETHER_BYTES = 16 * 1024 * 1024;

    public function __construct(private GarageS3 $garage) {}

    public function run(Operation $operation, Progress $progress): string
    {
        $garage = $this->garage->internal();
        $prefix = (string) ($operation->payload['prefix'] ?? '');

        try {
            $zip = ZipContents::open($operation->archivePath());
        } catch (UnexpectedValueException $e) {
            throw new Failure($e->getMessage());
        }

        try {
            $contents = ZipContents::read($zip, $prefix);

            /** @var array<string, string> $batch bodies by key */
            $batch = [];
            $bytes = 0;
            $send = function () use ($garage, $operation, $progress, &$batch, &$bytes): void {
                if ($batch !== []) {
                    $garage->putObjects($operation->bucket, $batch);
                    $entries = count($batch);
                    [$sent, $batch, $bytes] = [$bytes, [], 0];
                    $progress->advance($entries, $sent);
                }
            };

            // The entries already extracted, when a worker goes on after another.
            foreach (array_slice($contents->keys, $operation->items_done, null, true) as $index => $key) {
                $size = (int) $zip->statIndex($index)['size'];

                if ($size > self::SMALL) {
                    $send();
                    $this->large($garage, $zip, $index, $operation, $key, $size, $progress);
                    $progress->advance(1, $size);

                    continue;
                }

                // Two entries with the same name keep their order: the last one wins.
                if (count($batch) >= self::TOGETHER || $bytes + $size > self::TOGETHER_BYTES || isset($batch[$key])) {
                    $send();
                }
                $batch[$key] = str_ends_with($key, '/') ? '' : $this->small($zip, $index, $key, $size);
                $bytes += $size;
            }
            $send();
        } catch (UnexpectedValueException $e) {
            throw new Failure($e->getMessage());
        } finally {
            $zip->close();
        }

        return number_format($operation->items_done).' '.Str::plural('file', $operation->items_done).' extracted into '.$operation->location().'.';
    }

    private function small(ZipArchive $zip, int $index, string $key, int $size): string
    {
        $data = $size === 0 ? '' : $zip->getFromIndex($index);
        if ($data === false || strlen($data) !== $size || crc32($data) !== $zip->statIndex($index)['crc']) {
            throw new Failure("{$key} is corrupt in the ZIP. The files before it are in the bucket.");
        }

        return $data;
    }

    private function large(GarageS3 $garage, ZipArchive $zip, int $index, Operation $operation, string $key, int $size, Progress $progress): void
    {
        $free = @disk_free_space($operation->directory());
        if ($free !== false && $size > $free - config('services.johnny.operations.disk_reserve')) {
            throw new Failure("There is not enough free disk space on the server to extract {$key}.");
        }

        // Never a path that comes from the archive.
        $path = $operation->directory().'/entry';
        $source = $zip->getStreamIndex($index);
        $file = fopen($path, 'wb');
        try {
            $hash = hash_init('crc32b');
            $read = 0;
            while ($source && $file && $read <= $size && ! feof($source)) {
                $data = fread($source, 1024 * 1024);
                if ($data === false || fwrite($file, $data) !== strlen($data)) {
                    break;
                }
                hash_update($hash, $data);
                $read += strlen($data);
                $progress->tick();
            }
            if ($read !== $size || hash_final($hash) !== sprintf('%08x', $zip->statIndex($index)['crc'])) {
                throw new Failure("{$key} is corrupt in the ZIP. The files before it are in the bucket.");
            }
            fclose($file);
            $file = null;

            $garage->uploadFile($operation->bucket, $key, $path, MimeType::fromFilename($key), $progress->tick(...));
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($file)) {
                fclose($file);
            }
            File::delete($path);
        }
    }
}
