<?php

return [
    'path' => '/docs/access-keys/',
    'title' => 'Access keys and scopes',
    'nav' => 'Access keys',
    'h1' => 'One key per app, one scope per bucket',
    'description' => 'S3 access keys in Johnny: four scopes (read only, read and write, write only, full control), keys for chosen buckets or for all buckets, the secret shown once, and the two keys Johnny keeps for itself.',
    'lead' => 'An access key is what an application signs its S3 requests with. In Johnny each key gets one <strong>scope</strong> on each bucket it can use — on the buckets you pick, or on all of them, the future ones too.',
    'og' => ['title' => 'One key per app, one scope per bucket', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['keys'], ['caption' => 'A key for one bucket, the secret shown once, the lines to paste, and a key’s own page.']) ?>

<h2 id="scopes">The four scopes</h2>
<?= table(['Scope', 'Garage permissions', 'What the key can do'], [
    ['<strong>Read only</strong> · <code>read</code>', '<code>read</code>', 'List and download objects'],
    ['<strong>Read and write</strong> · <code>read-write</code>', '<code>read</code> + <code>write</code>', 'List, download, upload, overwrite and delete objects'],
    ['<strong>Write only</strong> · <code>write</code>', '<code>write</code>', 'Upload, overwrite and delete, without reading back'],
    ['<strong>Full control</strong> · <code>full</code>', '<code>read</code> + <code>write</code> + <code>owner</code>', 'Everything above, plus the bucket settings (CORS, expiry rules) and deleting the bucket'],
]) ?>
<?= callout('<p>Garage enforces <code>read</code>, <code>write</code> and <code>owner</code> and nothing finer: there is no permission to upload but not to overwrite or delete. To protect files from removal, hand out <strong>read-only</strong> keys — and keep a <a href="/docs/backups/">backup</a>.</p>', 'warn') ?>
<p>A good default: one key per application, named after it, with the smallest scope that works — <em>read and write</em> for an app’s uploads, <em>write only</em> for a job that drops backups into a bucket, <em>read only</em> for a CDN or a report.</p>

<h2 id="create">Create a key</h2>
<?= shot('keys', 'The Access keys page: the new key mobile-app with its key ID, secret and endpoint, each with Copy, and Ready to paste tabs for Laravel, AWS CLI, rclone, Python and Node.js; below, the form to create a key and the list of three keys') ?>
<ol class="numbered">
  <li><strong>Name</strong> it after the application that will use it: one key per application makes it easy to revoke just one.</li>
  <li><strong>What it may do</strong>: the scope.</li>
  <li><strong>Where it works</strong>: <em>Selected buckets</em> (tick them), <em>All buckets</em>, or <em>No bucket yet</em> — grant it later, from a bucket.</li>
</ol>
<p>The new key appears on top with its <strong>access key ID</strong>, its <strong>secret</strong> and the <strong>endpoint</strong>. Copy the secret now: Garage keeps it, but the panel never shows it again. Under <em>Ready to paste</em> are the same values written for Laravel, the AWS CLI, rclone, Python and Node.js — see <a href="/docs/connect/">Connect your apps</a>.</p>

<h2 id="all-buckets">Keys for all buckets</h2>
<p>Garage has no such thing as a key for every bucket, so the panel keeps the list: it records the key and its scope, and grants it on every bucket — the existing ones at once, new ones as soon as they are created from the panel or the API. Buckets created elsewhere — with the CLI or an S3 client — are picked up by the scheduler within five minutes, or right away with:</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:keys:apply          # new buckets
sudo -u www-data php /opt/johnny/panel/artisan johnny:keys:apply --all    # every bucket again
TXT, 'bash') ?>
<p>In the list, such a key shows <em>All buckets</em> with its scope.</p>

<h2 id="key-page">A key’s page</h2>
<?= shot('key', 'The page of mobile-app: Access to all buckets off, then three buckets — media-library read and write, tenant-acme read only, website-assets write only — each with a scope select, Set and Revoke, and Add a bucket') ?>
<p><em>Manage</em> opens it: the key ID, when it was created, and every bucket it can use with its scope and the Garage permissions behind it. Change the scope bucket by bucket, <em>Revoke</em> one, <em>Grant access</em> to another — or turn on <em>Access to all buckets</em> to give it exactly one scope everywhere. Turning that off stops granting it on new buckets; what it has stays.</p>
<p><em>Delete key</em> removes it from Garage: every application that used it stops working at once.</p>

<h2 id="from-a-bucket">From a bucket</h2>
<?= shot('permissions', 'The Access keys tab of media-library: New key for this bucket, Grant access to an existing key, and Keys with access — analytics-etl (all buckets, read only), mobile-app (read and write), web-app (full control)') ?>
<p>A bucket’s <em>Access keys</em> tab does the same from the other side: <strong>a new key for this bucket</strong> — credentials that work there and nowhere else — or <strong>a scope for an existing key</strong>, which replaces what that key had on this bucket. The list shows every key that can use the bucket; a key for all buckets is managed from its own page.</p>

<h2 id="system-keys">The keys Johnny keeps</h2>
<p><code>johnny-default</code> (the panel) and <code>johnny-backup</code> (the nightly backup) always have access to every bucket and are not listed. The API refuses to read, change or delete them (<code>403</code>). See <a href="/docs/how-it-works/#keys">How it works</a>.</p>

<h2 id="elsewhere">Keys without the panel</h2>
<p>The API creates a key and grants it in one call — <code>POST /api/keys</code> with <code>access</code>, <code>scope</code> and <code>buckets</code> — and <code>POST /api/buckets/provision</code> creates a bucket and its key together. See <a href="/docs/api/#keys">the API</a>. On the server, <code>sudo -u johnny johnny key …</code> runs Garage’s own commands: see <a href="/docs/cli/#buckets">the CLI</a>.</p>
<?php },
];
