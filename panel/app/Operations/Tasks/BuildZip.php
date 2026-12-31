<?php

namespace App\Operations\Tasks;

use App\Models\Operation;
use App\Operations\Failure;
use App\Operations\Progress;
use App\Operations\Task;
use App\Operations\ZipWriter;
use App\Services\GarageS3;
use App\Support\Format;
use Aws\Exception\AwsException;
use Aws\Result;
use Generator;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * A folder, a selection or a whole bucket, written to a ZIP on the panel's disk to be downloaded.
 * The objects are listed first, so the size is known before anything is written; the small ones are
 * then read several at a time. An interrupted ZIP is made again from the beginning.
 */
class BuildZip implements Task
{
    /** Objects up to this size are read whole, several at once. */
    private const int SMALL = 4 * 1024 * 1024;

    private const int AHEAD = 8;

    /** Bytes a ZIP adds for each file, besides its name written twice. */
    private const int ENTRY_OVERHEAD = 200;

    public function __construct(private GarageS3 $garage) {}

    public function run(Operation $operation, Progress $progress): string
    {
        $garage = $this->garage->internal();
        $directory = $operation->directory();
        File::deleteDirectory($directory);
        File::ensureDirectoryExists($directory, 0750);

        $list = $directory.'/list';
        [$files, $bytes, $overhead] = $this->list($garage, $operation, $list, $progress);
        if ($files === 0) {
            throw new Failure('There are no files here to put in a ZIP.');
        }
        $this->checkSpace($operation, $bytes + $overhead);
        $progress->totals($files, $bytes);

        // Written under another name until it is whole.
        $partial = $directory.'/partial';
        $output = fopen($partial, 'wb') ?: throw new Failure('The ZIP cannot be written on the server.');
        try {
            $skipped = $this->write($garage, $operation, $list, $output, $progress);
        } finally {
            fclose($output);
        }
        clearstatcache(true, $partial);
        $size = (int) filesize($partial);
        File::move($partial, $operation->zipPath());
        File::delete($list);

        return number_format($files - $skipped).' '.Str::plural('file', $files - $skipped).', '.Format::bytes($size).'.'
            .($skipped > 0 ? ' '.number_format($skipped).' '.($skipped === 1 ? 'was' : 'were').' deleted in the meantime.' : '');
    }

    /**
     * What goes in, one JSON line per object: a bucket can hold more names than fit in memory.
     *
     * @return array{0: int, 1: int, 2: int} files, bytes, bytes the ZIP adds
     */
    private function list(GarageS3 $garage, Operation $operation, string $path, Progress $progress): array
    {
        $payload = $operation->payload;
        $base = (string) ($payload['prefix'] ?? '');
        $folders = $payload['folders'] ?? [];
        $keys = $payload['keys'] ?? [];
        $list = fopen($path, 'wb') ?: throw new Failure('The ZIP cannot be written on the server.');
        $files = $bytes = $overhead = 0;

        $add = function (string $key, int $size, int $modified) use ($list, $base, &$files, &$bytes, &$overhead): void {
            if ($key === $base) {
                return;
            }
            fwrite($list, json_encode([base64_encode($key), $size, $modified])."\n");
            // Folder markers are names, not files.
            $marker = str_ends_with($key, '/');
            $files += $marker ? 0 : 1;
            $bytes += $marker ? 0 : $size;
            $overhead += self::ENTRY_OVERHEAD + 2 * strlen($key);
        };

        try {
            foreach ($garage->headObjects($operation->bucket, $keys) as $object) {
                $add($object['key'], $object['size'], $object['modified']);
            }

            foreach ($keys === [] && $folders === [] ? [$base.($payload['q'] ?? '')] : $folders as $prefix) {
                $token = null;
                do {
                    $page = $garage->recursivePage($operation->bucket, $prefix, $token);
                    foreach ($page['Contents'] ?? [] as $object) {
                        $add((string) $object['Key'], (int) ($object['Size'] ?? 0), isset($object['LastModified']) ? $object['LastModified']->getTimestamp() : 0);
                    }
                    $token = ! empty($page['IsTruncated']) ? $page['NextContinuationToken'] : null;
                    $progress->tick();
                } while ($token !== null);
            }
        } finally {
            fclose($list);
        }

        return [$files, $bytes, $overhead];
    }

