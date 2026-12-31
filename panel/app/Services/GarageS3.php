<?php

namespace App\Services;

use Aws\Exception\AwsException;
use Aws\Result;
use Aws\S3\MultipartUploader;
use Aws\S3\S3Client;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Psr7\MimeType;

class GarageS3
{
    /** Lifecycle rules written by the panel; rules with other ids are left alone. */
    public const EXPIRE_RULE = 'johnny-expire';

    public const ABORT_UPLOADS_RULE = 'johnny-abort-uploads';

    /** Keys per page of a listing (the S3 maximum). */
    private const PAGE = 1000;

    /** Keys per DeleteObjects request, and how many go at once: Garage deletes the keys of a request
     * one after the other, so four requests of 250 take a third of the time of one of 1,000. */
    private const DELETE_BATCH = 250;

    private const DELETE_CONCURRENCY = 4;

    /** Files over this size are uploaded in parts (the SDK's own threshold). */
    private const MULTIPART_OVER = 16 * 1024 * 1024;

    /** Seconds without a byte after which a worker gives up on a request. */
    private const SILENCE = 200;

    /** Delete requests sent by this object, for the alerts on unusual activity (they count calls). */
    public int $deleteCalls = 0;

    private ?S3Client $client = null;

    private ?string $endpoint = null;

    private bool $background = false;

    /**
     * The same storage for the queue workers: through GARAGE_INTERNAL_ENDPOINT when there is one
     * (no Caddy, no TLS), and never waiting for ever.
     */
    public function internal(): static
    {
        $internal = clone $this;
        $internal->client = null;
        $internal->endpoint = (string) config('services.garage.internal_endpoint') ?: null;
        $internal->background = true;

        return $internal;
    }

    public function client(): S3Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $key = config('services.garage.key');
        $secret = config('services.garage.secret');
        // Share links need the public address; the background worker takes the local one when it is set.
        $endpoint = $this->endpoint ?: config('services.garage.endpoint');
        $region = config('services.garage.region', 'johnny');

        if (! $key || ! $secret || ! $endpoint) {
            throw new \RuntimeException('Garage S3 is not configured (GARAGE_* in .env).');
        }

        $this->client = new S3Client([
            'version' => '2006-03-01',
            'region' => $region,
            'endpoint' => $endpoint,
            'credentials' => [
                'key' => $key,
                'secret' => $secret,
            ],
            'use_path_style_endpoint' => true,
        ] + ($this->background ? [
            // A worker must not wait for ever on a connection nobody answers any more.
            'http' => ['connect_timeout' => 10, 'read_timeout' => self::SILENCE, 'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => self::SILENCE]],
        ] : []));

        return $this->client;
    }

