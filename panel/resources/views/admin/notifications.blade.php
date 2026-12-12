@extends('layouts.settings')

@section('title', 'Notifications — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Notifications</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Notifications</h1>
        <p class="page-sub">What Johnny tells you, and where: the bell of the panel, email, a webhook, Slack, Discord or Telegram. Each picks its events. A condition that stays true — a full disk, a bucket at its limit — is said once, and again only after it was over.</p>
    </div>
</div>

<nav class="subtabs" aria-label="Notifications">
    <a href="{{ route('notification-channels.index') }}" @class(['subtab', 'is-active' => $tab === 'channels'])>Channels <span class="count">{{ $channels->count() }}</span></a>
    <a href="{{ route('notification-channels.index', ['tab' => 'panel']) }}" @class(['subtab', 'is-active' => $tab === 'panel'])>In the panel</a>
    <a href="{{ route('notification-channels.index', ['tab' => 'activity']) }}" @class(['subtab', 'is-active' => $tab === 'activity'])>Unusual activity @unless ($activity['enabled'])<span class="badge badge-warn">Off</span>@endunless</a>
</nav>

@if ($tab === 'panel')
{{-- The bell --}}
<form method="POST" action="{{ route('notification-channels.update', $bell) }}" class="card">
    @csrf
    @method('PUT')
    <h2>In the panel</h2>
    <p class="card-sub">The bell at the top: admins get these events; users get the size-limit warnings of the buckets assigned to them.</p>
    @include('admin.partials.notification-events', ['chosen' => $bell->events ?? [], 'prefix' => 'bell'])
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

@elseif ($tab === 'activity')
{{-- Unusual activity --}}
<form method="POST" action="{{ route('notification-channels.activity') }}" class="card">
    @csrf
    @method('PUT')
    <h2>Unusual activity</h2>
    <p class="card-sub">Every five minutes Johnny counts the files of each bucket and, from Garage, the delete and write calls on the S3 API. A sharp drop or a burst sends “Many files deleted or overwritten”: what a stolen key, or a script gone wrong, looks like.</p>
    <label class="checkbox-inline">
        <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $activity['enabled']))>
        Watch for unusual activity
    </label>
    <div class="form-grid mt-2">
        <div class="field">
            <label for="activity_window">Looking at the last</label>
            <div class="input-group"><input type="number" id="activity_window" name="window" value="{{ old('window', $activity['window']) }}" min="10" max="1440" required><span class="input-suffix">minutes</span></div>
        </div>
        <div class="field">
            <label for="activity_deleted">A bucket loses, of its files or size</label>
            <div class="input-group"><input type="number" id="activity_deleted" name="deleted_percent" value="{{ old('deleted_percent', $activity['deleted_percent']) }}" min="1" max="100" required><span class="input-suffix">%</span></div>
        </div>
        <div class="field">
            <label for="activity_min">…and at least</label>
            <div class="input-group"><input type="number" id="activity_min" name="min_objects" value="{{ old('min_objects', $activity['min_objects']) }}" min="1" required><span class="input-suffix">files</span></div>
        </div>
        <div class="field">
            <label for="activity_deletes">Delete calls on all buckets, at least</label>
            <div class="input-group"><input type="number" id="activity_deletes" name="delete_calls" value="{{ old('delete_calls', $activity['delete_calls']) }}" min="1" required><span class="input-suffix">calls</span></div>
        </div>
        <div class="field">
            <label for="activity_writes">Uploads and copies on all buckets, at least</label>
            <div class="input-group"><input type="number" id="activity_writes" name="write_calls" value="{{ old('write_calls', $activity['write_calls']) }}" min="1" required><span class="input-suffix">calls</span></div>
        </div>
        <div class="field">
            <label for="activity_mirror">A mirror run finds deleted or overwritten, of its copy</label>
            <div class="input-group"><input type="number" id="activity_mirror" name="mirror_percent" value="{{ old('mirror_percent', $activity['mirror_percent']) }}" min="1" max="100" required><span class="input-suffix">%</span></div>
        </div>
    </div>
    @unless ($metrics)
        <p class="field-hint">The counts of calls need Garage's metrics token in <code>panel/.env</code> (<code>GARAGE_METRICS_TOKEN</code>); <code>johnny update</code> sets it. Until then only the drops in the buckets are watched.</p>
    @endunless
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

