<?php

namespace App\Notify;

use App\Access\Role;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Notifications\PanelAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells people what happened: the bell of the panel (admins; users for their own buckets) and the
 * channels that want the event. Channels are sent to after the response, so a slow webhook never
 * holds up a page; a failure is kept on the channel, never thrown.
 */
final class Notifier
{
    public function __construct(private ChannelSender $sender) {}

    public static function send(Alert $alert): void
    {
        app(self::class)->dispatch($alert);
    }

    /**
     * The same alert at most once in $seconds, by $key: for conditions that stay true (a full
     * disk, a bucket at its limit, a sync that fails every minute).
     */
    public static function once(string $key, int $seconds, Alert $alert): void
    {
        if (Cache::add('notify:'.sha1($key), true, $seconds)) {
            self::send($alert);
        }
    }

    /** Remember the condition is over: the next time it is true, it is said again. */
    public static function clear(string $key): void
    {
        Cache::forget('notify:'.sha1($key));
    }

    public function dispatch(Alert $alert): void
    {
        try {
            $this->bell($alert);
        } catch (Throwable $e) {
            Log::warning('The notification could not be added to the bell: '.$e->getMessage());
        }

        try {
            $channels = NotificationChannel::query()->where('type', '!=', NotificationChannel::PANEL)->where('enabled', true)->get()
                ->filter(fn (NotificationChannel $channel) => $channel->wants($alert->event));
        } catch (Throwable) {
            return; // before the migrations
        }

        foreach ($channels as $channel) {
            $send = fn () => $this->deliver($channel, $alert);
            app()->runningInConsole() ? $send() : dispatch($send)->afterResponse();
        }
    }

    /**
     * Send to one channel now, and remember how it went. Returns the error, or null.
     */
    public function deliver(NotificationChannel $channel, Alert $alert): ?string
    {
        try {
            $this->sender->send($channel, $alert);
            $channel->forceFill(['last_sent_at' => now(), 'last_error' => null])->save();

            return null;
        } catch (Throwable $e) {
            $error = mb_strimwidth(trim($e->getMessage()) ?: $e::class, 0, 900, '…');
            $channel->forceFill(['last_error' => $error])->save();
            Log::warning("Notification channel {$channel->name} failed: {$error}");

            return $error;
        }
    }

    private function bell(Alert $alert): void
    {
        $bell = NotificationChannel::bell();
        if (! $bell->wants($alert->event)) {
            return;
        }

        if ($alert->userId !== null) {
            Notification::send(User::query()->whereKey($alert->userId)->get(), new PanelAlert($alert));

            return;
        }

        // Admins hear about everything they asked for; a user, about the buckets assigned to them.
        $recipients = User::query()->where('role', Role::ADMIN)->get();

        if ($alert->bucket !== null) {
            $userIds = DB::table('bucket_user')->where('bucket', $alert->bucket)->pluck('user_id');
            $recipients = $recipients->merge(User::query()->where('role', Role::USER)->whereIn('id', $userIds)->get());
        }

        Notification::send($recipients->unique('id'), new PanelAlert($alert));
    }
}
