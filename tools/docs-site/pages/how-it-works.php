<?php

return [
    'path' => '/docs/how-it-works/',
    'title' => 'How Johnny works',
    'nav' => 'How it works',
    'h1' => 'One VPS, four pieces',
    'description' => 'The architecture of Johnny: Garage stores the objects, Caddy serves S3 over HTTPS, a Laravel panel and API manage it, cron backs it up and updates it — and what Garage does not do.',
    'lead' => 'Garage keeps the objects on the server’s disk and speaks S3. Caddy puts HTTPS in front of it. A Laravel panel and its API manage buckets, keys and transfers through the <code>johnny</code> CLI and rclone. Cron backs every bucket up and keeps the server up to date. All of it on one VPS.',
    'og' => ['title' => 'One VPS, four pieces', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<?= tree(<<<'TXT'
<span class="c">                    ┌─────────────────────────── your VPS ───────────────────────────┐</span>
S3 clients ──443──▶ │ Caddy ── s3.example.com ────▶ Garage :3900 ──▶ /var/lib/johnny │
browser    ──443──▶ │ Caddy ── panel.example.com ─▶ Laravel panel (PHP-FPM)          │
                    │                               ├─ johnny CLI ──▶ Garage admin   │
                    │                               └─ rclone ─────▶ other S3, SFTP  │
                    │ cron 02:00 · 02:30 · 03:00 ──▶ updates, rclone ──▶ SFTP        │
<span class="c">                    └────────────────────────────────────────────────────────────────┘</span>
TXT, 'The pieces') ?>

<h2 id="pieces">The pieces</h2>
<div class="layers">
  <div class="layer"><strong>Garage</strong><p>The object store, by <a href="https://garagehq.deuxfleurs.fr/">Deuxfleurs</a>: one binary, run by systemd as <code>johnny-garage</code> under the <code>johnny</code> user, with its configuration in <code>/etc/johnny/garage.toml</code> and its data and metadata under <code>/var/lib/johnny</code>. It listens for S3 on <code>127.0.0.1:3900</code>, in region <code>johnny</code>. Johnny sets it up as a single node.</p></div>
  <div class="layer"><strong>Caddy</strong><p>Serves the S3 hostname over HTTPS with a Let’s Encrypt certificate and passes signed requests to Garage. A request with no credentials — a browser opening the hostname — gets a friendly 404 page instead of Garage’s XML. The panel has a Caddy site of its own.</p></div>
  <div class="layer"><strong>The panel</strong><p>A Laravel application in <code>panel/</code>, on PHP-FPM (the <a href="/docs/updates/#php">newest version</a> it supports), with its own database, a scheduler that runs every minute, and the JSON API. It reads and writes objects with the S3 API, using the <code>johnny-default</code> key, and manages buckets, keys and permissions by running the <code>johnny</code> CLI as the <code>johnny</code> user.</p></div>
  <div class="layer"><strong>The <code>johnny</code> CLI</strong><p><code>/usr/local/bin/johnny</code>: Garage’s own commands for buckets, keys and the layout, plus backup targets and the updater. See <a href="/docs/cli/">The CLI</a>.</p></div>
  <div class="layer"><strong>rclone</strong><p>Moves data: transfers and syncs started from the panel, and the nightly backup to SFTP servers. It runs on the server, so data goes from one side to the other without passing through a browser.</p></div>
  <div class="layer"><strong>cron</strong><p><code>/etc/cron.d/johnny-nightly</code> updates the server’s packages at 02:00, installs the newest build of Johnny at 02:30 and backs every bucket up at 03:00. <code>/etc/cron.d/johnny-panel</code> runs the panel’s scheduler every minute, for syncs and keys on all buckets.</p></div>
  <div class="layer"><strong>supervisor</strong><p>Keeps two workers of the panel running (<code>johnny-worker</code>), for the <a href="/docs/buckets/#operations">operations in the background</a>: emptying a bucket, deleting folders, ZIPs. Every update restarts them on the new code; an operation under way goes on from where it was. Without them the scheduler does the work, one operation at a time.</p></div>
</div>

<h2 id="keys">The keys Johnny keeps</h2>
<p>The autoinstaller creates two keys and writes their credentials under <code>/etc/johnny/credentials/</code> (mode <code>700</code>, files <code>600</code>):</p>
<?= table(['Key', 'File', 'Used by', 'Access'], [
    ['<code>johnny-default</code>', '<code>default-s3.env</code>', 'The panel, and your first app if you like', 'Full control — read, write and owner — on every bucket'],
    ['<code>johnny-backup</code>', '<code>backup-internal-s3.env</code>', 'The nightly backup, on <code>http://127.0.0.1:3900</code> only', 'Read only, on every bucket'],
]) ?>
<p>They are <em>system keys</em>: the panel never lists them among the access keys and the API refuses to change them, and every update makes sure they still reach every bucket — including buckets created with the CLI or an S3 client. Give your applications <a href="/docs/access-keys/">keys of their own</a>.</p>

<h2 id="backups-push">Backups are pushed</h2>
<p>Everything runs on the primary VPS. A backup server needs nothing installed — only SSH/SFTP, a user that can write under the backup path, and disk space. The same holds for the other side of a transfer: an S3 provider or an SFTP server you add as a connection.</p>

<h2 id="files">Where things live</h2>
<?= tree(<<<'TXT'
/opt/johnny/                     <span class="c"># the checkout (any path outside /root); updates happen here</span>
├── panel/                       <span class="c"># the Laravel panel and API; panel/.env</span>
└── scripts/                     <span class="c"># installer, updater, migrations, backup</span>
/etc/johnny/
├── garage.toml                  <span class="c"># Garage</span>
├── credentials/                 <span class="c"># default-s3.env, backup-internal-s3.env</span>
├── backup.json                  <span class="c"># backup targets and retention</span>
├── update.env                   <span class="c"># channel and nightly switches</span>
└── repo.path                    <span class="c"># where the checkout is</span>
/var/lib/johnny/                 <span class="c"># Garage's data and metadata</span>
/etc/cron.d/johnny-nightly       <span class="c"># 02:00 server · 02:30 Johnny · 03:00 backup</span>
/etc/cron.d/johnny-panel         <span class="c"># the panel's scheduler, every minute</span>
/etc/supervisor/conf.d/          <span class="c"># johnny-worker.conf: operations in the background</span>
/etc/sudoers.d/johnny-panel      <span class="c"># what the panel may run</span>
TXT, 'Files') ?>
<p>Every file, with what it holds: <a href="/docs/configuration/#files">Configuration</a>.</p>

<h2 id="what-garage-does-not-do">What Garage does not do</h2>
<p>Garage implements the S3 API that applications use every day: objects, multipart uploads, presigned URLs, <code>CopyObject</code>, <code>ListObjectsV2</code>, CORS, expiry rules (expiration and aborting unfinished uploads), Signature v4. Johnny serves it with <strong>path-style</strong> addresses — <code>https://s3.example.com/&lt;bucket&gt;/&lt;key&gt;</code> — so turn path-style on in your clients (<a href="/docs/connect/">Connect your apps</a>). A few parts of Amazon’s API are not there, and Johnny does not add them:</p>
<ul>
  <li><strong>No IAM, bucket policies or ACLs.</strong> Permissions are Garage’s own: <em>read</em>, <em>write</em> and <em>owner</em> per key and bucket. Johnny turns them into <a href="/docs/access-keys/#scopes">four scopes</a>. There is nothing finer — a key that can write can also overwrite and delete.</li>
  <li><strong>No versioning and no object lock.</strong> A deleted or overwritten object is gone: protect what matters with read-only keys and with <a href="/docs/backups/">backups</a>.</li>
  <li><strong>No renaming</strong> of buckets or keys.</li>
  <li><strong>No replication endpoints, tagging or event notifications.</strong></li>
</ul>
<p>Garage’s own <a href="https://garagehq.deuxfleurs.fr/documentation/reference-manual/s3-compatibility/">S3 compatibility table</a> has the details, endpoint by endpoint.</p>
<?php },
];
