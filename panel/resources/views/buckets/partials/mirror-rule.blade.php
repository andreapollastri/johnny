@use('App\Models\BucketMirror')
@php $n = is_int($i) ? $i + 1 : $i; @endphp
<div class="mirror-rule" data-mirror-rule>
    <span>Copy</span>
    <select name="rules[{{ $i }}][every]" aria-label="How often, rule {{ $n }}" data-every>
        @if (($row['every'] ?? '') === '')<option value="">never</option>@endif
        @foreach (BucketMirror::EVERY as $value => $label)
            <option value="{{ $value }}" @selected(($row['every'] ?? '') === $value)>{{ lcfirst($label) }}</option>
        @endforeach
    </select>
    <span class="mirror-rule-part" data-day>
        <span>on</span>
        <select name="rules[{{ $i }}][day]" aria-label="Day of the week, for a weekly rule, rule {{ $n }}">
            @foreach (BucketMirror::DAYS as $value => $label)
                <option value="{{ $value }}" @selected((int) ($row['day'] ?? 1) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </span>
    <span class="mirror-rule-part">
        <span data-at-word>at</span>
        <input type="time" name="rules[{{ $i }}][at]" value="{{ $row['at'] ?? '04:00' }}" aria-label="At, rule {{ $n }}">
    </span>
    <span class="mirror-rule-part">
        <span>and keep what was deleted for</span>
        <input type="number" name="rules[{{ $i }}][keep_days]" value="{{ $row['keep_days'] ?? '' }}" min="1" max="{{ BucketMirror::MAX_KEEP_DAYS }}" step="1" inputmode="numeric" aria-label="Days of history, rule {{ $n }}">
        <span>days</span>
    </span>
    <button type="button" class="btn btn-ghost btn-xs" data-mirror-remove aria-label="Remove rule {{ $n }}" hidden>Remove</button>
</div>
