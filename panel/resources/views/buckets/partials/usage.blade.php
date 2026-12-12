{{-- The Usage tab: size and calls on the S3 API over the last 24 hours, 3, 7 or 30 days. --}}
@use('App\Support\Format')
@use('App\Support\SvgChart')
@use('App\Metrics\BucketMetrics')

@php
    $tz = config('app.timezone');
    $time = fn (int $t) => \Illuminate\Support\Carbon::createFromTimestampUTC($t)->setTimezone($tz)->format($range === '24h' ? 'H:i' : ($range === '3d' ? 'D H:i' : 'M j'));
    $tipTime = fn (int $t) => \Illuminate\Support\Carbon::createFromTimestampUTC($t)->setTimezone($tz)->format('M j, H:i');
    $totals = $metrics['totals'];
    $calls = $totals['reads'] + $totals['writes'] + $totals['deletes'] + $totals['lists'];
    $series = ['reads' => 'reads', 'lists' => 'listings', 'writes' => 'writes', 'deletes' => 'deletions'];
@endphp

<nav class="subtabs" aria-label="Period">
    @foreach (BucketMetrics::RANGES as $key => [$label])
        <a href="{{ route('buckets.show', ['bucket' => $bucket, 'tab' => 'usage', 'range' => $key]) }}" @class(['subtab', 'is-active' => $range === $key])>Last {{ $label }}</a>
    @endforeach
</nav>

<div class="stat-tiles">
    <div class="stat-tile"><span>Stored now</span><strong>{{ ($usage['known'] ?? false) ? Format::bytes($usage['size'] ?? 0) : '—' }}</strong>@if ($usage['max_size'] ?? null)<small>of {{ Format::bytes($usage['max_size']) }}</small>@endif</div>
    <div class="stat-tile"><span>Objects</span><strong>{{ ($usage['known'] ?? false) ? number_format($usage['objects'] ?? 0) : '—' }}</strong></div>
    <div class="stat-tile"><span>S3 calls, last {{ $metrics['label'] }}</span><strong>{{ $callsLogged || $calls > 0 ? number_format($calls) : '—' }}</strong>@if ($totals['errors'] > 0)<small class="text-danger">{{ number_format($totals['errors']) }} refused or failed</small>@endif</div>
    <div class="stat-tile"><span>Traffic, last {{ $metrics['label'] }}</span><strong>{{ $callsLogged || $calls > 0 ? Format::bytes($totals['bytes_out']) : '—' }}</strong><small>out · {{ Format::bytes($totals['bytes_in']) }} in</small></div>
</div>

<section class="card">
    <div class="card-head">
        <h2>Storage</h2>
        <span class="muted text-sm">measured every five minutes</span>
    </div>
    {!! SvgChart::area($metrics['points'], 'bytes', fn ($v) => Format::bytes((int) $v), $tipTime, 'Size of '.$bucket.' over the last '.$metrics['label']) !!}
    <div class="chart-ticks" aria-hidden="true">
        <span>{{ $time($metrics['points'][0]['t']) }}</span><span>{{ $time(end($metrics['points'])['t']) }}</span>
    </div>
</section>

<section class="card">
    <div class="card-head">
        <h2>Calls on the S3 API</h2>
        <span class="chart-legend">
            @foreach ($series as $key => $name)
                <span><i class="chart-{{ $key }}"></i>{{ ucfirst($name) }} {{ number_format($totals[$key]) }}</span>
            @endforeach
        </span>
    </div>
    @if (! $callsLogged && ! $metrics['has_calls'])
        <p class="notice">The calls are counted from the access log of the S3 API (<code>/var/log/caddy/johnny-s3-access.log</code>), which <code>johnny update</code> turns on. Until then only the size is charted.</p>
    @else
        {!! SvgChart::bars($metrics['points'], $series, $tipTime, 'Calls on '.$bucket.' over the last '.$metrics['label']) !!}
        <p class="field-hint">Every signed request through the S3 endpoint: reads (GET, HEAD), listings, writes (PUT, POST — each part of a large upload counts), deletions. Hover a bar for its numbers.</p>
    @endif
</section>