    /**
     * @return list<array{name: string, created: ?string}>
     */
    public function listBuckets(): array
    {
        $res = $this->client()->listBuckets();
        $out = [];
        foreach ($res['Buckets'] ?? [] as $b) {
            $out[] = [
                'name' => $b['Name'],
                'created' => isset($b['CreationDate']) ? $b['CreationDate']->format('c') : null,
            ];
        }

        usort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * One recursive page, including empty folder markers. No delimiter or overall object limit.
     * It starts from a continuation token or, to walk a bucket whose keys are being deleted, after a key.
     */
    public function recursivePage(string $bucket, string $prefix = '', ?string $token = null, ?string $after = null): Result
    {
        $params = ['Bucket' => $bucket, 'Prefix' => $prefix, 'MaxKeys' => self::PAGE];
        if ($token !== null) {
            $params['ContinuationToken'] = $token;
        } elseif ($after !== null) {
            $params['StartAfter'] = $after;
        }
        $page = $this->list($params);
        if (! empty($page['IsTruncated']) && (empty($page['NextContinuationToken']) || $page['NextContinuationToken'] === $token)) {
            throw new \RuntimeException('Garage returned an incomplete listing.');
        }

        return $page;
    }

    /**
     * ListObjectsV2 with the names URL-encoded on the wire: a key can hold characters XML has no way
     * to write (a control character, say), and one of them would make the whole page unreadable.
     *
     * @param  array<string, mixed>  $params
     */
    private function list(array $params): Result
    {
        $page = $this->client()->listObjectsV2($params + ['EncodingType' => 'url']);
        if (($page['EncodingType'] ?? null) !== 'url') {
            return $page;
        }

        foreach (['Contents' => 'Key', 'CommonPrefixes' => 'Prefix'] as $list => $name) {
            if (! empty($page[$list])) {
                $page[$list] = array_map(fn (array $entry) => [$name => rawurldecode((string) $entry[$name])] + $entry, $page[$list]);
            }
        }

        return $page;
    }

    /**
     * Fetch a single body without buffering the object on the panel server. PHP's own streams read it,
     * not cURL, and Guzzle refuses the cURL options of internal(): read_timeout is there for both.
     */
    public function streamObject(string $bucket, string $key): Result
    {
        return $this->client()->getObject(['Bucket' => $bucket, 'Key' => $key, '@http' => ['stream' => true, 'curl' => []]]);
    }

    public function createBucket(string $name): void
    {
        $this->client()->createBucket(['Bucket' => $name]);
    }

    public function deleteBucket(string $name): void
    {
        $this->client()->deleteBucket(['Bucket' => $name]);
    }

    /**
     * One page of a "directory" listing (folders are S3 common prefixes).
     *
     * @return array{folders: list<string>, files: list<array{key: string, size: int, last_modified: ?string}>, next_token: ?string}
     */
    public function listObjects(string $bucket, string $prefix = '', ?string $continuationToken = null, int $maxKeys = 1000): array
    {
        $params = [
            'Bucket' => $bucket,
            'Prefix' => $prefix,
            'Delimiter' => '/',
            'MaxKeys' => $maxKeys,
        ];
        if ($continuationToken) {
            $params['ContinuationToken'] = $continuationToken;
        }

        $res = $this->list($params);

        $folders = [];
        foreach ($res['CommonPrefixes'] ?? [] as $cp) {
            $folders[] = $cp['Prefix'];
        }

        $files = [];
        foreach ($res['Contents'] ?? [] as $obj) {
            if ($obj['Key'] === $prefix) {
                continue;
            }
            $files[] = [
                'key' => $obj['Key'],
                'size' => (int) ($obj['Size'] ?? 0),
                'last_modified' => isset($obj['LastModified']) ? $obj['LastModified']->format('c') : null,
            ];
        }

        return [
            'folders' => $folders,
            'files' => $files,
            'next_token' => ! empty($res['IsTruncated']) ? ($res['NextContinuationToken'] ?? null) : null,
        ];
    }

    /**
     * @return array{size: int, count: int}
     */
    public function getBucketStats(string $bucket): array
    {
        $size = 0;
        $count = 0;
        $token = null;

        do {
            $params = ['Bucket' => $bucket, 'Delimiter' => ''];
            if ($token) {
                $params['ContinuationToken'] = $token;
            }

            $res = $this->list($params);

            foreach ($res['Contents'] ?? [] as $obj) {
                $size += (int) ($obj['Size'] ?? 0);
                $count++;
            }

            $token = $res['IsTruncated'] ? ($res['NextContinuationToken'] ?? null) : null;
        } while ($token);

        return ['size' => $size, 'count' => $count];
    }

    /**
     * @param  resource|string  $body
     * @param  array<string, string>  $metadata  kept with the object (x-amz-meta-…)
     */
    public function putObject(string $bucket, string $key, $body, ?string $contentType = null, array $metadata = []): void
    {
        $params = [
            'Bucket' => $bucket,
            'Key' => $key,
            'Body' => $body,
        ];
        if ($contentType) {
            $params['ContentType'] = $contentType;
        }
        if ($metadata !== []) {
            $params['Metadata'] = $metadata;
        }
        $this->client()->putObject($params);
    }

    /**
     * Several small objects at once, each from memory.
     *
     * @param  array<string, string>  $bodies  by key
     */
    public function putObjects(string $bucket, array $bodies): void
    {
        $puts = [];
        foreach ($bodies as $key => $body) {
            $puts[] = $this->client()->putObjectAsync(array_filter([
                'Bucket' => $bucket, 'Key' => (string) $key, 'Body' => $body,
                'ContentType' => str_ends_with((string) $key, '/') ? null : MimeType::fromFilename((string) $key),
            ], fn ($value) => $value !== null));
        }

        // All of them end before the first error is thrown: none is left half way.
        foreach (Utils::settle($puts)->wait() as $answer) {
            if ($answer['state'] === 'rejected') {
                throw $answer['reason'];
            }
        }
    }

    /** A small object, on its way: the promise gives its GetObject result. */
    public function getObjectAsync(string $bucket, string $key): PromiseInterface
    {
        return $this->client()->getObjectAsync(['Bucket' => $bucket, 'Key' => $key]);
    }

    /**
     * Size and date of a list of objects; those that do not exist (any more) are left out.
     *
     * @param  list<string>  $keys
     * @return list<array{key: string, size: int, modified: int}>
     */
    public function headObjects(string $bucket, array $keys): array
    {
        $found = [];
        foreach (array_chunk($keys, 8) as $some) {
            $heads = array_map(fn (string $key) => $this->client()->headObjectAsync(['Bucket' => $bucket, 'Key' => $key]), $some);
            foreach (Utils::settle($heads)->wait() as $i => $answer) {
                if ($answer['state'] === 'rejected') {
                    if ($answer['reason'] instanceof AwsException && $answer['reason']->getStatusCode() === 404) {
                        continue;
                    }

                    throw $answer['reason'];
                }
                $found[] = [
                    'key' => $some[$i],
                    'size' => (int) ($answer['value']['ContentLength'] ?? 0),
                    'modified' => isset($answer['value']['LastModified']) ? $answer['value']['LastModified']->getTimestamp() : 0,
                ];
            }
        }

        return $found;
    }

    /**
     * Zero-byte "folder/" marker so an empty folder shows up in listings.
     */
    public function createFolder(string $bucket, string $prefix): void
    {
        $this->putObject($bucket, rtrim($prefix, '/').'/', '');
    }

    /**
     * Upload a file from disk; large files go up in parts (multipart) without loading them in memory.
     * `$beforePart` is called as the parts of a large file leave: it can throw to stop there, and
     * nothing of the unfinished upload stays in the bucket.
     */
    public function uploadFile(string $bucket, string $key, string $path, ?string $contentType = null, ?\Closure $beforePart = null): void
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new \RuntimeException("Cannot read {$path}.");
        }

