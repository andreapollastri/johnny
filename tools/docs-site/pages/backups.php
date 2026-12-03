<?php

return [
    'path' => '/docs/backups/',
    'title' => 'Backups',
    'nav' => 'Backups',
    'h1' => 'Every bucket, every night, somewhere else',
    'description' => 'Nightly backups in Johnny: every bucket copied to one or more SFTP servers at 03:00, in a folder per day, with date-based retention; plus syncs to other providers and Garage-to-Garage replication.',
    'lead' => 'Every night at 03:00, rclone copies every bucket to each backup target — any server you reach over SFTP — into a folder named after the day, and removes the days older than the retention. The targets need nothing installed: Johnny pushes.',
    'og' => ['title' => 'Every bucket, every night', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="targets">Add a target</h2>
<?= code(<<<'TXT'
sudo johnny backup create nas --host nas.example.com --port 22 --user backup
sudo johnny backup list
sudo johnny backup run          # try it now instead of waiting for tonight
TXT, 'bash') ?>
<p>Without <code>--password</code>, <code>create</code> asks for it. A target needs SSH/SFTP reachable from this server, a user that can write under the backup path, and disk space. Add as many targets as you like: every bucket goes to each of them.</p>
<?= table(['Command', 'What it does'], [
    ['<code>backup list</code>', 'The targets, the retention and the remote base path'],
    ['<code>backup create NAME</code>', 'Add a target, interactively or with <code>--host</code>, <code>--port</code>, <code>--user</code>, <code>--password</code>'],
    ['<code>backup update NAME</code>', 'Change its fields; <code>-p</code> asks for a new password'],
    ['<code>backup delete NAME</code>', 'Remove it'],
    ['<code>backup set-retention N</code>', 'Keep N days (90 by default)'],
    ['<code>backup run</code>', 'Run the backup now'],
]) ?>

<h2 id="layout">What lands on the target</h2>
<?= tree(<<<'TXT'
johnny-backups/                  <span class="c"># remote_base_path</span>
├── 2026-12-02/
│   ├── default/
│   └── media-library/
└── 2026-12-03/
    ├── default/
    └── media-library/
TXT, 'On the backup server') ?>
<p>One folder per day, one folder per bucket inside it. Every bucket is included — new ones from the night after they are created. Dated folders older than the retention are deleted after each run.</p>
<?= callout('<p>Each day’s folder is a <strong>full copy</strong> of every bucket. With 90 days of retention, a target holds up to 90 copies of your data: set the retention to what its disk can take.</p>', 'warn') ?>

<h2 id="how">How it runs</h2>
<ul>
  <li><code>/etc/cron.d/johnny-nightly</code> starts <code>johnny-nightly-backup.sh</code> at 03:00, after the nightly updates; it logs to <code>/var/log/johnny-nightly.log</code>.</li>
  <li>It reads the buckets with the <code>johnny-backup</code> key — read only, on <code>http://127.0.0.1:3900</code> — and makes sure that key can read every bucket first.</li>
  <li>For each target and bucket, <code>rclone sync</code> copies <code>johnny_local:&lt;bucket&gt;</code> to <code>sftp:&lt;base&gt;/&lt;date&gt;/&lt;bucket&gt;/</code>. A bucket that fails is reported and the others go on.</li>
</ul>
<p>Targets and retention live in <code>/etc/johnny/backup.json</code> (mode <code>600</code>), passwords included in plain text: keep that file to root.</p>

<h2 id="more">More than one copy</h2>
<p>The nightly backup is the baseline. For more:</p>
<ul>
  <li><strong>Syncs</strong> — an export from <a href="/docs/transfers/">Transfers</a> keeps a bucket in sync with Cloudflare R2, Backblaze B2, another Johnny or an SFTP server, as often as every minute. SFTP connections there take a private key, and secrets are stored encrypted.</li>
  <li><strong>Garage to Garage</strong> — for S3-to-S3 replication outside the panel, the repository has <code>scripts/replicate-run.sh</code>, driven by an env file:</li>
</ul>
<?= code(<<<'TXT'
sudo install -d -m 700 /etc/johnny/replication
sudo install -m 600 config/replication/media-to-eu.env.example /etc/johnny/replication/media-to-eu.env
# edit it with the remote Garage's credentials, then:
sudo bash scripts/replicate-run.sh /etc/johnny/replication/media-to-eu.env
TXT, 'bash') ?>

<h2 id="restore">Restore</h2>
<p>A backup is a plain folder tree of files: copy back what you need with any tool — or add the backup server as an SFTP connection and <a href="/docs/transfers/#new-transfer">import</a> a day’s folder into a bucket, from the panel.</p>
<?= callout('<p><code>rclone sync</code> makes each dated folder match its bucket, deleting files there that the bucket no longer has. Keep the dated folders read-only to anything but the backup user. See <a href="https://rclone.org/commands/rclone_sync/">rclone sync</a>.</p>', 'note') ?>
<?php },
];
