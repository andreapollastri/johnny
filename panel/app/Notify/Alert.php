<?php

namespace App\Notify;

/**
 * What happened, once: the same alert goes to the bell and to every channel that wants it.
 */
final class Alert
{
    /**
     * @param  array<string, scalar|null>  $context  details for webhooks (bucket, transfer id, version…)
     * @param  ?int  $userId  the bell of this account only: what they asked for has ended
     */
    public function __construct(
        public readonly string $event,
        public readonly string $title,
        public readonly string $body = '',
        public readonly ?string $url = null,
        public readonly array $context = [],
        public readonly ?string $bucket = null,
        public readonly ?int $userId = null,
    ) {}

    /** The page to open, as whoever reads this outside the panel needs it: the whole address. */
    public function link(): ?string
    {
        return $this->url !== null && str_starts_with($this->url, '/')
            ? rtrim((string) config('app.url'), '/').$this->url
            : $this->url;
    }

    public function level(): string
    {
        return Events::level($this->event);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'event' => $this->event,
            'level' => $this->level(),
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'bucket' => $this->bucket,
            'context' => $this->context,
        ];
    }

    /** One plain line, for chats: "[Johnny] title — body". */
    public function line(): string
    {
        return '['.config('app.name').'] '.$this->title.($this->body !== '' ? ' — '.$this->body : '');
    }
}
