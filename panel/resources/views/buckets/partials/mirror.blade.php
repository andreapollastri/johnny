@use('App\Mirror\MirrorProgress')
@use('App\Mirror\MirrorRunner')
@use('App\Models\BucketMirror')
@use('App\Support\Format')

{{-- ===== Mirror (admins) ===== --}}
@php
    $rows = array_values((array) old('rules', $mirror?->rules ?? BucketMirror::DEFAULT_RULES)) ?: BucketMirror::DEFAULT_RULES;
    $rules = $mirror?->rules ?: BucketMirror::DEFAULT_RULES;
    $name = BucketMirror::mirrorNameFor($bucket);
    $tz = config('app.timezone');
    $on = fn (\Illuminate\Support\Carbon $time) => $time->copy()->timezone($tz)->calendar(null, [
        'sameDay' => '[today at] HH:mm', 'nextDay' => '[tomorrow at] HH:mm', 'lastDay' => '[yesterday at] HH:mm',
        'nextWeek' => 'dddd [at] HH:mm', 'lastWeek' => 'D MMM YYYY [at] HH:mm', 'sameElse' => 'D MMM YYYY [at] HH:mm',
    ]);
@endphp

@if ($mirror && $mirror->isFrozen() && ! $removing)
    <div class="flash flash-err" role="alert">
        <span>
            <strong>The mirror is frozen.</strong> {{ $mirror->frozen_reason }}
            Since {{ $mirror->frozen_at->diffForHumans() }} nothing in its history expires, so every version is still there.
            Check {{ $bucket }} (who deleted what: the audit log and the keys), then unlock the mirror.
        </span>
    </div>
@endif

@if (! $mirror && $mirrorBlocker)
    <section class="card">
        <h2>Mirror this bucket</h2>
        <p class="card-sub">A second copy of <strong>{{ $bucket }}</strong> on this server, that no access key can change.</p>
        <p class="notice">{{ $mirrorBlocker }}</p>
    </section>
@elseif (! $mirror)
    <section class="card">
        <h2>Mirror this bucket</h2>
        <p class="card-sub">
            A second copy of <strong>{{ $bucket }}</strong> on this server, that no access key can change. If a stolen key, a bug or a mistake deletes files here, they are still in the mirror.
        </p>
        <form method="POST" action="{{ route('mirrors.store', $bucket) }}" data-mirror-form>
            @csrf
            @include('buckets.partials.mirror-map')

            <h3 class="mirror-title">When it copies</h3>
            @include('buckets.partials.mirror-rules')

            <h3 class="mirror-title">What happens when you turn it on</h3>
            <ol class="steps">
                <li>
                    <strong>Johnny creates {{ $name }}</strong>
                    <span>A new bucket next to this one. A key that only Johnny has writes to it, and is never shown.</span>
                </li>
                <li>
                    <strong>Everything is copied, now</strong>
                    <span>@if ($usage['objects'] > 0){{ number_format($usage['objects']) }} {{ $usage['objects'] === 1 ? 'file' : 'files' }}, {{ Format::bytes((int) $usage['size'], 1) }}, in the background: you can follow it here, or close the page. @elseif ($usage['objects'] === 0)The bucket is empty: the files you add are copied from the next run. @else In the background: you can follow it here, or close the page. @endif It takes hardly any disk, because Garage keeps equal data once.</span>
                </li>
                <li>
                    <strong>Then it goes on by itself, <span data-mirror-when>{{ BucketMirror::describeWhen($rules) }}</span></strong>
                    <span>Each run copies only what is new or changed.</span>
                </li>
                <li>
                    <strong>What you delete or overwrite stays <span data-mirror-keep>{{ BucketMirror::describeKeep($rules) }}</span></strong>
                    <span>The run moves the old version into <code>history/</code> first. If more than a quarter of the files go at once, nothing expires until an admin has looked, and you are told.</span>
                </li>
            </ol>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Turn on the mirror</button>
                <span class="muted text-sm">{{ $bucket }} is not touched. You can turn the mirror off whenever you want.</span>
            </div>
        </form>
    </section>
@elseif ($removing)
    @include('buckets.partials.mirror-removal', ['mirrorBucket' => $mirror->mirror_bucket])
