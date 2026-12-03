<?php

return [
    'path' => '/docs/email/',
    'title' => 'Email for password resets',
    'nav' => 'Email',
    'h1' => 'Email, for password resets',
    'description' => 'Configure SMTP in the Johnny panel so that “Forgot your password?” sends a reset link: the .env lines, common providers, and the config cache.',
    'lead' => 'The panel sends one kind of email: the password-reset link. Out of the box it uses <code>MAIL_MAILER=log</code>, so the link is only written to the Laravel log. Give it an SMTP server and the link arrives by email.',
    'og' => ['title' => 'Email, for password resets', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="smtp">SMTP in panel/.env</h2>
<?= code(<<<'TXT'
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your-smtp-user@example.com
MAIL_PASSWORD=your-smtp-password
MAIL_SCHEME=tls
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME="Johnny Panel"
TXT, 'dotenv', '/opt/johnny/panel/.env') ?>
<p>Then rebuild the configuration cache:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan config:cache
TXT, 'bash') ?>
<p>From then on, <em>Forgot your password?</em> on the sign-in page sends a reset link.</p>

<h2 id="providers">Common providers</h2>
<?= table(['Provider', 'Host', 'Port', 'Scheme'], [
    ['Mailgun', '<code>smtp.mailgun.org</code>', '587', 'tls'],
    ['Amazon SES', '<code>email-smtp.&lt;region&gt;.amazonaws.com</code>', '587', 'tls'],
    ['Brevo', '<code>smtp-relay.brevo.com</code>', '587', 'tls'],
    ['Postmark', '<code>smtp.postmarkapp.com</code>', '587', 'tls'],
    ['Gmail', '<code>smtp.gmail.com</code>', '587', 'tls'],
    ['Any SMTP server', 'its host', '465 / 587', 'ssl / tls'],
]) ?>

<h2 id="without">Without email</h2>
<p>Reset links stay in <code>panel/storage/logs/laravel.log</code>, readable on the server. Or skip the link altogether and set a new password from the server with <code>artisan johnny:admin</code> — see <a href="/docs/account/#accounts">Accounts</a>.</p>
<?php },
];
