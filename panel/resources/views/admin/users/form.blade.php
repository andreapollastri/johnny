@extends('layouts.settings')

@section('title', ($user ? $user->name : 'Add a user').' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <a href="{{ route('users.index') }}">Users</a>
    <span class="sep">/</span>
    <span>{{ $user ? $user->name : 'Add a user' }}</span>
@endsection

@section('settings')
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
    <section class="card">
        <h2>Password</h2>
        <div class="danger-row">
            <div>
                <h3>Send a password link</h3>
                <p>{{ $user->email }} gets a link to set a new password, through the mail server of Settings → Email.</p>
            </div>
            <form method="POST" action="{{ route('users.reset-link', $user) }}" data-confirm="{{ $user->email }} gets an email with a link to choose a new password. The current one keeps working until they do." data-confirm-title="Send a password link?" data-confirm-label="Send the link">
                @csrf
                <button type="submit" class="btn">Send a link</button>
            </form>
        </div>
    </section>

    @unless ($isSelf)
        <section class="card danger-zone">
            <h2>Danger zone</h2>
            <form method="POST" action="{{ route('users.destroy', $user) }}" class="danger-row"
                  data-confirm-title="Delete {{ $user->name }}?" data-confirm-label="Delete the user" data-confirm-danger
                  data-confirm="{{ $user->email }} will no longer sign in, and their API tokens stop working. Their history stays in the audit log under a pseudonym.">
                @csrf
                @method('DELETE')
                <div>
                    <h3>Delete this user</h3>
                    <p>They will no longer sign in; their API tokens stop working.</p>
                    @if ($ownedKeys > 0)
                        <label class="checkbox-inline" style="margin:.6rem 0 0;"><input type="checkbox" name="delete_keys" value="1" checked> Also delete the {{ $ownedKeys }} access {{ Str::plural('key', $ownedKeys) }} they made — apps using them lose access</label>
                    @endif
                </div>
                <button type="submit" class="btn btn-danger">Delete the user</button>
            </form>
        </section>
    @endunless
@endif
@endsection
