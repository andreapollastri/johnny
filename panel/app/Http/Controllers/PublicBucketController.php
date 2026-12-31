<?php

namespace App\Http\Controllers;

use App\Models\PublicBucket;
use App\Public\PublicBuckets;
use App\Public\ReadyPages;
use App\Services\JohnnyCliService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The Public tab of a bucket, for admins: make it public, its domain, its cache, the purge.
 */
class PublicBucketController extends Controller
{
    public function __construct(
        private PublicBuckets $publics,
        private JohnnyCliService $johnny,
        private ReadyPages $pages,
    ) {}

    public function update(Request $request, string $bucket): RedirectResponse
    {
        if (! in_array($bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            abort(404);
        }

        $current = PublicBucket::query()->where('bucket', $bucket)->first();
        $request->merge(['rules' => PublicBuckets::cleanRules((array) $request->input('rules', []))]);
        $validated = $request->validate(PublicBuckets::rules($current), [
            'domain.regex' => 'A domain like cdn.example.com, in lower case.',
            'domain.unique' => 'Another public bucket has this domain.',
        ]);

        $public = $this->publics->save($bucket, $validated);

        return $this->back($bucket)->with('status', $public->status === PublicBucket::APPLIED
            ? ($current ? 'Saved.' : "{$bucket} is public at {$public->url()}")
            : 'Saved, but the server could not be set up: see below.');
    }

    /** A ready-made page as visitors see it, before choosing it. */
    public function preview(Request $request, string $page): Response
    {
        return response($this->pages->html($page, (string) $request->query('theme', 'auto')))->withHeaders([
            'Content-Security-Policy' => "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:",
        ]);
    }

    public function purge(Request $request, string $bucket): RedirectResponse
    {
        $request->validate(['paths' => ['nullable', 'string', 'max:20000']]);
        abort_unless(PublicBucket::query()->where('bucket', $bucket)->exists(), 404);

        $paths = array_values(array_filter(preg_split('/\R/', (string) $request->input('paths', '')), 'filled'));
        $answer = $this->publics->purge($bucket, $paths);

        return ($answer['ok'] ?? false)
            ? $this->back($bucket)->with('status', ($paths === [] ? 'The whole cache was emptied' : 'Purged').': '.((int) ($answer['removed'] ?? 0)).' cached '.(((int) ($answer['removed'] ?? 0)) === 1 ? 'file' : 'files').' removed.')
            : $this->back($bucket)->withErrors(['public' => $answer['error'] ?? 'The cache could not be purged.']);
    }

    public function destroy(string $bucket): RedirectResponse
    {
        $public = PublicBucket::query()->where('bucket', $bucket)->firstOrFail();
        $this->publics->disable($public);

        return $this->back($bucket)->with('status', "{$bucket} is private again: its address and its cache are gone.");
    }

    private function back(string $bucket): RedirectResponse
    {
        return redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'public']);
    }
}
