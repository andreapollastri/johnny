<?php

namespace App\Metrics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Counts the calls on the S3 API, per bucket, from Caddy's JSON access log of the S3 site
 * (/var/log/caddy/johnny-s3-access.log, written since migration 014). Each run reads what was
 * added since the last one; a rolled log starts again from its beginning.
 *
 * Path-style requests: /<bucket>/<key>. GET and HEAD of an object are reads, a GET of the bucket
 * is a listing, PUT and POST are writes, DELETE and POST ?delete are deletions. Only signed
 * requests count: the anonymous landing page is not a call on a bucket.
 */
class S3AccessLog
{
    private const STATE = 'metrics.access_log';

    /** At most this much of the log is read in one run. */
    private const MAX_BYTES = 64 * 1024 * 1024;

    public function __construct(private BucketMetrics $metrics) {}

    public static function path(): string
    {
        return (string) config('services.johnny.metrics.access_log', '/var/log/caddy/johnny-s3-access.log');
    }

    /**
     * @param  list<string>  $buckets  the buckets that exist: other first segments are not buckets
     * @return int|null lines counted, or null when the log cannot be read
     */
    public function collect(array $buckets, Carbon $now): ?int
    {
        $path = self::path();
        if (! is_readable($path)) {
            return null;
        }

        $state = json_decode((string) DB::table('settings')->where('key', self::STATE)->value('value'), true) ?: [];
        $inode = (int) @fileinode($path);
        $size = (int) @filesize($path);
        $offset = ($state['inode'] ?? null) === $inode && ($state['offset'] ?? 0) <= $size ? (int) $state['offset'] : 0;

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }

        fseek($handle, $offset);
        $known = array_flip($buckets);
        $oldest = $now->copy()->subDays(BucketMetrics::KEEP_FINE_DAYS)->timestamp;
        $counts = [];
        $lines = 0;
        $read = 0;

        while ($read < self::MAX_BYTES && ($line = fgets($handle)) !== false) {
            // A line still being written: next time.
            if (! str_ends_with($line, "\n")) {
                break;
            }
            $read += strlen($line);
            $offset += strlen($line);

            $entry = json_decode($line, true);
            if (! is_array($entry) || ($call = self::classify($entry)) === null) {
                continue;
            }
            [$bucket, $kind, $ts, $in, $out, $error] = $call;
            if (! isset($known[$bucket]) || $ts < $oldest) {
                continue;
            }

            $slot = BucketMetrics::slot(Carbon::createFromTimestampUTC((int) $ts))->timestamp;
            $c = &$counts[$bucket][$slot];
            $c ??= array_fill_keys(BucketMetrics::COUNTERS, 0);
            $c[$kind]++;
            $c['bytes_in'] += $in;
            $c['bytes_out'] += $out;
            $c['errors'] += $error ? 1 : 0;
            unset($c);
            $lines++;
        }
        fclose($handle);

        foreach ($counts as $bucket => $slots) {
            foreach ($slots as $slot => $values) {
                $this->metrics->addCalls($bucket, Carbon::createFromTimestampUTC($slot), $values);
            }
        }

        DB::table('settings')->updateOrInsert(['key' => self::STATE], [
            'value' => json_encode(['inode' => $inode, 'offset' => $offset]),
            'updated_at' => now(),
            'created_at' => now(),
        ]);

        return $lines;
    }

    /**
     * One log entry → [bucket, reads|writes|deletes|lists, unix time, bytes in, bytes out, error],
     * or null when it is not a signed call on a bucket.
     *
     * @param  array<string, mixed>  $entry
     * @return array{0: string, 1: string, 2: float, 3: int, 4: int, 5: bool}|null
     */
    public static function classify(array $entry): ?array
    {
        $request = $entry['request'] ?? null;
        if (! is_array($request)) {
            return null;
        }

        $uri = (string) ($request['uri'] ?? '');
        $headers = array_change_key_case((array) ($request['headers'] ?? []));
        $signed = isset($headers['authorization']) || str_contains($uri, 'X-Amz-Signature=');
        if (! $signed) {
            return null;
        }

        $path = (string) parse_url($uri, PHP_URL_PATH);
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $parts = explode('/', ltrim($path, '/'), 2);
        $bucket = rawurldecode($parts[0]);
        $key = $parts[1] ?? '';
        if ($bucket === '') {
            return null;
        }

        $method = strtoupper((string) ($request['method'] ?? 'GET'));
        $kind = match (true) {
            $method === 'DELETE' => 'deletes',
            $method === 'POST' && array_key_exists('delete', $query) => 'deletes',
            in_array($method, ['PUT', 'POST'], true) => 'writes',
            $key === '' => 'lists',
            default => 'reads',
        };

        $in = (int) (($headers['content-length'][0] ?? 0));
        $out = in_array($method, ['GET'], true) ? (int) ($entry['size'] ?? 0) : 0;
        $status = (int) ($entry['status'] ?? 200);

        return [$bucket, $kind, (float) ($entry['ts'] ?? time()), $kind === 'writes' ? $in : 0, $out, $status >= 400];
    }
}
