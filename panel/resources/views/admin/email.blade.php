@extends('layouts.settings')

@section('title', 'Email — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Email</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Email</h1>
        <p class="page-sub">The panel sends password-reset links, codes by email and notifications. Pick how — an SMTP server, Resend, Amazon SES, Postmark, Mailgun, Cloudflare or sendmail — then send a test message.</p>
    </div>
</div>

<div class="card">
    <h2>Sending</h2>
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
                @foreach ($mailers as $value => $label)
                    <option value="{{ $value }}" @selected(old('mailer', $mail['mailer']) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('mailer') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        @php
            $api = $mail['api'];
            $secretHint = fn (string $field) => ($api[$field] ?? false) === true ? 'empty keeps the saved one' : 'not set';
        @endphp
        <div data-mailer-fields="resend" hidden>
            <div class="grid-2">
                <div class="form-group">
                    <label for="resend_key">API key <span class="muted text-sm">— {{ $secretHint('resend_key') }}</span></label>
                    <input type="password" name="resend_key" id="resend_key" autocomplete="new-password" placeholder="re_…" maxlength="255">
                    @error('resend_key') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="field-hint">From resend.com → API Keys, with “Sending access”. The sender address must be on a domain verified there.</p>
        </div>
        <div data-mailer-fields="ses" hidden>
            <div class="grid-2">
                <div class="form-group">
                    <label for="ses_key">Access key ID</label>
                    <input type="text" name="ses_key" id="ses_key" value="{{ old('ses_key', $api['ses_key'] ?? '') }}" maxlength="128" autocomplete="off" spellcheck="false">
                    @error('ses_key') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="ses_secret">Secret access key <span class="muted text-sm">— {{ $secretHint('ses_secret') }}</span></label>
                    <input type="password" name="ses_secret" id="ses_secret" autocomplete="new-password" maxlength="255">
                    @error('ses_secret') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="ses_region">Region</label>
                    <input type="text" name="ses_region" id="ses_region" value="{{ old('ses_region', ($api['ses_region'] ?? '') ?: 'eu-west-1') }}" maxlength="32" placeholder="eu-west-1">
                    @error('ses_region') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="field-hint">An IAM user allowed <code>ses:SendEmail</code> and <code>ses:SendRawEmail</code>, in the region where the sender is verified.</p>
        </div>
        <div data-mailer-fields="postmark" hidden>
            <div class="grid-2">
                <div class="form-group">
                    <label for="postmark_token">Server API token <span class="muted text-sm">— {{ $secretHint('postmark_token') }}</span></label>
                    <input type="password" name="postmark_token" id="postmark_token" autocomplete="new-password" maxlength="255">
                    @error('postmark_token') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="postmark_stream">Message stream <span class="muted text-sm">— empty for the default, outbound</span></label>
                    <input type="text" name="postmark_stream" id="postmark_stream" value="{{ old('postmark_stream', $api['postmark_stream'] ?? '') }}" maxlength="64" placeholder="outbound">
                    @error('postmark_stream') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>
        <div data-mailer-fields="mailgun" hidden>
            <div class="grid-2">
                <div class="form-group">
                    <label for="mailgun_domain">Sending domain</label>
                    <input type="text" name="mailgun_domain" id="mailgun_domain" value="{{ old('mailgun_domain', $api['mailgun_domain'] ?? '') }}" maxlength="255" placeholder="mg.example.com">
                    @error('mailgun_domain') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="mailgun_secret">API key <span class="muted text-sm">— {{ $secretHint('mailgun_secret') }}</span></label>
                    <input type="password" name="mailgun_secret" id="mailgun_secret" autocomplete="new-password" maxlength="255">
                    @error('mailgun_secret') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label for="mailgun_region">Region of the account</label>
                    <select name="mailgun_region" id="mailgun_region">
                        @foreach ($mailgunRegions as $value => $label)
                            <option value="{{ $value }}" @selected(old('mailgun_region', ($api['mailgun_region'] ?? '') ?: 'us') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
        <div data-mailer-fields="cloudflare" hidden>
            <div class="grid-2">
                <div class="form-group">
                    <label for="cloudflare_account">Account ID</label>
                    <input type="text" name="cloudflare_account" id="cloudflare_account" value="{{ old('cloudflare_account', $api['cloudflare_account'] ?? '') }}" maxlength="64" spellcheck="false">
                    @error('cloudflare_account') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="form-group">
                    <label for="cloudflare_token">API token <span class="muted text-sm">— {{ $secretHint('cloudflare_token') }}</span></label>
                    <input type="password" name="cloudflare_token" id="cloudflare_token" autocomplete="new-password" maxlength="255">
                    @error('cloudflare_token') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>
        <div data-mailer-fields="sendmail" hidden>
            <p class="field-hint">Runs <code>/usr/sbin/sendmail -bs -i</code> on this server: Postfix, Exim or msmtp has to be installed and able to deliver.</p>
        </div>

        <div data-mailer-fields="smtp">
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
<section class="card danger-zone">
    <h2>Danger zone</h2>
    <form method="POST" action="{{ route('email-settings.destroy') }}" class="danger-row"
          data-confirm-title="Go back to panel/.env?" data-confirm-label="Use panel/.env" data-confirm-danger
          data-confirm="The email settings saved in the panel are forgotten, passwords and API keys included. The MAIL_* lines of panel/.env are used again.">
        @csrf
        @method('DELETE')
        <div>
            <h3>Go back to panel/.env</h3>
            <p>Forget what is saved here and send as the <code>MAIL_*</code> lines of <code>panel/.env</code> say.</p>
        </div>
        <button type="submit" class="btn btn-danger">Use panel/.env</button>
    </form>
</section>
@endif
@endsection

@push('scripts')
<script>
// The fields of the way of sending that is picked, and only those.
(function () {
    var mailer = document.querySelector('[data-mailer]');
    if (!mailer) return;
    function sync() {
        document.querySelectorAll('[data-mailer-fields]').forEach(function (group) {
            group.hidden = group.getAttribute('data-mailer-fields') !== mailer.value;
        });
    }
    mailer.addEventListener('change', sync);
    sync();
})();
</script>
@endpush
