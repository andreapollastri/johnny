@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'Buckets — '.config('app.name'))

@section('crumbs')
    <span>Buckets</span>
@endsection

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">Buckets</h1>
        <p class="page-sub">Each bucket is a separate space for files. New buckets are included in the nightly backup automatically.</p>
    </div>
    <div class="page-actions">
        <a href="{{ route('transfers.index') }}" class="btn">Import from another provider</a>
    </div>
</div>

@if (! empty($error))
    <div class="flash flash-err" role="alert"><span>{{ $error }}</span></div>
@endif

@if ($isAdmin)
<section class="card" id="create">
    <h2>Create a bucket</h2>
    <form method="POST" action="{{ route('buckets.store') }}" class="form-row">
        @csrf
        <input type="text" name="name" class="input-mono" value="{{ old('name') }}" placeholder="bucket-name" required minlength="2" maxlength="255" pattern="[a-z0-9][a-z0-9._\-]+" title="Lowercase letters, digits, dot, dash and underscore; at least 2 characters" aria-label="Bucket name">
        <button type="submit" class="btn btn-primary">Create bucket</button>
    </form>
    <p class="field-hint">Lowercase letters, digits, dots and dashes. A bucket cannot be renamed later.</p>
</section>
@endif

<section class="card card-flush">
    <div class="card-head">
        <h2>All buckets <span class="count">{{ count($buckets) }}</span></h2>
        @if (count($buckets) > 6)
            <input type="search" class="input-sm" placeholder="Filter by name" aria-label="Filter buckets" data-filter-table="#bucket-table">
        @endif
    </div>
    @if (empty($buckets))
        <div class="empty">
            <h3>No buckets yet</h3>
            <p>Create the first one above, or import one from another S3 provider.</p>
        </div>
    @else
        <div class="table-wrap">
        <table id="bucket-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Created</th>
                    <th class="col-actions"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
            @php
                // A mirror is listed under the bucket it copies, smaller; on its own only if that bucket is gone.
                $names = array_column($buckets, 'name');
                $byName = array_column($buckets, null, 'name');
                $rows = [];
                foreach ($buckets as $b) {
                    if (isset($mirrorOf[$b['name']]) && in_array($mirrorOf[$b['name']], $names, true)) {
                        continue;
                    }
                    $rows[] = [$b, false];
                    if (isset($mirrored[$b['name']], $byName[$mirrored[$b['name']]])) {
                        $rows[] = [$byName[$mirrored[$b['name']]], true];
                    }
                }
            @endphp
            @foreach ($rows as [$b, $nested])
                <tr data-filter-value="{{ $b['name'] }}{{ $nested ? ' '.$mirrorOf[$b['name']] : ' '.($mirrored[$b['name']] ?? '') }}" @class(['bucket-row-mirror' => $nested])>
                    <td>
                        @if ($nested)<span class="mirror-branch" aria-hidden="true"></span>@endif
                        <a href="{{ route('buckets.show', $b['name']) }}" class="fm-entry fm-folder">
                            @if (isset($mirrorOf[$b['name']]))
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                            @endif
                            {{ $b['name'] }}
                        </a>
                        @if (isset($publicBuckets[$b['name']]))
                            <span class="badge badge-public" title="Anyone can read its files">public</span>
                        @endif
                        @if (isset($mirrorOf[$b['name']]))
                            <span class="badge badge-mirror" title="A read-only copy of {{ $mirrorOf[$b['name']] }}, kept by Johnny">mirror</span>
                            @if ($removing[$b['name']] ?? false)
                                <span class="badge badge-muted" title="See Operations">to be deleted</span>
                            @elseif ($frozen[$b['name']] ?? false)
                                <span class="badge badge-warn" title="The history is kept until an admin unlocks it">frozen</span>
                            @endif
                        @endif
                        @if (in_array($b['name'], $protectedBuckets, true))
                            <span class="badge badge-muted" title="The default bucket holds application data and cannot be deleted">protected</span>
                        @endif
                    </td>
                    <td class="muted" title="{{ $b['created'] }}">{{ Format::date($b['created']) }}</td>
                    <td class="col-actions">
                        <div class="actions">
                            <a href="{{ route('buckets.show', ['bucket' => $b['name'], 'tab' => 'usage']) }}" class="btn btn-ghost btn-sm">Usage</a>
                            <a href="{{ route('buckets.show', ['bucket' => $b['name'], 'tab' => isset($mirrorOf[$b['name']]) || ! $isAdmin ? 'settings' : 'mirror']) }}" class="btn btn-ghost btn-sm">{{ isset($mirrorOf[$b['name']]) || ! $isAdmin ? 'Settings' : 'Mirror' }}</a>
                            @unless (! $isAdmin || in_array($b['name'], $protectedBuckets, true) || isset($mirrorOf[$b['name']]))
                                <form method="POST" action="{{ route('buckets.destroy', $b['name']) }}" class="inline-form"
                                      data-confirm-title="Delete {{ $b['name'] }}?" data-confirm-label="Delete the bucket" data-confirm-danger data-confirm-type="{{ $b['name'] }}"
                                      data-confirm="The bucket must be empty. Its keys keep existing; they only lose this bucket.{{ isset($mirrored[$b['name']]) ? ' Its mirror, '.$mirrored[$b['name']].', goes with it: copy and history are deleted in the background.'.(($frozen[$mirrored[$b['name']]] ?? false) ? ' That mirror is frozen, because many files went at once: check that you do not need them.' : '') : '' }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            @endunless
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</section>
@endsection
