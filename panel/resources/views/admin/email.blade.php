@extends('layouts.app')

@section('title', 'Email — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span>Email</span>
@endsection

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">Email</h1>
        <p class="page-sub">The panel sends two kinds of email: password-reset links and codes by email. Set the mail server here, then send a test message.</p>
    </div>
</div>

<div class="card">
    <h2>Mail server</h2>
    <p class="card-sub">
        @if ($overridesEnv)
            Saved here: these settings win over the <code>MAIL_*</code> lines of <code>panel/.env</code>. The password is kept encrypted.
        @else
            Now from the <code>MAIL_*</code> lines of <code>panel/.env</code>. Saving here makes these settings win over them.
        @endif
    </p>

    <form method="POST" action="{{ route('email-settings.update') }}" class="email-form">
        @csrf
        @method('PUT')

        <div class="form-group">
            <label for="mailer">Sending</label>
            <select name="mailer" id="mailer" data-mailer>
                <option value="smtp" @selected(old('mailer', $mail['mailer']) === 'smtp')>Send through an SMTP server</option>
                <option value="log" @selected(old('mailer', $mail['mailer']) === 'log')>Do not send: write each message to the log</option>
            </select>
            @error('mailer') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div data-smtp-fields>
            <div class="grid-2">
                <div class="form-group">
                    <label for="host">Host</label>
                    <input type="text" name="host" id="host" value="{{ old('host', $mail['host']) }}" placeholder="smtp.example.com" maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false">
                    @error('host') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="mail-port-encryption">
                <div class="form-group">
                    <label for="port">Port</label>
                    <input type="number" name="port" id="port" value="{{ old('port', $mail['port']) }}" min="1" max="65535">
                    @error('port') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="encryption">Encryption</label>
                    <select name="encryption" id="encryption">
                        @foreach ($encryptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('encryption', $mail['encryption']) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="username">User name</label>
                    <input type="text" name="username" id="username" value="{{ old('username', $mail['username']) }}" maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false">
                    @error('username') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="password">Password <span class="muted text-sm">— {{ $mail['has_password'] ? 'empty keeps the saved one' : 'none set' }}</span></label>
                    <input type="password" name="password" id="password" maxlength="1000" autocomplete="new-password">
                    @error('password') <p class="field-error">{{ $message }}</p> @enderror
                    @if ($mail['has_password'])
                        <label class="checkbox-inline text-sm"><input type="checkbox" name="forget_password" value="1"> Remove the saved password</label>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid-2">
            <div class="form-group">
                <label for="from_address">Sender address</label>
                <input type="email" name="from_address" id="from_address" value="{{ old('from_address', $mail['from_address']) }}" maxlength="255" required>
                @error('from_address') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="form-group">
                <label for="from_name">Sender name</label>
                <input type="text" name="from_name" id="from_name" value="{{ old('from_name', $mail['from_name']) }}" maxlength="255" required>
                @error('from_name') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="form-row">
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>Send a test message</h2>
    <p class="card-sub">Sent with the saved settings. An error from the mail server is shown here as it comes.</p>
    <form method="POST" action="{{ route('email-settings.test') }}" class="form-row">
        @csrf
        <input type="email" name="to" value="{{ old('to', $testTo) }}" aria-label="Send the test message to" maxlength="255" required style="flex:1 1 18rem; max-width:24rem;">
        <button type="submit" class="btn">Send test</button>
    </form>
    @error('to') <p class="field-error">{{ $message }}</p> @enderror
</div>

@if ($overridesEnv)
<div class="card">
    <h2>Back to panel/.env</h2>
    <p class="card-sub">Forget what is saved here, the password included, and send as the <code>MAIL_*</code> lines of <code>panel/.env</code> say.</p>
    <form method="POST" action="{{ route('email-settings.destroy') }}"
          data-confirm-title="Back to panel/.env" data-confirm="Forget the email settings saved in the panel? The MAIL_* lines of panel/.env are used again.">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn">Use panel/.env</button>
    </form>
</div>
@endif
@endsection

@push('scripts')
<script>
// The SMTP fields only matter when the panel sends through SMTP.
(function () {
    var mailer = document.querySelector('[data-mailer]');
    var fields = document.querySelector('[data-smtp-fields]');
    if (!mailer || !fields) return;
    function sync() { fields.hidden = mailer.value !== 'smtp'; }
    mailer.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
