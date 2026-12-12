@extends('layouts.app')

@section('title', 'Notifications — '.config('app.name'))

@section('crumbs')
    <span>Notifications</span>
@endsection

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">Notifications</h1>
        <p class="page-sub">
            @if (auth()->user()->isAdmin())
                What Johnny told you: errors, space, updates and sign-ins. Choose what shows here, and where else it goes, in <a href="{{ route('notification-channels.index') }}">Settings → Notifications</a>.
            @else
                What Johnny told you about your buckets.
            @endif
        </p>
    </div>
    <div class="page-actions">
        @if ($unread > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm">Mark all read</button></form>
        @endif
        @if ($notifications->total() > $unread)
            <form method="POST" action="{{ route('notifications.clear') }}" class="inline-form">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Clear read</button></form>
        @endif
    </div>
</div>

@if ($notifications->isEmpty())
    <div class="card"><div class="empty"><h3>Nothing yet</h3><p>When something needs your attention, it shows up here.</p></div></div>
@else
<section class="card card-flush">
    <ul class="notice-list">
        @foreach ($notifications as $n)
            @php($level = $n->data['level'] ?? 'info')
            <li @class(['notice-item', 'is-unread' => $n->read_at === null])>
                <span @class(['notice-dot', 'is-error' => $level === 'error', 'is-warn' => $level === 'warning']) aria-hidden="true"></span>
                <a href="{{ route('notifications.show', $n->id) }}" class="notice-body">
                    <strong>{{ $n->data['title'] ?? 'Notification' }}</strong>
                    @if (! empty($n->data['body']))<span class="muted text-sm">{{ $n->data['body'] }}</span>@endif
                </a>
                <span class="muted text-xs" title="{{ $n->created_at->toIso8601String() }}">{{ $n->created_at->diffForHumans() }}</span>
            </li>
        @endforeach
    </ul>
</section>
@if ($notifications->hasPages())
    <div class="form-row">
        @if ($notifications->previousPageUrl())<a class="btn btn-sm" href="{{ $notifications->previousPageUrl() }}">Newer</a>@endif
        @if ($notifications->nextPageUrl())<a class="btn btn-sm" href="{{ $notifications->nextPageUrl() }}">Older</a>@endif
    </div>
@endif
@endif
@endsection
