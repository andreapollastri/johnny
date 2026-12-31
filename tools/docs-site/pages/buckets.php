<?php

return [
    'path' => '/docs/buckets/',
    'title' => 'Buckets and files',
    'nav' => 'Buckets and files',
    'h1' => 'Buckets, and the files in them',
    'description' => 'Create and delete buckets in the Johnny panel; browse, upload, preview, share, rename and delete files; set quotas, expiry rules and CORS.',
    'lead' => 'A bucket is a separate space for files, with its own keys and its own rules. In the panel each bucket has its tabs: <em>Objects</em>, <em>Usage</em>, <em>Access keys</em> and <em>Connect</em>, for admins also <em>Public</em> and <em>Mirror</em>, and <em>Settings</em> last.',
    'og' => ['title' => 'Buckets, and the files in them', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['files'], ['caption' => 'From the dashboard to a photo, its preview, and a link that expires.']) ?>

<h2 id="create">Create a bucket</h2>
<?= shot('buckets', 'The Buckets page: a form to create a bucket, and the list of eight buckets with Settings and Delete; default is marked protected') ?>
<p>Type a name and <em>Create bucket</em>. Names are lowercase letters, digits, dots and dashes, starting with a letter or a digit; Garage cannot rename a bucket later, so pick one you will keep. A new bucket is part of the <a href="/docs/backups/">nightly backup</a> from the next night, and every <a href="/docs/access-keys/#all-buckets">key for all buckets</a> gets its scope on it at once.</p>
<p><em>Import from another provider</em> opens <a href="/docs/transfers/">Transfers</a> to bring a bucket in from another S3 provider or an SFTP server.</p>
<p>The <code>default</code> bucket, created by the installer for the apps of the server, is protected: it cannot be deleted, made public or assigned to a user. It is hidden from the list and the dashboard unless an admin shows it in <em>Settings → Buckets</em>; it still counts in the totals.</p>
<p>A <a href="/docs/mirrors/">mirror</a> is listed under the bucket it copies, smaller, with a brown <em>mirror</em> tag; a <a href="/docs/public-buckets/">public</a> bucket has a blue <em>public</em> tag.</p>

<h2 id="usage">Usage: size and calls over time</h2>
<p>The <em>Usage</em> tab, for everyone who has the bucket: the size and the number of objects, measured every five minutes, and the calls on the S3 API — reads, listings, writes and deletions — over the last 24 hours, 3, 7 or 30 days. Hover a bar for its numbers. Tiles on top give the size now, the objects, the calls and the traffic of the period.</p>
<ul>
  <li>The calls are the signed requests through the S3 domain, counted from Caddy’s access log (<code>/var/log/caddy/johnny-s3-access.log</code>, written since the 2.4 update). Each part of a large upload is a call.</li>
  <li>Points every five minutes are kept 3 days, hourly ones 30 days. The same series is in the API: <code>GET /api/buckets/{bucket}/usage?range=7d</code>.</li>
</ul>

<h2 id="objects">Objects: the file browser</h2>
<?= shot('objects', 'The Objects tab of media-library in the folder photos/2026: a filter, New folder and Upload, then folders 09 and 10 and six files with size, date and Download') ?>
<ul>
  <li><strong>Download ZIP</strong> prepares a ZIP of the open folder, with nested files and empty folders across all pages, <a href="#operations">in the background</a>. The ZIP starts at the current level. To download the whole bucket, go to the root and clear the name filter. A filter includes matching files and everything below matching folders. With files or folders selected, the ZIP holds those.</li>
  <li><strong>Folders</strong> — S3 has none, only names with slashes; the browser shows them as folders, with a path you can click back through. <em>New folder</em> creates an empty one.</li>
  <li><strong>Upload</strong> — the button, or drag and drop of files and whole folders onto the list. The browser sends each file in chunks smaller than PHP’s own limits (8 MB at most), so uploads work on a stock <code>php.ini</code> and a file is limited only by the disk. Pieces of uploads that never finish are removed after a day.</li>
  <li><strong>Extract ZIP</strong> — choose one or more ZIP files to unpack into the current folder. Johnny keeps the folder structure and overwrites objects with matching paths. It leaves other files alone and discards the archive. It works <a href="#operations">in the background</a> once the ZIP is uploaded. Each ZIP can contain up to 100,000 entries and 50 GB of uncompressed data (<a href="/docs/configuration/#panel-env">both can be changed</a>). Password-protected archives are unsupported. If it stops partway through, objects already written stay in the bucket. Use <strong>Upload</strong> to store the ZIP itself.</li>
  <li><strong>Filter</strong> — <em>Names starting with…</em> narrows the folder to the names with that prefix.</li>
  <li><strong>Select</strong> several files and folders to delete them, or download them in a ZIP, at once. Deleting a folder deletes everything in it.</li>
</ul>

<h3 id="operations">Operations in the background</h3>
<p>Emptying a bucket, deleting folders, deleting a <a href="/docs/mirrors/#delete">mirror</a>, preparing a ZIP and extracting one can take minutes or hours. They run on the server: close the page, or go on working in another.</p>
<ul>
  <li><strong>Their state is on every page</strong>, in a box at the bottom: how far they are, how fast, how much is left, and <em>Stop</em>. The <strong>Operations</strong> page lists those of the last 30 days, with how each one ended. Admins see everybody’s, users their own.</li>
  <li><strong>A ZIP downloads by itself</strong> when it is ready, if a page of the panel is open; otherwise it waits in <em>Operations</em> for 24 hours. While it is prepared, 2 GB of the disk are always left free.</li>
  <li><strong>Interrupted is not lost.</strong> When the server restarts, or Johnny is updated, an operation goes on from where it was. When Garage does not answer it is tried again; if it cannot end, it says why.</li>
  <li><strong>You are told</strong> in the bell when yours has ended, or why it failed: see <a href="/docs/notifications/#events">Events</a>.</li>
</ul>
<p>Two workers run them, kept alive by supervisor: see <a href="/docs/how-it-works/#pieces">How it works</a>.</p>

<h3 id="preview">Preview, share, rename</h3>
<?= shot('preview', 'The preview of cover.jpg: the image, then Key, Size, Last modified, Content type, ETag and S3 URI with Copy; Download, Share link, Rename or move and Delete at the bottom') ?>
<p>Click a file to open it beside the list: images, video, audio, PDF and text are shown, with the key, size, date, content type, ETag and S3 URI. Below:</p>
<ul>
  <li><strong>Download</strong> the file.</li>
  <li><strong>Share link</strong> — a presigned URL that works for 1 hour, 1 day, 3 days or 7 days: anyone with it can download this one file, without a key, until it expires. The panel signs it with its own key and stores nothing, so a link cannot be revoked before it expires.</li>
  <li><strong>Rename or move</strong> — to another name or folder in the same bucket.</li>
  <li><strong>Delete</strong> — there is no versioning in Garage: a deleted file is gone, except in last night’s <a href="/docs/backups/">backup</a> or the bucket’s <a href="/docs/mirrors/">mirror</a>.</li>
  <li><strong>Decrypt and download</strong> — for encrypted files (<code>.enc</code>, <code>.gpg</code>, <code>.age</code>, <code>.zip</code>, <code>.7z</code>…), see below.</li>
</ul>

<h3 id="decrypt">Encrypted files</h3>
<p>Backups are often encrypted before they leave the server. <em>Decrypt and download</em> opens one in the panel: type the password once, Johnny downloads the file to the server, opens it, and gives you the result to download.</p>
<?= table(['Encrypted with', 'Files', 'Notes'], [
    ['OpenSSL', '<code>.enc</code> (starts with <code>Salted__</code>), in binary or base64', '<code>openssl enc -aes-256-cbc -pbkdf2</code> and the older kinds without <code>-pbkdf2</code> (SHA-256, or MD5 before OpenSSL 1.1): <em>Try them all</em> finds which. Another cipher, or <code>-iter</code>, can be picked.'],
    ['GPG', '<code>.gpg</code>, <code>.pgp</code>, <code>.asc</code>', 'With a passphrase (<code>gpg --symmetric</code>). A file encrypted for a key needs that private key: not here.'],
    ['age', '<code>.age</code>, armored or not', 'With a passphrase (<code>age -p</code>).'],
    ['ZIP', '<code>.zip</code>', 'ZipCrypto or AES. One file comes out as itself; several come out in a new ZIP without a password.'],
    ['7z', '<code>.7z</code>', 'With or without encrypted names (<code>-mhe</code>).'],
]) ?>
<ul>
  <li><strong>The password is never stored.</strong> It is used in memory by a run that starts after the page answers, handed to <code>openssl</code>, <code>gpg</code> and <code>7z</code> on their standard input — never on a command line, where other processes could read it — and forgotten when the run ends. It is not queued, logged or written to the audit log (which records that a file was decrypted, by whom).</li>
  <li><strong>The decrypted copy waits an hour</strong> on the server, for the person who asked only, then it is deleted; <em>Delete the copy now</em> does it at once. A wrong password keeps nothing.</li>
  <li>Users can decrypt the files of their buckets, admins any file, mirrors included. Files up to 20 GB, when the disk has room for twice the file.</li>
</ul>

<h2 id="settings">Settings: limits, expiry, CORS, danger zone</h2>
<p>One section at a time: <em>Usage and limits</em>, <em>Expiry</em>, <em>Browser access (CORS)</em> and, for admins, the <em>Danger zone</em>, where the bucket is deleted — after typing its name.
<?= shot('bucket-settings', 'The Settings tab of media-library: usage 510.98 MB of a 614.40 MB quota and 35 of 1,000 objects; expiry after 90 days in tmp/ and cleanup of unfinished uploads after 7 days; CORS for two origins with GET, HEAD and PUT; Delete this bucket') ?>
<h3 id="quotas">Quotas</h3>
<p>A ceiling for the bucket, set by admins: a largest size in GB — typed freely, 0,75 or 150 or 2000, in steps of 0.25 GB — and a largest number of objects. Garage refuses the uploads that would go over it. Leave a field empty for no limit. The bars show how much of each is used, and a <a href="/docs/notifications/">notification</a> goes out at 90%.</p>
<h3 id="expiry">Expiry rules</h3>
<p>Let Garage delete old objects on its own — logs, exports, temporary files:</p>
<ul>
  <li><strong>Delete objects after</strong> a number of days, in the whole bucket or <strong>only in one folder</strong> (a prefix such as <code>tmp/</code>).</li>
  <li><strong>Clean up unfinished uploads</strong> after a number of days. A large upload goes up in parts; one that never finishes leaves its parts behind, using disk without showing up as a file.</li>
</ul>
<p>The page says in words what the rule does now — <em>objects in backups/ are deleted 14 days after they were last written</em> — and <em>How expiry works</em> explains it:</p>
<ul>
  <li>The age of an object counts from the last time it was written: overwriting starts the clock again, reading does not.</li>
  <li>Garage applies the rules once a day, so an object can outlive its limit by up to a day.</li>
  <li>Deleted means gone: Garage keeps no versions. The nightly backup and the <a href="/docs/mirrors/">mirror</a> keep them; a deletion by expiry lands in the mirror’s history like any other.</li>
  <li>Many objects expiring together can send <em>Many files deleted</em> among the <a href="/docs/notifications/#activity">alerts on unusual activity</a>: expected.</li>
</ul>
<p>Example: a server uploads <code>backups/2026-12-12.tar.gz</code> every night; <em>Delete objects after 14 days</em> in <code>backups/</code> keeps two weeks, and the bucket stops growing.</p>
<h3 id="cors">Browser access (CORS)</h3>
<p>Needed only when a web page talks to the bucket straight from the browser — for example an upload with a presigned URL. Server-side clients ignore it. List the websites allowed, one origin per line without a path (<code>*</code> allows any), and tick the methods: <code>GET</code>, <code>HEAD</code>, <code>PUT</code>, <code>POST</code>, <code>DELETE</code>. An empty list removes the rule.</p>

<h3 id="empty">Empty a bucket</h3>
<p>Pause uploads and syncs first. In <em>Settings → Danger zone</em>, admins can choose <em>Empty bucket</em> and type the bucket name to confirm. This permanently deletes all files, folders and unfinished uploads, <a href="#operations">in the background</a>. The bucket, its access keys and its settings stay in place. The protected <code>default</code> bucket and mirrors cannot be emptied.</p>
<ul>
  <li><strong>Two notifications</strong>, to the admins and the users of the bucket: when it starts, with who asked, and when it ends.</li>
  <li><strong>It is not an alarm.</strong> The deletions were asked for, so they send no <a href="/docs/notifications/#activity">alert on unusual activity</a> and do not <a href="/docs/mirrors/#freeze">freeze the mirror</a>, which moves the files into its history as always. Everything else that deletes many files still does.</li>
  <li><strong>What is uploaded in the meantime stays</strong>, and the notification says how much.</li>
  <li><strong>Stop</strong> keeps what is not deleted yet. Completed deletions cannot be undone.</li>
</ul>
<h3 id="delete">Delete a bucket</h3>
<p>Admins can delete a bucket once it is empty, from the <em>Danger zone</em>, typing its name to confirm. Its keys keep existing; they only lose this bucket. A <a href="/docs/public-buckets/">public</a> bucket stops answering.</p>
<p>Its <a href="/docs/mirrors/#delete">mirror</a> goes with it, copy and history. A mirror with files in it is emptied first, <a href="#operations">in the background</a>: the bucket is gone at once, the mirror when the operation ends.</p>

<h2 id="tabs">The other tabs</h2>
<?= cards([
    ['/docs/access-keys/#from-a-bucket', 'Access keys', 'A new key that works on this bucket alone, or a scope here for a key you already have.', 'key'],
    ['/docs/public-buckets/', 'Public', 'For admins: anyone reads the bucket over HTTPS, on its own domain, through a cache with rules and a purge.', 'globe'],
    ['/docs/mirrors/', 'Mirror', 'For admins: a copy of the bucket with the history of what was deleted or overwritten, that no key can change.', 'shield'],
    ['/docs/connect/', 'Connect', 'The endpoint, the region and ready-to-paste configuration for Laravel, the AWS CLI, rclone, Python and Node.js.', 'code'],
]) ?>

<h2 id="elsewhere">The same, without the panel</h2>
<p>Buckets and their settings are in <a href="/docs/api/#buckets">the API</a> (<code>/api/buckets</code>, <code>…/quotas</code>, <code>…/lifecycle</code>, <code>…/cors</code>) and in <a href="/docs/cli/#buckets">the CLI</a>. Objects are read and written with the S3 API itself, using an access key.</p>
<?php },
];