@else
{{-- Channels --}}
@foreach ($channels as $channel)
    <details class="card channel" @if ($errors->has('channel') && str_starts_with($errors->first('channel'), $channel->name.':')) open @endif>
        <summary class="channel-head">
            <span>
                <strong>{{ $channel->name }}</strong>
                <span class="badge badge-muted">{{ $channel->typeLabel() }}</span>
                @unless ($channel->enabled)<span class="badge badge-warn">Off</span>@endunless
                <span class="cell-sub">{{ $channel->target() }} · {{ count($channel->events) }} {{ Str::plural('event', count($channel->events)) }}
                    @if ($channel->last_error) · <span class="text-danger">last send failed</span>
                    @elseif ($channel->last_sent_at) · last sent {{ $channel->last_sent_at->diffForHumans() }} @endif
                </span>
            </span>
            <span class="muted text-sm">Edit</span>
        </summary>
        @if ($channel->last_error)
            <p class="flash flash-err"><span>{{ $channel->last_error }}</span></p>
        @endif
        <form method="POST" action="{{ route('notification-channels.update', $channel) }}">
            @csrf
            @method('PUT')
            @include('admin.partials.notification-channel-fields', ['channel' => $channel, 'type' => $channel->type])
            @include('admin.partials.notification-events', ['chosen' => $channel->events ?? [], 'prefix' => 'c'.$channel->id])
            <label class="toggle-row"><span><strong>On</strong><br><span class="muted text-sm">Turn off to stop sending without losing the settings.</span></span>
                <input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($channel->enabled)></label>
            <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
        </form>
        <div class="form-row" style="margin-top:.75rem;">
            <form method="POST" action="{{ route('notification-channels.test', $channel) }}" class="inline-form">@csrf<button type="submit" class="btn">Send a test</button></form>
            <form method="POST" action="{{ route('notification-channels.destroy', $channel) }}" class="inline-form" data-confirm="Nothing more is sent to {{ $channel->name }}. Its settings are deleted." data-confirm-title="Remove {{ $channel->name }}?" data-confirm-label="Remove">@csrf @method('DELETE')<button type="submit" class="btn btn-danger">Remove</button></form>
        </div>
    </details>
@endforeach

@if ($channels->isEmpty())
    <section class="card empty-state">
        <h2>No channels yet</h2>
        <p class="muted">Notifications show in the bell of the panel. Add a channel to get them by email, on a webhook, Slack, Discord or Telegram as well.</p>
    </section>
@endif

<form method="POST" action="{{ route('notification-channels.store') }}" class="card" id="add">
    @csrf
    <h2>Add a channel</h2>
    <div class="form-grid">
        <div class="field">
            <label for="channel-type">Type</label>
            <select id="channel-type" name="type" data-channel-type>
                @foreach ($types as $value => $label)
                    <option value="{{ $value }}" @selected(old('type', 'email') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    @include('admin.partials.notification-channel-fields', ['channel' => null, 'type' => null])
    @include('admin.partials.notification-events', ['chosen' => old('events', ['backup.failed', 'transfer.failed', 'sync.failed', 'update.failed', 'backup-check.failed', 'mirror.failed', 'disk.low', 'bucket.quota', 'activity.deletions', 'mirror.frozen']), 'prefix' => 'new'])
    <div class="form-actions"><button type="submit" class="btn btn-primary">Add the channel</button></div>
</form>
@endif
@endsection

@push('scripts')
<script>
// The fields of the chosen type only.
(function () {
    var select = document.querySelector('[data-channel-type]');
    if (!select) return;
    var form = select.closest('form');
    function sync() {
        form.querySelectorAll('[data-for-types]').forEach(function (node) {
            var on = node.getAttribute('data-for-types').split(',').indexOf(select.value) !== -1;
            node.hidden = !on;
            node.querySelectorAll('input').forEach(function (input) { input.disabled = !on; });
        });
    }
    select.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
