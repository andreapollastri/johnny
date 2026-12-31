@use('App\Models\BucketMirror')
@use('App\Support\Format')

{{-- What a mirror is, drawn: the bucket, the copy, the history. $mirror is null before it is turned on:
     then it shows what there will be. $rules: the ones the words follow (js/mirror.js, while they are typed). --}}
@php
    $on = $mirror !== null && $mirror->hasCopy();
    $name = BucketMirror::mirrorNameFor($bucket);
    $history = (int) ($mirror->stats['history'] ?? 0);
@endphp
<div class="mirror-map">
    <div class="mirror-node">
        <span class="mirror-kind">This bucket</span>
        <strong>{{ $bucket }}</strong>
        @if ($usage['objects'] !== null)
            <span class="mirror-count">{{ number_format($usage['objects']) }} {{ $usage['objects'] === 1 ? 'file' : 'files' }}, {{ Format::bytes((int) $usage['size'], 1) }}</span>
        @endif
        <p>Your keys read and write here.</p>
    </div>
    <div class="mirror-arrow">
        <span>copied <span data-mirror-when>{{ BucketMirror::describeWhen($rules) }}</span></span>
        <svg viewBox="0 0 48 12" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 6h45M41 1l5 5-5 5"/></svg>
    </div>
    <div class="mirror-node is-mirror">
        <span class="mirror-kind">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            {{ $mirror === null ? 'The mirror, a new bucket' : 'The mirror' }}
        </span>
        <strong>@if ($on)<a href="{{ route('buckets.show', $name) }}">{{ $name }}</a>@else{{ $name }}@endif</strong>
        <p>Only Johnny writes here. Every key at most reads.</p>
        <div class="mirror-parts">
            <div>
                <code>current/</code>
                <span>The latest copy of every file</span>
                @if ($on)
                    <a href="{{ route('buckets.show', ['bucket' => $name, 'prefix' => 'current/']) }}">{{ number_format($mirror->stats['files'] ?? 0) }} {{ ($mirror->stats['files'] ?? 0) === 1 ? 'file' : 'files' }}, {{ Format::bytes((int) ($mirror->stats['bytes'] ?? 0), 1) }}</a>
                @endif
            </div>
            <div>
                <code>history/</code>
                <span>What was deleted or overwritten, for <span data-mirror-keep>{{ BucketMirror::describeKeep($rules) }}</span></span>
                @if ($on && $history > 0)
                    <a href="{{ route('buckets.show', ['bucket' => $name, 'prefix' => 'history/']) }}">{{ number_format($history) }} {{ $history === 1 ? 'run' : 'runs' }} kept</a>
                @elseif ($on)
                    <span class="muted">Empty: nothing was deleted yet</span>
                @endif
            </div>
        </div>
    </div>
</div>
