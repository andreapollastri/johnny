<?php

namespace App\Public;

use App\Models\PublicBucket;
use App\Services\GarageS3;

/**
 * The two pages a public bucket can have without writing any: one for its address, where files are
 * never listed, and one for the files that are not there. They are files of the bucket like any other
 * (Garage's website endpoint serves nothing else), with a mark of their own: a page of the user's is
 * never overwritten and never deleted.
 */
class ReadyPages
{
    public const string INDEX = 'index';

    public const string ERROR = 'error';

    public const string ERROR_DOCUMENT = '404.html';

    public const array THEMES = [
        'auto' => 'Light or dark, as the visitor’s device',
        'light' => 'Always light',
        'dark' => 'Always dark',
    ];

    /** What is at the address of a page. */
    public const string READY = 'ready';

    public const string OWN = 'own';

    public const string NONE = 'none';

    private const string MARK = 'ready-page';

    private const string MARK_THEME = 'ready-page-theme';

    public function __construct(private GarageS3 $garage) {}

    public function html(string $page, string $theme = 'auto'): string
    {
        return view("ready-pages.{$page}", ['theme' => isset(self::THEMES[$theme]) ? $theme : 'auto'])->render();
    }

    /**
     * What a bucket has now, also before it is public.
     *
     * @return array{index: string, error: string, theme: string} READY, OWN or NONE for each
     */
    public function state(string $bucket, ?PublicBucket $public): array
    {
        $documents = [$public->index_document ?? 'index.html', $public->error_document ?? self::ERROR_DOCUMENT];
        $index = $this->at($bucket, $documents[0]);
        $error = $documents[0] === $documents[1] ? [self::NONE, null] : $this->at($bucket, $documents[1]);

        return [self::INDEX => $index[0], self::ERROR => $error[0], 'theme' => $index[1] ?? $error[1] ?? 'auto'];
    }

    /**
     * Write the pages asked for, take away the others. What is not in `$wanted` stays as it is.
     *
     * @param  array{index?: bool, error?: bool, theme?: string}  $wanted
     * @param  list<string>  $before  the documents the bucket had until now
     * @return list<string> the addresses that changed
     */
    public function save(PublicBucket $public, array $wanted, array $before = []): array
    {
        $documents = [self::INDEX => $public->index_document, self::ERROR => $public->error_document];
        if ($wanted === [] && array_diff($before, $documents) === []) {
            return [];
        }
        // An application of one page answers every address with it: that file is the first page.
        if ($documents[self::ERROR] === $documents[self::INDEX]) {
            unset($documents[self::ERROR]);
        }
        $has = [];
        foreach ($documents as $page => $key) {
            $has[$page] = $key === null ? [self::NONE, null] : $this->at($public->bucket, $key);
        }
        $theme = $wanted['theme'] ?? $has[self::INDEX][1] ?? $has[self::ERROR][1] ?? null;
        $changed = [];

        // The pages of documents that have another name now.
        foreach (array_diff($before, $documents) as $key) {
            [$state, $had, $page] = $this->at($public->bucket, $key);
            if ($state === self::READY) {
                $theme ??= $had;
                $this->garage->deleteObject($public->bucket, $key);
                $wanted += [$page => true];
                $changed[] = $key;
            }
        }

        foreach ($documents as $page => $key) {
            [$state] = $has[$page];
            if ($key === null || $state === self::OWN) {
                continue;
            }
            if ($wanted[$page] ?? $state === self::READY) {
                $this->garage->putObject($public->bucket, $key, $this->html($page, $theme ?? 'auto'), 'text/html; charset=utf-8', [self::MARK => $page, self::MARK_THEME => $theme ?? 'auto']);
                $changed[] = $key;
            } elseif ($state === self::READY) {
                $this->garage->deleteObject($public->bucket, $key);
                $changed[] = $key;
            }
        }

        // The first page also answers without its name.
        return $changed === [] ? [] : ['/', ...array_map(fn (string $key) => '/'.ltrim($key, '/'), array_values(array_unique($changed)))];
    }

    /** The bucket is private again: they are of no use there. */
    public function remove(PublicBucket $public): void
    {
        foreach (array_filter([$public->index_document, $public->error_document]) as $key) {
            rescue(function () use ($public, $key): void {
                if ($this->at($public->bucket, $key)[0] === self::READY) {
                    $this->garage->deleteObject($public->bucket, $key);
                }
            });
        }
    }

    /** @return array{0: string, 1: ?string, 2: ?string} the state, the theme, which page it is */
    private function at(string $bucket, string $key): array
    {
        $mark = $this->garage->objectMetadata($bucket, $key);
        if ($mark === null) {
            return [self::NONE, null, null];
        }
        $page = $mark[self::MARK] ?? null;

        return in_array($page, [self::INDEX, self::ERROR], true)
            ? [self::READY, isset(self::THEMES[$mark[self::MARK_THEME] ?? '']) ? $mark[self::MARK_THEME] : 'auto', $page]
            : [self::OWN, null, null];
    }
}
