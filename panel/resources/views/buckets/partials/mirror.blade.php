@use('App\Models\BucketMirror')
@use('App\Support\Format')

{{-- ===== Mirror (admins) ===== --}}
@php
    $rows = old('rules', $mirror?->rules ?? BucketMirror::DEFAULT_RULES);
    // The rules there are, and one empty row to add another.
    $rows = array_values(array_pad(array_values((array) $rows), min(BucketMirror::MAX_RULES, count((array) $rows) + 1), []));
    $removing = $mirror?->status === BucketMirror::REMOVING;
@endphp

@if ($mirror && $mirror->isFrozen())
    <div class="flash flash-err" role="alert">
        <span>
            <strong>The mirror is frozen.</strong> {{ $mirror->frozen_reason }}
            Since {{ $mirror->frozen_at->diffForHumans() }} nothing in its history expires, so every version is still there.
            Check {{ $bucket }} (who deleted what: the audit log and the keys), then unlock the mirror.
        </span>
    </div>
@endif

@if (! $mirror)
    <section class="card">
        <h2>Mirror this bucket</h2>
        <p class="card-sub">
            Johnny copies <strong>{{ $bucket }}</strong> into <code>{{ BucketMirror::mirrorNameFor($bucket) }}</code> on a schedule.
            <code>current/</code> holds the latest copy; whatever a run would delete or overwrite there is moved to <code>history/</code> first and kept for the days of the rule.
            No access key can write to the mirror, not even one that reaches all buckets: if the server that backs up here is broken into and its key is used to empty <strong>{{ $bucket }}</strong>, the mirror still has the files.
        </p>
        <p class="field-hint">A run that deletes or overwrites more than a quarter of the files freezes the history: nothing expires until an admin unlocks it, and the admins are notified.</p>
        <form method="POST" action="{{ route('mirrors.store', $bucket) }}">
            @csrf
            @include('buckets.partials.mirror-rules', ['rows' => $rows])
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Turn on the mirror</button>
            </div>
        </form>
    </section>
@elseif ($removing)
    <section class="card">
        <h2>The mirror is being deleted</h2>
        <p class="card-sub"><code>{{ $mirror->mirror_bucket }}</code>, its copy and its history are being deleted. Reload the page in a moment.</p>
        @if ($mirror->message)
            <p class="muted">{{ $mirror->message }}</p>
        @endif
    </section>
@else
    @php
        $stats = $mirror->stats ?? [];
        $next = $mirror->nextRunAt();
        $state = match (true) {
            $mirror->isRunning() => ['running', 'badge-muted'],
            $mirror->status === BucketMirror::FAILED => ['failed', 'badge-err'],
            $mirror->status === BucketMirror::OK => ['up to date', 'badge-ok'],
            default => ['waiting for the first run', 'badge-muted'],
        };
    @endphp
    <section class="card">
        <div class="card-head">
            <h2>Mirror <span class="badge {{ $state[1] }}">{{ $state[0] }}</span></h2>
            <form method="POST" action="{{ route('mirrors.run', $bucket) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn btn-sm" @disabled($mirror->isRunning())>Run now</button>
            </form>
        </div>
        <dl class="kv mirror-facts">
            <dt>Mirror bucket</dt>
            <dd><a href="{{ route('buckets.show', $mirror->mirror_bucket) }}"><code>{{ $mirror->mirror_bucket }}</code></a></dd>
            <dt>Last run</dt>
            <dd>
                @if ($mirror->finished_at)
                    {{ $mirror->finished_at->diffForHumans() }} <span class="muted text-sm">({{ $mirror->finished_at->format('Y-m-d H:i') }})</span>
                @elseif ($mirror->isRunning())
                    started {{ $mirror->started_at?->diffForHumans() }}
                @else
                    not yet
                @endif
            </dd>
            @if ($mirror->message)
                <dt>Result</dt>
                <dd @class(['text-danger' => $mirror->status === BucketMirror::FAILED])>{{ $mirror->message }}</dd>
            @endif
            @if ($stats !== [])
                <dt>Copy</dt>
                <dd>{{ number_format($stats['files'] ?? 0) }} files, {{ Format::bytes((int) ($stats['bytes'] ?? 0)) }}</dd>
                <dt>History</dt>
                <dd>{{ $stats['history'] ?? 0 }} {{ ($stats['history'] ?? 0) === 1 ? 'run' : 'runs' }} kept @if (($stats['pruned'] ?? 0) > 0)<span class="muted text-sm">— {{ $stats['pruned'] }} expired at the last run</span>@endif</dd>
            @endif
            <dt>Next run</dt>
            <dd>{{ $next ? $next->format('Y-m-d H:i').' '.config('app.timezone') : '—' }}</dd>
        </dl>
    </section>

    <section class="card">
        <h2>Rules</h2>
        <p class="card-sub">When the mirror runs, and how long each run's history is kept. A run called by several rules keeps its history for the longest of them. Times are in {{ config('app.timezone') }}.</p>
        <form method="POST" action="{{ route('mirrors.update', $bucket) }}">
            @csrf
            @method('PUT')
            @include('buckets.partials.mirror-rules', ['rows' => $rows])
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save rules</button>
            </div>
        </form>
    </section>

    <section class="card danger-zone">
        <h2>Danger zone</h2>
        @if ($mirror->isFrozen())
            <form method="POST" action="{{ route('mirrors.unlock', $bucket) }}" class="danger-row"
                  data-confirm-title="Unlock the mirror of {{ $bucket }}?" data-confirm-label="Unlock"
                  data-confirm="History folders past their days — the ones from before the freeze too — are deleted at the next run. Do it once you are sure {{ $bucket }} is fine: check the audit log and the keys that can write to it.">
                @csrf
                <div>
                    <h3>Unlock the history</h3>
                    <p>Frozen {{ $mirror->frozen_at->diffForHumans() }}: nothing in the history expires until you unlock it.</p>
                </div>
                <button type="submit" class="btn btn-danger">Unlock</button>
            </form>
        @endif
        <form method="POST" action="{{ route('mirrors.destroy', $bucket) }}" class="danger-row"
              data-confirm-title="Turn off the mirror of {{ $bucket }}?" data-confirm-label="Turn off and delete" data-confirm-danger data-confirm-type="{{ $mirror->mirror_bucket }}"
              data-confirm="{{ $mirror->mirror_bucket }} is deleted, with its copy and all its history. {{ $bucket }} is not touched. This cannot be undone.">
            @csrf
            @method('DELETE')
            <div>
                <h3>Turn off the mirror</h3>
                <p><code>{{ $mirror->mirror_bucket }}</code> is deleted, with its copy and all its history. {{ $bucket }} is not touched.</p>
            </div>
            <button type="submit" class="btn btn-danger">Turn off</button>
        </form>
    </section>
@endif
