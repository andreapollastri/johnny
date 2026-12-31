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
<p>A mirror is a second bucket on the same server, <code>&lt;bucket&gt;-mirror</code>, that only Johnny writes to. On the schedule of its rules, Johnny runs</p>
<?= code(<<<'TXT'
rclone sync <bucket> <bucket>-mirror/current --backup-dir <bucket>-mirror/history/<time>-keep<N>d
TXT, 'bash') ?>
<ul>
  <li><code>current/</code> is the latest copy of the bucket: new and changed files are copied, and only those.</li>
  <li>Whatever the run would delete or overwrite in <code>current/</code> is <strong>moved to <code>history/&lt;time&gt;/</code> first</strong>. A file deleted from the bucket, or overwritten with garbage, is still in the history of the run that saw it.</li>
  <li>History folders older than the days of their rule are deleted at each run.</li>
</ul>

<h2 id="turn-on">Turn it on</h2>
<p>In the <em>Mirror</em> tab of a bucket, for admins. The page draws what there will be: your bucket, when it is copied, and the mirror with its two folders. Choose the <a href="#rules">rules</a> and press <em>Turn on the mirror</em>:</p>
<ol>
  <li>Johnny creates <code>&lt;bucket&gt;-mirror</code>, next to your bucket.</li>
  <li>It copies every file, straight away and in the background. The page shows the step it is at and how many files are done; you can close it.</li>
  <li>From then on it runs by itself, and copies only what is new or changed.</li>
</ol>
<?= shot('mirror-new', 'The Mirror tab of media-library before it is on: the bucket, an arrow with the schedule, the new bucket media-library-mirror with current and history, the rules, and the four things that happen when it is turned on') ?>
<p>Your bucket is not touched, and what uses it does not notice. The name of the bucket plus <code>-mirror</code> has to fit in 63 characters, and no other bucket may have it: the page says so before you try.</p>
<p>After that the tab says when the last copy was, what it did, and when the next one is. If a run fails, or a restart cuts it short, the copy of before is still there and the next run goes on from it.</p>

<h2 id="untouchable">Nobody else writes to it</h2>
<ul>
  <li>The mirror is written by its own key, <code>johnny-mirror</code>, made by the panel, kept encrypted in its database and never shown. It reads the mirrored bucket and writes the mirror, and nothing else.</li>
  <li><strong>Every other key at most reads.</strong> Admins can attach read-only keys to a mirror; a key for all buckets gets read only there, the panel’s own key too. Write permissions are refused by the panel, the API and the CLI wrapper the panel uses.</li>
  <li>In the panel a mirror is read only: no upload, rename, delete, size limit, expiry rule, CORS or deletion of the bucket, and transfers cannot import into it. Users never see mirrors, even if one was assigned to them.</li>
  <li>The mirror is deleted only when an admin <strong>turns it off</strong> (behind <em>confirm it is you</em>) or deletes the mirrored bucket from the panel or the API: see <a href="#delete">Deleting a mirror</a>.</li>
</ul>

<h2 id="rules">Rules</h2>
<p>A rule says how often the mirror runs and how long the history of that run is kept. The default is <strong>every day at 04:00, history kept 7 days</strong>.</p>
<?= table(['How often', 'It asks', 'For example, keep the history'], [
    ['Every hour', 'The minute: at 15, it runs at 00:15, 01:15, 02:15…', '2 days'],
    ['Every 6 hours', 'The first time: from 04:00, also at 10:00, 16:00 and 22:00', '7 days'],
    ['Every 12 hours', 'The first time: from 04:00, also at 16:00', '7 days'],
    ['Every day', 'The time', '7 days'],
    ['Every week', 'The day and the time', '2 months'],
]) ?>
<p>The history is kept for days, weeks or months, from 1 day to 10 years; a month is 30 days. It is how long you have to notice that a file is gone, and to take it back.</p>
<p>Up to six rules. A run called by several rules keeps its history for the longest of them: with a daily rule for 7 days and a weekly one for 2 months, Sunday’s run is kept two months. Times are in the panel’s time zone (<code>APP_TIMEZONE</code>, UTC by default); if yours is another one, the page says what time that is where you are. Leave the backups the time to finish: a backup at 02:00 is mirrored at 04:00.</p>
<p><em>Run now</em> starts a run at once; turning the mirror on makes the first copy straight away. All of it is in the API too: <a href="/docs/api/#mirrors"><code>/api/buckets/{bucket}/mirror</code></a>.</p>

<h2 id="freeze">Frozen history</h2>
<p>A run that would delete or overwrite <strong>more than a quarter</strong> of the files of the copy (with at least 4 files), or that finds the bucket emptied, <strong>freezes the mirror</strong>: the run still moves the old files into the history, but nothing in the history expires any more, and the admins are notified (<em>A mirror froze its history after mass changes</em>). It stays frozen until an admin checks the bucket and presses <em>Unlock</em>; then the history expires again as the rules say.</p>
<p>A bucket <a href="/docs/buckets/#empty">emptied from the panel</a> does not freeze its mirror: an admin asked for it. The run moves the files into the history, where they stay for the days of the rules. Deletions made by anybody else in the meantime still count.</p>
<p>Smaller waves — 10% by default — send <em>Many files deleted or overwritten</em> without freezing. See <a href="/docs/notifications/#activity">Unusual activity</a>.</p>

<h2 id="restore">Getting files back</h2>
<p>The <em>Mirror</em> tab opens the copy as it was at the last run, and the latest runs that kept something, each with the day it expires. The mirror is a bucket like the others: browse it in the panel, download from <code>current/</code> or <code>history/&lt;time&gt;/</code>, or attach a read-only key and copy with any S3 client:</p>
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
<p>A mirror takes hardly any disk: Garage keeps equal data once, so a file and its copy share the same blocks. What takes space is what you deleted or overwrote, until its days are over. The sizes in the panel count every bucket in full, the mirror too.</p>
<p>For the same reason a mirror does not replace an off-site copy: it lives on the same disk, and on the same blocks. Keep the <a href="/docs/backups/">nightly backup</a> for that.</p>
<?php },
];
