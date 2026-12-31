@use('App\Models\BucketMirror')
@use('App\Support\Retention')
@php
    $n = is_int($i) ? $i + 1 : $i;
    $every = $row['every'] ?? '';
    $at = preg_match('/^\d\d:\d\d$/', (string) ($row['at'] ?? '')) ? $row['at'] : '04:00';
    [$keep, $unit] = isset($row['unit']) ? [$row['keep'] ?? '', $row['unit']] : Retention::split((int) ($row['keep_days'] ?? 7) * 24);
@endphp
<div class="mirror-rule" data-mirror-rule>
    <span class="mirror-rule-part">
        <span>Copy</span>
        <select name="rules[{{ $i }}][every]" aria-label="How often, rule {{ $n }}" data-every>
            @if ($every === '')<option value="">never</option>@endif
            @foreach (BucketMirror::EVERY as $value => $label)
                <option value="{{ $value }}" @selected($every === $value)>{{ lcfirst($label) }}</option>
            @endforeach
        </select>
    </span>
    <span class="mirror-rule-part" data-day>
        <span>on</span>
        <select name="rules[{{ $i }}][day]" aria-label="Day of the week, for a weekly rule, rule {{ $n }}">
            @foreach (BucketMirror::DAYS as $value => $label)
                <option value="{{ $value }}" @selected((int) ($row['day'] ?? 1) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </span>
    <span class="mirror-rule-part" data-time>
        <span class="mirror-rule-at">at</span><span class="mirror-rule-from">starting at</span>
        <input type="time" name="rules[{{ $i }}][at]" value="{{ $at }}" aria-label="Time, rule {{ $n }}">
    </span>
    <span class="mirror-rule-part" data-minute>
        <span>at minute</span>
        <input type="number" name="rules[{{ $i }}][minute]" value="{{ $row['minute'] ?? (int) substr($at, 3) }}" min="0" max="59" step="1" inputmode="numeric" aria-label="Minute of the hour, rule {{ $n }}">
    </span>
    <span class="mirror-rule-part">
        <span>and keep what was deleted for</span>
        <span class="input-group">
            <input type="number" name="rules[{{ $i }}][keep]" value="{{ $keep }}" min="1" max="{{ BucketMirror::MAX_KEEP_DAYS }}" step="1" inputmode="numeric" aria-label="How long to keep the history, rule {{ $n }}" data-keep>
            <select name="rules[{{ $i }}][unit]" aria-label="Unit of the time to keep, rule {{ $n }}" data-unit>
                @foreach (['days', 'weeks', 'months'] as $value)<option value="{{ $value }}" @selected($unit === $value)>{{ $value }}</option>@endforeach
            </select>
        </span>
    </span>
    <button type="button" class="btn btn-ghost btn-xs" data-mirror-remove aria-label="Remove rule {{ $n }}" hidden>Remove</button>
    <p class="mirror-rule-times" data-times hidden></p>
</div>
