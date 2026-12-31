<?php

namespace App\Public;

use App\Audit\Audit;
use App\Models\BucketMirror;
use App\Models\PublicBucket;
use App\Services\JohnnyCliService;
use Aws\Exception\AwsException;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Making buckets public, for admins, from the panel and the API. Garage serves the bucket on its
 * website endpoint (`bucket website --allow`); `sudo johnny public apply` writes the cache (nginx)
 * and the sites of custom domains (Caddy, with their certificates) from every public bucket.
 */
class PublicBuckets
{
    public function __construct(private JohnnyCliService $johnny, private ReadyPages $pages) {}

    /**
     * Validation rules for the settings of a public bucket, as the form and the API send them.
     *
     * @return array<string, mixed>
     */
    public static function rules(?PublicBucket $current = null): array
    {
        $ttl = ['required', 'integer', 'min:0', 'max:31536000'];

        return [
            'domain' => ['nullable', 'string', 'max:253', 'regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', 'not_regex:/\.localhost$/',
                Rule::unique('public_buckets', 'domain')->ignore($current?->id)],
            'index_document' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'error_document' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'cache_ttl' => $ttl,
            'browser_ttl' => $ttl,
            'max_size_mb' => ['required', 'integer', 'min:16', 'max:1048576'],
            'rules' => ['nullable', 'array', 'max:20'],
            'rules.*.match' => ['required', 'in:prefix,extension'],
            'rules.*.value' => ['required', 'string', 'max:200'],
            'rules.*.cache_ttl' => $ttl,
            'rules.*.browser_ttl' => $ttl,
            // Ready-made pages: what is not sent stays as it is.
            'pages' => ['nullable', 'array:index,error,theme'],
            'pages.index' => ['boolean'],
            'pages.error' => ['boolean'],
            'pages.theme' => [Rule::in(array_keys(ReadyPages::THEMES))],
        ];
    }

    /**
     * The rules typed in the form: empty rows dropped, values checked and tidied.
     *
     * @param  array<int, mixed>  $rows
     * @return list<array{match: string, value: string, cache_ttl: int, browser_ttl: int}>
     *
     * @throws ValidationException
     */
    public static function cleanRules(array $rows): array
    {
        $rules = [];
        foreach (array_values($rows) as $i => $row) {
            if (! is_array($row) || blank($row['value'] ?? null)) {
                continue;
            }
            $match = $row['match'] ?? 'prefix';
            $value = trim((string) $row['value']);
            if ($match === 'prefix') {
                $value = '/'.ltrim($value, '/');
                if (! preg_match('#^/[A-Za-z0-9._~/-]{0,200}$#', $value) || str_contains($value, '..')) {
                    throw ValidationException::withMessages(["rules.{$i}.value" => 'A folder like assets/ or img/2026/.']);
                }
            } else {
                $value = strtolower(ltrim($value, '.*'));
                if (! preg_match('/^[a-z0-9]{1,10}$/', $value)) {
                    throw ValidationException::withMessages(["rules.{$i}.value" => 'An extension like css, js or html.']);
                }
            }
            $rules[] = ['match' => $match, 'value' => $value, 'cache_ttl' => (int) $row['cache_ttl'], 'browser_ttl' => (int) $row['browser_ttl']];
        }

        return $rules;
    }

    /**
     * Make a bucket public, or change how: Garage's website, then the web servers.
     *
     * @param  array<string, mixed>  $settings  validated with rules()
     *
     * @throws ValidationException
     */
    public function save(string $bucket, array $settings): PublicBucket
    {
        if (BucketMirror::isMirrorBucket($bucket)) {
            throw ValidationException::withMessages(['public' => 'A mirror cannot be public.']);
        }
        if (in_array($bucket, JohnnyCliService::PROTECTED_BUCKETS, true)) {
            throw ValidationException::withMessages(['public' => 'The default bucket holds application data: it cannot be public.']);
        }

        $public = PublicBucket::query()->firstOrNew(['bucket' => $bucket]);
        $new = ! $public->exists;
        $pages = $settings['pages'] ?? [];
        if (($pages['error'] ?? false) && blank($settings['error_document'] ?? null)) {
            $settings['error_document'] = ReadyPages::ERROR_DOCUMENT;
        }
        if (($pages['error'] ?? false) && $settings['error_document'] === ($settings['index_document'] ?? 'index.html')) {
            throw ValidationException::withMessages(['error_document' => 'The ready-made 404 page needs a name of its own, like '.ReadyPages::ERROR_DOCUMENT.'.']);
        }
        $documents = array_filter([$public->index_document, $public->error_document]);
        $public->fill([
            'domain' => filled($settings['domain'] ?? null) ? strtolower(trim($settings['domain'])) : null,
            'index_document' => $settings['index_document'] ?? 'index.html',
            'error_document' => filled($settings['error_document'] ?? null) ? $settings['error_document'] : null,
            'cache_ttl' => (int) ($settings['cache_ttl'] ?? 3600),
            'browser_ttl' => (int) ($settings['browser_ttl'] ?? 300),
            'max_size_mb' => (int) ($settings['max_size_mb'] ?? 1024),
            'rules' => $settings['rules'] ?? [],
        ]);

        $website = $this->johnny->runJohnnyResult([
            'bucket', 'website', '--allow',
            '--index-document', $public->index_document,
            ...($public->error_document ? ['--error-document', $public->error_document] : []),
            $bucket,
        ]);
        if (! $website->successful()) {
            throw ValidationException::withMessages(['public' => $this->johnny->errorDetail($website, 'Garage could not serve the bucket as a website.')]);
        }

        $public->forceFill(['status' => PublicBucket::PENDING, 'message' => null])->save();
        Audit::action($new ? 'buckets.made-public' : 'buckets.public-changed', $public, ['bucket' => $bucket, 'domain' => $public->domain]);

        $this->apply();
        try {
            $this->purgeExactly($bucket, $this->pages->save($public, $pages, array_values($documents)));
        } catch (AwsException $e) {
            report($e);
            throw ValidationException::withMessages(['pages' => 'Saved, but the ready-made pages could not be written: '.($e->getAwsErrorMessage() ?: 'Garage did not answer.')]);
        }

        return $public->fresh();
    }

