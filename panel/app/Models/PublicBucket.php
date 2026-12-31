<?php

namespace App\Models;

use App\Audit\Audited;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A bucket anyone can read: its files over HTTPS, at /_public/<bucket>/ of the S3 domain and, if
 * it has one, on a domain of its own; through a cache whose rules say how long what is kept, on
 * the server and in browsers.
 *
 * @property int $id
 * @property string $bucket
 * @property ?string $domain
 * @property string $index_document
 * @property string $error_document
 * @property string $page_theme the look of the ready-made pages: a key of ReadyPages::THEMES
 * @property int $cache_ttl
 * @property int $browser_ttl
 * @property int $max_size_mb
 * @property ?list<array{match: string, value: string, cache_ttl: int, browser_ttl: int}> $rules
 * @property string $status
 * @property ?string $message
 */
#[Fillable(['bucket', 'domain', 'index_document', 'error_document', 'page_theme', 'cache_ttl', 'browser_ttl', 'max_size_mb', 'rules'])]
class PublicBucket extends Model
{
    use Audited;

    public const INDEX_DOCUMENT = 'index.html';

    public const ERROR_DOCUMENT = '404.html';

    public const APPLIED = 'applied';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    /** Times offered for caches, in seconds => label. */
    public const TTLS = [
        0 => 'Not cached',
        60 => '1 minute',
        300 => '5 minutes',
        900 => '15 minutes',
        3600 => '1 hour',
        21600 => '6 hours',
        86400 => '1 day',
        604800 => '1 week',
        2592000 => '30 days',
        31536000 => '1 year',
    ];

    protected function casts(): array
    {
        return [
            'cache_ttl' => 'integer',
            'browser_ttl' => 'integer',
            'max_size_mb' => 'integer',
            'rules' => 'array',
        ];
    }

    public function auditExcept(): array
    {
        return ['status', 'message'];
    }

    /** https://s3.example.com/_public/<bucket>/ — always there while the bucket is public. */
    public function defaultUrl(): string
    {
        $endpoint = rtrim((string) config('services.garage.endpoint'), '/');

        return $endpoint.'/_public/'.$this->bucket.'/';
    }

    public function url(): string
    {
        return $this->domain ? 'https://'.$this->domain.'/' : $this->defaultUrl();
    }

    /** @return array<string, mixed> what `johnny public apply` gets for this bucket */
    public function toConfig(): array
    {
        return [
            'bucket' => $this->bucket,
            'domain' => $this->domain,
            'index_document' => $this->index_document,
            'error_document' => $this->error_document,
            'page_theme' => $this->page_theme,
            'cache_ttl' => $this->cache_ttl,
            'browser_ttl' => $this->browser_ttl,
            'max_size_mb' => $this->max_size_mb,
            'rules' => array_values($this->rules ?? []),
        ];
    }

    public static function describeTtl(int $seconds): string
    {
        return self::TTLS[$seconds] ?? ($seconds % 86400 === 0 ? ($seconds / 86400).' days' : ($seconds % 3600 === 0 ? ($seconds / 3600).' hours' : $seconds.' seconds'));
    }
}
