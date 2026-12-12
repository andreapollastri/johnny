@use('App\Models\BucketMirror')

{{-- The rules of a mirror: one row each; empty rows are ignored. --}}
<div class="table-wrap">
<table class="mirror-rules">
    <thead>
        <tr>
            <th>How often</th>
            <th>At</th>
            <th>Day <span class="muted text-xs">(weekly)</span></th>
            <th>Keep history</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($rows as $i => $row)
        <tr>
            <td>
                <select name="rules[{{ $i }}][every]" aria-label="How often, rule {{ $i + 1 }}">
                    <option value="">—</option>
                    @foreach (BucketMirror::EVERY as $value => $label)
                        <option value="{{ $value }}" @selected(($row['every'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
            <td><input type="time" name="rules[{{ $i }}][at]" value="{{ $row['at'] ?? '04:00' }}" aria-label="At, rule {{ $i + 1 }}"></td>
            <td>
                <select name="rules[{{ $i }}][day]" aria-label="Day of the week, rule {{ $i + 1 }}">
                    @foreach (BucketMirror::DAYS as $value => $label)
                        <option value="{{ $value }}" @selected((int) ($row['day'] ?? 1) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <div class="input-group">
                    <input type="number" name="rules[{{ $i }}][keep_days]" value="{{ $row['keep_days'] ?? '' }}" min="1" max="{{ BucketMirror::MAX_KEEP_DAYS }}" step="1" inputmode="numeric" aria-label="Days of history, rule {{ $i + 1 }}">
                    <span class="input-suffix">days</span>
                </div>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@if ($errors->has('rules') || $errors->has('rules.*'))
    <p class="field-error">{{ $errors->first('rules') ?: collect($errors->get('rules.*'))->flatten()->first() }}</p>
@endif
<p class="field-hint">Every 24 hours at 04:00 with 7 days of history is a good start. Add a weekly rule with more days to keep older versions longer.</p>
