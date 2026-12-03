<?php

return [
    'path' => '/docs/account/',
    'title' => 'Sign-in, two-factor and API tokens',
    'nav' => 'Sign-in and 2FA',
    'h1' => 'Sign-in, two-factor and tokens',
    'description' => 'Panel accounts in Johnny: create them on the server, sign in with two-factor authentication (TOTP) and recovery codes, reset a password by email, and create tokens for the API.',
    'lead' => 'The panel signs people in with an email and a password, and a one-time code when two-factor authentication is on. Accounts are created on the server; tokens for the API are created in <em>Settings</em>.',
    'og' => ['title' => 'Sign-in, two-factor and tokens', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<h2 id="accounts">Accounts</h2>
<p>There is no sign-up page. Create an account — or set a new password for an existing one — on the server:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:admin you@example.com 'a-strong-password'
TXT, 'bash') ?>
<p>Every account can do everything in the panel: there are no roles. See <a href="/docs/panel/#who">Who can sign in</a>.</p>

<h2 id="sign-in">Sign in</h2>
<?= shot('login', 'The sign-in page: Email, Password, Keep me signed in on this device, Sign in, Forgot password?') ?>
<p>Email and password; <em>Keep me signed in on this device</em> keeps the session after the browser closes. Sign-in attempts are limited to five a minute for one email from one address.</p>
<p><em>Forgot password?</em> sends a reset link by email — once the panel can send email. Until then the link is only written to the Laravel log. See <a href="/docs/email/">Email</a>.</p>

<h2 id="two-factor">Two-factor authentication</h2>
<?= shot('settings', 'The Settings page: Two-factor authentication disabled with Enable 2FA; Panel API tokens with a label field and Create token; Active tokens Terraform and CI provisioning, each with Revoke') ?>
<p>Open <em>Settings</em> from the account menu and <em>Enable 2FA</em>. Scan the QR code with an authenticator app (any TOTP app), confirm with a code, and save the <strong>recovery codes</strong> shown once: each works one time if you lose the authenticator. From then on, signing in asks for a code, or a recovery code instead.</p>
<p>Recovery codes are not shown again after setup: <em>Regenerate codes</em> makes a new set and shows it once; the old ones stop working.</p>
<?= callout('<p>Turn two-factor on for every account: anyone signed in to the panel can read every bucket, create keys, and start an update.</p>', 'warn') ?>

<h2 id="api-tokens">API tokens</h2>
<p>The <a href="/docs/api/">API</a> uses Laravel Sanctum personal access tokens. In <em>Settings → Panel API tokens</em>, type a label — <em>CI</em>, <em>backup script</em>, <em>Terraform</em> — and <em>Create token</em>. Copy it: it is shown once. The list shows when each token was last used; <em>Revoke</em> stops it at once.</p>
<p>From the server, for a script that sets things up:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:api-token you@example.com --name=provisioning
TXT, 'bash') ?>
<p>The command prints the token. A token acts as the account it belongs to.</p>
<?php },
];
