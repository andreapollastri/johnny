@extends('layouts.settings')

@section('title', 'Audit log — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Audit log</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Audit log</h1>
        <p class="page-sub">Who signed in, who tried, and who changed what. Entries are kept for {{ $retentionDays }} days, then deleted{{ $maskedAddresses ? '; addresses are shortened' : '' }}; deleted accounts are pseudonymised.</p>
    </div>
    <a class="btn" href="{{ route('audit.export', request()->query()) }}">Export CSV</a>
</div>

<div class="card">
    <form method="GET" action="{{ route('audit.index') }}" class="audit-filters">
        <input type="search" name="search" class="input-sm" value="{{ $filters['search'] }}" placeholder="Search…" aria-label="Search people, events, subjects" title="Search people, events, subjects">
        <select name="log" class="input-sm" aria-label="Kind">
            <option value="">Everything</option>
            <option value="access" @selected($filters['log'] === 'access')>Access</option>
            <option value="actions" @selected($filters['log'] === 'actions')>Actions</option>
        </select>
        <select name="event" class="input-sm" aria-label="Event">
            <option value="">All events</option>
            @foreach ($events as $event)
                <option value="{{ $event }}" @selected($filters['event'] === $event)>{{ $event }}</option>
            @endforeach
        </select>
        <select name="person" class="input-sm" aria-label="Person">
            <option value="">Everyone</option>
            @foreach ($people as $person)
                <option value="{{ $person['id'] }}" @selected($filters['person'] === $person['id'])>{{ $person['name'] }}</option>
            @endforeach
        </select>
        <div class="date-range" role="group" aria-label="Dates">
            <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="From">
            <span aria-hidden="true">–</span>
            <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="To">
        </div>
        <div class="audit-filters-actions">
            <button type="submit" class="btn btn-sm">Filter</button>
            @if (array_filter($filters))<a class="link-btn text-sm" href="{{ route('audit.index') }}">Clear</a>@endif
        </div>
    </form>
</div>

<div class="card card-flush">
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>When</th>
                <th>Event</th>
                <th>Person</th>
                <th>On</th>
                <th>IP address</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($entries as $entry)
            <tr>
                <td class="muted text-sm" style="white-space:nowrap;">{{ $entry->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i:s') }}</td>
                <td>
                    <span @class(['badge', 'audit-event', 'badge-success' => preg_match('/login|created|added|enabled|linked/', $entry->event), 'badge-danger' => preg_match('/failed|lockout|deleted|removed|disabled/', $entry->event), 'badge-muted' => ! preg_match('/login|created|added|enabled|linked|failed|lockout|deleted|removed|disabled/', $entry->event)])>{{ $entry->event }}</span>
                    @if ($entry->properties)
                        <details class="audit-details"><summary>details</summary><pre class="raw">{{ json_encode($entry->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre></details>
                    @endif
                </td>
                <td>{{ $entry->actor_label ?? '—' }}</td>
                <td class="text-sm">@if ($entry->subject_label)<span class="muted">{{ $entry->subject_type ? class_basename($entry->subject_type) : '' }}</span> {{ $entry->subject_label }}@else — @endif</td>
                <td class="muted text-sm" style="font-family:ui-monospace,monospace;" title="{{ $entry->user_agent }}">{{ $entry->ip_address ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="muted" style="text-align:center; padding:2rem;">Nothing recorded for these filters.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if ($entries->hasPages())
        <div class="card-foot">
            <span class="muted text-sm">{{ $entries->total() }} entries</span>
            @if ($entries->previousPageUrl())<a class="btn btn-sm" href="{{ $entries->previousPageUrl() }}">Previous</a>@endif
            <span class="muted text-sm">{{ $entries->currentPage() }} / {{ $entries->lastPage() }}</span>
            @if ($entries->nextPageUrl())<a class="btn btn-sm" href="{{ $entries->nextPageUrl() }}">Next</a>@endif
        </div>
    @endif
</div>
@endsection
