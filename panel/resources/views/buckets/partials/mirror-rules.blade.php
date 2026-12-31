@use('App\Models\BucketMirror')

{{-- The rules of a mirror, a sentence each. js/mirror.js adds and removes rows; without it there is an
     empty one at the end, and the ones left empty are ignored. --}}
<div class="mirror-rules" data-mirror-rules data-max="{{ BucketMirror::MAX_RULES }}" data-offset="{{ now(config('app.timezone'))->utcOffset() }}">
    <div data-mirror-rows>
        @foreach ($rows as $i => $row)
            @include('buckets.partials.mirror-rule', ['i' => $i, 'row' => $row])
        @endforeach
        @if (count($rows) < BucketMirror::MAX_RULES)
            <noscript>@include('buckets.partials.mirror-rule', ['i' => count($rows), 'row' => []])</noscript>
        @endif
    </div>
    <template>@include('buckets.partials.mirror-rule', ['i' => '__i__', 'row' => ['every' => 'weekly', 'at' => '05:00', 'day' => 7, 'keep_days' => 60]])</template>
    <button type="button" class="btn btn-ghost btn-sm" data-mirror-add hidden>+ Add another rule</button>
</div>
@if ($errors->has('rules') || $errors->has('rules.*'))
    <p class="field-error">{{ $errors->first('rules') ?: collect($errors->get('rules.*'))->flatten()->first() }}</p>
@endif
<p class="field-hint">Times are in {{ config('app.timezone') }}<span data-local></span>. If a backup writes here, leave it the time to finish. With several rules, a run keeps its history for the longest of the ones that called it: every day for 7 days and every Sunday for 2 months is a good pair.</p>
