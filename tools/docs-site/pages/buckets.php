<?php

return [
    'path' => '/docs/buckets/',
    'title' => 'Buckets and files',
    'nav' => 'Buckets and files',
    'h1' => 'Buckets, and the files in them',
    'description' => 'Create and delete buckets in the Johnny panel; browse, upload, preview, share, rename and delete files; set quotas, expiry rules and CORS.',
    'lead' => 'A bucket is a separate space for files, with its own keys and its own rules. In the panel each bucket has four tabs: <em>Objects</em>, <em>Access keys</em>, <em>Settings</em> and <em>Connect</em>.',
    'og' => ['title' => 'Buckets, and the files in them', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['files'], ['caption' => 'From the dashboard to a file and a link that expires.']) ?>

<h2 id="create">Create a bucket</h2>
<?= shot('buckets', 'The Buckets page: a form to create a bucket, and the list of eight buckets with Settings and Delete; default is marked protected') ?>
<p>Type a name and <em>Create bucket</em>. Names are lowercase letters, digits, dots and dashes, starting with a letter or a digit; Garage cannot rename a bucket later, so pick one you will keep. A new bucket is part of the <a href="/docs/backups/">nightly backup</a> from the next night, and every <a href="/docs/access-keys/#all-buckets">key for all buckets</a> gets its scope on it at once.</p>
<p><em>Import from another provider</em> opens <a href="/docs/transfers/">Transfers</a> to bring a bucket in from another S3 provider or an SFTP server.</p>
<p>The <code>default</code> bucket, created by the installer, is protected: it cannot be deleted from the panel or the API.</p>

<h2 id="objects">Objects: the file browser</h2>
<?= shot('objects', 'The Objects tab of media-library in the folder photos/2026: a filter, New folder and Upload, then folders 09 and 10 and six files with size, date and Download') ?>
<ul>
  <li><strong>Folders</strong> — S3 has none, only names with slashes; the browser shows them as folders, with a path you can click back through. <em>New folder</em> creates an empty one.</li>
  <li><strong>Upload</strong> — the button, or drag and drop of files and whole folders onto the list. The browser sends each file in chunks smaller than PHP’s own limits (8 MB at most), so uploads work on a stock <code>php.ini</code> and a file is limited only by the disk. Pieces of uploads that never finish are removed after a day.</li>
  <li><strong>Filter</strong> — <em>Names starting with…</em> narrows the folder to the names with that prefix.</li>
  <li><strong>Select</strong> several files to delete them at once.</li>
</ul>

<h3 id="preview">Preview, share, rename</h3>
<?= shot('preview', 'The preview of cover.jpg: the image, then Key, Size, Last modified, Content type, ETag and S3 URI with Copy; Download, Share link, Rename or move and Delete at the bottom') ?>
<p>Click a file to open it beside the list: images, video, audio, PDF and text are shown, with the key, size, date, content type, ETag and S3 URI. Below:</p>
<ul>
  <li><strong>Download</strong> the file.</li>
  <li><strong>Share link</strong> — a presigned URL that works for 1 hour, 1 day, 3 days or 7 days: anyone with it can download this one file, without a key, until it expires. The panel signs it with its own key and stores nothing, so a link cannot be revoked before it expires.</li>
  <li><strong>Rename or move</strong> — to another name or folder in the same bucket.</li>
  <li><strong>Delete</strong> — there is no versioning in Garage: a deleted file is gone, except in last night’s <a href="/docs/backups/">backup</a>.</li>
</ul>

<h2 id="settings">Settings: quotas, expiry, CORS</h2>
<?= shot('bucket-settings', 'The Settings tab of media-library: usage 510.98 MB of a 614.40 MB quota and 35 of 1,000 objects; expiry after 90 days in tmp/ and cleanup of unfinished uploads after 7 days; CORS for two origins with GET, HEAD and PUT; Delete this bucket') ?>
<h3 id="quotas">Quotas</h3>
<p>A ceiling for the bucket: a largest size (in MB, GB or TB) and a largest number of objects. Garage refuses the uploads that would go over it. Leave a field empty for no limit. The bars show how much of each is used.</p>
<h3 id="expiry">Expiry rules</h3>
<p>Let Garage delete old objects on its own — logs, exports, temporary files:</p>
<ul>
  <li><strong>Delete objects after</strong> a number of days, in the whole bucket or <strong>only in one folder</strong> (a prefix such as <code>tmp/</code>).</li>
  <li><strong>Clean up unfinished uploads</strong> after a number of days. A large upload goes up in parts; one that never finishes leaves its parts behind, using disk without showing up as a file.</li>
</ul>
<p>Rules are applied once a day, so an object can outlive its limit by a few hours.</p>
<h3 id="cors">Browser access (CORS)</h3>
<p>Needed only when a web page talks to the bucket straight from the browser — for example an upload with a presigned URL. Server-side clients ignore it. List the websites allowed, one origin per line without a path (<code>*</code> allows any), and tick the methods: <code>GET</code>, <code>HEAD</code>, <code>PUT</code>, <code>POST</code>, <code>DELETE</code>. An empty list removes the rule.</p>

<h3 id="delete">Delete a bucket</h3>
<p>A bucket can be deleted once it is empty. Its keys keep existing; they only lose this bucket.</p>

<h2 id="tabs">The other tabs</h2>
<?= cards([
    ['/docs/access-keys/#from-a-bucket', 'Access keys', 'A new key that works on this bucket alone, or a scope here for a key you already have.', 'key'],
    ['/docs/connect/', 'Connect', 'The endpoint, the region and ready-to-paste configuration for Laravel, the AWS CLI, rclone, Python and Node.js.', 'code'],
]) ?>

<h2 id="elsewhere">The same, without the panel</h2>
<p>Buckets and their settings are in <a href="/docs/api/#buckets">the API</a> (<code>/api/buckets</code>, <code>…/quotas</code>, <code>…/lifecycle</code>, <code>…/cors</code>) and in <a href="/docs/cli/#buckets">the CLI</a>. Objects are read and written with the S3 API itself, using an access key.</p>
<?php },
];
