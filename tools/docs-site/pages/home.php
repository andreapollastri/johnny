<?php

$faq = [
    ['Is Johnny free?', 'Yes. Johnny is open source under the MIT license: install it on as many servers as you like. You pay for the VPS and its disk; there is no per-GB or per-request bill.'],
    ['Is it really S3?', 'Johnny runs <a href="https://garagehq.deuxfleurs.fr/">Garage</a>, which speaks the S3 API apps use day to day: objects, multipart uploads, presigned URLs, CORS, expiry rules, Signature v4, with path-style addresses. Permissions are Garage’s own — read, write and owner per key and bucket — not IAM policies or ACLs, and there is no versioning or object lock. See <a href="/docs/how-it-works/#what-garage-does-not-do">what Garage does not do</a>.'],
    ['What do I need to install it?', 'A fresh Ubuntu VPS, a DNS record for the S3 hostname (and one for the panel) pointing at it before you start, and <code>sudo</code>. One clone and one script do the rest; the panel is optional.'],
    ['Does it work with Laravel?', 'Yes: Laravel’s <code>s3</code> disk with <code>league/flysystem-aws-s3-v3</code>, region <code>johnny</code> and a path-style endpoint. The panel writes the <code>.env</code> lines for you when it creates a key. See <a href="/docs/connect/#laravel">Connect your apps</a>.'],
    ['Can I bring my buckets from AWS, R2 or Spaces?', 'Yes. <em>Transfers</em> imports buckets from AWS S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Wasabi, Hetzner, Scaleway, MinIO, another Johnny or any S3 endpoint — and exports to them, once or on a schedule. See <a href="/docs/transfers/">Transfers</a>.'],
    ['How are my files backed up?', 'Every night at 03:00 rclone copies every bucket to one or more SFTP servers, in a folder per day, and removes the days older than the retention (90 by default). For more, keep a bucket in sync with another provider or an SFTP server, as often as every minute. See <a href="/docs/backups/">Backups</a>.'],
    ['How does it stay up to date?', 'Every night the server’s packages update at 02:00 and Johnny installs the newest release of its channel at 02:30, after backing up the panel’s database; if the new build does not answer, the previous one comes back. See <a href="/docs/updates/">Updates</a>.'],
    ['Is it a cluster?', 'No: Johnny sets up Garage as a single node on one VPS, with the disk of that server. Its safety net is the nightly backup and the syncs to other servers and providers, not replication inside a cluster.'],
    ['Where does my data live — and who can see it?', 'On the server you install Johnny on, in the data centre and the country you pick: nothing goes through a third party. Every sign-in, failed attempt and change is in the <a href="/docs/audit-log/">audit log</a> for 365 days; deleting an account pseudonymises it there. That makes the GDPR questions — where is it, who accessed it, can you erase it — questions you can answer yourself.'],
    ['What if a server that backs up to Johnny is hacked?', 'Its key can empty its own bucket — but not the <a href="/docs/mirrors/">mirror</a>. A mirror is a copy that only Johnny writes, with the history of what was deleted or overwritten kept for the days you choose, and frozen when a run looks like mass deletion. A <a href="/docs/backup-checks/">backup check</a> and the <a href="/docs/notifications/">alerts</a> tell you the same night.'],
    ['Can my team or my clients sign in?', 'Yes. <strong>Admins</strong> run the server; a <strong>user</strong> works only in the buckets assigned to them — their files, their keys, their settings — and uses S3, not the API. Sign-in by password, passkey, a second factor, or <a href="/docs/single-sign-on/">single sign-on</a> with Entra ID, Google, Okta, Keycloak or any OpenID Connect provider.'],
    ['Can it serve a website or a CDN folder?', 'Yes: an admin makes a bucket <a href="/docs/public-buckets/">public</a>, on Johnny’s address or on a domain of yours with its own certificate, and sets how long the server and browsers cache each folder or kind of file. Writing still needs a key, and the list of files is never shown.'],
    ['Can I try it on my laptop?', 'Yes. <code>bash demo/up.sh</code> starts a real Garage node, seeds about 1 GB of sample data and serves the panel on <code>127.0.0.1:8099</code>. Nothing is installed system-wide. See <a href="/docs/local-demo/">Local demo</a>.'],
];

