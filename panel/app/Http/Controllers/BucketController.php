<?php

namespace App\Http\Controllers;

use App\Access\KeyAccess;
use App\Metrics\BucketMetrics;
use App\Metrics\S3AccessLog;
use App\Mirror\Mirrors;
use App\Models\BucketMirror;
use App\Models\Operation;
use App\Models\PublicBucket;
use App\Operations\Failure;
use App\Operations\Operations;
use App\Public\PublicBuckets;
use App\Public\ReadyPages;
use App\Services\GarageS3;
use App\Services\GlobalKeys;
use App\Services\JohnnyCliService;
use App\Support\Format;
use App\Support\KeyScopes;
use App\Support\PanelSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BucketController extends Controller
{
    /** Objects per page in the file browser. */
    private const PAGE_SIZE = 200;

    private const TABS = ['objects', 'usage', 'keys', 'connect', 'public', 'mirror', 'settings'];

    public function __construct(
        private GarageS3 $garage,
        private JohnnyCliService $johnny,
        private GlobalKeys $globalKeys,
        private KeyAccess $keyAccess,
        private Mirrors $mirrors,
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $error = '';
        try {
            $buckets = $this->garage->listBuckets();
        } catch (\Throwable $e) {
            $buckets = [];
            $error = str_contains($e->getMessage(), 'AccessDenied')
                ? 'The panel S3 key does not have permission to list buckets. Check GARAGE_* credentials in panel/.env.'
                : $e->getMessage();
        }

        // The default bucket is Johnny's own: listed only when an admin chose to show it.
        $buckets = PanelSettings::withoutHidden($buckets);

        // A user sees the buckets assigned to them.
        $mine = $request->user()->bucketNames();
        if ($mine !== null) {
            $buckets = array_values(array_filter($buckets, fn (array $bucket) => in_array($bucket['name'], $mine, true)));
        }

        // The "Jump to…" palette asks for the names only.
        if ($request->expectsJson()) {
            return response()->json(['buckets' => array_column($buckets, 'name')]);
        }

        return view('buckets.index', [
            'buckets' => $buckets,
            'error' => $error,
            'protectedBuckets' => JohnnyCliService::PROTECTED_BUCKETS,
            'isAdmin' => $request->user()->isAdmin(),
            'mirrorOf' => BucketMirror::mirrorBuckets(),
            'mirrored' => array_flip(BucketMirror::mirrorBuckets()),
            'publicBuckets' => PublicBucket::query()->pluck('bucket')->flip()->all(),
            'removing' => BucketMirror::query()->where('status', BucketMirror::REMOVING)->pluck('mirror_bucket')->flip()->map(fn () => true)->all(),
            'frozen' => BucketMirror::query()->whereNotNull('frozen_at')->pluck('mirror_bucket')->flip()->map(fn () => true)->all(),
        ]);
    }

    public function show(Request $request, string $bucket): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'objects';
        // The Mirror tab is for admins, on buckets that are not mirrors themselves.
        if ($tab === 'mirror' && (! $request->user()->isAdmin() || BucketMirror::isMirrorBucket($bucket))) {
            $tab = 'objects';
        }
        // Public: for admins, not on mirrors nor on the default bucket.
        if ($tab === 'public' && (! $request->user()->isAdmin() || BucketMirror::isMirrorBucket($bucket) || in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true))) {
            $tab = 'objects';
        }
        $public = PublicBucket::query()->where('bucket', $bucket)->first();
        $publicState = $tab === 'public' && $public !== null ? app(PublicBuckets::class)->status() : null;
        $prefix = (string) $request->query('prefix', '');
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $token = $request->query('token');

        $objects = [];
        $folders = [];
        $nextToken = null;
        $objectsError = '';
        $authorizedKeys = [];
        $bucketInfoRaw = '';
        $allKeys = [];
        $globalKeys = [];
        $usage = null;
        $cors = null;
        $lifecycle = null;
        $settingsErrors = [];

        if ($tab === 'objects') {
            try {
                // S3 can only search by key prefix: the filter matches names that start with it.
                $result = $this->garage->listObjects($bucket, $prefix.$search, is_string($token) ? $token : null, self::PAGE_SIZE);
                $folders = $result['folders'];
                $objects = $result['files'];
                $nextToken = $result['next_token'];
            } catch (\Throwable $e) {
                $objectsError = str_contains($e->getMessage(), 'AccessDenied')
                    ? 'The panel key does not have access to this bucket. Go to the Keys tab and grant permissions to the panel key.'
                    : $e->getMessage();
            }
        }

        if ($tab === 'keys') {
            [$authorizedKeys, $bucketInfoRaw] = $this->johnny->parseBucketInfo($bucket);

            // System keys are managed by Johnny itself: hide them from both lists. A user sees
            // the keys they made, and neither Garage's raw answer nor the keys for all buckets.
            $authorizedKeys = $this->keyAccess->visible($request->user(), $authorizedKeys);
            $allKeys = $this->keyAccess->visible($request->user(), $this->johnny->listAllKeys());
            $globalKeys = $request->user()->isAdmin() ? $this->globalKeys->all() : [];
            $bucketInfoRaw = $request->user()->isAdmin() ? $bucketInfoRaw : '';
        }

        // Settings, in sections. A mirror has no CORS or expiry rules, and the panel's key only
        // reads it: nothing to ask Garage there, and nothing to change.
        $isMirror = BucketMirror::isMirrorBucket($bucket);
        $sections = array_filter([
            'limits' => 'Usage and limits',
            'expiry' => $isMirror ? null : 'Expiry',
            'cors' => $isMirror ? null : 'Browser access (CORS)',
            'danger' => $isMirror || ! $request->user()->isAdmin() ? null : 'Danger zone',
        ]);
        $section = array_key_exists((string) $request->query('section'), $sections) ? (string) $request->query('section') : 'limits';

        if (($tab === 'settings' && $section === 'limits') || $tab === 'usage') {
            $usage = $this->johnny->bucketUsage($bucket);
        }

        // Usage over time: the size, and the calls on the S3 API.
        $range = array_key_exists((string) $request->query('range'), BucketMetrics::RANGES) ? (string) $request->query('range') : '24h';
        $metrics = $tab === 'usage' ? app(BucketMetrics::class)->series($bucket, $range, now()) : null;

        if ($tab === 'settings' && $section === 'cors') {
            try {
                $cors = $this->garage->getCors($bucket);
            } catch (\Throwable $e) {
                $settingsErrors[] = 'CORS rules could not be read: '.$e->getMessage();
            }
        }

        if ($tab === 'settings' && $section === 'expiry') {
            try {
                $lifecycle = $this->garage->getLifecycle($bucket);
            } catch (\Throwable $e) {
                $settingsErrors[] = 'Lifecycle rules could not be read: '.$e->getMessage();
            }
        }

        $mirrorOf = BucketMirror::mirrorBuckets()[$bucket] ?? null;
        $mirror = BucketMirror::query()->where('bucket', $mirrorOf ?? $bucket)->first();

        // Mirror: what is in the bucket, for the drawing, and what is in the way of a mirror.
        if ($tab === 'mirror') {
            $usage = $this->johnny->bucketUsage($bucket);
        }

        return view('buckets.show', [
            'bucket' => $bucket,
            'tab' => $tab,
            'mirrorBlocker' => $tab === 'mirror' && $mirror === null ? $this->mirrors->blocker($bucket) : null,
            'prefix' => $prefix,
            'search' => $search,
            'objects' => $objects,
            'folders' => $folders,
            'nextToken' => $nextToken,
            'isPaged' => is_string($token) && $token !== '',
            'objectsError' => $objectsError,
            'authorizedKeys' => $authorizedKeys,
            'bucketInfoRaw' => $bucketInfoRaw,
            'allKeys' => $allKeys,
            'globalKeys' => $globalKeys,
            'scopes' => KeyScopes::all(),
            'isProtected' => in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true),
            'mirrorOf' => $mirrorOf,
            'mirror' => $mirrorOf === null && $request->user()->isAdmin() ? $mirror : null,
            // A mirror whose bucket is gone (deleted from the CLI or an S3 client): it can be deleted from its own page.
            'isOrphan' => $mirrorOf !== null && $this->johnny->bucketIsGone($mirrorOf),
            'removing' => $mirror?->status === BucketMirror::REMOVING,
            'removal' => $mirror?->status === BucketMirror::REMOVING
                ? Operation::query()->where('type', Operation::MIRROR)->where('bucket', $mirror->mirror_bucket)->latest('id')->first() : null,
            'usage' => $usage,
            'cors' => $cors,
            'lifecycle' => $lifecycle,
            'settingsErrors' => $settingsErrors,
            'sections' => $sections,
            'public' => $public,
            'publicState' => $publicState,
            // Null when Garage does not say: the page only leaves out which of the two visitors see now.
            'readyPages' => $tab === 'public' ? rescue(fn () => app(ReadyPages::class)->shown($bucket, $public)) : null,
            'range' => $range,
            'metrics' => $metrics,
            'callsLogged' => $tab === 'usage' && is_readable(S3AccessLog::path()),
            'section' => $section,
            'endpoint' => (string) config('services.garage.endpoint'),
            'region' => (string) config('services.garage.region', 'johnny'),
            'chunkBytes' => $this->uploadChunkBytes(),
            'shareLifetimes' => ObjectController::SHARE_LIFETIMES,
            'isAdmin' => $request->user()->isAdmin(),
            'emptying' => Operation::query()->active()->where('type', Operation::EMPTY)->where('bucket', $bucket)->latest('id')->first(),
        ]);
    }

    /**
     * How large the pieces of a browser upload may be: under PHP's own limits (upload_max_filesize,
     * post_max_size), so uploads work on a stock php.ini, and at most 8 MB.
     */
    private function uploadChunkBytes(): int
    {
        $limits = array_filter([
            Format::parseBytes((string) ini_get('upload_max_filesize')),
            Format::parseBytes((string) ini_get('post_max_size')),
        ]);
        $limit = $limits === [] ? 8 * 1024 * 1024 + 262144 : min($limits);

        return (int) max(262144, min(8 * 1024 * 1024, $limit - 262144));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9][a-z0-9._-]{1,254}$/'],
        ]);

        $name = $validated['name'];

        $result = $this->johnny->createBucket($name);

        if (! $result->successful()) {
            return back()->withErrors(['name' => $this->johnny->errorDetail($result, 'Bucket creation failed.')])->withInput();
        }

        $this->johnny->ensureDefaultSystemKeysOnBucket($name);

        return redirect()->route('buckets.show', $name)->with('status', "Bucket \"{$name}\" created.");
    }

    /** Delete every object, in the background: the page can be closed. */
    public function emptyBucket(Request $request, string $bucket, Operations $operations): JsonResponse|RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string', Rule::in([$bucket])]], [
            'confirmation.in' => 'Type the exact bucket name to confirm.',
        ]);

        try {
            $operation = $operations->emptyBucket($bucket, $request->user());
        } catch (Failure $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 403) : back()->withErrors(['error' => $e->getMessage()]);
        }

        return $request->expectsJson()
            ? response()->json(['operation' => $operation->toStatus()], 202)
            // The page says it, and how far it is.
            : redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'settings', 'section' => 'danger']);
    }

    public function destroy(Request $request, string $bucket): RedirectResponse
    {
        if (in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true)) {
            return back()->withErrors(['error' => "The \"{$bucket}\" bucket is protected and cannot be deleted."]);
        }

        $result = $this->johnny->deleteBucket($bucket);

        if (! $result->successful()) {
            return back()->withErrors(['error' => $this->johnny->errorDetail($result, 'Bucket deletion failed.')]);
        }

        // Nobody is assigned a bucket that is gone, and its mirror goes with it.
        DB::table('bucket_user')->where('bucket', $bucket)->delete();
        $mirror = $this->mirrors->bucketDeleted($bucket, $request->user());
        app(PublicBuckets::class)->bucketDeleted($bucket);
        app(Operations::class)->bucketDeleted($bucket);

        return redirect()->route('buckets.index')->with('status', trim("Bucket \"{$bucket}\" deleted. {$mirror}"));
    }

    /**
     * Create an access key that can only use this bucket, with the chosen scope.
     */
    public function storeKey(Request $request, string $bucket): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:128', 'regex:/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/'],
            'scope' => ['required', Rule::in(KeyScopes::ids())],
        ]);

        if (in_array($validated['name'], JohnnyCliService::SYSTEM_KEY_NAMES, true)) {
            return back()->withErrors(['name' => 'This name is reserved for the system.'])->withInput();
        }

        if (BucketMirror::isMirrorBucket($bucket) && $validated['scope'] !== 'read') {
            return back()->withErrors(['scope' => 'On a mirror, keys can only read: only Johnny writes to it.'])->withInput();
        }

        if (! in_array($bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            return back()->withErrors(['name' => 'Bucket not found.'])->withInput();
        }

        $result = $this->johnny->createKey($validated['name']);

        if (! $result->successful()) {
            return back()->withErrors(['name' => $this->johnny->errorDetail($result, 'Key creation failed.')])->withInput();
        }

        $credentials = $this->johnny->parseKeyCreateOutput($result->output());
        if ($credentials !== null) {
            $this->keyAccess->record($request->user(), $credentials['access_key_id'], $validated['name']);
        }
        // Without a readable id, Garage still finds the new key by its name.
        $grant = $this->johnny->bucketAllow(
            $bucket,
            $credentials['access_key_id'] ?? $validated['name'],
            ...KeyScopes::flags($validated['scope']),
        );

        $redirect = redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'keys'])
            ->with('new_key', [
                'name' => $validated['name'],
                'credentials' => $credentials,
                'raw' => $result->output(),
                'bucket' => $bucket,
            ]);

        return $grant->successful()
            ? $redirect->with('status', 'Key created: '.strtolower(KeyScopes::label($validated['scope']))." on {$bucket}.")
            : $redirect->withErrors(['name' => $this->johnny->errorDetail($grant, 'The key was created, but access to this bucket could not be granted.')]);
    }

    public function allow(Request $request, string $bucket): RedirectResponse
    {
        if ($request->filled('scope')) {
            return $this->allowScope($request, $bucket);
        }

        [$keyId, $flags] = $this->validatePermissionRequest($request, 'Select at least one permission.');

        $this->mayManage($request, $keyId);

        if (BucketMirror::isMirrorBucket($bucket) && ($flags[1] || $flags[2])) {
            return back()->withErrors(['key_id' => 'On a mirror, keys can only read: only Johnny writes to it.'])->withInput();
        }

        $result = $this->johnny->bucketAllow($bucket, $keyId, ...$flags);

        if (! $result->successful()) {
            return back()->withErrors(['key_id' => $this->johnny->errorDetail($result, 'Granting permissions failed.')])->withInput();
        }

        return redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'keys'])
            ->with('status', 'Permissions granted.');
    }

    public function deny(Request $request, string $bucket): RedirectResponse
    {
        [$keyId, $flags] = $this->validatePermissionRequest($request, 'Select at least one permission to revoke.');

        if ($this->johnny->isSystemKey($keyId)) {
            return back()->withErrors(['key_id' => 'System key permissions are managed by Johnny and cannot be revoked.']);
        }

        $this->mayManage($request, $keyId);

        $result = $this->johnny->bucketDeny($bucket, $keyId, ...$flags);

        if (! $result->successful()) {
            return back()->withErrors(['key_id' => $this->johnny->errorDetail($result, 'Revoking permissions failed.')])->withInput();
        }

        return redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'keys'])
            ->with('status', 'Permissions revoked.');
    }

    /**
     * Give a key exactly one scope on the bucket, replacing whatever it had there.
     */
    private function allowScope(Request $request, string $bucket): RedirectResponse
    {
        $validated = $request->validate([
            'key_id' => ['required', 'string', 'max:128'],
            'scope' => ['required', Rule::in(KeyScopes::ids())],
        ]);

        $keyId = $this->johnny->resolveCanonicalKeyId($validated['key_id']);

        if ($keyId === null) {
            return back()->withErrors(['key_id' => 'Key not found.'])->withInput();
        }

        if ($this->johnny->isSystemKey($keyId)) {
            return back()->withErrors(['key_id' => 'System key permissions are managed by Johnny and cannot be changed.']);
        }

        $this->mayManage($request, $keyId);

        if (BucketMirror::isMirrorBucket($bucket) && $validated['scope'] !== 'read') {
            return back()->withErrors(['key_id' => 'On a mirror, keys can only read: only Johnny writes to it.'])->withInput();
        }

        $result = $this->johnny->setKeyScope($bucket, $keyId, $validated['scope']);

        if (! $result->successful()) {
            return back()->withErrors(['key_id' => $this->johnny->errorDetail($result, 'Granting permissions failed.')])->withInput();
        }

        return redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'keys'])
            ->with('status', KeyScopes::label($validated['scope']).' access granted.');
    }

    /**
     * A user changes the access of the keys they made, and no other.
     *
     * @throws ValidationException
     */
    private function mayManage(Request $request, string $keyId): void
    {
        if (! $this->keyAccess->canManage($request->user(), $keyId)) {
            throw ValidationException::withMessages(['key_id' => 'Key not found.']);
        }
    }

    /**
     * Validates the grant/revoke form and resolves the key to its canonical id: Garage also
     * matches id prefixes, so the raw input must never reach the CLI.
     *
     * @return array{0: string, 1: array{0: bool, 1: bool, 2: bool}}
     *
     * @throws ValidationException
     */
    private function validatePermissionRequest(Request $request, string $noFlagsMessage): array
    {
        $validated = $request->validate([
            'key_id' => ['required', 'string', 'max:128'],
            'read' => ['nullable', 'boolean'],
            'write' => ['nullable', 'boolean'],
            'owner' => ['nullable', 'boolean'],
        ]);

        $flags = [$request->boolean('read'), $request->boolean('write'), $request->boolean('owner')];

        if (! in_array(true, $flags, true)) {
            throw ValidationException::withMessages(['key_id' => $noFlagsMessage]);
        }

        $keyId = $this->johnny->resolveCanonicalKeyId($validated['key_id'])
            ?? throw ValidationException::withMessages(['key_id' => 'Key not found.']);

        return [$keyId, $flags];
    }
}
