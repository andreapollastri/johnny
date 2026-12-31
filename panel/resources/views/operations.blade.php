@extends('layouts.app')

@use('App\Models\Operation')

@section('title', 'Operations — '.config('app.name'))

@section('crumbs')
    <span>Operations</span>
@endsection

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">Operations</h1>
        <p class="page-sub">Long work on the files of a bucket: emptying it, deleting folders or its mirror, preparing and extracting ZIPs. It runs on the server: you can close the page, and a notification says when it ends.</p>
    </div>
</div>

@if ($isAdmin && ! $workersAlive)
    <div class="flash flash-info" role="note">
        <span><strong>The queue workers are not running.</strong> Operations still run, started by the scheduler: one at a time, and up to a minute later. <code>sudo johnny update ensure</code> installs the workers; <code>sudo supervisorctl status</code> shows them.</span>
    </div>
@endif

@if ($operations->isEmpty())
    <section class="card">
        <div class="empty">
            <h3>Nothing yet</h3>
            <p>Download a folder as a ZIP, extract one or delete a folder from the files of a <a href="{{ route('buckets.index') }}">bucket</a>: it shows up here.</p>
        </div>
    </section>
@else
<section class="card card-flush">
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Operation</th>
                <th>State</th>
                <th>Progress</th>
                <th class="hide-sm">Started</th>
                <th class="col-actions"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($operations as $operation)
            @php
                $active = $operation->isActive();
                $badge = match ($operation->status) {
                    Operation::COMPLETED => 'badge-ok',
                    Operation::FAILED => 'badge-err',
                    Operation::RUNNING => '',
                    default => 'badge-muted',
                };
            @endphp
            <tr @if ($active) data-operation="{{ $operation->id }}" data-reload @endif>
                <td>
                    @if ($operation->hasBucket())
                        <a href="{{ route('buckets.show', array_filter(['bucket' => $operation->bucket, 'prefix' => $operation->payload['prefix'] ?? ''])) }}" class="cell-main">{{ $operation->title() }}</a>
                    @else
                        <span class="cell-main">{{ $operation->title() }}</span>
                    @endif
                    @if ($isAdmin)
                        <span class="cell-sub">Started by {{ $operation->user?->name ?? 'the command line' }}</span>
                    @endif
                </td>
                <td>
                    <span class="badge {{ $badge }}">
                        @if ($operation->status === Operation::RUNNING)<span class="spinner" aria-hidden="true"></span>@endif
                        <span data-op="label">{{ $operation->statusLabel() }}</span>
                    </span>
                </td>
                <td class="transfer-progress">
                    @if ($active)
                        <span @class(['progress', 'is-indeterminate' => $operation->percent() === null]) data-op="bar"><span class="progress-fill" style="width: {{ $operation->percent() ?? 35 }}%"></span></span>
                        <small data-op="progress">{{ $operation->progressLine() }}</small>
                        <small data-op="message">{{ $operation->message }}</small>
                    @else
                        <span @class(['text-sm', 'op-error' => $operation->status === Operation::FAILED])>{{ $operation->message }}</span>
                        @if ($operation->isDownloadable())
                            <small title="{{ $operation->expires_at }}">Kept until {{ $operation->expires_at->format('M j, H:i') }}</small>
                        @endif
                    @endif
                </td>
                <td class="hide-sm nowrap muted text-sm" title="{{ $operation->created_at }}">{{ $operation->created_at->diffForHumans() }}</td>
                <td class="col-actions">
                    @if ($active)
                        <form method="POST" action="{{ route('operations.cancel', $operation) }}" class="inline-form">
                            @csrf
                            <button type="submit" class="btn btn-sm" @disabled($operation->cancel_requested_at)>Stop</button>
                        </form>
                    @else
                        @if ($operation->isDownloadable())
                            <a href="{{ route('operations.download', $operation) }}" class="btn btn-primary btn-sm">Download</a>
                        @elseif ($operation->result['stream'] ?? false)
                            <a href="{{ $operation->streamUrl() }}" class="btn btn-sm">Download directly</a>
                        @elseif ($operation->canRetry() && ($isAdmin || ! $operation->isForAdmins()))
                            <form method="POST" action="{{ route('operations.retry', $operation) }}" class="inline-form">
                                @csrf
                                <button type="submit" class="btn btn-sm">Try again</button>
                            </form>
                        @endif
                        @unless ($unfinishedMirrors->contains($operation->id))
                            <form method="POST" action="{{ route('operations.destroy', $operation) }}" class="inline-form">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-ghost btn-sm" aria-label="Remove {{ $operation->title() }} from the list">Remove</button>
                            </form>
                        @endunless
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</section>
@if ($operations->hasPages())
    <div class="form-row">
        @if ($operations->previousPageUrl())<a class="btn btn-sm" href="{{ $operations->previousPageUrl() }}">Newer</a>@endif
        @if ($operations->nextPageUrl())<a class="btn btn-sm" href="{{ $operations->nextPageUrl() }}">Older</a>@endif
    </div>
@endif
@endif
@endsection
