{{-- The form of one provider: new when $provider is null. Roles do not apply to Johnny (everyone administers it). --}}
@php($p = $provider)
<form method="POST" action="{{ $p ? route('sso.providers.update', $p['id']) : route('sso.providers.store') }}" class="sso-form">
    @csrf
    @if ($p) @method('PUT') @endif
    <div class="grid-2">
        <div class="form-group">
            <label>Provider</label>
            <select name="preset" data-sso-preset>
                @foreach ($presets as $preset)
                    <option value="{{ $preset['id'] }}" data-issuer="{{ $preset['issuer'] }}" data-scopes="{{ $preset['scopes'] }}" @selected(($p['preset'] ?? 'checkin') === $preset['id'])>{{ $preset['id'] === 'custom' ? 'Other (OpenID Connect)' : $preset['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group">
            <label>Name <span class="muted text-sm">— on the sign-in button</span></label>
            <input type="text" name="name" value="{{ $p['name'] ?? 'Checkin' }}" maxlength="120" required>
        </div>
    </div>
    <div class="form-group">
        <label>Issuer address <span class="muted text-sm">— the configuration is read from /.well-known/openid-configuration under it</span></label>
        <input type="url" name="issuer" value="{{ $p['issuer'] ?? '' }}" placeholder="https://" maxlength="255" required>
    </div>
    <div class="grid-2">
        <div class="form-group">
            <label>Client ID</label>
            <input type="text" name="client_id" value="{{ $p['client_id'] ?? '' }}" maxlength="255" autocomplete="off" required>
        </div>
        <div class="form-group">
            <label>Client secret <span class="muted text-sm">— {{ ($p['has_secret'] ?? false) ? 'empty keeps the saved one' : 'empty for a public client (PKCE only)' }}</span></label>
            <input type="password" name="client_secret" autocomplete="new-password" maxlength="2000">
        </div>
    </div>
    <div class="grid-2">
        <div class="form-group">
            <label>Scopes</label>
            <input type="text" name="scopes" value="{{ $p['scopes'] ?? 'openid profile email roles' }}" maxlength="255" required>
        </div>
        <div class="form-group">
            <label>Email claim</label>
            <input type="text" name="email_claim" value="{{ $p['email_claim'] ?? 'email' }}" maxlength="64" required>
        </div>
    </div>
    <div class="form-group">
        <label>Allowed email domains <span class="muted text-sm">— separated by commas; empty means any</span></label>
        <input type="text" name="allowed_domains" value="{{ $p['allowed_domains'] ?? '' }}" maxlength="1000" placeholder="example.com">
    </div>
    @foreach ([
        'enabled' => ['Enabled', 'Show this provider on the sign-in page.', true],
        'create_users' => ['Create accounts at first sign-in', 'Everyone in Johnny administers it: turn this on only together with the allowed domains, or a provider that admits only your people.', false],
        'trust_email' => ['Trust the email address without verification', 'An account is found by its email only when the provider says the address is verified. Turn this on for providers that never say so, if you control who is in them.', false],
        'requires_second_factor' => ['Still ask for our second factor', 'By default the provider answers for the second factor. Turn this on to also ask for the authenticator app, passkey or code by email set up here.', false],
        'logout_at_provider' => ['Sign out at the provider too', 'Signing out here also ends the session at the provider, when it supports it.', false],
    ] as $flag => [$label, $help, $default])
        <label class="toggle-row">
            <span><strong>{{ $label }}</strong><br><span class="muted text-sm">{{ $help }}</span></span>
            <input type="hidden" name="{{ $flag }}" value="0">
            <input type="checkbox" name="{{ $flag }}" value="1" @checked($p[$flag] ?? $default)>
        </label>
    @endforeach
    <div class="form-row" style="margin-top:1rem;">
        <button type="submit" class="btn btn-primary">{{ $p ? 'Save' : 'Add the provider' }}</button>
    </div>
</form>
