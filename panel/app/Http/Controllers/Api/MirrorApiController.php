<?php

namespace App\Http\Controllers\Api;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Mirror\Mirrors;
use App\Models\BucketMirror;
use App\Services\JohnnyCliService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mirrors through the API: turn one on with its rules, read its state, change its rules, run it,
 * unlock a frozen history, turn it off (which deletes the mirror bucket and its history).
 */
class MirrorApiController extends Controller
{
    public function __construct(
        private Mirrors $mirrors,
        private JohnnyCliService $johnny,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => BucketMirror::query()->orderBy('bucket')->get()->map(fn (BucketMirror $m) => self::present($m))->values()]);
    }

    public function show(string $bucket): JsonResponse
    {
        $mirror = BucketMirror::query()->where('bucket', $bucket)->first();

        return $mirror === null
            ? response()->json(['message' => "{$bucket} is not mirrored."], 404)
            : response()->json(['data' => self::present($mirror)]);
    }

    /**
     * `{"rules": [{"every": "daily", "at": "04:00", "keep_days": 7}]}`; without rules, the default.
     */
    public function store(Request $request, string $bucket): JsonResponse
    {
        if (! in_array($bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            return response()->json(['message' => 'Bucket not found.'], 404);
        }
        if (BucketMirror::query()->where('bucket', $bucket)->exists()) {
            return response()->json(['message' => "{$bucket} is already mirrored."], 409);
        }

        $mirror = $this->mirrors->enable($bucket, $this->rules($request, BucketMirror::DEFAULT_RULES));
        Audit::action('mirrors.enabled', $mirror, ['rules' => $mirror->rules, 'via' => 'api']);

        return response()->json(['data' => self::present($mirror)], 201);
    }

    public function update(Request $request, string $bucket): JsonResponse
    {
        $mirror = $this->mirror($bucket);
        if ($mirror instanceof JsonResponse) {
            return $mirror;
        }

        $mirror->forceFill(['rules' => $this->rules($request, null)])->save();
        Audit::action('mirrors.rules-changed', $mirror, ['rules' => $mirror->rules, 'via' => 'api']);

        return response()->json(['data' => self::present($mirror)]);
    }

    public function run(string $bucket): JsonResponse
    {
        $mirror = $this->mirror($bucket);
        if ($mirror instanceof JsonResponse) {
            return $mirror;
        }
        if ($mirror->isRunning()) {
            return response()->json(['message' => 'The mirror is running already.'], 409);
        }

        $this->mirrors->runNow($mirror);
        Audit::action('mirrors.run', $mirror, ['via' => 'api']);

        return response()->json(['message' => 'The mirror is running.', 'data' => self::present($mirror)], 202);
    }

    public function unlock(string $bucket): JsonResponse
    {
        $mirror = $this->mirror($bucket);
        if ($mirror instanceof JsonResponse) {
            return $mirror;
        }
        if ($mirror->isFrozen()) {
            $this->mirrors->unlock($mirror);
        }

        return response()->json(['data' => self::present($mirror->fresh())]);
    }

    public function destroy(Request $request, string $bucket): JsonResponse
    {
        $mirror = $this->mirror($bucket);
        if ($mirror instanceof JsonResponse) {
            return $mirror;
        }

        Audit::action('mirrors.disabled', $mirror, ['via' => 'api']);

        return response()->json(['message' => $this->mirrors->disable($mirror, $request->user()) === null
            ? "{$mirror->mirror_bucket} is deleted."
            : "{$mirror->mirror_bucket} and its history are being deleted."], 202);
    }

    private function mirror(string $bucket): BucketMirror|JsonResponse
    {
        $mirror = BucketMirror::query()->where('bucket', $bucket)->first();

        return match (true) {
            $mirror === null => response()->json(['message' => "{$bucket} is not mirrored."], 404),
            $mirror->status === BucketMirror::REMOVING => response()->json(['message' => 'The mirror is being deleted.'], 409),
            default => $mirror,
        };
    }

    /**
     * @param  list<array<string, mixed>>|null  $default  used when no rules are sent
     * @return list<array{every: string, at: string, day: int, keep_days: int}>
     */
    private function rules(Request $request, ?array $default): array
    {
        if ($default !== null && ! $request->has('rules')) {
            return $default;
        }

        $validated = $request->validate(Mirrors::validationRules());

        return Mirrors::normalize($validated['rules']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(BucketMirror $mirror): array
    {
        return [
            'bucket' => $mirror->bucket,
            'mirror_bucket' => $mirror->mirror_bucket,
            'rules' => $mirror->rules,
            'status' => $mirror->isRunning() ? BucketMirror::RUNNING : $mirror->status,
            'message' => $mirror->message,
            'stats' => $mirror->stats,
            'progress' => $mirror->isRunning() ? $mirror->progress : null,
            'last_run_at' => $mirror->finished_at?->toIso8601String(),
            'next_run_at' => $mirror->status === BucketMirror::REMOVING ? null : $mirror->nextRunAt()?->toIso8601String(),
            'frozen' => $mirror->isFrozen(),
            'frozen_at' => $mirror->frozen_at?->toIso8601String(),
            'frozen_reason' => $mirror->frozen_reason,
        ];
    }
}
