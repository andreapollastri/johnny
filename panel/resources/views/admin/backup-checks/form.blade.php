@extends('layouts.settings')

@use('App\Support\Retention')

@section('title', ($check->exists ? $check->name : 'Add a check').' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <a href="{{ route('backup-checks.index') }}">Backup checks</a>
    <span class="sep">/</span>
    <span>{{ $check->exists ? $check->name : 'Add a check' }}</span>
@endsection

@section('settings')
@php
    // The minimum size, in the largest unit it reaches.
    $bytes = $check->min_bytes;
    [$sizeValue, $sizeUnit] = match (true) {
        $bytes === null => ['', 'MB'],
        $bytes >= 1024 ** 3 => [round($bytes / 1024 ** 3, 3), 'GB'],
        $bytes >= 1024 ** 2 => [round($bytes / 1024 ** 2, 3), 'MB'],
        default => [round($bytes / 1024, 3), 'KB'],
    };
    $often = old('every', $check->every);
    $at = preg_match('/^\d\d:\d\d$/', (string) old('at')) ? old('at') : $check->at;
    [$ageValue, $ageUnit] = $check->max_age_hours === null ? ['', 'hours'] : Retention::split($check->max_age_hours);
    if ($ageUnit === 'months') {
        [$ageValue, $ageUnit] = [intdiv($check->max_age_hours, 24), 'days'];
    }
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">{{ $check->exists ? $check->name : 'Add a check' }}</h1>
        <p class="page-sub">What should be in the bucket. Leave a condition empty to skip it: a path alone checks that it exists.</p>
    </div>
</div>

<form method="POST" action="{{ $check->exists ? route('backup-checks.update', $check) : route('backup-checks.store') }}" class="card" data-schedule-form>
    @csrf
    @if ($check->exists) @method('PUT') @endif

    <h2>What to look for</h2>
    <div class="form-grid">
        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="{{ old('name', $check->name) }}" required maxlength="120" placeholder="Nightly backup of example.com">
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="bucket">Bucket</label>
            <select id="bucket" name="bucket" required>
                @foreach ($buckets as $name)
                    <option value="{{ $name }}" @selected(old('bucket', $check->bucket) === $name)>{{ $name }}</option>
                @endforeach
            </select>
            @error('bucket') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="field">
        <label for="path">Path</label>
        <input type="text" id="path" name="path" class="input-mono" value="{{ old('path', $check->path) }}" required maxlength="1024" spellcheck="false">
        <p class="field-hint">
            End it with <code>/</code> for a folder (all the files inside count), use <code>*</code> to match names (the newest match is checked), or give one file.
            The date goes in with <code>{yyyy}</code> <code>{yy}</code> <code>{mm}</code> <code>{dd}</code> <code>{hh}</code> <code>{date}</code> (<code>&lt;dd&gt;</code> works too).
            Examples: <code>backups/{dd}-{mm}-{yyyy}/</code>, <code>db/{date}*.sql.gz</code>, <code>site-{ymd}.zip</code>.
        </p>
        @error('path') <p class="field-error">{{ $message }}</p> @enderror
    </div>

    <div class="field">
        <label for="day_offset">The date in the path is</label>
        <select id="day_offset" name="day_offset">
            <option value="0" @selected((int) old('day_offset', $check->day_offset) === 0)>the day of the check</option>
            <option value="1" @selected((int) old('day_offset', $check->day_offset) === 1)>the day before (a backup made before midnight)</option>
            <option value="7" @selected((int) old('day_offset', $check->day_offset) === 7)>a week before</option>
        </select>
    </div>

    <h2 class="mt-3">Conditions</h2>
    <div class="form-grid">
        <div class="field">
            <label for="min_size">At least this size</label>
            <div class="input-group">
                <input type="number" id="min_size" name="min_size" value="{{ old('min_size', $sizeValue) }}" min="0" step="any" placeholder="Any size" inputmode="decimal">
                <select name="min_size_unit" aria-label="Unit">
                    @foreach (['KB', 'MB', 'GB'] as $unit)
                        <option @selected(old('min_size_unit', $sizeUnit) === $unit)>{{ $unit }}</option>
                    @endforeach
                </select>
            </div>
            <p class="field-hint">Of the file, or of all the files of a folder or match.</p>
            @error('min_size') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="min_files">At least this many files</label>
            <input type="number" id="min_files" name="min_files" value="{{ old('min_files', $check->min_files) }}" min="1" step="1" placeholder="At least one">
            @error('min_files') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="max_age">The newest file at most this old</label>
            <div class="input-group">
                <input type="number" id="max_age" name="max_age" value="{{ old('max_age', $ageValue) }}" min="1" step="1" placeholder="Any age" inputmode="numeric">
                <select name="max_age_unit" aria-label="Unit">
                    @foreach ($ageUnits as $unit)
                        <option value="{{ $unit }}" @selected(old('max_age_unit', $ageUnit) === $unit)>{{ $unit }}</option>
                    @endforeach
                </select>
            </div>
            @error('max_age') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </div>
    <label class="checkbox-inline">
        <input type="checkbox" name="test_archive" value="1" @checked(old('test_archive', $check->test_archive))>
        The newest archive opens without errors
    </label>
    <p class="field-hint">zip, tar, tar.gz, tgz, tar.bz2, tar.xz, gz, bz2, xz, zst or 7z: Johnny downloads it to a temporary file, reads it to the end and deletes it.</p>

    <h2 class="mt-3">When</h2>
    <div class="form-grid">
        <div class="field">
            <label for="every">How often</label>
            <select id="every" name="every">
                @foreach ($every as $value => $label)
                    <option value="{{ $value }}" @selected($often === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" data-show-if="every=weekly" @if ($often !== 'weekly') hidden @endif>
            <label for="day">On</label>
            <select id="day" name="day">
                @foreach ($days as $value => $label)
                    <option value="{{ $value }}" @selected((int) old('day', $check->day) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field" data-show-if="every=6h,12h,daily,weekly" @if ($often === 'hourly') hidden @endif>
            <label for="at"><span data-show-if="every=daily,weekly" @if (in_array($often, ['6h', '12h'], true)) hidden @endif>At</span><span data-show-if="every=6h,12h" @if (! in_array($often, ['6h', '12h'], true)) hidden @endif>Starting at</span></label>
            <input type="time" id="at" name="at" value="{{ $at }}" required>
        </div>
        <div class="field" data-show-if="every=hourly" @if ($often !== 'hourly') hidden @endif>
            <label for="minute">At minute</label>
            <input type="number" id="minute" name="minute" class="input-xs" value="{{ old('minute', (int) substr($at, 3)) }}" min="0" max="59" step="1" inputmode="numeric" required>
        </div>
    </div>
    @error('at') <p class="field-error">{{ $message }}</p> @enderror
    <p class="field-hint"><span data-times hidden></span> Times are in {{ config('app.timezone') }}<span data-local="{{ now(config('app.timezone'))->utcOffset() }}"></span>. Leave the backup time to finish: one made at 02:00 is checked at 08:00.</p>
    <label class="checkbox-inline">
        <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $check->enabled ?? true))>
        On
    </label>
    <p class="field-hint">When it fails, the event “A backup check did not pass” of Settings → Notifications is sent: in the panel by default, by email or chat if you added them.</p>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save check</button>
    </div>
</form>

@if ($check->exists)
    <section class="card danger-zone">
        <h2>Danger zone</h2>
        <form method="POST" action="{{ route('backup-checks.destroy', $check) }}" class="danger-row" data-confirm="The check stops and its results are deleted. The backups in {{ $check->bucket }} are not touched." data-confirm-title="Delete “{{ $check->name }}”?" data-confirm-label="Delete the check" data-confirm-danger>
            @csrf
            @method('DELETE')
            <div>
                <h3>Delete this check</h3>
                <p>Johnny stops looking; the backups are not touched.</p>
            </div>
            <button type="submit" class="btn btn-danger">Delete the check</button>
        </form>
    </section>
@endif
@endsection

@push('scripts')
    <script src="{{ asset('js/schedule.js') }}?v={{ filemtime(public_path('js/schedule.js')) }}" defer></script>
@endpush
