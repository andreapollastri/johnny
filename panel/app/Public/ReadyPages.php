<?php

namespace App\Public;

use App\Models\PublicBucket;
use App\Services\GarageS3;
use Illuminate\Support\Facades\File;

/**
 * The two pages a public bucket shows for as long as it has none of its own: one at its address,
 * where files are never listed, and one for the files that are not there. nginx serves them
 * (scripts/johnny_public.py): nothing is written in the bucket, and a page uploaded with the name of
 * its index or error document takes their place.
 */
class ReadyPages
{
    public const string INDEX = 'index';

    public const string ERROR = 'error';

    public const array THEMES = [
        'auto' => 'Light or dark, as the visitor’s device',
        'light' => 'Always light',
        'dark' => 'Always dark',
    ];

    private const array FILES = [self::INDEX => 'index.html', self::ERROR => '404.html'];

    public function __construct(private GarageS3 $garage) {}

    /** The page as it is served: johnny_public.py does the same with the same file. */
    public function html(string $page, string $theme = 'auto'): string
    {
        $html = File::get(base_path('../scripts/public-pages/'.self::FILES[$page]));

        return preg_replace('/data-theme="auto"/', 'data-theme="'.(isset(self::THEMES[$theme]) ? $theme : 'auto').'"', $html, 1);
    }

    /**
     * Whether visitors get the ready-made pages now: false where the bucket has the document.
     *
     * @return array{index: bool, error: bool}
     */
    public function shown(string $bucket, ?PublicBucket $public): array
    {
        return [
            self::INDEX => ! $this->garage->objectExists($bucket, ltrim($public->index_document ?? PublicBucket::INDEX_DOCUMENT, '/')),
            self::ERROR => ! $this->garage->objectExists($bucket, ltrim($public->error_document ?? PublicBucket::ERROR_DOCUMENT, '/')),
        ];
    }
}
