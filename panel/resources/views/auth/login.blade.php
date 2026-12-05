@extends('layouts.app')

@section('title', 'Sign in — '.config('app.name'))

@section('content')
<div class="auth-card">
    <div class="brand">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
        {{ config('app.name') }}
    </div>
    <h1>Sign in</h1>
    <p class="subtitle">{{ $passwordSignIn ? 'Enter your credentials to continue.' : 'Use the account of your organisation to continue.' }}</p>

    @if ($errors->any())
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    @if ($providers->isNotEmpty())
        <div class="sso-buttons">
            @foreach ($providers as $provider)
                <a class="btn btn-block" href="{{ route('sso.redirect', $provider->slug) }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M12 10h.01M12 14h.01M16 10h.01M16 14h.01M8 10h.01M8 14h.01"/></svg>
                    Continue with {{ $provider->name }}
                </a>
            @endforeach
        </div>
        @if ($passwordSignIn)
            <div class="auth-divider"><span>or</span></div>
        @endif
    @endif

    @if ($passwordSignIn)
    <form method="POST" action="{{ route('login.store') }}">
        @csrf
        <div class="form-group">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username webauthn">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password">
        </div>
        <div class="form-group">
            <label class="check">
                <input type="checkbox" name="remember" value="1"> <span>Keep me signed in on this device</span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary">Sign in</button>
    </form>
    <div data-passkey-only hidden>
        <button type="button" class="btn btn-ghost btn-block" style="margin-top:0.5rem;" data-passkey-verify data-options="{{ url('/passkeys/login/options') }}" data-submit="{{ url('/passkeys/login') }}" data-error="#passkey-error">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 18v3c0 .6.4 1 1 1h4v-3h3v-3h2l1.4-1.4a6.5 6.5 0 1 0-4-4Z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/></svg>
            Sign in with a passkey
        </button>
        <p class="errors" id="passkey-error" hidden></p>
    </div>
    <div class="auth-footer">
        <a href="{{ route('password.request') }}">Forgot password?</a>
    </div>
    @endif

    @if ($ssoOnly)
        <div class="auth-footer">
            @if ($passwordSignIn)
                <a href="{{ route('login') }}">Back to single sign-on</a>
            @else
                <a href="{{ route('login', ['local' => 1]) }}">Sign in with a password instead</a>
            @endif
        </div>
    @endif
</div>
@endsection
