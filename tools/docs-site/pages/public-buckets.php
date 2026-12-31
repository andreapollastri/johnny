<?php

return [
    'path' => '/docs/public-buckets/',
    'title' => 'Public buckets: a domain and a cache',
    'nav' => 'Public buckets',
    'h1' => 'Public buckets',
    'description' => 'Serve a Johnny bucket to anyone over HTTPS — at /_public/<bucket>/ of the S3 domain or on a domain of its own with its certificate — through a cache on the server with rules per folder and extension, and a purge.',
    'lead' => 'A website, the images of an app, downloads: an admin makes a bucket public, and anyone reads its files over HTTPS without a key — on Johnny’s address, or on a domain of its own with its certificate — through a cache on the same server.',
    'og' => ['title' => 'A bucket on its own domain, cached', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['share'], ['caption' => 'website-assets made public: its addresses, the cache and its rules, a purge — and the bucket’s usage.']) ?>

<h2 id="how">How it works</h2>
<?= code(<<<'TXT'
browser ──HTTPS──▶ Caddy ──▶ nginx cache (127.0.0.1:3920) ──▶ Garage website endpoint (127.0.0.1:3902)
         cdn.example.com          one zone per bucket            the bucket, read only
         s3.example.com/_public/<bucket>/
TXT, 'text') ?>
<ul>
  <li><strong>Garage</strong> serves the bucket on its website endpoint: reading only, file by file. The list of files is never shown, and nothing is written without a key.</li>
  <li><strong>nginx</strong>, on the loopback only, keeps what it served for the time of your rules, so a popular file is read from Garage once. A bucket nginx does not know answers 404: only public buckets get through.</li>
  <li><strong>Caddy</strong> answers on the domain with its Let’s Encrypt certificate, like the rest of Johnny.</li>
</ul>

<h2 id="enable">Make a bucket public</h2>
<p>Admins only: the <em>Public</em> tab of a bucket, then <em>Make it public</em>. Users never see the tab; on the <em>Connect</em> tab they see the public address of their bucket.</p>
<?= table(['Field', 'What it does'], [
    ['Own domain', 'Optional. A domain or subdomain whose A or AAAA record points to the server: Caddy gets its certificate as soon as the DNS answers, and retries on its own. Empty: Johnny’s address only.'],
    ['Index document', '<code>index.html</code> by default: served for a folder, so <code>/docs/</code> is <code>/docs/index.html</code>. For a static website.'],
    ['Error document', '<code>404.html</code> by default: the page shown, with the status 404, for a file that is not there.'],
    ['Their look', 'Light, dark or as the visitor’s device: for the <a href="#ready-made">ready-made pages</a>.'],
    ['Cache on the server', 'How long a file read once is served from the cache: not cached, 1 minute … 1 year.'],
    ['Cache in browsers', 'The <code>Cache-Control: max-age</code> sent to browsers and CDNs; <em>Not cached</em> sends <code>no-cache</code>.'],
    ['Largest cache', 'In MB; the least used files go first when it is full.'],
]) ?>
<p>Every public bucket answers at <code>https://&lt;S3 domain&gt;/_public/&lt;bucket&gt;/</code>, its own domain or not. The default bucket and mirrors cannot be public.</p>

<h2 id="ready-made">Ready-made pages</h2>
<p>A bucket of images or downloads has no first page and no 404 page. Until you upload them, visitors get two that come with Johnny, instead of an error in XML:</p>
<ul>
  <li><strong>a first page</strong> at the address of the bucket: it says that there are files here, and that they are opened with their own link;</li>
  <li><strong>a 404 page</strong> for links to files that are not there, with the name of the file and a way back.</li>
</ul>
<p>Small and quiet, in English, with a line that moves slowly (still, for who prefers no motion), light or dark, with no name and no brand; they load nothing from other servers. Nothing is written in the bucket: upload a file with the name of the index or error document — <code>index.html</code>, <code>404.html</code>, or <code>start.html</code> if that is what you typed — and it takes over in about five seconds. The tab shows both pages, and which ones visitors get now.</p>
<p>To have a ready-made page back, delete yours and purge the cache.</p>

<h2 id="rules">Rules for some files</h2>
<p>Up to 20 rules override the two times for a folder or a kind of file. A folder wins over an extension.</p>
<?= table(['For', 'Value', 'On the server', 'In browsers', 'Why'], [
    ['Folder', '<code>assets/</code>', '1 year', '1 year', 'Bundles with a hash in their name never change.'],
    ['Extension', '<code>html</code>', '5 minutes', 'Not cached', 'Pages change; browsers ask every time.'],
    ['Folder', '<code>downloads/</code>', '1 day', '1 hour', 'Large files served many times.'],
]) ?>

<h2 id="purge">Purge</h2>
<p>After files change, <em>Purge the cache</em> empties it — all of it, or the paths you list, one per line (<code>/index.html</code>; a path ending in <code>/</code> purges everything under it). Browsers keep what they have until their own time is up: keep that time short for what changes. <a href="/docs/buckets/#empty">Emptying the bucket</a> empties the cache too.</p>

<h2 id="api">From the API</h2>
<?= code(<<<'TXT'
curl -X PUT https://panel.example.com/api/buckets/site-assets/public \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"domain":"cdn.example.com","cache_ttl":86400,"browser_ttl":3600,
       "rules":[{"match":"prefix","value":"/assets/","cache_ttl":31536000,"browser_ttl":31536000}]}'

curl -X POST https://panel.example.com/api/buckets/site-assets/public/purge \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" -d '{"paths":["/index.html"]}'
TXT, 'bash') ?>
<p>See <a href="/docs/api/#public">the API</a>: <code>GET|PUT|DELETE /api/buckets/{bucket}/public</code>, <code>POST …/public/purge</code>, <code>GET /api/public-buckets</code>.</p>

<h2 id="server">On the server</h2>
<ul>
  <li>Migration <code>014</code> installs nginx without letting it take port 80, and listens on <code>127.0.0.1:3920</code> only. Caddy keeps 80 and 443.</li>
  <li>The panel may run as root <code>johnny public status</code>, <code>apply</code> and <code>purge</code> — three exact sudoers lines; the configuration comes on standard input and is checked again by the tool. A configuration nginx or Caddy refuses is put back as it was, and the panel says why.</li>
  <li>Files: <code>/etc/nginx/conf.d/johnny-public.conf</code>, <code>/etc/caddy/johnny-public.caddy</code>, the cache in <code>/var/cache/johnny-public/</code>, the state and the ready-made pages in <code>/var/lib/johnny-public/</code>. The panel and every update rewrite them: do not edit them.</li>
</ul>
<?= callout('<p>What is public is public: anyone with a link reads the file, and search engines may find it. Keep private files in another bucket — share them one by one with <a href="/docs/buckets/#preview">share links</a> instead.</p>', 'note') ?>
<?php },
];
