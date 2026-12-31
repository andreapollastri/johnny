{{-- The Settings tab of a bucket: limits, expiry, CORS, and the danger zone for admins. --}}
@use('App\Support\Format')
@use('App\Http\Controllers\BucketSettingsController')

{{-- ===== Settings ===== --}}
@php
    $maxSize = $usage['max_size'] ?? null;
    $maxObjects = $usage['max_objects'] ?? null;
    // In GB, to the nearest quarter: a limit set before in MB shows as the closest quarter of a GB.
    $quotaValue = $maxSize === null ? '' : rtrim(rtrim(number_format(max(0.25, round($maxSize / 1024 ** 3 * 4) / 4), 2, '.', ''), '0'), '.');
    $sizePercent = $maxSize ? min(100, ($usage['size'] ?? 0) / $maxSize * 100) : null;
    $objectsPercent = $maxObjects ? min(100, ($usage['objects'] ?? 0) / $maxObjects * 100) : null;
    $meterState = fn (?float $percent) => $percent === null ? '' : ($percent >= 92 ? 'is-danger' : ($percent >= 80 ? 'is-warn' : ''));
@endphp

@foreach ($settingsErrors as $settingsError)
    <div class="flash flash-err" role="alert"><span>{{ $settingsError }}</span></div>
@endforeach

<nav class="subtabs" aria-label="Bucket settings">
    @foreach ($sections as $key => $label)
        <a href="{{ route('buckets.show', array_filter(['bucket' => $bucket, 'tab' => 'settings', 'section' => $key === 'limits' ? null : $key])) }}" @class(['subtab', 'is-active' => $section === $key])>{{ $label }}</a>
    @endforeach
</nav>

@if ($section === 'limits')

<section class="card">
    <h2>Usage and limits</h2>
    <p class="card-sub">A limit is a ceiling for this bucket: Garage refuses uploads that would go over it. Leave a field empty for no limit. Charts of the usage over time are in the <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'usage']) }}">Usage</a> tab.</p>

    @if ($usage['known'] ?? false)
        <div class="grid-2">
            <div>
                <div class="meter-caption mb-1"><strong>{{ Format::bytes($usage['size'] ?? 0) }}</strong><span>{{ $maxSize ? 'of '.Format::bytes($maxSize) : 'no size limit' }}</span></div>
                @if ($sizePercent !== null)
                    <span class="meter {{ $meterState($sizePercent) }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($sizePercent) }}" aria-label="Size quota used"><span class="meter-fill" style="width: {{ round($sizePercent, 1) }}%"></span></span>
                @endif
            </div>
            <div>
                <div class="meter-caption mb-1"><strong>{{ number_format($usage['objects'] ?? 0) }} objects</strong><span>{{ $maxObjects ? 'of '.number_format($maxObjects) : 'no object limit' }}</span></div>
                @if ($objectsPercent !== null)
                    <span class="meter {{ $meterState($objectsPercent) }}" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($objectsPercent) }}" aria-label="Object quota used"><span class="meter-fill" style="width: {{ round($objectsPercent, 1) }}%"></span></span>
                @endif
            </div>
        </div>
    @else
        <p class="notice mb-1">The usage of this bucket could not be read from Garage (<code>johnny bucket info</code>).</p>
    @endif

    @if ($isAdmin && ! $mirrorOf)
    <form method="POST" action="{{ route('buckets.quotas', $bucket) }}" class="mt-3">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="max_size">Largest size, in GB</label>
                <div class="input-group">
                    <input type="text" id="max_size" name="max_size" value="{{ old('max_size', $quotaValue) }}" placeholder="No limit" inputmode="decimal" autocomplete="off" list="quota-steps" pattern="\s*\d+([.,]\d+)?\s*(GB|gb)?\s*" title="A number of GB, in steps of 0.25: 0.75, 10, 150…" data-gb-field>
                    <input type="hidden" name="max_size_unit" value="GB">
                    <span class="input-suffix">GB</span>
                </div>
                <datalist id="quota-steps">
                    @foreach ([0.25, 0.5, 0.75, 1, 2, 5, 10, 20, 25, 50, 75, 100, 150, 200, 250, 300, 400, 500, 750, 1000, 1500, 2000, 5000] as $step)
                        <option value="{{ $step }}">{{ $step >= 1000 ? ($step / 1000).' TB' : Format::bytes((int) ($step * 1024 ** 3)) }}</option>
                    @endforeach
                </datalist>
                <p class="field-hint" data-gb-hint>Any size in steps of 0.25 GB — 0.75, 10, 150, 2000. A comma works too.</p>
                @error('max_size') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="max_objects">Most objects</label>
                <input type="number" id="max_objects" name="max_objects" value="{{ old('max_objects', $maxObjects) }}" min="1" step="1" placeholder="No limit" inputmode="numeric">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save limits</button>
        </div>
    </form>
    @else
        <p class="muted text-sm mt-3">An admin sets the limits of this bucket.</p>
    @endif
