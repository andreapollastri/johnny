<?php

return [
    'path' => '/docs/backup-checks/',
    'title' => 'Backup checks',
    'nav' => 'Backup checks',
    'h1' => 'Backup checks',
    'description' => 'Check on a schedule that the backups other servers send to Johnny are there: a folder named after the date, enough files, big enough, recent, and archives that open. Notified when not.',
    'lead' => 'A backup that silently stopped arriving is found out the day it is needed. Tell Johnny what should be in a bucket — last night’s folder, a dump of some size, a zip that opens — and it looks on a schedule and notifies you when it is not right.',
    'og' => ['title' => 'Is last night’s backup there, and does it open?', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="add">Add a check</h2>
<p><em>Settings → Backup checks</em>, then <em>Add a check</em> (admins). A check is a bucket, a path, conditions and a schedule:</p>
<?= table(['Field', 'What it does'], [
    ['Path', 'One file (<code>db/dump.sql.gz</code>), a folder ending in <code>/</code> (all the files inside count), or names with <code>*</code> and <code>?</code> (the newest match is checked; <code>**</code> crosses folders).'],
    ['The date in the path', 'The day of the check, the day before (a backup made before midnight), or a week before.'],
    ['At least this size', 'Of the file, or of all the files of the folder or match.'],
    ['At least this many files', 'In the folder or match.'],
    ['The newest file at most this old', 'In hours, days or weeks: 26 hours for a backup of every night.'],
    ['The newest archive opens', 'Download it to a temporary file, read it to the end, delete it.'],
    ['When', 'Every hour, at a minute; every 6 or 12 hours, starting at a time; every day, at a time; every week, on a day. The form says at what times that is.'],
]) ?>
<p>A path alone checks that it exists. <em>Run now</em> runs a check at once.</p>

<h2 id="dates">Dates in the path</h2>
<?= table(['Variable', 'Becomes', 'Example for 7 March 2026'], [
    ['<code>{yyyy}</code>', 'year', '<code>2026</code>'],
    ['<code>{yy}</code>', 'year, two digits', '<code>26</code>'],
    ['<code>{mm}</code>', 'month', '<code>03</code>'],
    ['<code>{dd}</code>', 'day', '<code>07</code>'],
    ['<code>{hh}</code>', 'hour', '<code>02</code>'],
    ['<code>{date}</code>', 'year-month-day', '<code>2026-03-07</code>'],
    ['<code>{ymd}</code>', 'yearmonthday', '<code>20260307</code>'],
]) ?>
<p><code>&lt;dd&gt;-&lt;mm&gt;-&lt;yyyy&gt;</code> works as well as <code>{dd}-{mm}-{yyyy}</code>, and the Italian <code>aaaa</code>, <code>aa</code> and <code>gg</code> too. Examples:</p>
<?= code(<<<'TXT'
sites/{dd}-{mm}-{yyyy}/          a folder for each night, with at least 2 files and 100 MB
db/{date}*.sql.gz                today's dump, whatever the time in its name
weekly/site-{ymd}.zip            this file, and it opens
TXT, 'text') ?>

<h2 id="archives">Archives that open</h2>
<p>zip (every entry read and its checksum compared), tar, tar.gz / tgz, tar.bz2, tar.xz, tar.zst, gz, bz2, xz, zst and 7z. A zip with encrypted entries passes when its structure is sound — the password is not asked. The archive is downloaded to the panel’s disk and deleted right after; archives above 50 GB, or larger than the free space, are not tested and the check says so.</p>

<h2 id="results">Results and notifications</h2>
<p>The list shows each check, its last result in words (<em>sites/11-12-2026/: 2 files, 480 MB</em>, or <em>1 file, at least 2 expected</em>) and the next run. A failing check sends <em>A backup check did not pass</em> through the <a href="/docs/notifications/">notifications</a> — once a day while it keeps failing — and says so again when it passes.</p>
<?= callout('<p>Pair a check with a <a href="/docs/mirrors/">mirror</a> on the same bucket: the check tells you the backups stopped, the mirror keeps the ones that were there.</p>', 'tip') ?>
<?php },
];