    public function disable(PublicBucket $public): void
    {
        $this->johnny->runJohnnyResult(['bucket', 'website', '--deny', $public->bucket]);
        Audit::action('buckets.made-private', $public, ['bucket' => $public->bucket]);
        $this->pages->remove($public);
        $public->delete();
        $this->apply();
    }

    /** A bucket deleted: no longer public, its cache and domain go too. */
    public function bucketDeleted(string $bucket): void
    {
        $public = PublicBucket::query()->where('bucket', $bucket)->first();
        if ($public !== null) {
            $public->delete();
            $this->apply();
        }
    }

    /**
     * Write the web servers' side for every public bucket. The result goes on each bucket.
     *
     * @return array<string, mixed> the answer of `johnny public apply`
     */
    public function apply(): array
    {
        $config = ['buckets' => PublicBucket::query()->orderBy('bucket')->get()->map->toConfig()->all()];
        $answer = $this->root(['apply'], json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        PublicBucket::query()->update($answer['ok'] ?? false
            ? ['status' => PublicBucket::APPLIED, 'message' => null]
            : ['status' => PublicBucket::FAILED, 'message' => mb_substr((string) ($answer['error'] ?? 'The server could not be set up.'), 0, 1000)]);

        return $answer;
    }

    /**
     * Empty the cache of a bucket, or only some paths (`/a.png`, `/assets/` for a folder).
     *
     * @param  list<string>  $paths
     * @return array<string, mixed>
     */
    public function purge(string $bucket, array $paths = []): array
    {
        $paths = array_values(array_filter(array_map(fn ($p) => '/'.ltrim(trim((string) $p), '/'), $paths), fn ($p) => $p !== '/'));
        Audit::action('buckets.cache-purged', null, ['bucket' => $bucket, 'paths' => $paths]);

        return $this->root(['purge'], json_encode(['bucket' => $bucket, 'paths' => $paths], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Forget single addresses: `/` is the address of the first page here, not the whole cache.
     *
     * @param  list<string>  $paths
     */
    private function purgeExactly(string $bucket, array $paths): void
    {
        if ($paths !== []) {
            $this->root(['purge'], json_encode(['bucket' => $bucket, 'exact' => $paths], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
    }

    /** @return array<string, mixed> what is applied, and the certificate of each domain */
    public function status(): array
    {
        return $this->root(['status'], '');
    }

    /**
     * `sudo -n /usr/local/bin/johnny public …`, JSON on standard input and output.
     *
     * @param  list<string>  $args
     * @return array<string, mixed>
     */
    private function root(array $args, string $input): array
    {
        $binary = (string) config('services.johnny.binary', '/usr/local/bin/johnny');
        $command = [...(config('services.johnny.domains.sudo', true) ? ['sudo', '-n'] : []), $binary, 'public', ...$args];

        try {
            $result = Process::timeout(120)->input($input)->run($command);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        $answer = json_decode(trim($result->output()), true);
        if (is_array($answer)) {
            return $answer;
        }

        $error = trim($result->errorOutput()) ?: 'exit code '.$result->exitCode();
        if (str_contains($error, 'a password is required') || str_contains($error, 'not allowed')) {
            $error = 'The panel may not run `johnny public` as root yet: run `sudo johnny update` (migration 014 adds the sudoers lines).';
        }

        return ['ok' => false, 'error' => $error];
    }

    public static function failIfNot(array $answer): void
    {
        if (! ($answer['ok'] ?? false)) {
            throw new RuntimeException((string) ($answer['error'] ?? 'The server could not be set up.'));
        }
    }
}
