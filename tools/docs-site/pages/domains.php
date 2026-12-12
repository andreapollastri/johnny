<?php

return [
    'path' => '/docs/domains/',
    'title' => 'Domains',
    'nav' => 'Domains',
    'h1' => 'Move the S3 API or the panel to another domain',
    'description' => 'How to change the domain of Johnny’s S3 API or of its panel, from Settings → Domains or with johnny domains set: the certificate first, the switch after, and everything back as it was if the new domain does not answer.',
    'lead' => 'The S3 API and the panel each answer on a domain, chosen when Johnny was installed. Either can move to another one from <em>Settings → Domains</em> or from a shell: Johnny gets the certificate of the new domain first, and only then lets the old one go. If the certificate does not come, nothing changes.',
    'og' => ['title' => 'A new domain, {certificate first}', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<?= code(<<<'TXT'
sudo johnny domains status                                   # where each answers now (JSON)
sudo johnny domains set --s3 storage.example.com             # move the S3 API
sudo johnny domains set --panel panel.example.com            # move the panel
sudo johnny domains set --s3 storage.example.com --panel panel.example.com
TXT, 'bash') ?>

<h2 id="before">Before you start</h2>
<p>Point the DNS of the new domain — an <code>A</code> or <code>AAAA</code> record — at this server. Let’s Encrypt gives a certificate only to a domain it can reach here, on ports 80 and 443: that is the whole check of the DNS, and it works behind a NAT too. The server’s own resolver is not asked: it may still remember the domain as missing from before the record was there. The old domain needs nothing: it keeps answering until the switch.</p>

<h2 id="panel">From the panel</h2>
<p>Open <em>Settings</em> from the account menu, then <em>Domains</em>, and confirm it is you. The page shows the endpoint of the S3 API and the address of the panel; under each, type the new domain and press <em>Move</em>. What cannot work is refused at once, in words — a name that is not a domain, the same domain for both.</p>
<p>The page then follows the change: the step it is at, its log, and the result. When it is the panel that moves, the address you are on stops answering at the end: the page takes you to the same page on the new domain, where you sign in again.</p>
<?= callout('<p>Every account can move a domain, like everything else in the panel: there are no roles. The change is written to the <a href="/docs/audit-log/">audit log</a> with who asked for it, from which domain and to which.</p>', 'note') ?>

<h2 id="one-change">What one change does</h2>
<ol class="numbered">
  <li><strong>Check.</strong> The new domain is a hostname and is not the domain of the other site. Nothing is touched before this passes.</li>
  <li><strong>Both domains.</strong> Caddy answers on the new domain <em>and</em> on the old one, and asks for the new certificate. Johnny waits for it up to two minutes (<code>JOHNNY_DOMAINS_WAIT</code>, in seconds, to wait longer from a shell).</li>
  <li><strong>Switch.</strong> With the certificate there, the old domain leaves Caddy’s site and what names it follows: <code>AWS_ENDPOINT_URL</code> in <code>/etc/johnny/credentials/default-s3.env</code> and <code>GARAGE_ENDPOINT</code> in <code>panel/.env</code> for the S3 API, <code>APP_URL</code> in <code>panel/.env</code> for the panel.</li>
  <li><strong>Reload and check.</strong> The panel’s configuration cache is written again, PHP-FPM and Caddy reload, and the new domain must answer — the panel on <code>/up</code>.</li>
</ol>
<p><strong>If it does not work</strong> — no certificate in time, a configuration Caddy refuses, a panel that does not answer on the new domain — every file goes back as it was, and so do the cache and the services. Until the switch the old domain never left Caddy, so nothing was down. A change cut short by a reboot is put back the next time <code>johnny domains</code> runs or the page is opened.</p>
<p>One change at a time, and never during an <a href="/docs/updates/">update</a>: the two share a lock, and the buttons are disabled while a change is under way. The log is <code>/var/log/johnny-domains.log</code>.</p>

<h2 id="after-s3">After the S3 API moved</h2>
<ul>
  <li><strong>Your apps need the new endpoint</strong>: the old domain no longer answers. The <a href="/docs/connect/">Connect tab</a> of a bucket and the <a href="/docs/api/">API</a> hand out the new one; the access keys, the region and the buckets are the same.</li>
  <li><strong>Share links</strong> made before the move stop working: a presigned URL is signed for the domain it was made on. Make them again.</li>
  <li><strong>Another Johnny</strong> that reaches this one through a <a href="/docs/transfers/#connections">connection</a> needs the new endpoint in that connection.</li>
  <li>Scheduled syncs, access keys and the <a href="/docs/backups/">nightly backup</a> carry on unchanged.</li>
</ul>

<h2 id="after-panel">After the panel moved</h2>
<ul>
  <li><strong>Everyone signs in again</strong> on the new domain: a session belongs to the domain it was opened on.</li>
  <li><strong>Passkeys and security keys are removed.</strong> A passkey works only on the domain it was added on, and an account whose only second factor was one could not get past the second step: people add theirs again in <em>Settings</em>. Authenticator apps, recovery codes and codes by email keep working.</li>
  <li><strong>Single sign-on</strong> needs the new callback address — <code>https://&lt;new domain&gt;/auth/sso/&lt;name&gt;/callback</code> — registered at each provider. Until then, <em>Sign in with a password instead</em> is the way in. See <a href="/docs/single-sign-on/">Single sign-on</a>.</li>
  <li><strong>Scripts that call the <a href="/docs/api/">API</a></strong> need the new address; their tokens are the same.</li>
</ul>

<h2 id="not-managed">When Johnny leaves a domain alone</h2>
<p>A domain is the address of a Caddy site: <code>/etc/caddy/johnny.caddy</code> for the S3 API and <code>/etc/caddy/johnny-panel.caddy</code> for the panel, as the autoinstaller writes them. Johnny changes that address and nothing else — what you added inside the site stays. It does not touch a file that has more than one site or more than one address, nor a server where the S3 API or the panel sits behind something else, nginx for example: <code>johnny domains status</code> and the page say which, and why.</p>
<p>There, change the domain where the web server sets it, then the lines that name it:</p>
<?= table(['File', 'Line'], [
    ['<code>/etc/johnny/credentials/default-s3.env</code>', '<code>AWS_ENDPOINT_URL</code> — the S3 API'],
    ['<code>panel/.env</code>', '<code>GARAGE_ENDPOINT</code> — the S3 API; <code>APP_URL</code> — the panel'],
]) ?>
<?= code(<<<'TXT'
sudo -u www-data php /opt/johnny/panel/artisan config:cache
sudo systemctl reload caddy                                             # or your web server
sudo -u www-data php /opt/johnny/panel/artisan johnny:passkeys:forget   # only when the panel moved
TXT, 'bash') ?>

<h2 id="status">The status</h2>
<p><code>sudo johnny domains status</code> prints, and keeps in <code>/var/lib/johnny-domains/state.json</code> for the panel, where each site answers, whether Johnny manages it, and how the last change went:</p>
<?= code(<<<'TXT'
{
  "s3": { "domain": "storage.example.com", "managed": true, "reason": "" },
  "panel": { "domain": "panel.example.com", "managed": true, "reason": "" },
  "status": "ok",
  "message": "The S3 API answers on storage.example.com (it was s3.example.com).",
  "change": { "s3": { "from": "s3.example.com", "to": "storage.example.com" } },
  "started_at": "2026-12-12T10:00:02Z",
  "finished_at": "2026-12-12T10:00:21Z",
  "log": ["…"]
}
TXT, 'json') ?>
<p><code>reason</code> is <code>custom</code> for a Caddy file changed by hand, <code>missing</code> where there is none, <code>not-installed</code> for a server without the panel. The panel starts a change with <code>johnny domains start</code>, which reads the domains on standard input and hands over to <code>set</code> through <code>systemd-run</code>: see <a href="/docs/security/#sudoers">what the panel may run</a>.</p>
<?php },
];
