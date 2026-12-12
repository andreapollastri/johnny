<?php

return [
    'path' => '/docs/account/',
    'title' => 'Sign-in, two-factor and API tokens',
    'nav' => 'Sign-in and 2FA',
    'h1' => 'Sign-in, two-factor and tokens',
    'description' => 'Panel accounts in Johnny: create them on the server, change your name, email and password in Settings, sign in with a passkey, single sign-on or a password and a second factor (authenticator app, passkey, code by email), reset a password by email, and create tokens for the API.',
    'lead' => 'The panel signs people in with a passkey, with the account of their organisation, or with an email and a password followed by a second factor. Accounts are created on the server; your name, email and password, and tokens for the API, are in <em>Settings</em>.',
    'og' => ['title' => 'Sign-in, two-factor and tokens', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<h2 id="accounts">Accounts</h2>
<p>There is no sign-up page. Create an account — or set a new password for an existing one — on the server:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:admin you@example.com 'a-strong-password'
TXT, 'bash') ?>
<p>That command makes an <strong>admin</strong>. Admins add the other accounts — admins, or users of some buckets — in <em>Settings → Users</em>. See <a href="/docs/users/">Users and roles</a>.</p>
<p><strong>Your own account</strong> is at the top of <em>Settings</em>: the name, the email you sign in with, and the password. Changing the email or the password asks for the current password. Forgot it? <em>Forgot your password?</em> on the sign-in page, once <a href="/docs/email/">email</a> is set up, or the command above.</p>

<h2 id="sign-in">Sign in</h2>
<?= shot('login', 'The sign-in page: Continue with Checkin, a passkey, or the email and password') ?>
<p>A provider of <a href="/docs/single-sign-on/">single sign-on</a> when there is one, a passkey, or the email and password; <em>Keep me signed in on this device</em> keeps the session after the browser closes. Sign-in attempts are limited to five a minute for one email from one address.</p>
<p><em>Forgot password?</em> sends a reset link by email — once the panel can send email. Until then the link is only written to the Laravel log. See <a href="/docs/email/">Email</a>.</p>

<h2 id="two-factor">Second factor</h2>
<?= shot('settings-security', 'Settings: the authenticator app, passkeys and security keys, codes by email, and the administration links') ?>
<p>In <em>Settings</em> each person adds one or more second factors; after the password, the panel asks for one of them:</p>
<?= table(['Second factor', 'How it works'], [
    ['Authenticator app', '<em>Enable 2FA</em>, scan the QR code with any TOTP app, confirm with a code, and save the <strong>recovery codes</strong> shown once: each works one time if you lose the authenticator. <em>Regenerate codes</em> makes a new set.'],
    ['Passkey or security key', 'A fingerprint, a face or a YubiKey. It signs in <strong>without the password</strong> (it already is two factors), or confirms the second step after it — only the passkeys of that same account are offered.'],
    ['Codes by email', 'A 6-digit code sent after the password, switched on with a first code that proves the mailbox; ten minutes, five attempts, this browser only. Needs <a href="/docs/email/">email</a>.'],
]) ?>
<?= shot('two-factor-challenge', 'After the password: a passkey of this account, or a code by email') ?>
<p>Every sign-in, failure and change lands in the <a href="/docs/audit-log/">audit log</a>. A passkey belongs to the domain it was added on: when the panel <a href="/docs/domains/#after-panel">moves to another domain</a>, passkeys are removed and added again there.</p>
<?= callout('<p>Give every account a second factor: anyone signed in to the panel can read every bucket, create keys, and start an update.</p>', 'warn') ?>

<h2 id="api-tokens">API tokens</h2>
<p>The <a href="/docs/api/">API</a> is for admins, with Laravel Sanctum personal access tokens; users do not see this section. In <em>Settings → Panel API tokens</em>, type a label — <em>CI</em>, <em>backup script</em>, <em>Terraform</em> — and <em>Create token</em>. Copy it: it is shown once. The list shows when each token was last used; <em>Revoke</em> stops it at once.</p>
<p>From the server, for a script that sets things up:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:api-token you@example.com --name=provisioning
TXT, 'bash') ?>
<p>The command prints the token. A token acts as the account it belongs to.</p>
<?php },
];
