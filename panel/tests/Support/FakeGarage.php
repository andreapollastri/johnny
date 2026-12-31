<?php

namespace Tests\Support;

use App\Services\GarageS3;
use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Closure;
use DateTimeImmutable;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;

/**
 * GarageS3 on a bucket held in memory: the commands of the real client, answered by an array. Every
 * bucket name is the same bucket.
 */
class FakeGarage extends GarageS3
{
    /** @var array<string, array{body: string, modified: int, type: ?string}> */
    public array $objects = [];

    /** @var array<string, array{key: string, started: int}> unfinished uploads, by id */
    public array $uploads = [];

    /** @var list<CommandInterface> */
    public array $sent = [];

    /** Called with each command before it is answered; what it throws is the answer. */
    public ?Closure $before = null;

    private ?S3Client $fake = null;

    /** The queue workers' client is the same fake. */
    public function internal(): static
    {
        return $this;
    }

    public function put(string $key, string $body = 'x', ?int $modified = null, ?string $type = null): static
    {
        $this->objects[$key] = ['body' => $body, 'modified' => $modified ?? now()->getTimestamp() - 60, 'type' => $type];

        return $this;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(strval(...), array_keys($this->objects));
    }

    /** @return list<CommandInterface> */
    public function commands(string $name): array
    {
        return array_values(array_filter($this->sent, fn (CommandInterface $command) => $command->getName() === $name));
    }

    public function client(): S3Client
    {
        return $this->fake ??= new S3Client([
            'version' => '2006-03-01', 'region' => 'johnny', 'endpoint' => 'https://s3.example.com',
            'use_path_style_endpoint' => true, 'credentials' => ['key' => 'GKtest', 'secret' => 'secret'],
            'handler' => fn (CommandInterface $command): PromiseInterface => $this->answer($command),
        ]);
    }

    private function answer(CommandInterface $command): PromiseInterface
    {
        $this->sent[] = $command;

        try {
            if ($this->before !== null) {
                ($this->before)($command);
            }

            return Create::promiseFor(new Result(match ($command->getName()) {
                'ListObjectsV2' => $this->page($command),
                'DeleteObjects' => $this->delete(array_column($command['Delete']['Objects'], 'Key')),
                'DeleteObject' => $this->delete([$command['Key']]),
                'HeadObject' => $this->head($command),
                'GetObject' => $this->head($command) + ['Body' => Utils::streamFor($this->objects[$command['Key']]['body'])],
                'PutObject' => $this->written($command),
                'ListMultipartUploads' => $this->unfinished(),
                'AbortMultipartUpload' => $this->abort($command['UploadId']),
            }));
        } catch (S3Exception $e) {
            return Create::rejectionFor($e);
        }
    }

    private function page(CommandInterface $command): array
    {
        ksort($this->objects, SORT_STRING);
        $after = (string) ($command['ContinuationToken'] ?? $command['StartAfter'] ?? '');
        $keys = array_values(array_filter($this->keys(), fn (string $key) => str_starts_with($key, (string) $command['Prefix']) && strcmp($key, $after) > 0));
        $page = array_slice($keys, 0, $command['MaxKeys'] ?? 1000);

        return [
            'EncodingType' => 'url',
            'IsTruncated' => count($keys) > count($page),
            'NextContinuationToken' => count($keys) > count($page) ? end($page) : null,
            'Contents' => array_map(fn (string $key) => [
                'Key' => rawurlencode($key), 'Size' => strlen($this->objects[$key]['body']),
                'LastModified' => new DateTimeImmutable('@'.$this->objects[$key]['modified']),
            ], $page),
        ];
    }

    /** @param list<string> $keys */
    private function delete(array $keys): array
    {
        $this->objects = array_diff_key($this->objects, array_flip($keys));

        return [];
    }

    private function head(CommandInterface $command): array
    {
        $object = $this->objects[$command['Key']] ?? throw self::error($command, 'NoSuchKey', 404);

        return ['ContentLength' => strlen($object['body']), 'ContentType' => $object['type'], 'LastModified' => new DateTimeImmutable('@'.$object['modified']), 'Metadata' => $object['meta'] ?? []];
    }

    private function written(CommandInterface $command): array
    {
        $this->put($command['Key'], (string) $command['Body'], now()->getTimestamp(), $command['ContentType']);
        $this->objects[$command['Key']]['meta'] = $command['Metadata'] ?? [];

        return [];
    }

    private function unfinished(): array
    {
        return ['Uploads' => array_map(fn (string $id) => [
            'Key' => $this->uploads[$id]['key'], 'UploadId' => $id, 'Initiated' => new DateTimeImmutable('@'.$this->uploads[$id]['started']),
        ], array_keys($this->uploads))];
    }

    private function abort(string $id): array
    {
        unset($this->uploads[$id]);

        return [];
    }

    public static function error(CommandInterface $command, string $code, int $status): S3Exception
    {
        return new S3Exception($code, $command, ['code' => $code, 'message' => $code, 'response' => new Response($status)]);
    }
}
