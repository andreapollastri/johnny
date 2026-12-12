<?php

namespace App\Http\Controllers\Admin;

use App\Activity\ActivitySettings;
use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\NotificationChannel;
use App\Notify\Alert;
use App\Notify\Events;
use App\Notify\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings → Notifications: what the bell says, and the channels — email, webhook, Slack, Discord,
 * Telegram — each with the events it wants and a test message.
 */
class NotificationChannelController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['panel', 'activity'], true) ? $request->query('tab') : 'channels';

        return view('admin.notifications', [
            'tab' => $tab,
            'bell' => NotificationChannel::bell(),
            'channels' => NotificationChannel::query()->where('type', '!=', NotificationChannel::PANEL)->orderBy('name')->get(),
            'types' => NotificationChannel::TYPES,
            'events' => Events::grouped(),
            'activity' => ActivitySettings::get(),
            'metrics' => filled(config('services.garage.metrics_token')),
        ]);
    }

    /**
     * The thresholds of the alerts on unusual activity.
     */
    public function activity(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'window' => ['required', 'integer', 'between:10,1440'],
            'deleted_percent' => ['required', 'integer', 'between:1,100'],
            'min_objects' => ['required', 'integer', 'between:1,10000000'],
            'delete_calls' => ['required', 'integer', 'between:1,100000000'],
            'write_calls' => ['required', 'integer', 'between:1,100000000'],
            'mirror_percent' => ['required', 'integer', 'between:1,100'],
        ]);

        ActivitySettings::save(['enabled' => $request->boolean('enabled')] + array_map('intval', $validated));
        Audit::action('notifications.activity-thresholds', null, ['attributes' => ActivitySettings::get()]);

        return redirect()->route('notification-channels.index', ['tab' => 'activity'])->with('status', 'Unusual activity: thresholds saved.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $channel = NotificationChannel::query()->create($data);

        Audit::action('notifications.channel-created', $channel, ['type' => $channel->type, 'events' => $channel->events]);

        return redirect()->route('notification-channels.index')->with('status', "{$channel->name} added. Send it a test to check it.");
    }

    public function update(Request $request, NotificationChannel $channel): RedirectResponse
    {
        if ($channel->type === NotificationChannel::PANEL) {
            $events = $request->validate(['events' => ['nullable', 'array'], 'events.*' => [Rule::in(Events::keys())]])['events'] ?? [];
            $channel->forceFill(['events' => array_values($events)])->save();
            Audit::action('notifications.bell-updated', $channel, ['events' => $channel->events]);

            return redirect()->route('notification-channels.index', ['tab' => 'panel'])->with('status', 'The bell keeps these events.');
        }

        $channel->fill($this->validated($request, $channel))->save();
        Audit::action('notifications.channel-updated', $channel, ['type' => $channel->type, 'events' => $channel->events, 'enabled' => $channel->enabled]);

        return redirect()->route('notification-channels.index')->with('status', "{$channel->name} saved.");
    }

    public function destroy(NotificationChannel $channel): RedirectResponse
    {
        abort_if($channel->type === NotificationChannel::PANEL, 404);

        $channel->delete();
        Audit::action('notifications.channel-deleted', null, ['name' => $channel->name, 'type' => $channel->type]);

        return redirect()->route('notification-channels.index')->with('status', "{$channel->name} removed.");
    }

    public function test(Request $request, Notifier $notifier, NotificationChannel $channel): RedirectResponse
    {
        abort_if($channel->type === NotificationChannel::PANEL, 404);

        $error = $notifier->deliver($channel, new Alert(
            'test',
            'Test notification',
            'Sent from Settings → Notifications by '.$request->user()->email.'. If you read this, the channel works.',
            route('notification-channels.index'),
            ['test' => true],
        ));

        return $error === null
            ? redirect()->route('notification-channels.index')->with('status', "Test sent to {$channel->name}.")
            : redirect()->route('notification-channels.index')->withErrors(['channel' => "{$channel->name}: {$error}"]);
    }

    /**
     * @return array{type: string, name: string, settings: array<string, string>, events: list<string>, enabled: bool}
     */
    private function validated(Request $request, ?NotificationChannel $channel): array
    {
        $type = $channel?->type ?? $request->input('type');
        $keeps = fn (string $field) => $channel !== null && filled($channel->settings[$field] ?? null);

        $input = $request->validate([
            'type' => [$channel ? 'nullable' : 'required', Rule::in(array_keys(NotificationChannel::TYPES))],
            'name' => ['required', 'string', 'max:120'],
            'enabled' => ['nullable', 'boolean'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(Events::keys())],
            'to' => [Rule::requiredIf($type === 'email'), 'nullable', 'string', 'max:1000', function (string $attribute, mixed $value, \Closure $fail) {
                foreach (array_filter(array_map(trim(...), explode(',', (string) $value))) as $address) {
                    if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                        $fail("{$address} is not an email address.");
                    }
                }
            }],
            'url' => [Rule::requiredIf(in_array($type, ['webhook', 'slack', 'discord'], true) && ! $keeps('url')), 'nullable', 'url:http,https', 'max:2000'],
            'secret' => ['nullable', 'string', 'max:255'],
            'token' => [Rule::requiredIf($type === 'telegram' && ! $keeps('token')), 'nullable', 'string', 'max:255', 'regex:/^\d+:[A-Za-z0-9_-]{20,}$/'],
            'chat_id' => [Rule::requiredIf($type === 'telegram'), 'nullable', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{4,})$/'],
        ], [
            'events.required' => 'Pick at least one event.',
            'token.regex' => 'The bot token looks like 123456789:ABCdef…, as @BotFather gives it.',
            'chat_id.regex' => 'The chat is a number (-100… for groups) or @channelname.',
        ]);

        // Empty secret fields keep what is saved: URLs of Slack and Discord are secrets too.
        $saved = $channel->settings ?? [];
        $settings = match ($type) {
            'email' => ['to' => implode(', ', array_filter(array_map(trim(...), explode(',', (string) $input['to']))))],
            'webhook' => ['url' => $input['url'] ?? $saved['url'] ?? '', 'secret' => filled($input['secret'] ?? null) ? $input['secret'] : ($saved['secret'] ?? '')],
            'slack', 'discord' => ['url' => $input['url'] ?? $saved['url'] ?? ''],
            'telegram' => ['token' => $input['token'] ?? $saved['token'] ?? '', 'chat_id' => (string) $input['chat_id']],
            default => [],
        };

        return [
            'type' => $type,
            'name' => $input['name'],
            'settings' => $settings,
            'events' => array_values($input['events']),
            'enabled' => $request->boolean('enabled', $channel === null),
        ];
    }
}
