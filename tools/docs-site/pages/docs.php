<?php

return [
    'path' => '/docs/',
    'title' => 'Documentation',
    'nav' => 'Overview',
    'description' => 'The Johnny documentation: install S3-compatible storage on one VPS, run it from the panel, hand out scoped keys, move buckets in and out, and automate it with the API and the CLI.',
    'lead' => 'Johnny is self-hosted, S3-compatible object storage for a single VPS: Garage underneath, HTTPS, nightly backups and self-updates on top, and a web panel, a JSON API and a CLI to run it. Your apps talk S3 to it, as they would to any cloud.',
    'og' => ['title' => 'The Johnny documentation', 'kicker' => 'Docs'],
    'body' => function () { ?>

<?= cards([
    ['/docs/quickstart/', 'Quickstart', 'A DNS record, one clone, one script: what the autoinstaller asks, what it installs, where everything lands.', 'terminal'],
    ['/docs/how-it-works/', 'How it works', 'Garage, Caddy, the panel and cron on one server — and what Garage does not do.', 'box'],
    ['/docs/buckets/', 'Buckets and files', 'The file browser, uploads, previews and share links; quotas, expiry rules and CORS.', 'folder'],
    ['/docs/access-keys/', 'Access keys', 'Four scopes, keys for chosen buckets or for all of them, and the two keys Johnny keeps for itself.', 'key'],
    ['/docs/transfers/', 'Transfers and syncs', 'Import, export and keep buckets in sync with other S3 providers and SFTP servers.', 'swap'],
    ['/docs/api/', 'The API', '52 JSON endpoints for admins with an OpenAPI spec, and one call to provision a bucket with its key.', 'code'],
]) ?>

<h2>Johnny in one minute</h2>
<?= clips(['files', 'keys', 'transfers'], ['label' => 'A bucket’s files, a key with a scope, and a sync to another provider, in the Johnny panel']) ?>
<p>Object storage is the part of an app nobody wants to run, and the part a cloud bills by the gigabyte. Johnny makes it a piece of your own server:</p>
<ul>
  <li><strong>S3, as it is</strong> — <a href="https://garagehq.deuxfleurs.fr/">Garage</a> stores the objects and speaks the S3 API, so the AWS CLI and SDKs, Laravel’s <code>s3</code> disk, rclone and boto3 work unchanged.</li>
  <li><strong>The chores, done</strong> — HTTPS with Let’s Encrypt, a nightly copy of every bucket to SFTP servers with retention, nightly updates of Johnny and of the server with a rollback.</li>
  <li><strong>A panel</strong> — a file browser with previews and share links, bucket quotas, expiry rules and CORS, keys with one scope per bucket, transfers and scheduled syncs, two-factor sign-in.</li>
  <li><strong>Automation</strong> — a JSON API with Sanctum tokens and an OpenAPI spec, and a <code>johnny</code> CLI on the server.</li>
</ul>

<h2>Where to go next</h2>
<?= cards([
    ['/docs/connect/', 'Connect your apps', 'Laravel, the AWS CLI, rclone, Python and Node.js: the endpoint, the region and path-style addressing.'],
    ['/docs/backups/', 'Backups', 'Nightly SFTP backups of every bucket, dated folders and retention; replication to another Garage.'],
    ['/docs/updates/', 'Updates', 'Channels, what one update does, the rollback, and the server’s own packages every night.'],
    ['/docs/cli/', 'The CLI', '<code>johnny</code> on the server: status, buckets and keys, backup targets, updates.'],
    ['/docs/configuration/', 'Configuration', 'The panel’s <code>.env</code> and every file Johnny writes under <code>/etc</code> and <code>/var</code>.'],
    ['/docs/whats-new/', 'What’s new', 'Johnny 2: a new panel, keys with scopes, transfers and syncs, an API that covers all of it.'],
]) ?>

<?= callout('<p><strong>Prefer to read it all at once?</strong> The whole documentation is one plain-text file for you or your agent: <a href="/llms-full.txt">llms-full.txt</a>. Its index is <a href="/llms.txt">llms.txt</a>.</p>', 'tip') ?>
<?php },
];
