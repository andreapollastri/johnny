<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Metrics\BucketMetrics;
use App\Services\JohnnyCliService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The usage of a bucket over time, as the Usage tab charts it: size, objects and S3 calls.
 */
class UsageApiController extends Controller
{
    public function __invoke(Request $request, string $bucket, BucketMetrics $metrics, JohnnyCliService $johnny): JsonResponse
    {
        $validated = $request->validate(['range' => ['nullable', Rule::in(array_keys(BucketMetrics::RANGES))]]);
        if (! in_array($bucket, $johnny->listAllBucketNamesFromGarage(), true)) {
            return response()->json(['message' => 'Bucket not found.'], 404);
        }

        $range = $validated['range'] ?? '24h';
        $series = $metrics->series($bucket, $range, now());

        return response()->json(['data' => [
            'bucket' => $bucket,
            'range' => $range,
            'step_seconds' => $series['step'],
            'totals' => $series['totals'],
            'points' => array_map(fn (array $p) => ['at' => gmdate('c', $p['t'])] + array_diff_key($p, ['t' => 1]), $series['points']),
        ]]);
    }
}