return [
    'path' => '/',
    'title' => 'Johnny — Your own S3, on one server',
    'seo_title' => 'Johnny — Self-hosted S3-compatible storage with a web panel',
    'description' => 'S3-compatible object storage on your own server: buckets, keys, mirrors no key can erase, backup checks, alerts, public buckets and an audit log, in a clean web panel with a JSON API. Open source, one script to install, nothing to rent.',
    'layout' => 'home',
    'og' => ['title' => 'Your own S3. {Nothing to rent.}', 'kicker' => 'Self-hosted object storage'],
    'faq' => $faq,
    'body' => function () use ($faq) { ?>

<section class="hero">
  <div class="wrap hero-in">
    <a class="pill" href="/docs/whats-new/"><b>v<?= e(VERSION) ?></b><span>Public buckets, usage charts, mirrors no key can erase</span><?= icon('arrow') ?></a>
    <h1>Your own S3<span class="line2"><span class="mark draw">on one server.</span></span></h1>
    <p class="lede">Johnny turns a server of yours into S3-compatible object storage: <strong>Garage</strong> underneath, HTTPS, backups, mirrors and self-updates on top, and a <strong>clean web panel</strong> and a JSON API to run it. Point the AWS SDK, Laravel’s <code>s3</code> disk or rclone at it — your tools keep working, your data stays in the country you pick, and nothing is billed per gigabyte.</p>
    <div class="hero-cta">
      <a class="btn btn-primary" href="#install">Install Johnny <?= icon('arrow') ?></a>
      <a class="btn btn-ghost" href="#films"><?= icon('play') ?> Watch it work</a>
    </div>
    <div class="install-wrap">
      <?= install(INSTALL, 'install-hero') ?>
      <div class="install-note hand" aria-hidden="true">one clone, one script<?= scribble(3) ?></div>
    </div>
    <p class="tagline">It is just S3. <strong>It looks after itself — and your data.</strong> Nothing to rent.</p>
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
      <div class="card reveal">
        <div class="was">“they got the key and wiped the backups”</div>
        <h3>A copy no key can erase</h3>
        <p>A mirror keeps each bucket’s files and the history of what was deleted or overwritten. Only Johnny writes there; a mass deletion freezes it.</p>
      </div>
      <div class="card reveal">
        <div class="was">“is the dump even there?”</div>
        <h3>Backups that are checked</h3>
        <p>Backup checks look for last night’s folder, a dump of some size, an archive that opens — and the bell, email, Slack or Telegram tell you when not.</p>
      </div>
      <div class="card reveal">
        <div class="was">“where is our data, exactly?”</div>
        <h3>On your server, on the record</h3>
        <p>In the country you pick, with an audit log of every sign-in and change. Open source under MIT: read it, run it, keep it.</p>
      </div>
    </div>
  </div>
</section>

<section class="section" id="films">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">See it run</span>
      <h2>The real panel, in ninety seconds.<br>And the night a key was stolen.</h2>
      <p>Both were made on the local demo — a real Garage node, real buckets, real files. In the demo, the attack is real too: <code>php demo/attack.php</code> deletes every backup with a stolen key, and you watch Johnny answer.</p>
    </div>
    <div class="films">
      <figure class="film reveal">
        <div class="frame"><div class="frame-bar" aria-hidden="true"><i></i><i></i><i></i><span>panel.example.com</span></div><video controls playsinline preload="none" poster="<?= media('/media/tour.webp') ?>" width="1280" height="720"><source src="<?= media('/media/tour.mp4') ?>" type="video/mp4"></video></div>
        <figcaption><b>The tour.</b> A photo shared with a link that expires, a key for an app, a client brought home from DigitalOcean, a website from a bucket — then the night db-backups is emptied, and what Johnny kept.</figcaption>
      </figure>
      <figure class="film reveal">
        <div class="frame"><div class="frame-bar" aria-hidden="true"><i></i><i></i><i></i><span>the night server A was hacked</span></div><video controls playsinline preload="none" poster="<?= media('/media/cartoon.webp') ?>" width="1280" height="720"><source src="<?= media('/media/cartoon.mp4') ?>" type="video/mp4"></video></div>
        <figcaption><b>The cartoon.</b> Server A is hacked at 02:14 and its S3 key empties the backup bucket. The mirror says no, Johnny tells you, and last night comes back.</figcaption>
      </figure>
    </div>
  </div>
</section>

<section class="section section-alt">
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
          <p class="flow-note">Caddy terminates TLS with a Let’s Encrypt certificate and hands signed S3 requests to Garage on the same server. A browser without credentials gets a page that says how to connect, instead of an XML error.</p>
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
      <div class="step reveal"><h3>Install</h3><p>One clone and <code>sudo bash scripts/autoinstall.sh</code> on a fresh Ubuntu VPS: Garage, Caddy, rclone, cron and the panel.</p></div>
      <div class="step reveal"><h3>Create a bucket</h3><p>From the panel, the API or the CLI. Set a quota, expiry rules for old files, CORS for the browser.</p></div>
      <div class="step reveal"><h3>Hand out a key</h3><p>One per application, with the scope it needs. The panel shows the secret once, with the lines to paste.</p></div>
      <div class="step reveal"><h3>Point your app at it</h3><p>Region <code>johnny</code>, a path-style endpoint, and the S3 client you already have.</p></div>
    </div>
  </div>
</section>

<section class="section">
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

<section class="section section-alt">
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

<section class="section" id="protect">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">04 — Protect</span>
        <h2>The backup bucket survives the server it backs up</h2>
        <p>Your website backs up to Johnny every night. If someone breaks into it and finds the S3 key, they can empty that bucket — and nothing more. Johnny keeps a mirror they cannot reach, checks that the backups are really there, and tells you.</p>
        <ul class="ticks">
          <li><strong>Mirrors</strong>: a copy only Johnny writes, with days or weeks of history; frozen when a run looks like mass deletion</li>
          <li><strong>Backup checks</strong>: last night’s folder, a dump of some size, a zip or a tar that opens — on a schedule</li>
          <li><strong>Unusual activity</strong>: bursts of deletes, a bucket losing its files, a flood of uploads</li>
          <li><strong>Alerts</strong> in the bell, by email, Slack, Discord, Telegram or a webhook — and the transfers’ start, end and errors</li>
          <li>Every night, every bucket to your SFTP servers too, with retention</li>
        </ul>
        <a class="more" href="/docs/mirrors/">Mirrored buckets <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('mirror', 'The Mirror tab of db-backups: up to date, a drawing of the bucket copied every day into db-backups-mirror, with the latest copy and the history, where to get files back, and the rules', ['bare' => true]) ?>
          <?= shot('backup-checks', 'Backup checks: Postgres dumps pass, the folder of this month’s invoices is missing, a Redis snapshot does not open', ['bare' => true, 'url' => false]) ?>
        </div>
        <div class="media-note" style="right:-20px;bottom:-84px" aria-hidden="true">a stolen key stops here<?= scribble(1) ?></div>
      </div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">05 — Publish and measure</span>
        <h2>A public bucket on your domain. A chart on every bucket.</h2>
        <p>Turn a bucket into a website or a CDN folder: Johnny’s address, or a domain of yours with a certificate from Let’s Encrypt, and a cache you control. And see what every bucket does — for everyone who can open it.</p>
        <ul class="ticks">
          <li>Public on <code>/_public/&lt;bucket&gt;/</code> or your own domain; only admins turn it on</li>
          <li>Cache on the server and in browsers, by folder or extension; purge everything or a path</li>
          <li>Storage and S3 calls — reads, listings, writes, deletions — over 24 hours, 3, 7 or 30 days</li>
        </ul>
        <a class="more" href="/docs/public-buckets/">Public buckets <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('usage', 'The Usage tab of website-assets: stored, objects, calls and traffic over 7 days, the storage chart and the S3 calls by kind', ['bare' => true]) ?>
          <?= shot('public', 'The Public tab of website-assets: Johnny’s address, the cdn.acme.test domain, the cache and its rules', ['bare' => true, 'url' => false]) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section section-alt" id="panel">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">06 — The panel</span>
      <h2>A panel you will actually open</h2>
      <p>Quiet and keyboard-friendly: one bar on top, Settings in clear sections, light and dark, no build step. Admins see everything; users see their buckets.</p>
    </div>
    <?php
    $tour = [
        ['dashboard', 'Dashboard', 'Stored data, disk space, the largest buckets and the latest transfers, at a glance.'],
        ['buckets', 'Buckets', 'Create, filter and delete buckets; the default bucket is protected. Import from another provider in one click.'],
        ['usage', 'Usage', 'Storage and S3 calls of a bucket, from the last 24 hours to 30 days.'],
        ['mirror', 'Mirror', 'A copy no key can write to, with the history of what changed, run on a schedule.'],
        ['bucket-settings', 'Bucket settings', 'In sections: a size limit in GB and on the number of objects, expiry rules explained, CORS, the danger zone.'],
        ['keys', 'Access keys', 'Create a key for chosen buckets or for all of them; the secret is shown once, with the lines to paste.'],
        ['transfer', 'A transfer', 'A transfer at work: progress, speed, time left, and the last lines rclone wrote.'],
        ['backup-checks', 'Backup checks', 'What should be in a bucket, checked on a schedule — with the reason when it is not.'],
        ['users', 'Users', 'Admins and users, the buckets each user works in, and their second factor.'],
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
        <span class="eyebrow">07 — The API</span>
        <h2>A bucket and its key, in one call</h2>
        <p>The JSON API does what the admins do: 58 endpoints for buckets and their settings, users, mirrors, public buckets, usage, keys and scopes, connections, transfers and syncs. Onboard a tenant, a CI job or an internal tool without opening the panel.</p>
        <ul class="ticks">
          <li>Admin tokens only, created in <em>Settings</em> or with <code>artisan johnny:api-token</code>; users use S3</li>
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

<section class="section section-alt" id="secure">
  <div class="wrap">
    <div class="secure">
      <div class="feature-text reveal">
        <span class="eyebrow">Secure by default</span>
        <h2>Your data, on your server. On the record.</h2>
        <p>A cloud bucket is somebody else’s computer, in somebody else’s country, under somebody else’s terms. With Johnny the files sit on a server you rent or own, in the data centre you choose — and you can show who touched them.</p>
        <p>That is most of what a GDPR or a client’s security questionnaire asks: where is it, who can reach it, who did, can you erase it, is it backed up. Johnny answers each one from the panel.</p>
        <a class="more" href="/docs/security/">Security, in detail <?= icon('arrow') ?></a>
      </div>
      <div class="connectors reveal">
        <?php foreach ([
            ['server', 'On your own server', 'In the country you pick; no third party in between', '/docs/how-it-works/'],
            ['lock', 'HTTPS everywhere', 'Let’s Encrypt for S3, the panel and your domains', '/docs/security/'],
            ['fingerprint', 'Strong sign-in', 'Passkeys, a second factor, single sign-on', '/docs/single-sign-on/'],
            ['users', 'Roles', 'Admins run it; users see only their buckets', '/docs/users/'],
            ['eye', 'Audit log', 'Sign-ins, attempts and changes, 365 days, CSV', '/docs/audit-log/'],
            ['shield', 'Mirrors', 'A copy no access key can change or delete', '/docs/mirrors/'],
            ['check', 'Backup checks', 'Nightly backups, and proof they are usable', '/docs/backup-checks/'],
            ['alert', 'Alerts', 'Failures, unusual deletes, sign-ins, low disk', '/docs/notifications/'],
            ['refresh', 'Updates every night', 'Johnny and the server, with a rollback', '/docs/updates/'],
            ['code', 'Open source, MIT', 'Read every line; no licence, no lock-in', REPO],
        ] as [$i, $n, $t, $href]): ?>
          <a class="connector" href="<?= $href ?>"><?= icon($i) ?><span><b><?= e($n) ?></b><span><?= e($t) ?></span></span></a>
        <?php endforeach ?>
      </div>
    </div>
  </div>
</section>

<section class="section-tight section-alt">
  <div class="wrap">
    <div class="stats reveal">
      <div><b>1</b><span>script to install</span></div>
      <div><b>4</b><span>scopes per key and bucket</span></div>
      <div><b>58</b><span>API endpoints</span></div>
      <div><b>365</b><span>days of audit log</span></div>
      <div><b>0</b><span>fees per gigabyte</span></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Who it is for</span>
      <h2>One storage, four jobs</h2>
      <p>The same node holds an app’s uploads, a client’s tenant, last night’s database dump and the website you serve from a bucket.</p>
    </div>
    <div class="cases">
      <?php foreach ([
          ['Developers & freelancers', 'The s3 disk, at home', 'Laravel, Node or Python apps on a server of yours: avatars, invoices, exports, with a key per app.', ['One bucket and key per project', 'Presigned links, previews, CORS', 'The local demo on your laptop'], 'read-write', '/docs/connect/'],
          ['Agencies', 'A bucket per client', 'One API call creates the client’s bucket and a key that works only there. Give the client a user of their own, see their usage, keep their backups safe.', ['Users who see only their buckets', 'Usage charts per bucket', 'Public buckets on the client’s domain'], 'provision', '/docs/api/#provisioning'],
          ['Sysadmins & DevOps', 'Backups that hold', 'Database dumps in a write-only bucket, mirrored where a stolen key cannot reach, checked every morning, alerted in Slack.', ['Mirrors with history', 'Backup checks and alerts', 'Audit log, SSO, nightly updates'], 'write', '/docs/mirrors/'],
          ['Web hosters', 'Storage for your customers', 'Sell S3 next to hosting, on your own servers and in your own country: per-customer users, limits in GB, public buckets with their domains.', ['Size limits per bucket', 'Domains with Let’s Encrypt', 'Imports from AWS, R2, Spaces'], 'public', '/docs/public-buckets/'],
      ] as [$who, $h, $p, $list, $chip, $href]): ?>
        <a class="card case reveal" href="<?= $href ?>"><span class="who"><?= e($who) ?></span><h3><?= e($h) ?></h3><p><?= $p ?></p><ul><?php foreach ($list as $li): ?><li><?= e($li) ?></li><?php endforeach ?></ul><span class="role-chip"><?= e($chip) ?></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section section-alt" id="install">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Quickstart</span>
      <h2>From a fresh VPS to your first file</h2>
      <p>A fresh Ubuntu VPS, a DNS record, ten minutes. Pick a step to watch it run.</p>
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
  <p>One clone, one script, one DNS record. Your first bucket — backed up, mirrored and on the record — can be live this afternoon.</p>
  <div style="margin-top:32px"><?= install(INSTALL, 'install-cta') ?></div>
  <div class="hero-cta"><a class="btn btn-primary" href="/docs/quickstart/">Get started <?= icon('arrow') ?></a><a class="btn btn-ghost" href="<?= REPO ?>"><?= icon('github') ?> Star on GitHub</a></div>
</section>
<?php },
];
