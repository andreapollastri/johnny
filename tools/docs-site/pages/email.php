<?php

return [
    'path' => '/docs/email/',
    'title' => 'Email: SMTP, Resend, SES, Postmark, Mailgun',
    'nav' => 'Email',
    'h1' => 'Email, for password resets and codes',
    'description' => 'How the Johnny panel sends email — SMTP, Resend, Amazon SES, Postmark, Mailgun, Cloudflare or sendmail — set in Settings → Email with a test message, or in panel/.env: password resets, codes by email and notifications.',
    'lead' => 'The panel sends password-reset links, codes by email and <a href="/docs/notifications/">notifications</a>. Out of the box it uses <code>MAIL_MAILER=log</code>, so messages are only written to the Laravel log. Give it an SMTP server or an email API — in <em>Settings → Email</em> or in <code>panel/.env</code> — and they arrive.',
    'og' => ['title' => 'Email, for password resets and codes', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="panel">From the panel</h2>
<p>Open <em>Settings</em>, then <em>Email</em>, and confirm it is you (admins only). Pick how the panel sends in <em>Sending</em>, fill in what that way needs and the sender address and name; then <em>Save</em>.</p>
<?= table(['Sending', 'What it needs'], [
    ['SMTP server', 'Host, port, encryption, user name and password.'],
    ['Resend', 'An API key (<code>re_…</code>) with sending access.'],
    ['Amazon SES', 'An access key ID and secret of an IAM user allowed <code>ses:SendEmail</code> and <code>ses:SendRawEmail</code>, and the region (SES API v2).'],
    ['Postmark', 'A server API token and, if not the default, the message stream.'],
    ['Mailgun', 'The sending domain, an API key, and the region of the account (US or EU).'],
    ['Cloudflare Email', 'The account ID and an API token.'],
    ['Sendmail on this server', 'Nothing: <code>/usr/sbin/sendmail -bs -i</code>, so Postfix, Exim or msmtp must be installed and able to deliver.'],
    ['Do not send', 'Nothing: each message goes to the log.'],
]) ?>
<p>The drivers of every provider are installed with the panel: nothing to add with Composer.</p>
<p><em>Send test</em> sends a message with the saved settings, to your email or another address. When it fails, the page shows the mail server’s own answer — a wrong password, a refused sender, a port that does not answer — so there is nothing to look for in the logs.</p>
<ul>
  <li><strong>What is saved wins over <code>panel/.env</code>.</strong> The page says which the panel uses now. <em>Use panel/.env</em> forgets what is saved and goes back to the <code>MAIL_*</code> lines.</li>
  <li><strong>The password, API keys and tokens</strong> are stored encrypted with <code>APP_KEY</code>, never shown again, and never written to the <a href="/docs/audit-log/">audit log</a>; an empty field keeps the saved one. If <code>APP_KEY</code> changes, type them again.</li>
  <li><em>Do not send: write each message to the log</em> is the setting for a server without email.</li>
</ul>

<h2 id="encryption">Encryption</h2>
<?= table(['Choice', 'Port', 'What it does'], [
    ['STARTTLS', '587', 'Plain connection, then TLS before anything is sent. Required: if the server does not offer it, nothing is sent.'],
    ['TLS', '465', 'TLS from the first byte.'],
    ['None', '25 or other', 'For a relay on this server or the local network only: the password and the messages travel in clear.'],
]) ?>

<h2 id="providers">SMTP hosts of common providers</h2>
<p>Most providers also take SMTP, if you prefer it to their API:</p>
<?= table(['Provider', 'Host', 'Port', 'Encryption'], [
    ['Mailgun', '<code>smtp.mailgun.org</code>', '587', 'STARTTLS'],
    ['Amazon SES', '<code>email-smtp.&lt;region&gt;.amazonaws.com</code>', '587', 'STARTTLS'],
    ['Brevo', '<code>smtp-relay.brevo.com</code>', '587', 'STARTTLS'],
    ['Postmark', '<code>smtp.postmarkapp.com</code>', '587', 'STARTTLS'],
    ['Gmail', '<code>smtp.gmail.com</code>', '587', 'STARTTLS (with an app password)'],
    ['Any SMTP server', 'its host', '587 / 465', 'STARTTLS / TLS'],
]) ?>
<p>Many providers send only from an address of a domain you verified with them: if the test is refused, look at the sender address first.</p>

<h2 id="env">In panel/.env</h2>
<?= code(<<<'TXT'
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user@example.com
MAIL_PASSWORD=your-smtp-password
MAIL_SCHEME=smtp
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME="Johnny Panel"
TXT, 'dotenv', '/opt/johnny/panel/.env') ?>
<p><code>MAIL_SCHEME</code> is <code>smtp</code> (STARTTLS, port 587) or <code>smtps</code> (TLS from the start, port 465); <code>tls</code> and <code>ssl</code>, which earlier versions wrote, are read as those two. Then rebuild the configuration cache:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan config:cache
TXT, 'bash') ?>

<h2 id="without">Without email</h2>
<p>Reset links stay in <code>panel/storage/logs/laravel.log</code>, readable on the server. Or skip the link altogether and set a new password from the server with <code>artisan johnny:admin</code> — see <a href="/docs/account/#accounts">Accounts</a>.</p>
<?php },
];