</section>

@elseif ($section === 'expiry')
<section class="card">
    <h2>Expiry</h2>
    <p class="card-sub">Let Garage delete old objects on its own — logs, exports, temporary files, backups past their time — and clean up uploads that never finished.</p>

    @php
        $expireDays = $lifecycle['expire_days'] ?? null;
        $abortDays = $lifecycle['abort_days'] ?? null;
        $where = filled($lifecycle['expire_prefix'] ?? '') ? 'in '.$lifecycle['expire_prefix'] : 'in the whole bucket';
    @endphp
    @php
        $now = [];
        if ($expireDays !== null) {
            $now[] = 'objects '.$where.' are deleted '.$expireDays.' '.Str::plural('day', $expireDays).' after they were last written';
        }
        if ($abortDays !== null) {
            $now[] = 'unfinished uploads are cleaned up after '.$abortDays.' '.Str::plural('day', $abortDays);
        }
    @endphp
    <div class="lifecycle-now">
        <strong>Now:</strong> {{ $now === [] ? 'nothing expires: objects stay until someone deletes them.' : ucfirst(implode('; ', $now)).'.' }}
    </div>

    <details class="explain">
        <summary>How expiry works</summary>
        <ul>
            <li><strong>The age of an object</strong> counts from the last time it was written — uploaded, or overwritten. Overwriting a file starts its clock again; reading it does not.</li>
            <li><strong>Once a day</strong> Garage goes through the bucket and deletes the objects older than the rule. An object can outlive its limit by up to a day: with 30 days, a file uploaded on the 1st goes on the 31st or the 32nd.</li>
            <li><strong>Only in this folder</strong> limits the rule to the names that start with it (<code>tmp/</code>, <code>logs/2026/</code>); everything else stays. Empty means the whole bucket.</li>
            <li><strong>Deleted means gone.</strong> Garage keeps no versions. Only last night’s backup has them — or the mirror of the bucket, where a deletion by expiry lands in the history like any other.</li>
            <li><strong>Unfinished uploads</strong>: a large file goes up in parts; an upload interrupted half-way leaves its parts on disk, invisible in the file list but using space. Cleaning them after a few days frees it; finished files are not touched.</li>
            <li>Many objects expiring together can trigger <em>Many files deleted</em> among the notifications of unusual activity: that is expected, and says the rule is working.</li>
        </ul>
        <p class="muted text-sm">Example: a server uploads <code>backups/2026-12-12.tar.gz</code> every night. <em>Delete objects after 14 days</em> in <code>backups/</code> keeps two weeks of backups, and the bucket stops growing.</p>
    </details>
    @if (($lifecycle['other_rules'] ?? 0) > 0)
        <p class="notice notice-warn mb-1">This bucket has {{ $lifecycle['other_rules'] }} more lifecycle {{ Str::plural('rule', $lifecycle['other_rules']) }} written by another tool. Saving here keeps them.</p>
    @endif
    <form method="POST" action="{{ route('buckets.lifecycle', $bucket) }}">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="expire_days">Delete objects after (days)</label>
                <input type="number" id="expire_days" name="expire_days" value="{{ old('expire_days', $lifecycle['expire_days'] ?? '') }}" min="1" step="1" placeholder="Never" inputmode="numeric">
            </div>
            <div class="field">
                <label for="expire_prefix">Only in this folder</label>
                <input type="text" id="expire_prefix" name="expire_prefix" class="input-mono" value="{{ old('expire_prefix', $lifecycle['expire_prefix'] ?? '') }}" placeholder="The whole bucket" maxlength="1024">
            </div>
            <div class="field field-wide">
                <label for="abort_days">Clean up unfinished uploads after (days)</label>
                <input type="number" id="abort_days" name="abort_days" class="input-xs" value="{{ old('abort_days', $lifecycle['abort_days'] ?? '') }}" min="1" step="1" placeholder="Never" inputmode="numeric">
                <p class="field-hint">Large uploads go up in parts. An upload that never finishes leaves its parts behind, using disk space without showing up as a file.</p>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save expiry rules</button>
        </div>
    </form>
