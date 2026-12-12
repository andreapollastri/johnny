<?php

namespace App\Models;

use App\Notify\Events;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Where notifications go: email, a signed webhook, Slack, Discord or Telegram — or `panel`, the
 * bell, which always exists once and cannot be deleted.
 *
 * @property int $id
 * @property string $type
 * @property string $name
 * @property array<string, string> $settings
 * @property list<string> $events
 * @property bool $enabled
 * @property Carbon|null $last_sent_at
 * @property string|null $last_error
 */
class NotificationChannel extends Model
{
    public const array TYPES = [
        'email' => 'Email',
        'webhook' => 'Webhook',
        'slack' => 'Slack',
        'discord' => 'Discord',
        'telegram' => 'Telegram',
    ];

    public const string PANEL = 'panel';

    protected $fillable = ['type', 'name', 'settings', 'events', 'enabled'];

    protected $hidden = ['settings'];

    protected function casts(): array
    {
        return [
            'settings' => 'encrypted:array',
            'events' => 'array',
            'enabled' => 'boolean',
            'last_sent_at' => 'datetime',
        ];
    }

    public function wants(string $event): bool
    {
        return $this->enabled && in_array($event, $this->events ?? [], true);
    }

    /** The bell of the panel: made the first time it is asked for, with the default events. */
    public static function bell(): self
    {
        return self::query()->firstOrCreate(['type' => self::PANEL], [
            'name' => 'In the panel',
            'settings' => [],
            'events' => Events::bellDefaults(),
            'enabled' => true,
        ]);
    }

    public function typeLabel(): string
    {
        return $this->type === self::PANEL ? 'Bell' : (self::TYPES[$this->type] ?? $this->type);
    }

    /** Where it goes, without its secrets: for the list of channels. */
    public function target(): string
    {
        $settings = $this->settings ?? [];

        return match ($this->type) {
            'email' => (string) ($settings['to'] ?? ''),
            'webhook', 'slack', 'discord' => (string) (parse_url((string) ($settings['url'] ?? ''), PHP_URL_HOST) ?: ''),
            'telegram' => 'chat '.($settings['chat_id'] ?? ''),
            self::PANEL => 'admins, and users for their buckets',
            default => '',
        };
    }
}
