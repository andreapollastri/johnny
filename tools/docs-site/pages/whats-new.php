<?php

return [
    'path' => '/docs/whats-new/',
    'title' => 'What’s new in Johnny 2',
    'nav' => 'What’s new',
    'h1' => 'What\'s new in 2.0',
    'description' => 'What Johnny 2 brought: a new panel, access keys with scopes, imports, exports and scheduled syncs with other providers and SFTP servers, an API from 11 to 38 endpoints, and PHP 8.6.',
    'lead' => 'A new panel: a new look, data that moves in and out of Johnny, keys with scopes, and an API that covers all of it. Servers on 1.2.x move over on their own with the nightly update. The full list is in <code>CHANGELOG.md</code>.',
    'og' => ['title' => 'What\'s new in 2.0', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<h3 id="v2-6">New in 2.6</h3>
<div class="defs">
  <dl><dt>Operations in the background</dt><dd>Emptying a bucket, deleting folders, preparing and extracting ZIPs run on the server, with their progress on every page, a page of their own and notifications. Close the browser: they go on, across restarts and updates too. See <a href="/docs/buckets/#operations">Operations</a>.</dd></dl>
  <dl><dt>Empty bucket, for every bucket</dt><dd>It stopped on names with control characters, and when the page was closed. Now it says when it starts and when it ends, raises no alarm and does not freeze the mirror. See <a href="/docs/buckets/#empty">Empty a bucket</a>.</dd></dl>
  <dl><dt>A bucket takes its mirror with it</dt><dd>Since 2.6.1, deleting a bucket empties and deletes its mirror in the background, with progress, a notification at the end and <em>Try again</em> if something goes wrong. See <a href="/docs/mirrors/#delete">Deleting a mirror</a>.</dd></dl>
  <dl><dt>A mirror you can see being made</dt><dd>Since 2.6.2, the <em>Mirror</em> tab draws what will be created before you turn it on, follows each copy file by file, and opens the latest history. See <a href="/docs/mirrors/#turn-on">Turn it on</a>.</dd></dl>
  <dl><dt>Schedules that say what they do</dt><dd>Since 2.6.3, a rule asks only what its frequency needs — for every hour, the minute — and says at what times it runs. History is kept for days, weeks or months. See <a href="/docs/mirrors/#rules">Rules</a>.</dd></dl>
  <dl><dt>The S3 domain says how to connect</dt><dd>Since 2.6.2, open it in a browser: the endpoint ready to copy, the region, the addressing, and a link to <a href="/docs/connect/">the guide</a>.</dd></dl>
  <dl><dt>Larger ZIPs, and of a selection</dt><dd>Extract up to 100,000 files and 50 GB; download the files and folders you tick.</dd></dl>
  <dl><dt>Ready-made pages for public buckets</dt><dd>A first page and a 404 page, light or dark, for as long as the bucket has none of its own; quieter since 2.6.2. See <a href="/docs/public-buckets/#ready-made">Ready-made pages</a>.</dd></dl>
  <dl><dt>Patched dependencies</dt><dd>Since 2.6.4, <code>spomky-labs/cbor-php</code> 3.5.2, which reads what a passkey sends at sign-in.</dd></dl>
  <dl><dt>A tidier panel</dt><dd>Settings last, in the bar and in every bucket, and the tools of the file browser together.</dd></dl>
</div>

<h3 id="v2-5">New in 2.5</h3>
<div class="defs">
  <dl><dt>Force stop</dt><dd>Admins can <a href="/docs/transfers/#running">stop a stuck transfer</a> from the panel or the API.</dd></dl>
  <dl><dt>PHP, always the newest</dt><dd>New servers and existing ones run the panel on the newest PHP it supports, 8.6 today, and move to the next ones with the nightly updates, checking the panel before the switch. See <a href="/docs/updates/#php">PHP</a>.</dd></dl>
  <dl><dt>The panel changes the server again</dt><dd>Making a bucket public, the channel and the automatic updates failed from the panel, whose PHP service cannot write to <code>/etc</code>. They now run outside it, and a change of domains cut short is really put back.</dd></dl>
  <dl><dt>Wrong passwords told apart</dt><dd>Decrypting an OpenSSL file with a wrong password could give back noise as if it were the file. The panel now looks at what came out. See <a href="/docs/buckets/#decrypt">Encrypted files</a>.</dd></dl>
  <dl><dt>Audit log filters on one line</dt><dd>With the two dates in one field.</dd></dl>
  <dl><dt>Patched dependencies</dt><dd>Guzzle 8.9, league/commonmark 2.12, Carbon 3.17 and Symfony 8.2.2, for the advisories of December.</dd></dl>
</div>

<h3 id="v2-4">New in 2.4</h3>
<div class="defs">
  <dl><dt>Public buckets</dt><dd>Admins make a bucket public: anyone reads it over HTTPS at <code>/_public/&lt;bucket&gt;/</code> of the S3 domain, or on a domain of its own with its certificate, through a cache on the server with rules per folder and extension, and a purge. See <a href="/docs/public-buckets/">Public buckets</a>.</dd></dl>
  <dl><dt>Usage charts</dt><dd>The Usage tab of every bucket: size and S3 calls — reads, listings, writes, deletions — over 24 hours, 3, 7 or 30 days. See <a href="/docs/buckets/#usage">Usage</a>.</dd></dl>
  <dl><dt>Settings in sections</dt><dd>A side menu in groups, tabs inside long pages, a danger zone for what cannot be undone, and the panel’s own confirmations everywhere — typing the name for the worst.</dd></dl>
  <dl><dt>Transfers in the notifications</dt><dd>Admins hear when a transfer starts, finishes (with its errors) or is cancelled.</dd></dl>
  <dl><dt>Tidier buckets</dt><dd>Mirrors under the bucket they copy; the default bucket hidden unless shown; the size limit a free field (0,75 or 150 GB); expiry explained in words; no CORS error on mirrors.</dd></dl>
</div>

<h3 id="v2-3">New in 2.3</h3>
<div class="defs">
  <dl><dt>Users and roles</dt><dd>Admins and users. A user works in the buckets assigned to them — files, their own keys, their dashboard — and sees nothing else. Admins manage the accounts in <em>Settings → Users</em> or the API, and cannot delete themselves. See <a href="/docs/users/">Users and roles</a>.</dd></dl>
  <dl><dt>Mirrored buckets</dt><dd>A copy of a bucket no key can change: <code>current/</code> plus the history of what was deleted or overwritten, kept for the days of your rules (every day at 04:00 for 7 days by default). A run that deletes or overwrites more than a quarter of the files freezes the history and alerts the admins. See <a href="/docs/mirrors/">Mirrored buckets</a>.</dd></dl>
  <dl><dt>Backup checks</dt><dd>Is last night’s folder there, big enough, recent, and does its zip open? Paths with dates (<code>{dd}-{mm}-{yyyy}</code>), on a schedule, with notifications. See <a href="/docs/backup-checks/">Backup checks</a>.</dd></dl>
  <dl><dt>Notifications</dt><dd>The bell in the panel, email, signed webhooks, Slack, Discord and Telegram, each with its events: failed backups, transfers, syncs, updates, checks and mirrors; full disks and quotas; updates; sign-ins; and unusual activity — buckets emptied in minutes, bursts of delete calls. See <a href="/docs/notifications/">Notifications</a>.</dd></dl>
  <dl><dt>Decrypt and download</dt><dd>Open an encrypted file — OpenSSL, GPG, age, ZIP or 7z — with its password, typed once and never stored, and download it in clear. See <a href="/docs/buckets/#decrypt">Encrypted files</a>.</dd></dl>
  <dl><dt>Email providers</dt><dd>Besides SMTP: Resend, Amazon SES, Postmark, Mailgun, Cloudflare and sendmail, with their drivers installed. See <a href="/docs/email/">Email</a>.</dd></dl>
  <dl><dt>Size limits in GB</dt><dd>In steps of 0.25 GB, set by admins.</dd></dl>
  <dl><dt>The API, for admins</dt><dd>Only the tokens of admins are accepted. New endpoints for users and the buckets assigned to them, mirrors, and size limits in GB (<code>max_size_gb</code>). See <a href="/docs/api/">the API</a>.</dd></dl>
</div>

<h3 id="v2-2">New in 2.2</h3>
<div class="defs">
  <dl><dt>Your account (2.2.2)</dt><dd>Name, the email you sign in with and the password, at the top of <em>Settings</em>. See <a href="/docs/account/#accounts">Accounts</a>.</dd></dl>
  <dl><dt>Email from the panel (2.2.2)</dt><dd><em>Settings → Email</em>: the mail server for password resets and codes by email, with a test message that shows the server’s own error. See <a href="/docs/email/">Email</a>.</dd></dl>
  <dl><dt>Domains</dt><dd>Move the S3 API or the panel to another domain from <em>Settings → Domains</em> or with <code>sudo johnny domains set</code>: the certificate of the new domain first, the switch after, and everything back as it was if it does not come. See <a href="/docs/domains/">Domains</a>.</dd></dl>
  <dl><dt>A domain that points here (2.2.1)</dt><dd>A new domain is no longer refused because the server’s own resolver still remembers it as missing from before the record was added: the certificate of Let’s Encrypt is the check of the DNS.</dd></dl>
  <dl><dt>Patched dependencies</dt><dd>Laravel 13.46, Guzzle 8.7, Symfony 8.2 and the WebAuthn libraries, for the advisories published after 2.1.0; every other dependency at its latest version.</dd></dl>
</div>

<h3 id="v2-1">New in 2.1</h3>
<div class="defs">
  <dl><dt>Single sign-on</dt><dd>Any OpenID Connect provider — Checkin, Entra ID, Google, Okta, Keycloak and more — with roles from a claim and single sign-on only. See <a href="/docs/single-sign-on/">Single sign-on</a>.</dd></dl>
  <dl><dt>Passkeys and codes by email</dt><dd>Sign in to the panel without a password, or use a passkey or a code by email as the second factor beside the authenticator app.</dd></dl>
  <dl><dt>Audit log</dt><dd>Sign-ins, failures, second factors and every change made through the panel, with filters, CSV export and GDPR rules. See <a href="/docs/audit-log/">Audit log</a>.</dd></dl>
  <dl><dt>The sign-in page of the family</dt><dd>The form on one side and, from 1024px, a dark panel in Johnny's orange with the motto <em>Your S3. Nothing to rent.</em> It fits the window at any size, a 13&Prime; laptop included.</dd></dl>
</div>

<h3 id="v2-0-2">2.0.2 and 2.0.1</h3>
<div class="defs">
  <dl><dt>Updates started from the panel (2.0.2)</dt><dd>The <em>Update</em> button starts the update through <code>systemd-run</code>, where root has no <code>HOME</code>: the install steps stopped at once and the previous build came back. The updater now takes <code>HOME</code> from <code>/etc/passwd</code> when it is missing. The nightly update and <code>sudo johnny update apply</code> were not affected.</dd></dl>
  <dl><dt>A release to update to (2.0.1)</dt><dd>No change to Johnny itself, published right after 2.0.0 so that servers have a newer release to install. The <code>1.3.0</code> tag is not a Johnny version: the updater refuses it, because its <code>VERSION</code> file says 2.0.0.</dd></dl>
</div>

<h2 id="panel">The panel</h2>
<?= shot('dashboard', 'The 2.0 dashboard: 1.06 GB stored, 43.6% of the disk used, 8 buckets, 263 objects, 7 access keys, the largest buckets, and the recent transfers', ['caption' => 'Neutral and minimal: white surfaces, hairline borders, colour only for state, and a light bar on top instead of the sidebar.']) ?>
<div class="defs">
  <dl><dt>A new design</dt><dd>One typeface, hairline borders, colour only for state; a bar on top with the pages, <em>Jump to…</em>, updates, the theme and an account menu. Light and dark. See <a href="/docs/panel/">The panel</a>.</dd></dl>
  <dl><dt>Jump to…</dt><dd><kbd>⌘</kbd> <kbd>K</kbd>, <kbd>Ctrl</kbd> <kbd>K</kbd> or <kbd>/</kbd>: any page or bucket by name.</dd></dl>
  <dl><dt>Dashboard</dt><dd>Stored data, disk space, the largest buckets, the latest transfers.</dd></dl>
  <dl><dt>File browser</dt><dd>Drag and drop of files and whole folders; uploads in chunks, with no <code>php.ini</code> limits to raise; previews of images, video, audio, PDF and text; rename and move; bulk delete; share links up to 7 days; filter by name prefix. See <a href="/docs/buckets/">Buckets and files</a>.</dd></dl>
  <dl><dt>Bucket settings</dt><dd>Quotas on size and number of objects, expiry rules (optionally under one folder, and for unfinished multipart uploads), CORS.</dd></dl>
  <dl><dt>Connect tab</dt><dd>Ready-to-paste configuration for Laravel, the AWS CLI, rclone, Python and Node.js. See <a href="/docs/connect/">Connect your apps</a>.</dd></dl>
</div>

<h2 id="keys">Access keys and scopes</h2>
<div class="defs">
  <dl><dt>One scope per bucket</dt><dd><em>Read only</em>, <em>read and write</em>, <em>write only</em>, <em>full control</em>. Garage enforces read, write and owner and nothing finer. See <a href="/docs/access-keys/">Access keys</a>.</dd></dl>
  <dl><dt>Keys for all buckets</dt><dd>A key can get one scope on every bucket, including the ones created later — from the panel or the API at once, and within five minutes when created elsewhere.</dd></dl>
  <dl><dt>A page per key</dt><dd>Its buckets and scopes, revoke, or one scope everywhere.</dd></dl>
  <dl><dt>From a bucket</dt><dd>Create a key that works only there, or give an existing key a scope.</dd></dl>
</div>

<h2 id="transfers">Transfers and scheduled syncs</h2>
<div class="defs">
  <dl><dt>Connections</dt><dd>To AWS S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Wasabi, Hetzner, Scaleway, MinIO, another Johnny or any S3 endpoint — and to SFTP servers, with a password or a private key and a pinned host key. Secrets are stored encrypted.</dd></dl>
  <dl><dt>Import and export</dt><dd>A whole bucket or one folder, copy or mirror, dry run, several buckets at once; run by rclone in the background with live progress, speed, log, cancel and retry.</dd></dl>
  <dl><dt>Scheduled syncs</dt><dd>In or out, every minute, 5, 15 or 30 minutes, every hour, 6 or 12 hours, every day or week, or any number of minutes, hours or days. Runs never overlap; the latest 30 are kept.</dd></dl>
  <dl><dt>The scheduler</dt><dd>Migration <code>009</code> installs <code>/etc/cron.d/johnny-panel</code>, which runs the panel’s scheduler every minute. See <a href="/docs/transfers/#scheduler">The scheduler</a>.</dd></dl>
</div>

<h2 id="api">The API</h2>
<p>From 11 to 38 endpoints, all in the OpenAPI spec (<code>/api/openapi.yaml</code>, Swagger UI at <code>/api/docs</code>): bucket settings (<code>…/settings</code>, <code>…/quotas</code>, <code>…/cors</code>, <code>…/lifecycle</code>), scopes and keys for all buckets, providers and connections, transfers and syncs. <code>POST /api/buckets/provision</code> takes an optional <code>scope</code> for the new key (<code>full</code> by default, as before). See <a href="/docs/api/">The API</a>.</p>

<h2 id="server">The server</h2>
<div class="defs">
  <dl><dt>PHP 8.6</dt><dd>New servers get PHP 8.6. Migration <code>010</code> moves existing ones from 8.5 with <code>scripts/switch-php.sh</code>, checking the panel on 8.6 before switching; on any problem the server stays on 8.5, still supported.</dd></dl>
  <dl><dt>PHP from packages.sury.org</dt><dd>The ondrej/php PPA is being retired. PHP now comes from <code>packages.sury.org</code> (same maintainer, same packages); migration <code>011</code> moves existing servers over.</dd></dl>
  <dl><dt>New panel settings</dt><dd><code>GARAGE_INTERNAL_ENDPOINT</code>, <code>JOHNNY_RCLONE_BINARY</code>, <code>JOHNNY_PHP_BINARY</code>, <code>JOHNNY_TRANSFER_CONCURRENCY</code>. See <a href="/docs/configuration/">Configuration</a>.</dd></dl>
  <dl><dt>Dependencies</dt><dd>Laravel 13.43, Symfony 8.1.11 with its security fixes; <code>composer audit</code> is clean.</dd></dl>
</div>

<h2 id="upgrading">Upgrading from 1.2.x</h2>
<p>Nothing to do: the nightly update — or <em>Update</em> on the Updates page — migrates the panel’s database and runs migrations <code>009</code> (scheduler), <code>010</code> (PHP 8.6) and <code>011</code> (PHP from sury.org). Existing buckets, keys and permissions are not touched. From 1.1.x, see <a href="/docs/updates/#from-1-1">Updates</a>.</p>

<h2 id="earlier">Earlier</h2>
<div class="defs">
  <dl><dt>1.2.0</dt><dd>The updater: release channels (stable, beta), nightly updates of Johnny and of the server, manual and forced updates, automatic rollback, and the panel’s Updates page.</dd></dl>
  <dl><dt>1.2.1</dt><dd>Composer dependency updates.</dd></dl>
</div>
<p><a class="more" href="<?= REPO ?>/blob/main/CHANGELOG.md">The full changelog <?= icon('arrow') ?></a></p>
<?php },
];
