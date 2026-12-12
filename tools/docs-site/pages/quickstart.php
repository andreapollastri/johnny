<?php

return [
    'path' => '/docs/quickstart/',
    'title' => 'Quickstart: install Johnny on a VPS',
    'nav' => 'Quickstart',
    'h1' => 'One clone, one script',
    'description' => 'Install Johnny on a fresh Ubuntu 24.04 VPS: point the DNS, clone the repository, run the autoinstaller, create the first panel account and store a file.',
    'lead' => 'A fresh Ubuntu 24.04 LTS VPS and a DNS record that already points at it. The autoinstaller asks for the S3 hostname and whether you want the panel, and does the rest.',
    'og' => ['title' => 'One clone, one script', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<?= code(<<<'TXT'
sudo git clone https://github.com/andreapollastri/johnny /opt/johnny
cd /opt/johnny
sudo bash scripts/autoinstall.sh
TXT, 'bash', 'On the VPS') ?>

<h2 id="requirements">Requirements</h2>
<ul>
  <li><strong>Ubuntu 24.04 LTS</strong> on the server, amd64 or arm64, with <code>sudo</code>. Other releases install with a warning and may need tweaks.</li>
  <li><strong>DNS before you start</strong>: an <code>A</code> (or <code>AAAA</code>) record for the S3 hostname — for example <code>s3.example.com</code> — and one for the panel, pointing at the server. Let’s Encrypt validates them while the installer runs.</li>
  <li><strong>Ports 80 and 443</strong> open to the internet: 443 serves S3 and the panel, 80 answers Let’s Encrypt.</li>
  <li><strong>Disk</strong>: Garage keeps the objects under <code>/var/lib/johnny/data</code>, on the server’s own disk. Size the VPS, or mount a volume there, for what you will store.</li>
  <li>For <a href="/docs/backups/">nightly backups</a>, later: one or more servers reachable over <strong>SSH/SFTP</strong> from this one, with a user that can write under the backup path.</li>
</ul>

<h2 id="clone">Clone outside <code>/root</code></h2>
<p>Clone into <code>/opt/johnny</code> (or any path outside <code>/root</code>): the panel runs as <code>www-data</code> and has to read the checkout. Johnny remembers where it is (<code>/etc/johnny/repo.path</code>) and <a href="/docs/updates/">updates itself in place</a>, in that checkout.</p>

<h2 id="autoinstall">What the autoinstaller does</h2>
<ol class="numbered">
  <li><strong>Packages.</strong> After a <em>Continue? [y/N]</em>, it installs Python 3, Caddy, rclone, <code>openssh-client</code>, <code>jq</code> and friends, then runs <code>scripts/install.sh</code>: the Garage binary (v2.4.1 by default; set <code>GARAGE_VERSION=vX.Y.Z</code> for another), the <code>johnny</code> user, <code>/etc/johnny/garage.toml</code> and the <code>johnny-garage</code> service.</li>
  <li><strong>A single-node layout.</strong> It starts Garage and assigns the node its zone and capacity (<code>JOHNNY_ZONE</code>, <code>JOHNNY_CAPACITY</code>).</li>
  <li><strong>A bucket and two keys.</strong> Bucket <code>default</code>; key <code>johnny-default</code> for your apps and the panel, with full control of it; key <code>johnny-backup</code>, read only, for the nightly backup. Their credentials go to <code>/etc/johnny/credentials/</code>, readable by root only.</li>
  <li><strong>HTTPS.</strong> It asks for the public S3 hostname and writes a Caddy site for it, with an automatic Let’s Encrypt certificate, in front of Garage on <code>127.0.0.1:3900</code>.</li>
  <li><strong>The panel</strong>, if you want it. It asks for its hostname (<code>panel.&lt;S3 hostname&gt;</code> by default) and installs PHP 8.6-FPM, Composer, the Laravel panel, its database and its scheduler, and a Caddy site for it. You can skip it and <a href="/docs/panel/#install-later">add it later</a>.</li>
  <li><strong>Backups.</strong> <code>/etc/johnny/backup.json</code> with a 90-day retention and no targets yet: add them with <code>sudo johnny backup create</code>. See <a href="/docs/backups/">Backups</a>.</li>
  <li><strong>The nightly schedule.</strong> <code>/etc/cron.d/johnny-nightly</code>: server packages at 02:00, Johnny at 02:30, the backup at 03:00. See <a href="/docs/updates/">Updates</a>.</li>
</ol>

<h3 id="watch-it-run">Watch it run</h3>
<p>The installation as the installer prints it, step by step; the package output is folded into progress bars. Pick a step, or let them follow one another.</p>
<?= install_player(false) ?>

<h2 id="first-account">The first panel account</h2>
<p>The panel has no sign-up page: accounts are created on the server.</p>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan johnny:admin you@example.com 'a-strong-password'
TXT, 'bash') ?>
<p>Open <code>https://panel.&lt;S3 hostname&gt;</code> and sign in. Then open <em>Settings</em> from the account menu, top right, and turn on <a href="/docs/account/#two-factor">two-factor authentication</a>. Running the command again with the same email sets a new password.</p>

<h2 id="first-file">Store a file</h2>
<p>The default key is ready in <code>/etc/johnny/credentials/default-s3.env</code>, as four <code>export</code> lines. Source it on the server, or copy its values to your laptop, and use any S3 client:</p>
<?= code(<<<'TXT'
source /etc/johnny/credentials/default-s3.env      # as root
aws s3 cp ./cover.jpg s3://default/cover.jpg --endpoint-url "$AWS_ENDPOINT_URL"
aws s3 ls s3://default --endpoint-url "$AWS_ENDPOINT_URL"
TXT, 'bash') ?>
<p>For your applications, create a key of their own in the panel instead — one per application, with the scope it needs. See <a href="/docs/access-keys/">Access keys</a> and <a href="/docs/connect/">Connect your apps</a>.</p>
<?= callout('<p>The AWS CLI is not installed on the server by Johnny: use it from your laptop, or install it on the server yourself. Anything that speaks S3 works — rclone is already there.</p>', 'note') ?>

<h2 id="manual">Without the autoinstaller</h2>
<p>To set the pieces up one by one — for example behind your own reverse proxy:</p>
<?= code(<<<'TXT'
sudo bash scripts/install.sh
sudo systemctl start johnny-garage
sudo bash scripts/bootstrap-single-node.sh
TXT, 'bash') ?>
<p>Then put TLS in front of Garage yourself — <code>config/caddy-johnny.caddy.example</code> and <code>config/nginx-johnny-s3.conf.example</code> are starting points — and create buckets and keys with <code>sudo -u johnny johnny bucket create …</code> and <code>key create …</code>. The panel installs with <code>scripts/install-panel.sh</code>; see <a href="/docs/panel/#install-later">Install the panel later</a>. A server set up this way has no <code>/etc/cron.d/johnny-nightly</code>: add the <a href="/docs/updates/#nightly">nightly lines</a> yourself.</p>

<p class="requirements"><strong>Next:</strong> <a href="/docs/panel/">a tour of the panel</a> · <a href="/docs/backups/">add a backup target</a> · <a href="/docs/security/">lock down the server</a>. The two hostnames are not forever: <a href="/docs/domains/">either can move to another domain</a> later.</p>
<?php },
];
