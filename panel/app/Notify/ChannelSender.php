<?php

namespace App\Notify;

use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * One message to one channel. Throws when it does not go out, with what the other side said.
 */
class ChannelSender
{
    /** Seconds to wait for a webhook, Slack, Discord or Telegram. */
    private const int TIMEOUT = 8;

    public function send(NotificationChannel $channel, Alert $alert): void
    {
        $settings = $channel->settings ?? [];

        match ($channel->type) {
            'email' => $this->email($settings, $alert),
            'webhook' => $this->webhook($settings, $alert),
            'slack' => $this->post((string) ($settings['url'] ?? ''), ['text' => $this->text($alert, '<%s|Open>')]),
            'discord' => $this->post((string) ($settings['url'] ?? ''), ['content' => mb_strimwidth($this->text($alert, '[Open](%s)'), 0, 1990, '…'), 'allowed_mentions' => ['parse' => []]]),
            'telegram' => $this->telegram($settings, $alert),
            default => throw new RuntimeException("Unknown channel type {$channel->type}."),
        };
    }

    /** @param array<string, string> $settings */
    private function email(array $settings, Alert $alert): void
    {
        $to = array_values(array_filter(array_map(trim(...), explode(',', (string) ($settings['to'] ?? '')))));
        if ($to === []) {
            throw new RuntimeException('No address to send to.');
        }

        $body = $alert->title."\n\n".($alert->body !== '' ? $alert->body."\n\n" : '').($alert->link() ? $alert->link()."\n\n" : '')
            .'— '.config('app.name').', '.config('app.url');

        Mail::raw($body, fn ($message) => $message->to($to)->subject('['.config('app.name').'] '.$alert->title));
    }

    /**
     * A JSON POST, signed like GitHub's: X-Johnny-Signature is "sha256=" and the HMAC-SHA256 of
     * "<timestamp>.<body>" with the channel's secret; X-Johnny-Timestamp is that timestamp.
     *
     * @param  array<string, string>  $settings
     */
    private function webhook(array $settings, Alert $alert): void
    {
        $payload = json_encode([
            ...$alert->toArray(),
            'url' => $alert->link(),
            'app' => config('app.name'),
            'panel' => config('app.url'),
            'sent_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $timestamp = (string) time();
        $headers = ['X-Johnny-Event' => $alert->event, 'X-Johnny-Timestamp' => $timestamp];
        if (filled($settings['secret'] ?? null)) {
            $headers['X-Johnny-Signature'] = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$payload, (string) $settings['secret']);
        }

        $response = Http::timeout(self::TIMEOUT)->withHeaders($headers)->withBody($payload, 'application/json')->post(self::url($settings['url'] ?? ''));
        if (! $response->successful()) {
            throw new RuntimeException("The webhook answered {$response->status()}: ".mb_strimwidth(trim($response->body()), 0, 300, '…'));
        }
    }

    /** @param array<string, string> $settings */
    private function telegram(array $settings, Alert $alert): void
    {
        $token = (string) ($settings['token'] ?? '');
        if (! preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $token)) {
            throw new RuntimeException('The bot token does not look like one from @BotFather (123456:ABC…).');
        }

        $response = Http::timeout(self::TIMEOUT)->asJson()->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => (string) ($settings['chat_id'] ?? ''),
            'text' => mb_strimwidth($alert->line().($alert->link() ? "\n".$alert->link() : ''), 0, 4000, '…'),
            'disable_web_page_preview' => true,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Telegram answered '.$response->status().': '.($response->json('description') ?? mb_strimwidth($response->body(), 0, 300)));
        }
    }

    /** @param array<string, mixed> $body */
    private function post(string $url, array $body): void
    {
        $response = Http::timeout(self::TIMEOUT)->asJson()->post(self::url($url), $body);
        if (! $response->successful()) {
            throw new RuntimeException("It answered {$response->status()}: ".mb_strimwidth(trim($response->body()), 0, 300, '…'));
        }
    }

    private function text(Alert $alert, string $link): string
    {
        return $alert->line().($alert->link() ? ' '.sprintf($link, $alert->link()) : '');
    }

    private static function url(string $url): string
    {
        if (! preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('The address is not an http(s) URL.');
        }

        return $url;
    }
}
