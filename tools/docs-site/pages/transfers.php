<?php

return [
    'path' => '/docs/transfers/',
    'title' => 'Transfers and scheduled syncs',
    'nav' => 'Transfers and syncs',
    'h1' => 'Bring buckets in, send them out, keep them in sync',
    'description' => 'Import buckets into Johnny from AWS S3, R2, Spaces, B2 and any S3 provider or SFTP server, export them, or keep them in sync on a schedule as often as every minute. Run by rclone on the server.',
    'lead' => 'Transfers copies buckets between Johnny and another S3 provider or an SFTP server — once, or kept in sync on a schedule. rclone runs it on the server, in the background: the data never passes through your browser, and you can close the page.',
    'og' => ['title' => 'In, out, and in sync', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['transfers'], ['caption' => 'Bringing a client home from DigitalOcean: the connections, a new sync, the import at work, syncs going out.']) ?>

<h2 id="providers">Where data can come from and go to</h2>
<?= table(['Provider', 'What it needs'], [
    ['Amazon S3', 'An IAM access key and the region the bucket lives in; no endpoint'],
    ['Cloudflare R2', 'The account endpoint (<code>https://&lt;account-id&gt;.r2.cloudflarestorage.com</code>) and an R2 API token with S3 credentials. A token limited to one bucket cannot list buckets: type the bucket name by hand'],
    ['DigitalOcean Spaces', 'The datacenter’s endpoint (<code>fra1</code>, <code>ams3</code>, <code>nyc3</code>…) and a Spaces key; the region stays <code>us-east-1</code>'],
    ['Backblaze B2 · Wasabi', 'The S3 endpoint of the region and a key'],
    ['Hetzner · Scaleway Object Storage', 'The S3 endpoint of the location and a key'],
    ['MinIO · Johnny / Garage · other S3-compatible', 'Endpoint, region, access key, and path-style when the service needs it'],
    ['SFTP server', 'Host, port, user, and a password or a private key — a VPS, a NAS, a storage box'],
]) ?>
<p>Credentials that can read (to import) or write (to export) are enough. <code>GET /api/providers</code> lists the same providers with what each needs.</p>

<h2 id="connections">Connections</h2>
<?= shot('sftp', 'Add a connection: name Office NAS, provider SFTP server, host nas.example.com, port 22, user backup, a password or a private key') ?>
<p><em>Add a connection</em> on the Transfers page: a name, the provider, and its endpoint and key — or, for an SFTP server, host, port, user and a password or a private key without a passphrase, whose public half is in the user’s <code>authorized_keys</code>. <em>Save and connect</em> saves it and tries the credentials.</p>
<ul>
  <li><strong>Secrets</strong> — keys, passwords and private keys — are stored encrypted in the panel’s database, never shown again, and only used on the server, by rclone, while a transfer runs.</li>
  <li><strong>The host key</strong> of an SFTP server is read with <code>ssh-keyscan</code> and pinned the first time it answers: a different server at the same address is refused until you save the connection again.</li>
  <li><em>Check connection</em> tries it again any time; a connection that does not answer shows <em>not reachable</em>.</li>
</ul>

<h3 id="import-many">A connection’s page</h3>
<?= shot('connection', 'The page of Spaces production: its four buckets with checkboxes and Import with options, Import selected, Export a bucket to Spaces production, and the latest transfers with this connection') ?>
<p>The buckets at the provider — or the folders of the SFTP server — with their creation date. Tick several and <em>Import selected</em>: each one is copied into a Johnny bucket of the same name. <em>Import with options</em> opens a new transfer for one; <em>Export a bucket</em> sends one of yours there.</p>

<h2 id="new-transfer">A new transfer</h2>
<?= shot('transfer-new', 'New transfer: direction In, from Spaces production cernusco-media to Johnny cernusco-media, the whole bucket, Copy, Keep in sync every 15 minutes, Create sync') ?>
<ul>
  <li><strong>Direction</strong> — <em>in</em> imports into Johnny, from a bucket at the other provider to a bucket here; <em>out</em> exports from a bucket here to one there.</li>
  <li><strong>All buckets</strong> — for <em>Out</em>, enter <code>*</code> in <em>Bucket on Johnny</em>. Johnny checks the list on each run, so a scheduled export automatically includes new buckets. Mirror buckets are always excluded from transfers, even by name. The original buckets are included.</li>
  <li>Each bucket gets its own folder at the destination. For example, <code>media/photo.jpg</code> goes to <code>offsite/media/photo.jpg</code> in the remote bucket <code>offsite</code>. A folder filter applies inside each bucket. In Mirror mode, deletions stay inside the corresponding destination folders. If a bucket disappears from Johnny, its remote folder stays in place.</li>
  <li><strong>Buckets</strong> — the connection, the bucket there and the bucket on Johnny: an existing one, or a new name Johnny creates. Exporting to an S3 provider can create the bucket there too, if the key may. Optionally <em>only one folder</em>, such as <code>uploads/2026/</code>; files keep the same path at the destination.</li>
  <li><strong>How to copy</strong> — <em>copy</em> adds new and changed files and never deletes at the destination; <em>mirror</em> makes the destination identical to the source, deleting what the source does not have.</li>
  <li><strong>Dry run</strong> — for a transfer run once: list what would be copied or deleted, without changing anything. Do it before a first mirror; running a finished dry run again for real makes it real.</li>
  <li><strong>When</strong> — <em>once, now</em>, or <em>keep in sync</em>: see <a href="#syncs">Scheduled syncs</a>.</li>
</ul>
<p>Nothing is ever deleted at the <em>source</em>.</p>

<h3 id="sftp-paths">With an SFTP server</h3>
<p>The other side is a path, not a bucket: <code>backups/media</code> (inside the folder the user lands in) or <code>/srv/backups/media</code>. Folders that do not exist are created. Files are compared by size and checksum; a server that cannot hash files — no shell access — is compared by size alone.</p>

<h2 id="running">A transfer at work</h2>
<?= shot('transfer', 'Import cernusco-media, running: 40.6% done at 17.55 MB/s, 4m 12s left, 0 errors, 3.55 GB of 8.75 GB; the last lines of the rclone log; the settings of this transfer') ?>
<p>Progress, speed, time left, errors, and the last 200 lines rclone wrote, live. <em>Cancel transfer</em> asks rclone to stop. If it hangs, choose <em>Force stop</em> and confirm. The runner sends SIGKILL on its next check. Completed changes stay in place and incomplete uploads may need manual cleanup. This stops only the current run of a scheduled sync.</p>
<p>You can restart a cancelled or failed transfer. Files already copied are skipped. Two transfers run at the same time by default (<code>JOHNNY_TRANSFER_CONCURRENCY</code>); the others wait their turn.</p>

<h2 id="syncs">Scheduled syncs</h2>
<?= shot('sync', 'The sync Johnny: db-backups, out to R2 archive every 15 minutes, with Pause and Run now, its schedule, its settings and its latest five runs') ?>
<p>A transfer with <strong>Keep in sync</strong> starts now, then repeats on its own; each run moves only what changed. The time counts from there: with <em>Every day</em>, it runs each day at about the time it was started. The interval: every minute, 5, 15 or 30 minutes, every hour, 6 or 12 hours, every day, every week — or any number of minutes, hours or days.</p>
<ul>
  <li>Runs of the same sync <strong>never overlap</strong>: a run still going when the next is due is not doubled, the next starts when it ends.</li>
  <li>A sync’s page shows its schedule and its latest runs — the newest 30 are kept — and lets you <strong>run it now</strong>, <strong>pause</strong> and resume it, change its interval or its mode, or delete it. Deleting a sync leaves the files already copied where they are, on both sides.</li>
</ul>

<h3 id="scheduler">The scheduler</h3>
<p>Syncs are started by the panel’s scheduler, which <code>/etc/cron.d/johnny-panel</code> runs every minute:</p>
<?= code(<<<'TXT'
* * * * * www-data php /opt/johnny/panel/artisan schedule:run >/dev/null 2>&1
TXT, 'cron', '/etc/cron.d/johnny-panel') ?>
<p><code>scripts/install-panel.sh</code> installs it, and migration <code>009</code> adds it to servers updated from 1.2.x. Without it, syncs only start while a Transfers page is open — and the page says so.</p>

<h2 id="tips">Good to know</h2>
<ul>
  <li><strong>Leaving a cloud</strong>: import with <em>keep in sync</em> while your apps still write there, switch the apps to Johnny, let one more run go, then delete the sync.</li>
  <li><strong>Off-site copies</strong>: an export with <em>copy</em> to R2 or a NAS every hour is a second backup beside the <a href="/docs/backups/">nightly SFTP backup</a>.</li>
  <li><strong>Faster on the server</strong>: set <code>GARAGE_INTERNAL_ENDPOINT=http://127.0.0.1:3900</code> in <code>panel/.env</code> to let rclone reach Garage directly instead of through Caddy. See <a href="/docs/configuration/">Configuration</a>.</li>
</ul>

<h2 id="api">From the API</h2>
<p>Connections, transfers and syncs have their own routes — <code>/api/connections</code>, <code>/api/transfers</code>, <code>/api/syncs</code> — with the same rules. See <a href="/docs/api/#transfers">the API</a>, with an example that starts a sync out to an SFTP server.</p>
<?php },
];
