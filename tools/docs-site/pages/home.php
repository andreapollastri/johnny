<?php

$faq = [
    ['Is Johnny free?', 'Yes. Johnny is open source under the MIT license: install it on as many servers as you like. You pay for the VPS and its disk; there is no per-GB or per-request bill.'],
    ['Is it really S3?', 'Johnny runs <a href="https://garagehq.deuxfleurs.fr/">Garage</a>, which speaks the S3 API apps use day to day: objects, multipart uploads, presigned URLs, CORS, expiry rules, Signature v4, with path-style addresses. Permissions are Garage’s own — read, write and owner per key and bucket — not IAM policies or ACLs, and there is no versioning or object lock. See <a href="/docs/how-it-works/#what-garage-does-not-do">what Garage does not do</a>.'],
    ['What do I need to install it?', 'A fresh Ubuntu 24.04 LTS VPS, a DNS record for the S3 hostname (and one for the panel) pointing at it before you start, and <code>sudo</code>. One clone and one script do the rest; the panel is optional.'],
    ['Does it work with Laravel?', 'Yes: Laravel’s <code>s3</code> disk with <code>league/flysystem-aws-s3-v3</code>, region <code>johnny</code> and a path-style endpoint. The panel writes the <code>.env</code> lines for you when it creates a key. See <a href="/docs/connect/#laravel">Connect your apps</a>.'],
    ['Can I bring my buckets from AWS, R2 or Spaces?', 'Yes. <em>Transfers</em> imports buckets from AWS S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Wasabi, Hetzner, Scaleway, MinIO, another Johnny or any S3 endpoint — and exports to them, once or on a schedule. See <a href="/docs/transfers/">Transfers</a>.'],
    ['How are my files backed up?', 'Every night at 03:00 rclone copies every bucket to one or more SFTP servers, in a folder per day, and removes the days older than the retention (90 by default). For more, keep a bucket in sync with another provider or an SFTP server, as often as every minute. See <a href="/docs/backups/">Backups</a>.'],
    ['How does it stay up to date?', 'Every night the server’s packages update at 02:00 and Johnny installs the newest release of its channel at 02:30, after backing up the panel’s database; if the new build does not answer, the previous one comes back. See <a href="/docs/updates/">Updates</a>.'],
    ['Is it a cluster?', 'No: Johnny sets up Garage as a single node on one VPS, with the disk of that server. Its safety net is the nightly backup and the syncs to other servers and providers, not replication inside a cluster.'],
    ['Can I try it on my laptop?', 'Yes. <code>bash demo/up.sh</code> starts a real Garage node, seeds about 1 GB of sample data and serves the panel on <code>127.0.0.1:8099</code>. Nothing is installed system-wide. See <a href="/docs/local-demo/">Local demo</a>.'],
];

