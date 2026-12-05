@extends('layouts.app')

@section('title', 'Code by email — '.config('app.name'))

@section('content')
<div class="auth-card">
    <h1>Check your email</h1>
    <p class="subtitle">We sent a 6-digit code to {{ $email }}. It works for {{ $minutes }} minutes, in this browser.</p>

    @if ($status)
        <div class="status">{{ $status }}</div>
    @endif
    @if ($errors->any())
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('email-code.store') }}">
        @csrf
        <div class="form-group">
            <label for="code">Code from the email</label>
            <input id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary" @disabled(! $pending)>Continue</button>
    </form>
    <form method="POST" action="{{ route('email-code.resend') }}" class="auth-footer">
        @csrf
        <button type="submit" class="link-btn">Send me a new code</button> · <a href="{{ route('login') }}">Back to sign in</a>
    </form>
</div>
@endsection
