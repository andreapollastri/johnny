@extends('layouts.app')

{{-- Every page of Settings: the sections on the left, the page on the right. --}}
@section('content')
@php
    $me = auth()->user();
    $section = $settingsSection ?? null;
    $icon = fn (string $path) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$path.'</svg>';
    $groups = [
        'Your account' => [
            ['Profile and password', route('settings.show'), request()->routeIs('settings.show') && $section === 'account', '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'],
            ['Sign-in and security', route('settings.show', ['section' => 'security']), request()->routeIs('settings.show') && $section === 'security', '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>'],
        ],
    ];
    if ($me->isAdmin()) {
        $groups['Your account'][] = ['API tokens', route('settings.show', ['section' => 'tokens']), request()->routeIs('settings.show') && $section === 'tokens', '<path d="m16 18 6-6-6-6M8 6l-6 6 6 6"/>'];
        $groups['People and sign-in'] = [
            ['Users', route('users.index'), request()->routeIs('users.*'), '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>'],
            ['Single sign-on', route('sso.providers.index'), request()->routeIs('sso.*'), '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>'],
            ['Audit log', route('audit.index'), request()->routeIs('audit.*'), '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>'],
        ];
        $groups['Alerts and backups'] = [
            ['Notifications', route('notification-channels.index'), request()->routeIs('notification-channels.*'), '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>'],
            ['Backup checks', route('backup-checks.index'), request()->routeIs('backup-checks.*'), '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>'],
        ];
        $groups['Server'] = [
            ['Buckets', route('bucket-preferences.show'), request()->routeIs('bucket-preferences.*'), '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>'],
            ['Email', route('email-settings.show'), request()->routeIs('email-settings.*'), '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>'],
            ['Domains', route('domains.show'), request()->routeIs('domains.*'), '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>'],
            ['Updates', route('updates.show'), request()->routeIs('updates.*'), '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>'],
        ];
    }
@endphp
<div class="settings-shell">
    <nav class="settings-nav" aria-label="Settings">
        @foreach ($groups as $group => $items)
            <p class="settings-nav-group">{{ $group }}</p>
            @foreach ($items as [$label, $url, $active, $path])
                <a href="{{ $url }}" @class(['settings-nav-link', 'is-active' => $active]) @if ($active) aria-current="page" @endif>{!! $icon($path) !!}<span>{{ $label }}</span></a>
            @endforeach
        @endforeach
    </nav>
    <div class="settings-main">
        @yield('settings')
    </div>
</div>
@endsection
