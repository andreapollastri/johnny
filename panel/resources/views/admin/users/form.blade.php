@extends('layouts.app')

@section('title', ($user ? $user->name : 'Add a user').' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <a href="{{ route('users.index') }}">Users</a>
    <span>{{ $user ? $user->name : 'Add a user' }}</span>
@endsection

@section('content')
@php
    $role = old('role', $user?->role ?? 'user');
    $chosen = (array) old('buckets', $assigned);
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">{{ $user ? $user->name : 'Add a user' }}</h1>
        <p class="page-sub">{{ $user ? $user->email : 'They sign in with their email. Give them a password, or send them a link to set their own.' }}</p>
    </div>
</div>

<form method="POST" action="{{ $user ? route('users.update', $user) : route('users.store') }}" class="card">
    @csrf
    @if ($user) @method('PUT') @endif
    <h2>Account</h2>
    <div class="form-grid">
        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" maxlength="255" required>
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="email">Email <span class="muted text-sm">— they sign in with it</span></label>
            <input type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" maxlength="255" required autocomplete="off">
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field field-wide">
            <span class="field-label" id="role-label">Role</span>
            <fieldset class="seg" aria-labelledby="role-label">
                <label class="seg-option">
                    <input type="radio" name="role" value="user" @checked($role === 'user') @disabled($isSelf)>
                    <strong>User</strong>
                    <span>The buckets picked below: files, access keys, bucket settings.</span>
                </label>
                <label class="seg-option">
                    <input type="radio" name="role" value="admin" @checked($role === 'admin') @disabled($isSelf)>
                    <strong>Admin</strong>
                    <span>Everything: every bucket, users, transfers, updates, settings.</span>
                </label>
            </fieldset>
            @if ($isSelf)
                <input type="hidden" name="role" value="{{ $user->role }}">
                <p class="field-hint">This is you: another admin can change your role.</p>
            @endif
            @error('role') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field field-wide" data-show-if="role=user">
            <span class="field-label" id="buckets-label">Buckets</span>
            @if (count($allBuckets) === 0)
                <p class="muted text-sm">There are no buckets yet: create one first.</p>
            @else
                <div class="pick" role="group" aria-labelledby="buckets-label">
                    @foreach ($allBuckets as $name)
                        <label class="pick-option">
                            <input type="checkbox" name="buckets[]" value="{{ $name }}" @checked(in_array($name, $chosen, true))>
                            <span>{{ $name }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="field-hint">Taking a bucket away also revokes, on that bucket, the access keys this person made.</p>
            @endif
            @error('buckets') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="password">{{ $user ? 'New password' : 'Password' }} <span class="muted text-sm">— {{ $user ? 'empty keeps theirs' : 'or send a link below' }}</span></label>
            <input type="password" id="password" name="password" autocomplete="new-password">
            @error('password') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="password_confirmation">Password, again</label>
            <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password">
        </div>
        @unless ($user)
            <div class="field field-wide">
                <label class="checkbox-inline"><input type="checkbox" name="send_link" value="1" @checked(old('send_link'))> Send them a link by email to set their own password</label>
            </div>
        @endunless
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary">{{ $user ? 'Save' : 'Add the user' }}</button>
        <a href="{{ route('users.index') }}" class="btn">Back</a>
    </div>
</form>

@if ($user)
    <div class="card">
        <h2>Password</h2>
        <p class="card-sub">Send {{ $user->email }} a link to set a new password, with the mail server of Settings → Email.</p>
        <form method="POST" action="{{ route('users.reset-link', $user) }}">
            @csrf
            <button type="submit" class="btn">Send a password link</button>
        </form>
    </div>

    @unless ($isSelf)
        <div class="card">
            <h2>Delete</h2>
            <p class="card-sub">{{ $user->email }} will no longer sign in, and their API tokens stop working.</p>
            <form method="POST" action="{{ route('users.destroy', $user) }}"
                  data-confirm-title="Delete {{ $user->name }}" data-confirm="Delete {{ $user->email }}? They will no longer sign in. Their history stays in the audit log under a pseudonym.">
                @csrf
                @method('DELETE')
                @if ($ownedKeys > 0)
                    <label class="checkbox-inline" style="margin:0 0 .75rem;"><input type="checkbox" name="delete_keys" value="1" checked> Also delete the {{ $ownedKeys }} access {{ Str::plural('key', $ownedKeys) }} they made — apps using them lose access</label>
                @endif
                <div><button type="submit" class="btn btn-danger">Delete the user</button></div>
            </form>
        </div>
    @endunless
@endif
@endsection
