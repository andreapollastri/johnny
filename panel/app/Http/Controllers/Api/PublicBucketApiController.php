<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PublicBucket;
use App\Public\PublicBuckets;
use App\Public\ReadyPages;
use App\Services\JohnnyCliService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public buckets through the API: make one public with its domain and cache, read its state,
 * purge its cache, make it private.
 */
class PublicBucketApiController extends Controller
{
    public function __construct(
        private PublicBuckets $publics,
        private JohnnyCliService $johnny,
        private ReadyPages $pages,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => PublicBucket::query()->orderBy('bucket')->get()->map(fn (PublicBucket $p) => self::present($p))->values()]);
    }

    public function show(string $bucket): JsonResponse
    {
        $public = PublicBucket::query()->where('bucket', $bucket)->first();
        if ($public === null) {
            return response()->json(['message' => "{$bucket} is not public."], 404);
        }

        $state = $this->publics->status();

        return response()->json(['data' => self::present($public) + ['ready_pages' => $this->pages->shown($bucket, $public), 'certificate' => $public->domain ? ($state['certificates'][$public->domain] ?? 'pending') : null]]);
    }

    /**
     * Make it public, or change how: every field optional but the ones of rules(), with defaults.
     */
    public function update(Request $request, string $bucket): JsonResponse
    {
        if (! in_array($bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            return response()->json(['message' => 'Bucket not found.'], 404);
        }

        $current = PublicBucket::query()->where('bucket', $bucket)->first();
        $request->merge([
            'index_document' => $request->input('index_document', $current?->index_document ?? PublicBucket::INDEX_DOCUMENT),
            'cache_ttl' => $request->input('cache_ttl', $current?->cache_ttl ?? 3600),
            'browser_ttl' => $request->input('browser_ttl', $current?->browser_ttl ?? 300),
            'max_size_mb' => $request->input('max_size_mb', $current?->max_size_mb ?? 1024),
            'rules' => PublicBuckets::cleanRules((array) $request->input('rules', $current?->rules ?? [])),
        ]);
        foreach (['domain', 'error_document'] as $field) {
            if (! $request->exists($field)) {
                $request->merge([$field => $current?->{$field}]);
            }
        }
        $validated = $request->validate(PublicBuckets::rules($current));

        $public = $this->publics->save($bucket, $validated);

        return response()->json(['data' => self::present($public) + ['ready_pages' => $this->pages->shown($bucket, $public)]], $current ? 200 : 201);
    }

    /**
     * `{"paths": ["/index.html", "/assets/"]}`, or no paths for the whole cache.
     */
    public function purge(Request $request, string $bucket): JsonResponse
    {
        $request->validate(['paths' => ['nullable', 'array', 'max:200'], 'paths.*' => ['string', 'max:1024']]);
        if (! PublicBucket::query()->where('bucket', $bucket)->exists()) {
            return response()->json(['message' => "{$bucket} is not public."], 404);
        }

        $answer = $this->publics->purge($bucket, $request->input('paths', []));

        return ($answer['ok'] ?? false)
            ? response()->json(['removed' => (int) ($answer['removed'] ?? 0)])
            : response()->json(['message' => 'The cache could not be purged.', 'detail' => $answer['error'] ?? null], 502);
    }

    public function destroy(string $bucket): JsonResponse
    {
        $public = PublicBucket::query()->where('bucket', $bucket)->first();
        if ($public === null) {
            return response()->json(['message' => "{$bucket} is not public."], 404);
        }

        $this->publics->disable($public);

        return response()->json(['message' => "{$bucket} is private again."]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(PublicBucket $public): array
    {
        return [
            'bucket' => $public->bucket,
            'url' => $public->url(),
            'default_url' => $public->defaultUrl(),
            'domain' => $public->domain,
            'index_document' => $public->index_document,
            'error_document' => $public->error_document,
            'page_theme' => $public->page_theme,
            'cache_ttl' => $public->cache_ttl,
            'browser_ttl' => $public->browser_ttl,
            'max_size_mb' => $public->max_size_mb,
            'rules' => array_values($public->rules ?? []),
            'status' => $public->status,
            'message' => $public->message,
        ];
    }
}
