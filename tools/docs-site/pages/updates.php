<?php

return [
    'path' => '/docs/updates/',
    'title' => 'Updates',
    'nav' => 'Updates',
    'h1' => 'It updates itself, and comes back if it fails',
    'description' => 'How Johnny updates: stable and beta channels, what one update does, the automatic rollback, forced updates, the nightly schedule of Johnny and of the server’s packages, and update.env.',
    'lead' => 'Johnny updates itself in place, in the checkout it was installed from: from the panel’s Updates page, every night, or by hand. It backs up the panel’s database first, and if the new build does not answer, the previous one comes back. An hour before, the server’s own packages update too.',
    'og' => ['title' => 'It updates itself', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<?= shot('updates', 'The Updates page: Johnny installed and newest release with Update and Force update, the channel (stable releases or beta), automatic updates on; the server with its last update, reboot required, nightly server updates on') ?>

<?= code(<<<'TXT'
sudo johnny update check     # what the channel would install (JSON)
sudo johnny update apply     # install it now
sudo johnny update status    # the last check and the last run (JSON)
TXT, 'bash') ?>

<h2 id="channels">Channels</h2>
<ul>
  <li><strong><code>stable</code></strong> (the default) — the newest release tag. Releases are tagged <code>X.Y.Z</code>; <code>vX.Y.Z</code> and <code>X.Y</code> tags are read too, and a tag is installed only when its <code>VERSION</code> file says the same version.</li>
  <li><strong><code>beta</code></strong> — the head of the <code>main</code> branch, for a server you test on.</li>
</ul>
<p>Switch with <code>sudo johnny update channel stable|beta</code> or on the Updates page. Builds come from <code>JOHNNY_REPO</code> in <code>/etc/johnny/update.env</code>: the checkout’s <code>origin</code> when it is an <code>https://</code>, <code>ssh://</code> or <code>git@</code> URL, otherwise the GitHub repository.</p>
<p>An update <strong>never goes backwards</strong>: a build is installed only when it contains the installed commit. Back on stable after beta, Johnny keeps its <code>main</code> build until a release contains it — and so does a fresh clone, which runs the head of <code>main</code>. When nothing moves, <code>check</code> and the Updates page say why: no release yet, the installed build is newer (<code>behind</code>), the history differs (<code>diverged</code>), or the repository cannot be reached.</p>

<h2 id="one-update">What one update does</h2>
<ol class="numbered">
  <li><strong>Fetch</strong> the build into the checkout — refused when tracked files have local changes, unless forced.</li>
  <li><strong>Back up</strong> the panel’s database — SQLite, MySQL/MariaDB or PostgreSQL, from <code>panel/.env</code> — into <code>/var/backups/johnny</code>; the newest 5 are kept.</li>
  <li><strong>Switch</strong>: the panel in maintenance mode, <code>git checkout --force --detach &lt;build&gt;</code>.</li>
  <li><strong>Install</strong> the build’s steps (<code>scripts/update.sh</code>): scripts to <code>/usr/local/share/johnny</code>, the panel’s <code>composer install</code>, migrations and caches, the pending numbered migrations of <code>scripts/migrations/</code>, the configuration of the public buckets, the workers of the <a href="/docs/buckets/#operations">operations in the background</a> (one under way stops at a safe point and goes on afterwards), the system keys on every bucket.</li>
  <li><strong>Check</strong>: maintenance off, PHP-FPM reloaded, then <code>garage status</code>, and the panel must boot and — when this server’s Caddy serves it — answer <code>/up</code>.</li>
</ol>
<p><strong>The rollback.</strong> If a step after the checkout fails, the health check included, the previous commit is checked out again, the panel’s database is restored from the backup, and its install steps run again. A failure before the checkout — the repository not reachable, a tag whose <code>VERSION</code> does not match, the backup — changes nothing. One run at a time: the nightly runs wait for each other, and the panel’s buttons are disabled while one is under way.</p>
<p><strong>Force update</strong> — <code>sudo johnny update apply --force</code>, or the button — installs the channel’s newest build again even when it is the installed one, and also when the history differs; it discards local changes to tracked files. It never installs an older build.</p>

<h2 id="nightly">Every night</h2>
<?= table(['Time', 'Command', 'Switch'], [
    ['02:00', '<code>johnny update system --auto</code> — the server’s packages', '<code>sudo johnny update system-auto on|off</code> (<code>SYSTEM_UPDATE</code>)'],
    ['02:30', '<code>johnny update apply --auto</code> — the newest build of the channel', '<code>sudo johnny update auto on|off</code> (<code>AUTO_UPDATE</code>)'],
    ['03:00', 'The <a href="/docs/backups/">SFTP backup</a>', '—'],
]) ?>
<p>From <code>/etc/cron.d/johnny-nightly</code>, logged to <code>/var/log/johnny-update.log</code>. With a switch off, the line still runs: <code>apply --auto</code> only checks, so the Updates page stays current; <code>system --auto</code> does nothing. <em>Update</em> and <em>Update the server now</em> on the panel, and <code>apply</code> or <code>system</code> by hand, run whatever the switches say.</p>
<?= code(<<<'TXT'
0 2 * * * root /usr/local/bin/johnny update system --auto >> /var/log/johnny-update.log 2>&1
30 2 * * * root /usr/local/bin/johnny update apply --auto >> /var/log/johnny-update.log 2>&1
0 3 * * * root /usr/local/share/johnny/scripts/johnny-nightly-backup.sh >> /var/log/johnny-nightly.log 2>&1
TXT, 'cron', '/etc/cron.d/johnny-nightly') ?>

<h2 id="server">The server itself</h2>
<p><code>sudo johnny update system</code>, <em>Update the server now</em>, or the night at 02:00: <code>apt-get update</code>, <code>full-upgrade</code> and <code>autoremove</code> — Ubuntu and its security fixes, PHP, Caddy, rclone — keeping your changed configuration files; then the panel moves to the <a href="#php">newest PHP</a> it supports; then <code>composer self-update</code> and <code>rclone selfupdate</code> when they were not installed from apt. PHP-FPM, Caddy and <code>johnny-garage</code> restart only if their packages changed, then the health check runs, with one more restart of all three if Johnny does not answer. The Updates page lists what changed.</p>
<p>Garage itself is a binary installed by <code>scripts/install.sh</code> (<code>GARAGE_VERSION</code>), not an apt package: neither update changes its version.</p>
<p><strong>Reboots.</strong> When an update needs one (<code>/run/reboot-required</code>), the Updates page says so with the packages that need it. Johnny never reboots on its own unless you set <code>SYSTEM_REBOOT=1</code> — and then only after a nightly run that needs it, five minutes later.</p>

<h2 id="php">PHP</h2>
<p>PHP follows the newest release on its own: a new installation starts on it, and every update — Johnny’s and the server’s — moves the panel to it. The newest is the highest final release that <code>packages.sury.org</code> has for the system and that the panel’s <code>composer.lock</code> accepts. When a new PHP comes out before the panel’s packages support it, it arrives with the first Johnny release that does.</p>
<p>The switch (<code>scripts/switch-php.sh</code>) installs the new version beside the old one with the same extensions, carries the FPM pools over (not your changes to <code>php.ini</code>: it says so when there are any), checks that the panel boots and answers on it, then points Caddy and <code>php</code> at it and stops the old FPM (its packages stay). If a step fails, the panel stays on the PHP it has, the next older version is tried, and the next update tries again. By hand:</p>
<?= code('sudo bash /opt/johnny/scripts/switch-php.sh /opt/johnny', 'bash') ?>
<p>To stay on a version, pin the newer ones:</p>
<?= code(<<<'TXT'
Package: php8.7*
Pin: release *
Pin-Priority: -1
TXT, 'ini', '/etc/apt/preferences.d/php') ?>

<h2 id="update-env">update.env</h2>
<p>Written with these defaults on the first run; <code>channel</code>, <code>auto</code> and <code>system-auto</code> edit it, <code>SYSTEM_REBOOT</code> and <code>JOHNNY_REPO</code> are edited by hand.</p>
<?= code(<<<'TXT'
UPDATE_CHANNEL=stable   # or beta
AUTO_UPDATE=1           # Johnny, nightly at 02:30
SYSTEM_UPDATE=1         # server packages, nightly at 02:00
SYSTEM_REBOOT=0         # 1: reboot 5 minutes after a nightly server update that needs it
JOHNNY_REPO=https://github.com/andreapollastri/johnny.git
TXT, 'dotenv', '/etc/johnny/update.env') ?>

<h2 id="from-1-2">From 1.2.x</h2>
<p>Nothing to do. The update that installs 2.0 migrates the panel’s database — connections, transfers, syncs, global keys — and runs three migrations: <code>009</code> installs the panel’s scheduler, <code>010</code> moves the panel to PHP 8.6 or <a href="#php">newer</a>, <code>011</code> takes PHP from <code>packages.sury.org</code> instead of the retired ondrej/php PPA. Buckets, keys and permissions are not touched.</p>

<h2 id="from-1-1">From 1.1.x</h2>
<p>Nothing to do either: on the next night the old line <code>johnny update --pull</code> (02:30) pulls <code>main</code> one last time, and its install steps run migration <code>008</code>, which moves <code>/etc/cron.d/johnny-nightly</code> to the schedule above, installs <code>jq</code>, writes <code>update.env</code> with the defaults (stable, automatic updates and nightly server updates on), adds the update commands to the panel’s sudoers file, and runs a first check. To move over at once, run <code>sudo johnny update --pull</code>. A server set up without the autoinstaller has no nightly file: add the two <code>johnny update</code> lines yourself.</p>

<h2 id="version">Which version is installed</h2>
<?= code(<<<'TXT'
johnny version
TXT, 'bash') ?>
<?php },
];