return [
    'path' => '/',
    'title' => 'Johnny — Your own S3, on one server',
    'seo_title' => 'Johnny — Self-hosted S3-compatible storage with a web panel',
    'description' => 'S3-compatible object storage on your own VPS: Garage underneath, HTTPS, nightly backups and self-updates on top, a clean web panel and a JSON API to run it. One command to install, nothing to rent.',
    'layout' => 'home',
    'og' => ['title' => 'Your own S3. {Nothing to rent.}', 'kicker' => 'Self-hosted object storage'],
    'faq' => $faq,
    'body' => function () use ($faq) { ?>

<section class="hero">
  <div class="wrap hero-in">
    <a class="pill" href="/docs/whats-new/"><b>v<?= e(VERSION) ?></b><span>A new panel, keys with scopes, transfers and syncs</span><?= icon('arrow') ?></a>
    <h1>Your own S3<span class="line2"><span class="mark draw">on one server.</span></span></h1>
    <p class="lede">Johnny turns a VPS into S3-compatible object storage: <strong>Garage</strong> underneath, HTTPS, nightly backups and self-updates on top, and a <strong>clean web panel</strong> and a JSON API to run it. Point the AWS SDK, Laravel’s <code>s3</code> disk or rclone at it — the tools you use keep working, and nothing is billed per gigabyte.</p>
    <div class="hero-cta">
      <a class="btn btn-primary" href="#install">Install Johnny <?= icon('arrow') ?></a>
      <a class="btn btn-ghost" href="#tour" data-play-clips="tour"><?= icon('play') ?> Watch it work</a>
    </div>
    <div class="install-wrap">
      <?= install(INSTALL, 'install-hero') ?>
      <div class="install-note hand" aria-hidden="true">one clone, one script<?= scribble(3) ?></div>
    </div>
    <p class="tagline">It is just S3. <strong>It looks after itself.</strong> Nothing to rent.</p>
  </div>

  <div class="wrap">
    <div class="showcase reveal">
      <?= str_replace('<div class="clips" data-clips>', '<div class="clips" data-clips id="tour">', clips()) ?>
      <div class="annot annot-l" aria-hidden="true">the real panel, in motion<?= scribble(2) ?></div>
    </div>
    <div class="agents">
      Works with the S3 clients you already use
      <ul><li>AWS CLI</li><li>AWS SDKs</li><li>Laravel</li><li>rclone</li><li>boto3</li><li>Node.js</li><li>Garage</li></ul>
    </div>
  </div>
</section>

<section class="section section-alt" id="features">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Why</span>
      <h2>Object storage you own.<br>Without the operations job.</h2>
      <p>A bucket on a cloud is easy until the bill grows, or a client wants the data in a country, or the backups are somebody else’s promise. Johnny gives you the bucket on a server of yours, and does the chores that come with it.</p>
    </div>
    <div class="trio">
      <div class="card reveal">
        <div class="was">“what’s this month’s S3 bill?”</div>
        <h3>It is just S3</h3>
        <p>Garage speaks the S3 API, so the SDKs, the CLI and your Laravel disk keep working. The disk is the server’s: no egress, no per-request fees, no lock-in.</p>
      </div>
      <div class="card reveal">
        <div class="was">“did last night’s backup run?”</div>
        <h3>It looks after itself</h3>
        <p>Certificates renew on their own. Every bucket goes to your SFTP servers each night, with retention. Johnny and the server update overnight, with a rollback.</p>
      </div>
      <div class="card reveal">
        <div class="was">“can I have a key for the app?”</div>
        <h3>Keys you can hand out</h3>
        <p>One key per application, with one scope per bucket — read, read and write, write only, full control — or one scope on every bucket, the future ones too.</p>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">How it works</span>
      <h2>One VPS, four pieces</h2>
      <p>Garage keeps the objects on the server’s disk. Caddy puts HTTPS in front of it. The panel and its API manage it. Cron keeps it backed up and up to date.</p>
    </div>
    <div class="feature">
      <div class="feature-text reveal">
        <?= term([
            ['c' => 'aws s3 cp ./cover.jpg s3://media-library/2026/', 'p' => 'you@laptop:~$'],
            ['o' => 'upload: ./cover.jpg to s3://media-library/2026/cover.jpg', 'd' => 700],
            ['c' => 'aws s3 ls s3://media-library/2026/', 'p' => 'you@laptop:~$'],
            ['o' => '                           PRE 09/', 'd' => 400],
            ['o' => '                           PRE 10/'],
            ['o' => '2026-10-06 22:25:41    2400000 cover.jpg'],
            ['o' => '2026-10-08 09:12:03   48203776 teaser.mp4'],
            ['c' => 'aws s3 presign s3://media-library/2026/cover.jpg', 'p' => 'you@laptop:~$'],
            ['o' => [['https://s3.example.com/media-library/2026/cover.jpg?X-Amz-Algorithm=AWS4-HMAC-SHA256&…', 'dim']], 'd' => 500],
        ], ['title' => 'Any S3 client', 'prompt' => 'you@laptop:~$']) ?>
      </div>
      <div class="feature-media reveal">
        <div class="flow" aria-label="What happens underneath">
          <div class="flow-label">Your apps</div>
          <div class="flow-row"><code>S3 client</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Caddy :443</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">Garage :3900</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>disk</code></span></div>
          <p class="flow-note">Caddy terminates TLS with a Let’s Encrypt certificate and hands signed S3 requests to Garage on the same server. A browser without credentials gets a friendly 404 instead of an XML error.</p>
          <div class="flow-label">The panel</div>
          <div class="flow-row"><code>browser</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Laravel</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">johnny CLI</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Garage</code></span></div>
          <p class="flow-note">Buckets, keys and permissions go through the <code>johnny</code> CLI, objects through the S3 API, transfers through rclone in the background.</p>
          <div class="flow-label">Every night</div>
          <div class="flow-row"><code>02:00 server</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>02:30 Johnny</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">03:00 backup</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>SFTP</code></span></div>
        </div>
        <p style="margin-top:22px"><a class="more" href="/docs/how-it-works/">The architecture, piece by piece <?= icon('arrow') ?></a></p>
      </div>
    </div>
    <div class="steps">
      <div class="step reveal"><h3>Install</h3><p>One clone and <code>sudo bash scripts/autoinstall.sh</code> on a fresh Ubuntu 24.04 VPS: Garage, Caddy, rclone, cron and the panel.</p></div>
      <div class="step reveal"><h3>Create a bucket</h3><p>From the panel, the API or the CLI. Set a quota, expiry rules for old files, CORS for the browser.</p></div>
      <div class="step reveal"><h3>Hand out a key</h3><p>One per application, with the scope it needs. The panel shows the secret once, with the lines to paste.</p></div>
      <div class="step reveal"><h3>Point your app at it</h3><p>Region <code>johnny</code>, a path-style endpoint, and the S3 client you already have.</p></div>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">01 — Files</span>
        <h2>A file browser, not a bucket listing</h2>
        <p>Open a bucket and work with its files as you would on your laptop. Uploads go up in chunks through the panel, smaller than PHP’s own limits: there is no <code>php.ini</code> setting to raise, and a file can be as large as the disk allows.</p>
        <ul class="ticks">
          <li>Folders, drag and drop of files and whole folders, bulk delete</li>
          <li>Previews of images, video, audio, PDF and text</li>
          <li>Rename and move; filter by the start of a name</li>
          <li>Share links: presigned URLs that expire, up to seven days</li>
        </ul>
        <a class="more" href="/docs/buckets/">Buckets and files <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('objects', 'The media-library bucket open in the file browser: folders 09 and 10, then cover.jpg, teaser.mp4, credits.txt, press-kit.zip, programme.pdf and gallery.json', ['bare' => true]) ?>
          <?= shot('preview', 'The preview of cover.jpg beside the file list, with its key, size, content type and ETag, and the Download, Share link and Rename or move buttons', ['bare' => true, 'url' => false]) ?>
        </div>
        <div class="media-note" style="left:-30px;bottom:-78px" aria-hidden="true">previews, links that expire<?= scribble(1) ?></div>
      </div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">02 — Access keys</span>
        <h2>One key per app, one scope per bucket</h2>
        <p>Garage enforces three permissions — read, write and owner. The panel turns them into four scopes you can explain to anyone, and keeps track of the keys that should work everywhere.</p>
        <ul class="ticks">
          <li><strong>Read only</strong> · <strong>Read and write</strong> · <strong>Write only</strong> · <strong>Full control</strong></li>
          <li>On the buckets you pick, or on all buckets — including the ones created later</li>
          <li>The secret shown once, with ready-to-paste lines for Laravel, the AWS CLI, rclone, Python and Node.js</li>
          <li>A page per key: its buckets and scopes, changed or revoked one by one</li>
        </ul>
        <a class="more" href="/docs/access-keys/">Access keys and scopes <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('key', 'The page of the mobile-app key: read and write on media-library, read only on tenant-acme, write only on website-assets, each with a scope select, Set and Revoke', ['bare' => true]) ?>
          <?= shot('permissions', 'The Access keys tab of media-library: a new key for this bucket, access for an existing key, and the three keys that can use it', ['bare' => true, 'url' => false]) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">03 — Transfers</span>
        <h2>Bring buckets in. Send them out. Keep them in sync.</h2>
        <p>Add a connection to another provider or an SFTP server, then import a bucket, export one, or keep the two sides in sync on a schedule — as often as every minute. rclone does the work on the server, so the data never passes through your browser.</p>
        <ul class="ticks">
          <li>In or out, a whole bucket or one folder, copy or mirror, with a dry run first</li>
          <li>Several buckets of a provider imported at once</li>
          <li>Live progress, speed, time left and the log; cancel or run again</li>
          <li>Syncs that never overlap: pause, run now, change, delete</li>
        </ul>
        <a class="more" href="/docs/transfers/">Transfers and syncs <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('transfers', 'The Transfers page: four connections (Spaces production, R2 archive, AWS legacy, Office NAS), four syncs with their schedule and last run, and the history of transfers', ['bare' => true]) ?>
      </div>
    </div>
    <div class="connectors">
      <?php foreach ([
          ['cloud', 'AWS S3', 'Any region'],
          ['shield', 'Cloudflare R2', 'Account endpoint'],
          ['globe', 'DigitalOcean Spaces', 'Every region'],
          ['archive', 'Backblaze B2', 'S3 endpoint'],
          ['database', 'Wasabi', 'S3 endpoint'],
          ['server', 'Hetzner · Scaleway', 'Object storage'],
          ['box', 'MinIO · another Johnny', 'Any S3 endpoint'],
          ['folder', 'SFTP server', 'A VPS, a NAS, a storage box'],
      ] as [$i, $n, $t]): ?>
        <a class="connector reveal" href="/docs/transfers/#providers"><?= icon($i) ?><span><b><?= e($n) ?></b><span><?= e($t) ?></span></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section section-alt" id="panel">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">04 — The panel</span>
      <h2>A panel you will actually open</h2>
      <p>Quiet and keyboard-friendly: one bar on top, light and dark, no build step. Every signed-in user can do everything — it is your storage.</p>
    </div>
    <?php
    $tour = [
        ['dashboard', 'Dashboard', 'Stored data, disk space, the largest buckets and the latest transfers, at a glance.'],
        ['buckets', 'Buckets', 'Create, filter and delete buckets; the default bucket is protected. Import from another provider in one click.'],
        ['bucket-settings', 'Bucket settings', 'Quotas on size and number of objects, expiry rules that delete old files under a folder, CORS for the browser.'],
        ['keys', 'Access keys', 'Create a key for chosen buckets or for all of them; the secret is shown once, with the lines to paste.'],
        ['transfer', 'A transfer', 'A transfer at work: progress, speed, time left, and the last lines rclone wrote.'],
        ['updates', 'Updates', 'The build installed and the newest release, the channel, the nightly switches, and the server’s own packages.'],
        ['palette', 'Jump to…', '⌘K, Ctrl K or / — any page or bucket by typing its name.'],
        ['transfers-dark', 'Dark', 'The panel follows the system appearance, or the toggle in the bar.'],
    ];
    ?>
    <div class="tour-tabs" role="tablist" aria-label="The panel" data-tabs>
      <?php foreach ($tour as $i => [$n, $label]): ?><button type="button" role="tab" id="tab-<?= $n ?>" aria-controls="panel-<?= $n ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($label) ?></button><?php endforeach ?>
    </div>
    <?php foreach ($tour as $i => [$n, $label, $text]): ?>
      <div class="tour-panel" role="tabpanel" id="panel-<?= $n ?>" aria-labelledby="tab-<?= $n ?>"<?= $i === 0 ? '' : ' hidden' ?>>
        <?= shot($n, 'The '.$label.' page of the Johnny panel', ['bare' => true, 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
        <p><?= e($text) ?></p>
      </div>
    <?php endforeach ?>
    <p style="text-align:center;margin-top:28px"><a class="more" href="/docs/panel/">A tour of the panel <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">05 — The API</span>
        <h2>A bucket and its key, in one call</h2>
        <p>The JSON API does what the admins do: 52 endpoints for buckets and their settings, mirrors, users, keys and scopes, connections, transfers and syncs. Onboard a tenant, a CI job or an internal tool without opening the panel.</p>
        <ul class="ticks">
          <li>Laravel Sanctum tokens, created in <em>Settings</em> or with <code>artisan johnny:api-token</code></li>
          <li>An OpenAPI 3 spec at <code>/api/openapi.yaml</code>, Swagger UI at <code>/api/docs</code></li>
          <li>Provisioning returns the credentials as an <code>env</code> map, ready for the app</li>
        </ul>
        <a class="more" href="/docs/api/">The API reference <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= code(<<<'TXT'
curl -sS -X POST https://panel.example.com/api/buckets/provision \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"bucket":"customer-orders","scope":"read-write"}'
TXT, 'bash', 'Provision a tenant') ?>
        <?= code(<<<'TXT'
{
  "bucket": "customer-orders",
  "region": "johnny",
  "endpoint": "https://s3.example.com",
  "path_style": true,
  "key_name": "customer-orders-3f9a1c7e",
  "scope": "read-write",
  "credentials": {
    "access_key_id": "GK5d510a5dc69f28e6b744a688",
    "secret_access_key": "…"
  },
  "env": {
    "AWS_ACCESS_KEY_ID": "GK5d510a5dc69f28e6b744a688",
    "AWS_SECRET_ACCESS_KEY": "…",
    "AWS_DEFAULT_REGION": "johnny",
    "AWS_ENDPOINT_URL": "https://s3.example.com"
  }
}
TXT, 'json', '201 Created') ?>
      </div>
    </div>
  </div>
</section>

<section class="section-tight section-alt">
  <div class="wrap">
    <div class="stats reveal">
      <div><b>1</b><span>script to install</span></div>
      <div><b>4</b><span>scopes per key and bucket</span></div>
      <div><b>38</b><span>API endpoints</span></div>
      <div><b>1′</b><span>the shortest sync interval</span></div>
      <div><b>0</b><span>fees per gigabyte</span></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Who it is for</span>
      <h2>One storage, many jobs</h2>
      <p>The same node holds an app’s uploads, a client’s tenant, last night’s database dump and the buckets you are moving out of a cloud.</p>
    </div>
    <div class="cases">
      <?php foreach ([
          ['Laravel apps', 'Uploads and media', 'The <code>s3</code> disk on your own server: avatars, invoices, exports, with a key per app and presigned links.', 'read-write', '/docs/connect/#laravel'],
          ['Agencies & SaaS', 'A bucket per tenant', 'One API call creates the bucket and a key that works only there, and returns the <code>.env</code> lines.', 'provision', '/docs/api/#provisioning'],
          ['Backups', 'Off the server', 'Database dumps and archives in a write-only bucket, then out to a NAS or R2 every night — or every five minutes.', 'write', '/docs/backups/'],
          ['Leaving a cloud', 'Bring it home', 'Import whole buckets from AWS S3, Spaces or R2, keep them in sync while you switch, then stop the sync.', 'mirror', '/docs/transfers/'],
      ] as [$who, $h, $p, $chip, $href]): ?>
        <a class="card case reveal" href="<?= $href ?>"><span class="who"><?= e($who) ?></span><h3><?= e($h) ?></h3><p><?= $p ?></p><span class="role-chip"><?= e($chip) ?></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section section-alt" id="install">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Quickstart</span>
      <h2>From a fresh VPS to your first file</h2>
      <p>A fresh Ubuntu 24.04 VPS, a DNS record, ten minutes. Pick a step to watch it run.</p>
    </div>
    <?= install_player() ?>
    <p style="text-align:center;margin-top:44px"><a class="btn btn-primary" href="/docs/quickstart/">Read the full guide <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal"><span class="eyebrow">Questions</span><h2>Asked before installing</h2></div>
    <div class="faq">
      <?php foreach ($faq as [$q, $a]): ?><details><summary><?= e($q) ?></summary><p><?= $a ?></p></details><?php endforeach ?>
    </div>
  </div>
</section>

<section class="cta-band">
  <svg class="sketch-ring" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4C76 3 97 22 96 50S74 97 48 96 3 76 4 49 26 5 52 6" fill="none" stroke="currentColor" stroke-width=".9" stroke-linecap="round"/></svg>
  <?= logo() ?>
  <h2>Your own S3.<br>Nothing to rent.</h2>
  <p>One clone, one script, one DNS record. Your first bucket can be live this afternoon.</p>
  <div style="margin-top:32px"><?= install(INSTALL, 'install-cta') ?></div>
  <div class="hero-cta"><a class="btn btn-primary" href="/docs/quickstart/">Get started <?= icon('arrow') ?></a><a class="btn btn-ghost" href="<?= REPO ?>"><?= icon('github') ?> Star on GitHub</a></div>
</section>
<?php },
];