    /** Garage usually writes on the same disk: a ZIP must never fill it. */
    private function checkSpace(Operation $operation, int $needed): void
    {
        $free = @disk_free_space($operation->directory());
        $spare = $free === false ? null : max(0, (int) $free - (int) config('services.johnny.operations.disk_reserve'));
        if ($spare !== null && $needed > $spare) {
            // A whole folder can still go straight to the browser while it is made.
            $stream = ($operation->payload['folders'] ?? []) === [] && ($operation->payload['keys'] ?? []) === [];

            throw new Failure('This ZIP may take '.Format::bytes($needed).' and the server has '.Format::bytes($spare).' to spare.'
                .($stream ? ' It can be downloaded directly instead: keep the page open until the end.' : ' Download fewer files at a time.'), ['stream' => $stream]);
        }
    }

    /**
     * @param  resource  $output
     * @return int objects deleted since they were listed
     */
    private function write(GarageS3 $garage, Operation $operation, string $list, $output, Progress $progress): int
    {
        $zip = new ZipWriter($output);
        $base = strlen((string) ($operation->payload['prefix'] ?? ''));
        $skipped = 0;

        foreach ($this->read($garage, $operation->bucket, $list) as [$key, $modified, $object]) {
            $name = substr($key, $base);
            if ($object === null) {
                $zip->folder($name, $modified);

                continue;
            }

            try {
                $result = $object();
            } catch (AwsException $e) {
                if ($e->getStatusCode() !== 404) {
                    throw $e;
                }
                $skipped++;
                $progress->advance();

                continue;
            }

            $body = $result['Body'];
            try {
                $zip->file($name, $body, (int) $result['ContentLength'], $modified, fn (int $bytes) => $progress->advance(bytes: $bytes));
            } finally {
                $body->close();
            }
            $progress->advance(items: 1);

            $free = @disk_free_space($operation->directory());
            if ($free !== false && $free < config('services.johnny.operations.disk_reserve') / 2) {
                throw new Failure('The disk of the server is filling up: the ZIP was stopped and removed.');
            }
        }
        $zip->finish();

        return $skipped;
    }

    /**
     * The objects in the order of the list, with a function that gives the answer of Garage: the
     * small ones asked for a few ahead. Null for a folder marker.
     *
     * @return Generator<int, array{0: string, 1: int, 2: ?callable(): Result}>
     */
    private function read(GarageS3 $garage, string $bucket, string $list): Generator
    {
        $lines = fopen($list, 'rb');
        $next = function () use ($lines): ?array {
            $line = fgets($lines);
            if ($line === false) {
                return null;
            }
            [$key, $size, $modified] = json_decode($line, true);

            return [base64_decode($key), $size, $modified];
        };

        /** @var list<array{0: string, 1: int, 2: ?PromiseInterface}> $queue */
        $queue = [];
        $coming = $next();

        try {
            while ($queue !== [] || $coming !== null) {
                // A large object waits for the small ones before it, and is then read by itself.
                while ($coming !== null && count($queue) < self::AHEAD && $coming[1] <= self::SMALL) {
                    [$key, , $modified] = $coming;
                    $queue[] = [$key, $modified, str_ends_with($key, '/') ? null : $garage->getObjectAsync($bucket, $key)];
                    $coming = $next();
                }

                if ($queue !== []) {
                    [$key, $modified, $promise] = array_shift($queue);
                    yield [$key, $modified, $promise === null ? null : fn () => $promise->wait()];
                } else {
                    [$key, , $modified] = $coming;
                    yield [$key, $modified, fn () => $garage->streamObject($bucket, $key)];
                    $coming = $next();
                }
            }
        } finally {
            fclose($lines);
        }
    }
}