</section>

@elseif ($section === 'cors')
<section class="card">
    <h2>Browser access (CORS)</h2>
    <p class="card-sub">Needed only when a web page loads or uploads files straight from the browser, for example with presigned URLs. Server-side clients ignore it.</p>
    @if (($cors['rules'] ?? 0) > 1)
        <p class="notice notice-warn mb-1">This bucket has {{ $cors['rules'] }} CORS rules written by another tool; the first is shown. Saving here replaces them all with one rule.</p>
    @endif
    <form method="POST" action="{{ route('buckets.cors', $bucket) }}">
        @csrf
        <div class="field">
            <label for="origins">Websites allowed</label>
            <textarea id="origins" name="origins" class="input-mono" rows="3" placeholder="https://app.example.com">{{ old('origins', implode("\n", $cors['origins'] ?? [])) }}</textarea>
            <p class="field-hint">One origin per line, without a path. <code>*</code> allows any website. Empty removes the rule.</p>
        </div>
        <div class="field">
            <span class="field-label">Methods</span>
            <fieldset class="perm-toggles">
                <legend class="sr-only">Methods</legend>
                @foreach (BucketSettingsController::CORS_METHODS as $method)
                    <label class="perm-toggle"><input type="checkbox" name="methods[]" value="{{ $method }}" @checked(in_array($method, old('methods', ($cors['methods'] ?? []) ?: ['GET', 'HEAD']), true))> {{ $method }}</label>
                @endforeach
            </fieldset>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save CORS rule</button>
        </div>
    </form>
</section>

@elseif ($section === 'danger')
<section class="card danger-zone">
    <h2>Danger zone</h2>
    @if ($isProtected)
        <div class="danger-row">
            <div>
                <h3>Delete this bucket</h3>
                <p>The <code>{{ $bucket }}</code> bucket holds application data and cannot be deleted.</p>
            </div>
            <button type="button" class="btn btn-danger" disabled>Delete bucket</button>
        </div>
    @else
        @if ($emptying)
            <div class="danger-row">
                <div>
                    <h3>Empty this bucket</h3>
                    <p>{{ $bucket }} is being emptied. A notification says when it ends.</p>
                </div>
                <form method="POST" action="{{ route('operations.cancel', $emptying) }}">
                    @csrf
                    <button type="submit" class="btn" @disabled($emptying->cancel_requested_at)>Stop</button>
                </form>
            </div>
        @else
            <form method="POST" action="{{ route('buckets.empty', $bucket) }}" class="danger-row"
                  data-confirm-title="Empty {{ $bucket }}?" data-confirm-label="Delete all files and folders" data-confirm-danger data-confirm-type="{{ $bucket }}" data-confirm-field="confirmation"
                  data-confirm="Everything in it now is deleted, in the background: this cannot be undone. Files uploaded from now on stay.{{ $mirror ? ' The copies in its mirror go to the history, and are kept as long as its rules say.' : '' }}">
                @csrf
                @method('DELETE')
                <input type="hidden" name="confirmation">
                <div>
                    <h3>Empty this bucket</h3>
                    <p>Permanently delete all files and folders. The bucket, its settings and access keys stay in place.</p>
                </div>
                <button type="submit" class="btn btn-danger">Empty bucket</button>
            </form>
        @endif
        <form method="POST" action="{{ route('buckets.destroy', $bucket) }}" class="danger-row"
              data-confirm-title="Delete {{ $bucket }}?" data-confirm-label="Delete the bucket" data-confirm-danger data-confirm-type="{{ $bucket }}"
              data-confirm="The bucket must be empty. Its keys keep existing; they only lose this bucket.{{ $mirror ? ' Its mirror, '.$mirror->mirror_bucket.', goes with it: copy and history are deleted in the background.'.($mirror->isFrozen() ? ' That mirror is frozen, because many files went at once: check that you do not need them.' : '') : '' }}">
            @csrf
            @method('DELETE')
            <div>
                <h3>Delete this bucket</h3>
                <p>Once it is empty. Its keys keep existing; they only lose this bucket. @if ($mirror) Its mirror, <code>{{ $mirror->mirror_bucket }}</code>, is emptied and deleted with it. @endif</p>
            </div>
            <button type="submit" class="btn btn-danger">Delete bucket</button>
        </form>
    @endif
</section>
@endif

