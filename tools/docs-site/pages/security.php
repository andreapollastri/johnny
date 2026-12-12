<?php

return [
    'path' => '/docs/security/',
    'title' => 'Security',
    'nav' => 'Security',
    'h1' => 'Security',
    'description' => 'Securing a Johnny server: the firewall, the credential files, panel accounts, second factors, single sign-on and the audit log, what the panel may run as root, secrets of connections and backups, and keys that cannot delete.',
    'lead' => 'Johnny runs on a server you own, so its security is partly yours. What it does for you, and what to do on top.',
    'og' => ['title' => 'Security', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="firewall">The firewall</h2>
<p>Open <strong>443</strong> (S3 and the panel) and <strong>80</strong> (Let’s Encrypt), and restrict <strong>22</strong> to the addresses you work from. Everything else can stay closed:</p>
<?= code(<<<'TXT'
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow from 198.51.100.7 to any port 22 proto tcp
sudo ufw enable
TXT, 'bash') ?>
<p>Garage’s S3, web, K2V and admin APIs listen on <code>127.0.0.1</code> only. Its RPC port, <code>3901</code>, listens on every interface — it is what nodes of a cluster talk on, and it needs Garage’s RPC secret — so a firewall that opens only 22, 80 and 443 keeps it closed too.</p>

<h2 id="credentials">Credentials on the server</h2>
<ul>
  <li><code>/etc/johnny/credentials/</code> is <code>700</code> and its files <code>600</code>: the keys of the panel and of the backup.</li>
  <li><code>/etc/johnny/backup.json</code> is <code>600</code> and holds the backup targets’ passwords in plain text. Keep it to root, and give each target a user that can write only under the backup path.</li>
  <li><code>panel/.env</code> holds <code>APP_KEY</code>, which encrypts the secrets of <a href="/docs/transfers/#connections">connections</a> in the panel’s database. Keep it out of backups that leave the server unencrypted.</li>
</ul>

<h2 id="accounts">Panel accounts</h2>
<p>An admin can do everything: read every bucket, create keys, start an update, move a domain, manage the accounts. Make admins only of the people who run the storage; give the others a <a href="/docs/users/">user</a> account with their buckets, or just an <a href="/docs/access-keys/">access key</a>. Give each a <a href="/docs/account/#two-factor">second factor</a> (or sign them in through <a href="/docs/single-sign-on/">single sign-on</a>), keep an eye on the <a href="/docs/audit-log/">audit log</a>, and give everyone else an <a href="/docs/access-keys/">access key</a> instead. Sign-in attempts are rate-limited; revoke an <a href="/docs/account/#api-tokens">API token</a> as soon as it may have leaked.</p>

<h2 id="sudoers">What the panel may run</h2>
<p>The panel runs as <code>www-data</code>. <code>/etc/sudoers.d/johnny-panel</code> lets it run:</p>
<ul>
  <li>the <code>johnny</code> CLI as the <code>johnny</code> user — buckets, keys, permissions;</li>
  <li>as root, only these exact command lines, for the Updates page — no wildcards, sudo matches the arguments as written: <code>johnny update status</code>, <code>check</code>, <code>start</code>, <code>start --force</code>, <code>channel stable</code>, <code>channel beta</code>, <code>auto on</code>, <code>auto off</code>, <code>system-start</code>, <code>system-auto on</code>, <code>system-auto off</code>;</li>
  <li>as root, two more for <a href="/docs/domains/">Settings → Domains</a>: <code>johnny domains status</code> and <code>johnny domains start</code>. A new domain is never an argument: the panel writes it on standard input, and the command accepts nothing but a hostname.</li>
</ul>
<p><code>scripts/install-panel.sh</code> installs it. For a manual install, check and copy the example — and change <code>www-data</code> if PHP-FPM runs as another user:</p>
<?= code(<<<'TXT'
sudo visudo -cf config/johnny-panel.sudoers.example
sudo install -m 0440 config/johnny-panel.sudoers.example /etc/sudoers.d/johnny-panel
TXT, 'bash') ?>

<h2 id="data">Protecting the data</h2>
<ul>
  <li><strong>Keys that cannot delete</strong>: Garage has no permission to write without overwriting or deleting. Give <a href="/docs/access-keys/#scopes">read-only</a> keys to whatever only reads.</li>
  <li><strong>No versioning</strong>: a deleted object is gone. The <a href="/docs/backups/">nightly backup</a>, the syncs and the <a href="/docs/mirrors/">mirrors</a> are your history.</li>
  <li><strong>Public buckets</strong> are read by anyone: only admins make them, the default bucket and mirrors never can be, and a bucket the cache does not know answers 404. See <a href="/docs/public-buckets/">Public buckets</a>.</li>
  <li><strong>Mirrors</strong> keep a bucket’s files, and what was deleted or overwritten, where no key can write: a server that backs up here and is broken into cannot take its backups with it. See <a href="/docs/mirrors/">Mirrored buckets</a>.</li>
  <li><strong>Backup checks and alerts</strong>: a backup that stops arriving, a bucket emptied in minutes, a burst of delete calls — Johnny <a href="/docs/notifications/">tells you</a>. See <a href="/docs/backup-checks/">Backup checks</a>.</li>
  <li><strong>Share links</strong> cannot be revoked before they expire: pick the shortest lifetime that works.</li>
  <li><strong>Mirror</strong> and the nightly <code>rclone sync</code> delete at the destination what the source no longer has. Use <em>copy</em> for exports you want to keep, and a dry run before a first mirror.</li>
  <li><strong>SFTP with keys</strong>: for off-site copies, prefer a <a href="/docs/transfers/#connections">connection</a> with a private key to a password.</li>
</ul>

<h2 id="anonymous">Anonymous requests</h2>
<p>The S3 hostname answers a request without credentials — no <code>Authorization</code> header and no presigned query — with a static 404 page instead of Garage’s XML, so a browser that opens it sees nothing about the buckets.</p>

<?php },
];