        $params = $contentType ? ['ContentType' => $contentType] : [];

        try {
            if ($beforePart === null || filesize($path) <= self::MULTIPART_OVER) {
                $this->client()->upload($bucket, $key, $stream, 'private', ['params' => $params]);

                return;
            }

            $uploader = new MultipartUploader($this->client(), $stream, [
                'bucket' => $bucket,
                'key' => $key,
                'params' => $params,
                'before_upload' => fn () => $beforePart(),
            ]);

            try {
                $uploader->upload();
            } catch (\Throwable $e) {
                $id = $uploader->getState()->getId();
                if (! empty($id['UploadId'])) {
                    rescue(fn () => $this->client()->abortMultipartUpload($id), report: false);
                }

                throw $e;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Every object under a prefix, in all its subfolders, up to $limit.
     *
     * @return array{files: list<array{key: string, size: int, last_modified: ?string}>, truncated: bool}
     */
    public function listAll(string $bucket, string $prefix = '', int $limit = 10000): array
    {
        $files = [];
        $token = null;

        do {
            $params = ['Bucket' => $bucket, 'Prefix' => $prefix, 'MaxKeys' => min(1000, $limit - count($files))];
            if ($token !== null) {
                $params['ContinuationToken'] = $token;
            }

            $res = $this->list($params);
            foreach ($res['Contents'] ?? [] as $obj) {
                // Folder markers (keys ending in /) are not files.
                if (str_ends_with((string) $obj['Key'], '/')) {
                    continue;
                }
                $files[] = [
                    'key' => (string) $obj['Key'],
                    'size' => (int) ($obj['Size'] ?? 0),
                    'last_modified' => isset($obj['LastModified']) ? $obj['LastModified']->format('c') : null,
                ];
            }
            $token = ! empty($res['IsTruncated']) ? ($res['NextContinuationToken'] ?? null) : null;
        } while ($token !== null && count($files) < $limit);

        return ['files' => $files, 'truncated' => $token !== null];
    }

    /**
     * Save an object to a file on disk, streamed.
     */
    public function downloadTo(string $bucket, string $key, string $path): void
    {
        $this->client()->getObject(['Bucket' => $bucket, 'Key' => $key, 'SaveAs' => $path]);
    }

    /**
     * GetObject result: Body (stream), ContentType, ContentLength, ContentRange, …
     * $range is an HTTP Range value ("bytes=0-1023") for a partial read.
     */
    public function getObject(string $bucket, string $key, ?string $range = null): Result
    {
        $params = ['Bucket' => $bucket, 'Key' => $key];
        if ($range !== null && $range !== '') {
            $params['Range'] = $range;
        }

        return $this->client()->getObject($params);
    }

    /**
     * @return array{key: string, size: int, content_type: ?string, etag: ?string, last_modified: ?string}
     */
    public function headObject(string $bucket, string $key): array
    {
        $res = $this->client()->headObject(['Bucket' => $bucket, 'Key' => $key]);

        return [
            'key' => $key,
            'size' => (int) ($res['ContentLength'] ?? 0),
            'content_type' => isset($res['ContentType']) ? (string) $res['ContentType'] : null,
            'etag' => isset($res['ETag']) ? trim((string) $res['ETag'], '"') : null,
            'last_modified' => isset($res['LastModified']) ? $res['LastModified']->format('c') : null,
        ];
    }

    /**
     * @return array<string, string>|null what was written with putObject's $metadata; null without the object
     */
    public function objectMetadata(string $bucket, string $key): ?array
    {
        try {
            return $this->client()->headObject(['Bucket' => $bucket, 'Key' => $key])['Metadata'] ?? [];
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }

            throw $e;
        }
    }

    public function objectExists(string $bucket, string $key): bool
    {
        try {
            $this->client()->headObject(['Bucket' => $bucket, 'Key' => $key]);
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    /**
     * Server-side copy inside one bucket (used with deleteObject to rename or move).
     */
    public function copyObject(string $bucket, string $from, string $to): void
    {
        $this->client()->copyObject([
            'Bucket' => $bucket,
            'Key' => $to,
            'CopySource' => S3Client::encodeKey($bucket.'/'.$from),
        ]);
    }

    public function deleteObject(string $bucket, string $key): void
    {
        $this->deleteCalls++;
        $this->client()->deleteObject([
            'Bucket' => $bucket,
            'Key' => $key,
        ]);
    }

    /**
     * Delete many objects, a few requests at a time. Returns how many were deleted.
     *
     * @param  list<string>  $keys
     *
     * @throws ObjectsNotDeleted
     */
    public function deleteObjects(string $bucket, array $keys): int
    {
        $keys = array_values(array_unique($keys));
        // DeleteObjects sends the names as XML: those XML cannot write are deleted one by one, by URL.
        $byUrl = array_values(array_filter($keys, fn (string $key) => preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFE}\x{FFFF}]/u', $key) !== 0));
        $batches = array_chunk($byUrl === [] ? $keys : array_values(array_diff($keys, $byUrl)), self::DELETE_BATCH);

        $deleted = 0;
        $error = null;

        foreach (array_chunk($batches, self::DELETE_CONCURRENCY) as $round) {
            $answers = Utils::settle(array_map(fn (array $batch) => $this->client()->deleteObjectsAsync([
                'Bucket' => $bucket,
                'Delete' => ['Objects' => array_map(fn (string $key) => ['Key' => $key], $batch), 'Quiet' => true],
            ]), $round))->wait();
            $this->deleteCalls += count($round);

            foreach ($answers as $i => $answer) {
                if ($answer['state'] === 'rejected') {
                    $error ??= $answer['reason'];

                    continue;
                }

                $failed = $answer['value']['Errors'] ?? [];
                $deleted += count($round[$i]) - count($failed);
                if ($failed !== []) {
                    $error ??= new \RuntimeException(sprintf(
                        'Could not delete %s: %s',
                        $failed[0]['Key'] ?? 'an object',
                        $failed[0]['Message'] ?? $failed[0]['Code'] ?? 'unknown error',
                    ));
                }
            }

            if ($error !== null) {
                throw new ObjectsNotDeleted($deleted, $error);
            }
        }

        foreach ($byUrl as $key) {
            try {
                $this->deleteObject($bucket, $key);
            } catch (AwsException $e) {
                throw new ObjectsNotDeleted($deleted, $e);
            }
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Drop the multipart uploads started before a moment and never completed: they hold disk space
     * and no listing shows them. Returns how many went.
     */
    public function abortUploads(string $bucket, int $before): int
    {
        $aborted = 0;
        $marker = [];

        do {
            $page = $this->client()->listMultipartUploads(['Bucket' => $bucket, 'EncodingType' => 'url'] + $marker);
            $encoded = ($page['EncodingType'] ?? null) === 'url';
            foreach ($page['Uploads'] ?? [] as $upload) {
                if (isset($upload['Initiated']) && $upload['Initiated']->getTimestamp() <= $before) {
                    $key = $encoded ? rawurldecode((string) $upload['Key']) : $upload['Key'];
                    $this->client()->abortMultipartUpload(['Bucket' => $bucket, 'Key' => $key, 'UploadId' => $upload['UploadId']]);
                    $aborted++;
                }
            }
            $nextKey = $page['NextKeyMarker'] ?? null;
            $next = array_filter([
                'KeyMarker' => $encoded && $nextKey !== null ? rawurldecode((string) $nextKey) : $nextKey,
                'UploadIdMarker' => $page['NextUploadIdMarker'] ?? null,
            ]);
            $more = ! empty($page['IsTruncated']) && $next !== [] && $next !== $marker;
            $marker = $next;
        } while ($more);

        return $aborted;
    }

    /**
     * A URL anyone can GET the object with until it expires (SigV4 allows at most 7 days).
     */
    public function presignedUrl(string $bucket, string $key, int $seconds): string
    {
        $command = $this->client()->getCommand('GetObject', ['Bucket' => $bucket, 'Key' => $key]);
        $seconds = max(60, min(604800, $seconds));

        return (string) $this->client()->createPresignedRequest($command, "+{$seconds} seconds")->getUri();
    }

    /**
     * The first CORS rule of the bucket, in the shape the settings form edits; `rules` counts
     * all of them (other tools may have written more than one).
     *
     * @return array{origins: list<string>, methods: list<string>, headers: list<string>, max_age: int, rules: int}
     */
    public function getCors(string $bucket): array
    {
        $rules = [];

        try {
            $rules = $this->client()->getBucketCors(['Bucket' => $bucket])['CORSRules'] ?? [];
        } catch (AwsException $e) {
            if (! $this->isMissingConfiguration($e)) {
                throw $e;
            }
        }

        $first = $rules[0] ?? [];

        return [
            'origins' => array_values((array) ($first['AllowedOrigins'] ?? [])),
            'methods' => array_values((array) ($first['AllowedMethods'] ?? [])),
            'headers' => array_values((array) ($first['AllowedHeaders'] ?? [])),
            'max_age' => (int) ($first['MaxAgeSeconds'] ?? 3600),
            'rules' => count($rules),
        ];
    }

    /**
     * Replace the bucket's CORS configuration with one rule; no origins removes it.
     *
     * @param  list<string>  $origins
     * @param  list<string>  $methods
     * @param  list<string>  $headers
     */
    public function putCors(string $bucket, array $origins, array $methods, array $headers = ['*'], int $maxAge = 3600): void
    {
        if ($origins === [] || $methods === []) {
            $this->client()->deleteBucketCors(['Bucket' => $bucket]);

            return;
        }

        $this->client()->putBucketCors([
            'Bucket' => $bucket,
            'CORSConfiguration' => [
                'CORSRules' => [[
                    'AllowedOrigins' => array_values($origins),
                    'AllowedMethods' => array_values($methods),
                    'AllowedHeaders' => array_values($headers ?: ['*']),
                    'ExposeHeaders' => ['ETag'],
                    'MaxAgeSeconds' => $maxAge,
                ]],
            ],
        ]);
    }

    /**
     * The two lifecycle rules the panel manages; `other_rules` counts rules written by other tools.
     *
     * @return array{expire_days: ?int, expire_prefix: string, abort_days: ?int, other_rules: int}
     */
    public function getLifecycle(string $bucket): array
    {
        $out = ['expire_days' => null, 'expire_prefix' => '', 'abort_days' => null, 'other_rules' => 0];

        foreach ($this->lifecycleRules($bucket) as $rule) {
            $enabled = ($rule['Status'] ?? '') === 'Enabled';

            if (($rule['ID'] ?? '') === self::EXPIRE_RULE) {
                $out['expire_days'] = $enabled && isset($rule['Expiration']['Days']) ? (int) $rule['Expiration']['Days'] : null;
                $out['expire_prefix'] = (string) ($rule['Filter']['Prefix'] ?? $rule['Prefix'] ?? '');
            } elseif (($rule['ID'] ?? '') === self::ABORT_UPLOADS_RULE) {
                $days = $rule['AbortIncompleteMultipartUpload']['DaysAfterInitiation'] ?? null;
                $out['abort_days'] = $enabled && $days !== null ? (int) $days : null;
            } else {
                $out['other_rules']++;
            }
        }

        return $out;
    }

    /**
     * Write the panel's lifecycle rules (null removes one), keeping rules written by other tools.
     */
    public function putLifecycle(string $bucket, ?int $expireDays, string $expirePrefix, ?int $abortDays): void
    {
        $rules = array_values(array_filter(
            $this->lifecycleRules($bucket),
            fn (array $rule) => ! in_array($rule['ID'] ?? '', [self::EXPIRE_RULE, self::ABORT_UPLOADS_RULE], true),
        ));

        if ($expireDays !== null) {
            $rules[] = [
                'ID' => self::EXPIRE_RULE,
                'Status' => 'Enabled',
                'Filter' => ['Prefix' => $expirePrefix],
                'Expiration' => ['Days' => $expireDays],
            ];
        }

        if ($abortDays !== null) {
            $rules[] = [
                'ID' => self::ABORT_UPLOADS_RULE,
                'Status' => 'Enabled',
                'Filter' => ['Prefix' => ''],
                'AbortIncompleteMultipartUpload' => ['DaysAfterInitiation' => $abortDays],
            ];
        }

        if ($rules === []) {
            $this->client()->deleteBucketLifecycle(['Bucket' => $bucket]);

            return;
        }

        $this->client()->putBucketLifecycleConfiguration([
            'Bucket' => $bucket,
            'LifecycleConfiguration' => ['Rules' => $rules],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lifecycleRules(string $bucket): array
    {
        try {
            return array_values((array) ($this->client()->getBucketLifecycleConfiguration(['Bucket' => $bucket])['Rules'] ?? []));
        } catch (AwsException $e) {
            if (! $this->isMissingConfiguration($e)) {
                throw $e;
            }
        }

        return [];
    }

    /**
     * S3 answers 404 NoSuch…Configuration when a bucket has no CORS or lifecycle rules (Garage: 204).
     */
    private function isMissingConfiguration(AwsException $e): bool
    {
        $code = (string) $e->getAwsErrorCode();

        return in_array($code, ['NoSuchCORSConfiguration', 'NoSuchLifecycleConfiguration'], true)
            || ($e->getStatusCode() === 404 && $code !== 'NoSuchBucket');
    }
}
