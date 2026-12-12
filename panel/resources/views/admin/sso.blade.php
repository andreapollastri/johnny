@extends('layouts.settings')

@section('title', 'Single sign-on — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Single sign-on</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Single sign-on</h1>
        <p class="page-sub">Let people sign in with the account of your organisation — <a href="https://checkin.web.ap.it/" target="_blank" rel="noopener">Checkin</a> or any other OpenID Connect provider. Register this callback address there: <code class="text-xs">{{ $callbackPattern }}</code></p>
    </div>
</div>

@foreach ($providers as $provider)
<div class="card">
    <div class="card-head">
        <h2>{{ $provider['name'] }}
            @if ($provider['enabled'])<span class="badge badge-success">enabled</span>@else<span class="badge badge-muted">disabled</span>@endif
            @if ($provider['from_environment'])<span class="badge badge-muted">set in the environment</span>@endif
        </h2>
        <div class="form-row">
            <form method="POST" action="{{ route('sso.providers.test', $provider['slug']) }}" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-sm">Test the connection</button>
            </form>
            @unless ($provider['from_environment'])
                <form method="POST" action="{{ route('sso.providers.destroy', $provider['id']) }}" data-confirm="Remove {{ $provider['name'] }}? People can no longer sign in with it; their accounts stay." style="margin:0;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                </form>
            @endunless
        </div>
    </div>
    <p class="muted text-sm" style="word-break:break-all;">{{ $provider['issuer'] }}</p>
    <div class="copy-fields">
        <div class="copy-field">
            <span class="copy-label">Callback</span>
            <code id="callback-{{ $provider['slug'] }}">{{ $provider['callback_url'] }}</code>
            <button type="button" class="btn btn-sm" data-copy-from="#callback-{{ $provider['slug'] }}">Copy</button>
        </div>
    </div>
    <p class="muted text-sm">
        {{ $provider['create_users'] ? 'Creates accounts at first sign-in.' : 'Only for people who already have an account.' }}
        @if ($provider['allowed_domains'] !== '') Domains: {{ $provider['allowed_domains'] }}. @endif
        {{ $provider['people'] === 1 ? 'One person has signed in with it.' : $provider['people'].' people have signed in with it.' }}
    </p>
    @unless ($provider['from_environment'])
        <details style="margin-top:0.75rem;">
            <summary class="link-btn">Edit</summary>
            <div style="margin-top:1rem;">@include('admin.partials.sso-provider-form', ['provider' => $provider])</div>
        </details>
    @endunless
</div>
@endforeach

<div class="card">
    <h2>{{ count($providers) === 0 ? 'Add a provider' : 'Add another provider' }}</h2>
    <p class="card-sub">Checkin, Microsoft Entra ID, Google, Okta, Keycloak, Authentik, Pocket ID, Zitadel, or any other OpenID Connect provider. A preset only fills in the usual values.</p>
    @include('admin.partials.sso-provider-form', ['provider' => null])
</div>

<div class="card">
    <h2>Single sign-on only</h2>
    <p class="card-sub">The sign-in page shows only the providers; the password and passkeys stay behind “Sign in with a password instead”, as the way back in when the provider is unavailable.</p>
    <form method="POST" action="{{ route('sso.providers.only') }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="enabled" value="{{ $ssoOnly ? 0 : 1 }}">
        <button type="submit" class="btn {{ $ssoOnly ? '' : 'btn-primary' }}" @disabled(! $ssoOnly && collect($providers)->where('enabled', true)->isEmpty())>{{ $ssoOnly ? 'Turn off' : 'Turn on' }}</button>
    </form>
</div>

<script>
document.querySelectorAll('[data-sso-preset]').forEach(function (select) {
    select.addEventListener('change', function () {
        var option = select.selectedOptions[0];
        var form = select.closest('form');
        var issuer = form.querySelector('[name="issuer"]');
        var scopes = form.querySelector('[name="scopes"]');
        var name = form.querySelector('[name="name"]');
        if (issuer && !issuer.value) issuer.placeholder = option.dataset.issuer || 'https://';
        if (scopes) scopes.value = option.dataset.scopes || 'openid profile email';
        if (name && option.value !== 'custom') name.value = option.textContent.trim();
    });
});
</script>
@endsection
