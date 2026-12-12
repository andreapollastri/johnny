@extends('layouts.settings')

@use('Illuminate\Support\Carbon')

@section('title', 'Domains — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Domains</span>
@endsection

@section('settings')
@php
    $lastStatus = $state['status'] ?? null;
    // Why Johnny leaves a domain alone, in words.
    $unmanaged = fn (array $site, string $file) => match ($site['reason']) {
        'custom' => "The Caddy file of this site ({$file}) was changed by hand: it has more than one site or address. Change the domain there, then reload Caddy.",
        'missing' => "This server has no Caddy site of Johnny's for it ({$file} is not there): the domain is set where its web server is configured.",
        default => 'The panel this page runs from is not the one installed on this server (/etc/johnny/repo.path): its domain is set where it was installed.',
    };
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">Domains</h1>
        <p class="page-sub">The two addresses of this server: the S3 API your apps connect to, and this panel. To move one, point the DNS of the new domain to this server first: Johnny gets its certificate, and only then lets the old domain go.</p>
    </div>
</div>

@unless ($managed)
    <div class="card">
        <h2>Domains</h2>
        <div class="info-grid">
            <div>
                <div class="info-label">S3 API</div>
                <div class="info-value"><span class="version">{{ $s3['domain'] ?: '—' }}</span></div>
            </div>
            <div>
                <div class="info-label">Panel</div>
                <div class="info-value"><span class="version">{{ $panel['domain'] ?: '—' }}</span></div>
            </div>
        </div>
        {{-- One element inside a notice: it lays its children out side by side. --}}
        <p class="notice"><span>
            The domains are set on the server. This panel cannot reach the tool that moves them here
            (there is no sudo rule for <code>johnny domains</code>): on a server set up by <code>scripts/autoinstall.sh</code>,
            move them with <code>sudo johnny domains set --s3 storage.example.com --panel panel.example.com</code>.
        </span></p>
    </div>
@else
    {{-- A change under way, followed by the script below, or how the last one went --}}
    @if ($running)
        <div class="card" id="domains-live" data-status-url="{{ route('domains.status') }}" data-panel-url="{{ $panelUrl }}">
            <h2>Moving</h2>
            <div class="run-head" style="margin-top:0;">
                <span class="badge"><span class="spinner" aria-hidden="true"></span> running</span>
                <span data-live-message>{{ $state['message'] ?? 'The change is starting…' }}</span>
            </div>
            <pre class="raw" data-live-log>{{ implode("\n", (array) ($state['log'] ?? [])) }}</pre>
            <p class="muted text-xs">
                This page follows the change and reloads itself when it is done. The old domain keeps answering until the new one has its certificate;
                with no certificate after two minutes, everything goes back as it was.
                @if ($moved['panel']) When the panel has moved, this page takes you to <strong>{{ $moved['panel']['to'] }}</strong>: sign in again there. @endif
            </p>
        </div>
    @elseif (in_array($lastStatus, ['ok', 'failed'], true) && ! empty($state['message']))
        <div class="card">
            <h2>Last change</h2>
            <div class="run-head" style="margin-top:0;">
                <span @class(['badge', 'badge-success' => $lastStatus === 'ok', 'badge-danger' => $lastStatus === 'failed'])>{{ $lastStatus === 'ok' ? 'moved' : 'failed' }}</span>
                <span>{{ $state['message'] }}</span>
                @if (! empty($state['finished_at']))
                    <span class="muted text-xs" title="{{ $state['finished_at'] }}">{{ Carbon::parse($state['finished_at'])->diffForHumans() }}</span>
                @endif
            </div>
            @if ($lastStatus === 'ok' && $moved['s3'])
                <p class="notice"><span>Give <code>https://{{ $moved['s3']['to'] }}</code> to every app that used <code>{{ $moved['s3']['from'] }}</code>, which no longer answers: the Connect tab of a bucket has the new settings. Share links sent out before the move have stopped working.</span></p>
            @endif
            @if ($lastStatus === 'ok' && $moved['panel'])
                <p class="notice"><span>
                    Passkeys and security keys were tied to <code>{{ $moved['panel']['from'] }}</code> and were removed: add yours again in <a href="{{ route('settings.show') }}">Settings</a>.
                    @if ($hasProviders) Single sign-on needs the new callback address at each provider: <code>{{ $callbackPattern }}</code>. @endif
                </span></p>
            @endif
            @if (! empty($state['log']))
                <details class="log" @if ($lastStatus === 'failed') open @endif>
                    <summary>Log of the last change</summary>
                    <pre class="raw">{{ implode("\n", (array) $state['log']) }}</pre>
                </details>
            @endif
        </div>
    @endif

    <div class="card">
        <h2>S3 API</h2>
        <p class="card-sub">The endpoint your apps, the AWS CLI and rclone connect to.</p>
        <div class="copy-fields">
            <div class="copy-field">
                <span class="copy-label">Endpoint</span>
                <code id="domain-s3">https://{{ $s3['domain'] }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#domain-s3">Copy</button>
            </div>
        </div>

        @if ($s3['managed'])
            <div class="setting-row">
                <div>
                    <h3>Move to another domain</h3>
                    <p class="muted text-sm">
                        Once the new domain has its certificate, <code>{{ $s3['domain'] }}</code> stops answering: give the new endpoint to every app that uses it.
                        Share links already sent out stop working. Scheduled syncs and the nightly backup carry on.
                    </p>
                </div>
                <form method="POST" action="{{ route('domains.update') }}" class="form-row domain-form"
                      data-confirm-title="Move the S3 API"
                      data-confirm="Move the S3 API to this domain? Johnny gets its certificate first; then {{ $s3['domain'] }} stops answering, and every app needs the new endpoint. If the DNS of the new domain does not point to this server, nothing changes.">
                    @csrf
                    @method('PUT')
                    <input type="text" name="s3_domain" value="{{ old('s3_domain') }}" placeholder="storage.example.com" aria-label="New domain of the S3 API"
                           required maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false">
                    <button type="submit" class="btn btn-primary" @disabled($running)>Move</button>
                </form>
            </div>
        @else
            <p class="notice"><span>{{ $unmanaged($s3, '/etc/caddy/johnny.caddy') }}</span></p>
        @endif
    </div>

    <div class="card">
        <h2>Panel</h2>
        <p class="card-sub">The address of this panel and of its API.</p>
        <div class="copy-fields">
            <div class="copy-field">
                <span class="copy-label">Address</span>
                <code id="domain-panel">https://{{ $panel['domain'] }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#domain-panel">Copy</button>
            </div>
        </div>

        @if ($panel['managed'])
            <div class="setting-row">
                <div>
                    <h3>Move to another domain</h3>
                    <p class="muted text-sm">
                        Once the new domain has its certificate, <code>{{ $panel['domain'] }}</code> stops answering and everyone signs in again on the new one.
                        Passkeys and security keys are tied to the domain: they are removed, and added again there. Authenticator apps, codes by email and API tokens keep working.
                        @if ($hasProviders) Single sign-on needs the new callback address at each provider. @endif
                    </p>
                </div>
                <form method="POST" action="{{ route('domains.update') }}" class="form-row domain-form"
                      data-confirm-title="Move the panel"
                      data-confirm="Move the panel to this domain? Johnny gets its certificate first; then {{ $panel['domain'] }} stops answering and you sign in again on the new domain. Passkeys are removed: they only work on the domain they were added on. If the DNS of the new domain does not point to this server, nothing changes.">
                    @csrf
                    @method('PUT')
                    <input type="text" name="panel_domain" value="{{ old('panel_domain') }}" placeholder="panel.example.com" aria-label="New domain of the panel"
                           required maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false">
                    <button type="submit" class="btn btn-primary" @disabled($running)>Move</button>
                </form>
            </div>
        @else
            <p class="notice"><span>{{ $unmanaged($panel, '/etc/caddy/johnny-panel.caddy') }}</span></p>
        @endif
    </div>

    <p class="muted text-sm">From a shell: <code>sudo johnny domains status</code> and <code>sudo johnny domains set --s3 storage.example.com --panel panel.example.com</code>.</p>
@endunless
@endsection

@if ($managed && $running)
@push('scripts')
<script>
// Follows a change of domains: its message and its log, every few seconds. The address this
// page was opened on stops answering the moment the panel moves: when the change is done, or
// when this address no longer answers and the new one does, go to this page on the new domain.
(function () {
    var box = document.getElementById('domains-live');
    if (!box) return;
    var url = box.getAttribute('data-status-url');
    var moved = box.getAttribute('data-panel-url') || '';
    var misses = 0;

    function later() { setTimeout(poll, 3000); }

    function poll() {
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) {
                if (!response.ok) throw new Error('status ' + response.status);
                return response.json();
            })
            .then(function (state) {
                misses = 0;
                moved = state.panel_url || '';
                if (!state.running) {
                    if (state.status === 'ok' && moved) window.location.href = moved;
                    else window.location.reload();
                    return;
                }
                if (state.message) box.querySelector('[data-live-message]').textContent = state.message;
                var log = box.querySelector('[data-live-log]');
                log.textContent = (state.log || []).join('\n');
                log.scrollTop = log.scrollHeight;
                later();
            })
            .catch(function () {
                misses += 1;
                if (!moved || misses < 2) return later();
                // Only whether the new domain answers matters: the answer itself is not read.
                fetch(new URL('/up', moved).href, { mode: 'no-cors', cache: 'no-store' })
                    .then(function () { window.location.href = moved; })
                    .catch(later);
            });
    }

    setTimeout(poll, 2000);
})();
</script>
@endpush
@endif
