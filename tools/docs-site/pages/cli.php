<?php

return [
    'path' => '/docs/cli/',
    'title' => 'The johnny CLI',
    'nav' => 'The CLI',
    'h1' => 'The <code>johnny</code> CLI',
    'description' => 'Reference of the johnny command on the server: version and status, Garage buckets and keys, SFTP backup targets and retention, the updater, and the domains.',
    'lead' => '<code>/usr/local/bin/johnny</code> runs on the server: Garage’s own commands for buckets, keys and the layout, plus the backup targets, the updater and the domains. Most commands need root; Garage’s commands run as the <code>johnny</code> user.',
    'og' => ['title' => 'The johnny CLI', 'kicker' => 'Docs · Use it'],
    'body' => function () { ?>

<h2 id="general">General</h2>
<?= code(<<<'TXT'
johnny version               # the installed version
sudo johnny status           # Garage's cluster status
TXT, 'bash') ?>

<h2 id="buckets">Buckets and keys</h2>
<p>Everything Garage’s own CLI does, passed through:</p>
<?= code(<<<'TXT'
sudo johnny bucket list
sudo -u johnny johnny bucket create my-bucket
sudo -u johnny johnny bucket info my-bucket
sudo johnny key list
sudo -u johnny johnny key create my-key
sudo -u johnny johnny bucket allow --read --write my-bucket --key my-key
sudo -u johnny johnny bucket deny --write my-bucket --key my-key
TXT, 'bash') ?>
<p>A bucket created here gets the <a href="/docs/how-it-works/#keys">system keys</a> at the next update, and the <a href="/docs/access-keys/#all-buckets">keys for all buckets</a> within five minutes — or at once with <code>artisan johnny:keys:apply</code>. The scopes of the panel are combinations of <code>--read</code>, <code>--write</code> and <code>--owner</code>: see <a href="/docs/access-keys/#scopes">scopes</a>.</p>

<h2 id="backup">Backup targets</h2>
<?= table(['Command', 'What it does'], [
    ['<code>sudo johnny backup list</code>', 'The targets, the retention and the remote base path'],
    ['<code>sudo johnny backup create NAME</code>', 'Add a target: interactive, or with <code>--host</code>, <code>--port</code>, <code>--user</code>, <code>--password</code>'],
    ['<code>sudo johnny backup update NAME</code>', 'Change its fields; <code>-p</code> asks for a new password'],
    ['<code>sudo johnny backup delete NAME</code>', 'Remove a target'],
    ['<code>sudo johnny backup set-retention N</code>', 'Keep the dated folders for N days (90 by default)'],
    ['<code>sudo johnny backup run</code>', 'Run the backup now'],
]) ?>
<p>See <a href="/docs/backups/">Backups</a>.</p>

<h2 id="update">Updates</h2>
<?= table(['Command', 'What it does'], [
    ['<code>sudo johnny update check</code>', 'What the channel would install, as JSON — also recorded for the panel'],
    ['<code>sudo johnny update apply [--force]</code>', 'Install the newest build of the channel; <code>--force</code> installs it again even when it is installed; <code>--auto</code> is what the nightly runs, a check only while <code>AUTO_UPDATE=0</code>'],
    ['<code>sudo johnny update status</code>', 'The last check and the last run, as JSON'],
    ['<code>sudo johnny update channel stable|beta</code>', 'Follow the release tags, or the head of <code>main</code>'],
    ['<code>sudo johnny update auto on|off</code>', 'The nightly Johnny update (02:30)'],
    ['<code>sudo johnny update system</code>', 'Update every package of the server now; <code>--auto</code> is what the nightly runs, nothing while <code>SYSTEM_UPDATE=0</code>'],
    ['<code>sudo johnny update system-auto on|off</code>', 'The nightly server update (02:00)'],
    ['<code>sudo johnny update ensure</code>', 'Run the install steps of the checked-out build again (also: <code>sudo johnny update</code>)'],
    ['<code>sudo johnny update start [--force]</code> · <code>system-start</code>', '<code>apply</code> and <code>system</code>, detached through <code>systemd-run</code> — what the panel runs'],
]) ?>
<p>See <a href="/docs/updates/">Updates</a>.</p>

<h2 id="domains">Domains</h2>
<?= table(['Command', 'What it does'], [
    ['<code>sudo johnny domains status</code>', 'Where the S3 API and the panel answer, whether Johnny manages each, and the last change, as JSON — also recorded for the panel'],
    ['<code>sudo johnny domains set --s3 DOMAIN</code>', 'Move the S3 API to another domain: its certificate first, then the switch; everything back as it was if it fails'],
    ['<code>sudo johnny domains set --panel DOMAIN</code>', 'The same for the panel; both options together move both'],
    ['<code>sudo johnny domains start</code>', '<code>set</code>, detached through <code>systemd-run</code>, with the domains as JSON on standard input — what the panel runs'],
]) ?>
<p>See <a href="/docs/domains/">Domains</a>.</p>

<h2 id="artisan">The panel’s commands</h2>
<p>Run as the PHP-FPM user, from the panel:</p>
<?= table(['Command', 'What it does'], [
    ['<code>php artisan johnny:admin EMAIL PASSWORD</code>', 'Create a panel account, or set a new password for one'],
    ['<code>php artisan johnny:api-token EMAIL --name=NAME</code>', 'Create an API token for an account and print it'],
    ['<code>php artisan johnny:bucket-empty BUCKET [--force]</code>', 'Permanently delete all files and folders while keeping the bucket: the same <a href="/docs/buckets/#operations">operation</a> as in the panel, done by this command and followed there too. Pause uploads and syncs first. <code>--force</code> skips the name prompt. Protected buckets and mirrors are always excluded.'],
    ['<code>php artisan johnny:keys:apply [--all]</code>', 'Grant the keys for all buckets on new buckets (<code>--all</code>: on every bucket again)'],
    ['<code>php artisan johnny:public:apply</code>', 'Write the web servers’ configuration of the <a href="/docs/public-buckets/">public buckets</a> again: every update does'],
    ['<code>php artisan johnny:passkeys:forget</code>', 'Remove every passkey: run by <code>johnny domains</code> once the panel has <a href="/docs/domains/#after-panel">moved to another domain</a>, where they no longer work'],
]) ?>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:keys:apply
TXT, 'bash') ?>
<?php },
];
