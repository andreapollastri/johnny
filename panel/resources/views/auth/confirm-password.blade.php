@extends('layouts.app')

@section('title', 'Confirm password — '.config('app.name'))

{{-- Shown inside the panel (the user is signed in): the form below reports its own errors. --}}
@section('flash')<!-- -->@endsection

@section('content')
<div class="auth-card">
    <div class="brand">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
        {{ config('app.name') }}
    </div>
    <h1>Confirm it is you</h1>
    <p class="subtitle">This area asks again who you are: your password, a passkey, or the provider you signed in with.</p>

    @if ($errors->any())
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    @if ($provider)
        <a class="btn btn-block" href="{{ route('sso.redirect', $provider['provider']) }}" style="margin-bottom:0.5rem;">Confirm with {{ $provider['name'] }}</a>
    @endif
    @if ($passkeys)
        <div data-passkey-only hidden style="margin-bottom:1rem;">
            <button type="button" class="btn btn-block" data-passkey-verify data-options="{{ url('/passkeys/confirm/options') }}" data-submit="{{ url('/passkeys/confirm') }}" data-error="#passkey-error">Confirm with a passkey</button>
            <p class="errors" id="passkey-error" hidden></p>
        </div>
    @endif

    <form method="POST" action="{{ route('password.confirm.store') }}">
        @csrf
        <div class="form-group">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" autofocus>
        </div>
        <button type="submit" class="btn btn-primary">Confirm</button>
    </form>
</div>
@endsection
