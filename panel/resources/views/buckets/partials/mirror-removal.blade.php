@use('App\Models\Operation')
@php
    // $removal: the operation deleting the mirror; null until one takes over what an older version left.
    $stopped = $removal && in_array($removal->status, [Operation::FAILED, Operation::CANCELLED], true);
@endphp
@if ($stopped)
    <div class="flash flash-err op-live" role="alert">
        <span><strong>{{ $mirrorBucket }} was not deleted.</strong> {{ $removal->message }}</span>
        <form method="POST" action="{{ route('operations.retry', $removal) }}" class="inline-form">
            @csrf
            <button type="submit" class="btn btn-sm">Try again</button>
        </form>
    </div>
@else
    <div class="flash flash-info op-live" role="status" @if ($removal?->isActive()) data-operation="{{ $removal->id }}" data-reload @endif>
        <span class="spinner" aria-hidden="true"></span>
        <span><strong>{{ $mirrorBucket }} is being emptied and deleted.</strong> @if ($removal)<span data-op="progress">{{ $removal->progressLine() }}</span>. @endif You can leave this page. <a href="{{ route('operations.index') }}">Follow it in Operations</a>.</span>
    </div>
@endif
