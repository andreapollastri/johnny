<?php

return [
    'path' => '/docs/notifications/',
    'title' => 'Notifications',
    'nav' => 'Notifications',
    'h1' => 'Notifications',
    'description' => 'What Johnny tells you and where: the bell of the panel, email, webhooks signed with HMAC, Slack, Discord and Telegram; failed backups and checks, full disks, quotas, updates, sign-ins and unusual activity.',
    'lead' => 'Johnny tells you when something needs you — a backup that failed, a disk almost full, a bucket emptied in minutes — in the bell of the panel and, if you add them, by email, webhook, Slack, Discord or Telegram. Each channel picks its events.',
    'og' => ['title' => 'Told when it matters, where you look', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="events">Events</h2>
<?= table(['Group', 'Event', 'In the bell by default'], [
    ['Errors', 'The nightly backup failed', 'Yes'],
    ['', 'A transfer failed · a scheduled sync failed (once an hour at most)', 'Yes'],
    ['Transfers', 'A transfer started · finished (with the number of errors, if any) · was cancelled — one-off transfers; syncs only say when they fail', 'Yes'],
    ['', 'An update failed', 'Yes'],
    ['', 'A <a href="/docs/backup-checks/">backup check</a> did not pass', 'Yes'],
    ['', 'A <a href="/docs/mirrors/">mirror</a> run failed', 'Yes'],
    ['', 'An operation on files failed: emptying, deleting, a mirror, a ZIP', 'Yes'],
    ['Operations on files', 'A bucket is being emptied from the panel · was emptied, or the operation was stopped', 'Yes'],
    ['', 'A folder was deleted, a ZIP is ready or was extracted — in the bell, only for the person who asked', 'Yes'],
    ['Space and quotas', 'The disk is almost full (90%)', 'Yes'],
    ['', 'A bucket is near its size limit (90%)', 'Yes'],
    ['Updates', 'A new version is available · Johnny was updated', 'Yes'],
    ['Sign-ins and security', 'A user was added', 'Yes'],
    ['', 'An access key was created · an admin signed in', 'No'],
    ['', 'Too many failed sign-ins', 'Yes'],
    ['', 'Many files deleted or overwritten (<a href="#activity">unusual activity</a>)', 'Yes'],
    ['', 'A mirror froze its history after mass changes', 'Yes'],
]) ?>
<p>A condition that stays true — a full disk, a bucket at its limit, a check that keeps failing — is said once, and again only after it was over or a day later. The checks run every ten minutes (disk, size limits, updates, the nightly backup), every five (unusual activity) and on their own schedules (backup checks, mirrors).</p>

<p><em>Settings → Notifications</em> has three tabs: <em>Channels</em>, <em>In the panel</em> (the events of the bell) and <em>Unusual activity</em> (its thresholds).</p>

<h2 id="bell">The bell</h2>
<p>The bell in the bar counts what you have not read; the list opens at <em>Notifications</em>, with each entry linking to what it is about. Admins get the events picked in <em>Settings → Notifications → In the panel</em>; users get the size-limit warnings of their own buckets, and hear when one is emptied.</p>

<h2 id="channels">Channels</h2>
<p><em>Settings → Notifications</em>, <em>Add a channel</em>: give it a name, the type, where it goes and the events it wants. <em>Send a test</em> checks it at once; a channel whose last message failed says why.</p>
<?= table(['Type', 'What it needs', 'What it sends'], [
    ['Email', 'One or more addresses', 'A plain message, through the <a href="/docs/email/">mail settings of the panel</a>.'],
    ['Webhook', 'An <code>https://</code> (or <code>http://</code>) URL and, if you want, a secret', 'A JSON <code>POST</code>: <code>event</code>, <code>level</code>, <code>title</code>, <code>body</code>, <code>url</code>, <code>bucket</code>, <code>context</code>, <code>app</code>, <code>panel</code>, <code>sent_at</code>.'],
    ['Slack', 'An incoming-webhook URL', 'The title and the text.'],
    ['Discord', 'A channel webhook URL', 'The title and the text, without mentions.'],
    ['Telegram', 'A bot token and a chat id', 'The title and the text, by the bot.'],
]) ?>
<p>The secrets of the channels (URLs with tokens, bot tokens, webhook secrets) are stored encrypted with <code>APP_KEY</code>.</p>

<h3 id="webhook">Checking a webhook</h3>
<p>Each request carries <code>X-Johnny-Event</code>, <code>X-Johnny-Timestamp</code> and, with a secret, <code>X-Johnny-Signature: sha256=…</code>: the HMAC-SHA256, with the secret, of the timestamp, a dot and the body. Refuse a request whose signature does not match, or whose timestamp is old.</p>
<?= code(<<<'TXT'
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
if (! hash_equals($expected, $signature) || abs(time() - (int) $timestamp) > 300) {
    abort(401);
}
TXT, 'php') ?>

<h2 id="activity">Unusual activity</h2>
<p>What a stolen key or a script gone wrong looks like. Every five minutes Johnny counts the files and the size of each bucket and, from Garage’s metrics, the delete and write calls on the S3 API; it sends <em>Many files deleted or overwritten</em> when, over the last hour:</p>
<ul>
  <li>a bucket loses <strong>20%</strong> of its files (and at least 50), or 20% of its size (and at least 100 MB);</li>
  <li>there are <strong>1,000 delete calls</strong>, or 10,000 uploads and copies, across all buckets;</li>
  <li>a <a href="/docs/mirrors/">mirror</a> run finds <strong>10%</strong> of its copy deleted or overwritten since the last one (from 25% the mirror also freezes its history).</li>
</ul>
<p><a href="/docs/buckets/#empty">Emptying a bucket from the panel</a> is not unusual: an admin asked for it, typing the name. Its deletions are left out of these counts, for that bucket and that time only, and it sends its own two notifications.</p>
<p>Each number is in <em>Settings → Notifications → Unusual activity</em>. The calls need Garage’s metrics token in <code>panel/.env</code> (<code>GARAGE_METRICS_TOKEN</code>), which the 2.3 update writes from <code>/etc/johnny/garage.toml</code>; without it, the drops in the buckets are still watched.</p>
<?php },
];
