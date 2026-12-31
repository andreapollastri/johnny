<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mirror\Mirrors;
use App\Operations\Operations;
use App\Public\PublicBuckets;
use App\Services\GarageS3;
use App\Services\JohnnyCliService;
use App\Support\KeyScopes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class BucketApiController extends Controller
{
    public function __construct(
        private GarageS3 $garage,
        private JohnnyCliService $johnny
    ) {}

    public function index(Request $request): JsonResponse
    {
        try {
            $buckets = $this->garage->listBuckets();
        } catch (\Throwable $e) {
            $msg = str_contains($e->getMessage(), 'AccessDenied')
                ? 'The panel S3 key does not have permission to list buckets. Check GARAGE_* credentials in panel/.env.'
                : $e->getMessage();

            return response()->json([
                'message' => 'Could not list buckets.',
                'detail' => $msg,
            ], 503);
        }

        // A user's token lists the buckets assigned to them.
        $mine = $request->user()->bucketNames();
        if ($mine !== null) {
            $buckets = array_values(array_filter($buckets, fn (array $bucket) => in_array($bucket['name'], $mine, true)));
        }

        return response()->json(['data' => $buckets]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9][a-z0-9._-]{1,254}$/'],
        ]);

        $name = $validated['name'];

        $result = $this->johnny->createBucket($name);
        if (! $result->successful()) {
            return response()->json([
                'message' => 'Failed to create bucket.',
                'detail' => $this->johnny->errorDetail($result, 'Unknown error from johnny bucket create.'),
            ], 422);
        }

        $this->johnny->ensureDefaultSystemKeysOnBucket($name);

        return response()->json([
            'data' => [
                'name' => $name,
            ],
        ], 201);
    }

    public function show(string $bucket): JsonResponse
    {
        try {
            $buckets = $this->garage->listBuckets();
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Could not list buckets.',
                'detail' => $e->getMessage(),
            ], 503);
        }

        $meta = null;
        foreach ($buckets as $b) {
            if ($b['name'] === $bucket) {
                $meta = $b;
                break;
            }
        }

        if ($meta === null) {
            return response()->json(['message' => 'Bucket not found.'], 404);
        }

        [$keys, $raw] = $this->johnny->parseBucketInfo($bucket);
        $usage = $this->johnny->parseBucketUsage($raw);

        return response()->json([
            'data' => [
                'name' => $meta['name'],
                'created' => $meta['created'],
                'size' => $usage['size'],
                'objects' => $usage['objects'],
                'quotas' => ['max_size' => $usage['max_size'], 'max_objects' => $usage['max_objects']],
                'keys' => array_map(fn (array $key) => $key + ['scope' => KeyScopes::fromPermissions($key['permissions'])], $keys),
                'info_raw' => $raw !== '' ? $raw : null,
            ],
        ]);
    }

    public function destroy(Request $request, string $bucket): JsonResponse|Response
    {
        if (in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true)) {
            return response()->json([
                'message' => "The \"{$bucket}\" bucket is protected and cannot be deleted.",
            ], 403);
        }

        $result = $this->johnny->deleteBucket($bucket);
        if (! $result->successful()) {
            return response()->json([
                'message' => 'Failed to delete bucket.',
                'detail' => $this->johnny->errorDetail($result, 'Unknown error from johnny bucket delete.'),
            ], 422);
        }

        DB::table('bucket_user')->where('bucket', $bucket)->delete();
        app(Mirrors::class)->bucketDeleted($bucket, $request->user());
        app(PublicBuckets::class)->bucketDeleted($bucket);
        app(Operations::class)->bucketDeleted($bucket);

        return response()->noContent();
    }
}
