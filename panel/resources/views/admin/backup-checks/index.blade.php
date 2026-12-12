@extends('layouts.settings')

@use('App\Support\Format')
@use('App\Support\RuleSchedule')

@section('title', 'Backup checks — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Backup checks</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Backup checks</h1>
        <p class="page-sub">A backup that silently stops arriving is found out the day it is needed. Tell Johnny what should be in a bucket — last night's folder, a dump of at least some size, a zip that opens — and it looks on a schedule and notifies you when it is not right.</p>
    </div>
    <div class="page-actions">
        <a href="{{ route('backup-checks.create') }}" class="btn btn-primary">Add a check</a>
    </div>
</div>

@if ($checks->isEmpty())
    <section class="card empty-state">
        <h2>No checks yet</h2>
        <p class="muted">For example: every morning at 08:00, <code>backups/{yyyy}-{mm}-{dd}/</code> in <code>site-backups</code> holds at least 3 files and 100 MB, and its newest zip opens.</p>
        <a href="{{ route('backup-checks.create') }}" class="btn btn-primary">Add the first check</a>
    </section>
@else
<section class="card card-flush">
    <div class="card-head">
        <h2>Checks <span class="count">{{ $checks->count() }}</span></h2>
    </div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Check</th>
                <th>Last result</th>
                <th class="col-actions"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($checks as $check)
            <tr>
                <td>
                    <a href="{{ route('backup-checks.edit', $check) }}" class="cell-main">{{ $check->name }}</a>
                    <span class="cell-sub mono">{{ $check->bucket }}/{{ $check->path }}</span>
                    <span class="cell-sub">
                        @if ($check->enabled)
                            {{ ucfirst(RuleSchedule::describe($check->rule())) }} · next {{ $check->nextRunAt()?->format('M j, H:i') }}
                        @else
                            <span class="badge badge-warn">Off</span>
                        @endif
                    </span>
                </td>
                <td>
                    @php
                        [$label, $class] = match ($check->status) {
                            'ok' => ['passes', 'badge-ok'],
                            'failed' => ['fails', 'badge-err'],
                            'running' => ['running', 'badge-muted'],
                            default => ['not run yet', 'badge-muted'],
                        };
                    @endphp
                    <span class="badge {{ $class }}">{{ $label }}</span>
                    @if ($check->message)
                        <span @class(['cell-sub', 'text-danger' => $check->status === 'failed'])>{{ $check->message }}</span>
                    @endif
                    @if ($check->last_run_at)
                        <span class="cell-sub">{{ $check->last_run_at->diffForHumans() }}@if ($check->failing_since) · failing since {{ $check->failing_since->format('Y-m-d H:i') }}@endif</span>
                    @endif
                </td>
                <td class="col-actions">
                    <div class="actions">
                        <form method="POST" action="{{ route('backup-checks.run', $check) }}" class="inline-form">
                            @csrf
                            <button type="submit" class="btn btn-sm" @disabled($check->status === 'running')>Run now</button>
                        </form>
                        <a href="{{ route('backup-checks.edit', $check) }}" class="btn btn-sm">Edit</a>
                    </div>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</section>
@endif
@endsection