@else
    @php
        $next = $mirror->nextRunAt();
        $live = MirrorProgress::of($mirror);
        $state = match (true) {
            $live['active'] => [$mirror->hasCopy() ? 'copying' : 'first copy', 'badge-muted'],
            $mirror->isInterrupted() => ['cut short', 'badge-warn'],
            $mirror->status === BucketMirror::FAILED => ['failed', 'badge-err'],
            $mirror->isFrozen() => ['frozen', 'badge-warn'],
            $mirror->status === BucketMirror::OK => ['up to date', 'badge-ok'],
            default => ['waiting for the first run', 'badge-muted'],
        };
        $latest = array_filter(array_map(fn ($folder) => MirrorRunner::datesOf((string) $folder) === null ? null : ['folder' => $folder, ...MirrorRunner::datesOf((string) $folder)], $mirror->stats['latest'] ?? []));
    @endphp
    <section class="card">
        <div class="card-head">
            <h2>Mirror <span class="badge {{ $state[1] }}">{{ $state[0] }}</span></h2>
            <form method="POST" action="{{ route('mirrors.run', $bucket) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn btn-sm" @disabled($live['active'])>Run now</button>
            </form>
        </div>

        @if ($live['active'])
            @php $steps = MirrorProgress::steps($mirror); $at = array_search($live['step'], array_keys($steps), true); @endphp
            <div class="mirror-live" role="status" data-mirror-live="{{ route('mirrors.status', $bucket) }}">
                <ol class="mirror-steps">
                    @foreach ($steps as $step => $label)
                        <li data-step="{{ $step }}" @class(['is-done' => $at !== false && $loop->index < $at, 'is-now' => $at === $loop->index])>{{ $label }}</li>
                    @endforeach
                </ol>
                <span @class(['progress', 'is-indeterminate' => $live['percent'] === null]) data-mirror-bar><span class="progress-fill" style="width: {{ $live['percent'] ?? 35 }}%"></span></span>
                <p><span data-mirror-line>{{ $live['line'] }}</span> <span class="muted">It goes on in the background: you can leave this page.</span></p>
            </div>
        @else
            <p class="mirror-now">
                @if ($mirror->isInterrupted())
                    <span class="text-danger">The run that started {{ $mirror->started_at?->diffForHumans() }} was cut short, by a restart of the server perhaps.</span> The next one picks up from there.
                @elseif ($mirror->status === BucketMirror::FAILED)
                    <span class="text-danger">The last run failed: {{ $mirror->message }}</span>
                    @if ($mirror->hasCopy()) The copy of before is still there. @endif
                @elseif ($mirror->finished_at)
                    Copied <strong title="{{ $mirror->finished_at->format('Y-m-d H:i') }} {{ $tz }}">{{ $mirror->finished_at->diffForHumans() }}</strong>. {{ $mirror->message }}
                @endif
                @if ($next) Next copy <strong>{{ $on($next) }}</strong> <span class="muted">({{ $tz }})</span>. @endif
            </p>
        @endif

        @include('buckets.partials.mirror-map')
    </section>

    @if ($mirror->hasCopy())
    <section class="card">
        <h2>Get files back</h2>
        <p class="card-sub">The mirror is a bucket you can open: find the file, download it, and upload it to {{ $bucket }} again. For many files, give a key read access to the mirror and copy them with any S3 client.</p>
        <ul class="list-plain">
            <li>
                <span><strong>As it was at the last run</strong><br><span class="muted text-sm">Every file, in <code>current/</code></span></span>
                <a class="btn btn-sm" href="{{ route('buckets.show', ['bucket' => $mirror->mirror_bucket, 'prefix' => 'current/']) }}">Open</a>
            </li>
            @foreach ($latest as $run)
                <li>
                    <span><strong>Deleted or overwritten before {{ $on($run['at']) }}</strong><br><span class="muted text-sm">{{ $mirror->isFrozen() ? 'Kept until you unlock the mirror' : 'Kept until '.$run['expires']->copy()->timezone($tz)->format('j M Y') }}</span></span>
                    <a class="btn btn-sm" href="{{ route('buckets.show', ['bucket' => $mirror->mirror_bucket, 'prefix' => 'history/'.$run['folder'].'/']) }}">Open</a>
                </li>
            @endforeach
            @if (($mirror->stats['history'] ?? 0) > count($latest))
                <li>
                    <span class="muted">{{ $latest === [] ? 'What was deleted or overwritten, run by run' : number_format($mirror->stats['history'] - count($latest)).' older' }}</span>
                    <a class="btn btn-sm" href="{{ route('buckets.show', ['bucket' => $mirror->mirror_bucket, 'prefix' => 'history/']) }}">Open the history</a>
                </li>
            @endif
        </ul>
    </section>
    @endif

    <section class="card">
        <h2>When it copies</h2>
        <form method="POST" action="{{ route('mirrors.update', $bucket) }}" data-mirror-form>
            @csrf
            @method('PUT')
            @include('buckets.partials.mirror-rules')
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
              data-confirm="{{ $mirror->mirror_bucket }} is emptied and deleted, with its copy and all its history, in the background. {{ $bucket }} is not touched.{{ $mirror->isFrozen() ? ' The mirror is frozen, because many files went at once: check that you do not need them.' : '' }} This cannot be undone.">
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

@push('scripts')
    <script src="{{ asset('js/schedule.js') }}?v={{ filemtime(public_path('js/schedule.js')) }}" defer></script>
    <script src="{{ asset('js/mirror.js') }}?v={{ filemtime(public_path('js/mirror.js')) }}" defer></script>
@endpush
