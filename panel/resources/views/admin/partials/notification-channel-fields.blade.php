{{-- The settings of a channel. New: every type, shown by the type picked; existing: its own type. --}}
@php
    $s = $channel?->settings ?? [];
    $show = fn (string ...$types) => $type === null ? 'data-for-types='.implode(',', $types) : (in_array($type, $types, true) ? '' : 'hidden');
@endphp
<div class="form-grid">
    <div class="field">
        <label>Name</label>
        <input type="text" name="name" value="{{ $channel ? $channel->name : old('name') }}" maxlength="120" required placeholder="Ops team">
        @if (! $channel) @error('name') <p class="field-error">{{ $message }}</p> @enderror @endif
    </div>
    @if ($type === null || $type === 'email')
    <div class="field" {{ $show('email') }}>
        <label>Send to <span class="muted text-sm">— addresses, separated by commas</span></label>
        <input type="text" name="to" value="{{ $channel ? ($s['to'] ?? '') : old('to') }}" maxlength="1000" placeholder="ops@example.com">
        <p class="field-hint">With the mail server of <a href="{{ route('email-settings.show') }}">Settings → Email</a>.</p>
        @if (! $channel) @error('to') <p class="field-error">{{ $message }}</p> @enderror @endif
    </div>
    @endif
    @if ($type === null || in_array($type, ['webhook', 'slack', 'discord'], true))
    <div class="field" {{ $show('webhook', 'slack', 'discord') }}>
        <label>URL <span class="muted text-sm">— {{ $channel && filled($s['url'] ?? null) ? 'empty keeps '.parse_url($s['url'], PHP_URL_HOST).'…' : 'the incoming webhook' }}</span></label>
        <input type="url" name="url" value="{{ $channel ? '' : old('url') }}" maxlength="2000" placeholder="https://hooks.slack.com/services/…" autocomplete="off">
        @if (! $channel) @error('url') <p class="field-error">{{ $message }}</p> @enderror @endif
    </div>
    @endif
    @if ($type === null || $type === 'webhook')
    <div class="field" {{ $show('webhook') }}>
        <label>Signing secret <span class="muted text-sm">— {{ $channel && filled($s['secret'] ?? null) ? 'empty keeps the saved one' : 'optional' }}</span></label>
        <input type="password" name="secret" maxlength="255" autocomplete="new-password">
        <p class="field-hint">Each POST carries <code>X-Johnny-Signature: sha256=…</code>, the HMAC-SHA256 of <code>timestamp.body</code> with it.</p>
    </div>
    @endif
    @if ($type === null || $type === 'telegram')
    <div class="field" {{ $show('telegram') }}>
        <label>Bot token <span class="muted text-sm">— {{ $channel && filled($s['token'] ?? null) ? 'empty keeps the saved one' : 'from @BotFather' }}</span></label>
        <input type="password" name="token" maxlength="255" autocomplete="new-password" placeholder="123456789:ABC…">
        @if (! $channel) @error('token') <p class="field-error">{{ $message }}</p> @enderror @endif
    </div>
    <div class="field" {{ $show('telegram') }}>
        <label>Chat <span class="muted text-sm">— its id, or @channel</span></label>
        <input type="text" name="chat_id" value="{{ $channel ? ($s['chat_id'] ?? '') : old('chat_id') }}" maxlength="64" placeholder="-1001234567890">
        @if (! $channel) @error('chat_id') <p class="field-error">{{ $message }}</p> @enderror @endif
    </div>
    @endif
</div>
