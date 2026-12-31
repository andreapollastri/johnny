<?php

return [
    'path' => '/docs/mirrors/',
    'title' => 'Mirrored buckets',
    'nav' => 'Mirrored buckets',
    'h1' => 'Mirrored buckets',
    'description' => 'A copy of a bucket that no access key can change: the current files plus the history of what was deleted or overwritten, kept for the days you choose, frozen when a run looks like an attack.',
    'lead' => 'Your website on server A backs up to Johnny every night at 02:00. Someone breaks into server A, finds the S3 key and empties the backup bucket. With a mirror, the files are still on Johnny — in a bucket that key, or any key, cannot touch.',
    'og' => ['title' => 'A copy of the bucket no key can touch', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>

<?= clips(['protect'], ['caption' => 'The night db-backups is emptied with a stolen key, on the local demo: the alert, the frozen mirror, the dumps still in its history.']) ?>

<h2 id="how">How it works</h2>
<p>An admin turns the mirror on in the <em>Mirror</em> tab of a bucket. Johnny creates <code>&lt;bucket&gt;-mirror</code> and, on the schedule of its rules, runs</p>
<?= code(<<<'TXT'
rclone sync <bucket> <bucket>-mirror/current --backup-dir <bucket>-mirror/history/<time>-keep<N>d
TXT, 'bash') ?>
<ul>
  <li><code>current/</code> is the latest copy of the bucket: new and changed files are copied, and only those.</li>
  <li>Whatever the run would delete or overwrite in <code>current/</code> is <strong>moved to <code>history/&lt;time&gt;/</code> first</strong>. A file deleted from the bucket, or overwritten with garbage, is still in the history of the run that saw it.</li>
  <li>History folders older than the days of their rule are deleted at each run.</li>
</ul>

<h2 id="untouchable">Nobody else writes to it</h2>
<ul>
  <li>The mirror is written by its own key, <code>johnny-mirror</code>, made by the panel, kept encrypted in its database and never shown. It reads the mirrored bucket and writes the mirror, and nothing else.</li>
  <li><strong>Every other key at most reads.</strong> Admins can attach read-only keys to a mirror; a key for all buckets gets read only there, the panel’s own key too. Write permissions are refused by the panel, the API and the CLI wrapper the panel uses.</li>
  <li>In the panel a mirror is read only: no upload, rename, delete, size limit, expiry rule, CORS or deletion of the bucket, and transfers cannot import into it. Users never see mirrors, even if one was assigned to them.</li>
  <li>The mirror is deleted only when an admin <strong>turns it off</strong> (behind <em>confirm it is you</em>) or deletes the mirrored bucket from the panel or the API: see <a href="#delete">Deleting a mirror</a>.</li>
</ul>

<h2 id="rules">Rules</h2>
<p>A rule says how often the mirror runs and how long the history of that run is kept. The default is <strong>every day at 04:00, history kept 7 days</strong>.</p>
<?= table(['How often', 'At', 'Keep history'], [
    ['Every hour', 'minute :15', '2 days'],
    ['Every 6 hours · 12 hours', 'from a time', 'days'],
    ['Every day', '04:00', '7 days'],
    ['Every week', 'Sunday, 05:00', '60 days'],
]) ?>
<p>Up to six rules. A run called by several rules keeps its history for the longest of them: with a daily rule for 7 days and a weekly one for 60, Sunday’s run is kept two months. Times are in the panel’s time zone (<code>APP_TIMEZONE</code>, UTC by default). Leave the backups the time to finish: a backup at 02:00 is mirrored at 04:00.</p>
<p><em>Run now</em> starts a run at once; turning the mirror on makes the first copy straight away. All of it is in the API too: <a href="/docs/api/#mirrors"><code>/api/buckets/{bucket}/mirror</code></a>.</p>

<h2 id="freeze">Frozen history</h2>
<p>A run that would delete or overwrite <strong>more than a quarter</strong> of the files of the copy (with at least 4 files), or that finds the bucket emptied, <strong>freezes the mirror</strong>: the run still moves the old files into the history, but nothing in the history expires any more, and the admins are notified (<em>A mirror froze its history after mass changes</em>). It stays frozen until an admin checks the bucket and presses <em>Unlock</em>; then the history expires again as the rules say.</p>
<p>A bucket <a href="/docs/buckets/#empty">emptied from the panel</a> does not freeze its mirror: an admin asked for it. The run moves the files into the history, where they stay for the days of the rules. Deletions made by anybody else in the meantime still count.</p>
<p>Smaller waves — 10% by default — send <em>Many files deleted or overwritten</em> without freezing. See <a href="/docs/notifications/#activity">Unusual activity</a>.</p>

<h2 id="restore">Getting files back</h2>
<p>The mirror is a bucket: browse it in the panel, download from <code>current/</code> or <code>history/&lt;time&gt;/</code>, or attach a read-only key and copy with any S3 client:</p>
<?= code(<<<'TXT'
rclone copy johnny:site-backups-mirror/history/20261212T040000Z-keep7d/ johnny:site-backups/
TXT, 'bash') ?>
<p>A file in <code>history/&lt;time&gt;/</code> is the version that run removed from <code>current/</code>: the newest copy before a deletion is in the first history folder after it.</p>

<h2 id="delete">Deleting a mirror</h2>
<p>A mirror goes in two ways: an admin deletes its bucket, or presses <em>Turn off</em> in the <em>Mirror</em> tab. Both ask to type a name, and say so when the mirror is <a href="#freeze">frozen</a>: what it holds may be the only copy left.</p>
<ul>
  <li><strong>An empty mirror goes at once.</strong> One with files is emptied first — the copy, the history, the unfinished uploads — and then its bucket is deleted. It is an <a href="/docs/buckets/#operations">operation in the background</a>, with its progress on every page and a notification at the end; it goes on after a restart.</li>
  <li><strong>A run under way stops by itself</strong> within seconds, and no other starts.</li>
  <li><strong>Stop</strong> keeps what is not deleted yet, to be read or downloaded: the mirror copies nothing any more, and nothing deletes it until you press <em>Try again</em>. The same when it fails, with the reason.</li>
  <li>The deletions were asked for: they send no <a href="/docs/notifications/#activity">alert on unusual activity</a>.</li>
  <li><strong>A bucket deleted from somewhere else keeps its mirror</strong> — with an S3 client, or on the command line of the server: a stolen key must not take the copy away. The page of the mirror says that its bucket is gone, and lets an admin delete it.</li>
</ul>

<h2 id="space">Space</h2>
<p>A mirror has no size limit and takes the size of the bucket, plus the changes kept in history. A mirror does not replace an off-site copy — it lives on the same disk: keep the <a href="/docs/backups/">nightly backup</a> for that.</p>
<?php },
];
