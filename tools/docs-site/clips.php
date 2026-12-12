<?php

/**
 * The clips of the site: short scenes played over the real screenshots of docs/img/shots/ (assets/site.js).
 *
 * A shot: img (the screenshot), cam [scale, focus x, focus y] (the camera: 1 shows the whole width, the focus is
 * a fraction of the picture that the stage centres on), cur [x, y] (where the cursor goes, fractions of the
 * picture, or null), click (the cursor clicks), cap (the caption), ms (how long it lasts).
 *
 * Coordinates come from the screenshots of demo/screenshots.mjs (docs/img/*.jpg): when one is taken again and its
 * layout moves, check the clips that use it.
 */

return [
    'files' => [
        'title' => 'Browse and share',
        'sub' => 'Folders, uploads, previews, links',
        'shots' => [
            ['img' => 'dashboard', 'cam' => [1, .5, 0], 'cur' => [.298, .215], 'cap' => 'The dashboard: what the node stores, the disk left, the largest buckets, the latest transfers.', 'ms' => 3000],
            ['img' => 'dashboard', 'cam' => [1.9, .25, .03], 'cur' => [.233, .031], 'click' => true, 'cap' => 'Dashboard, Buckets, Access keys, Transfers: one light bar on top.', 'ms' => 2400],
            ['img' => 'buckets', 'cam' => [1.3, .35, .6], 'cur' => [.127, .583], 'cap' => 'Every bucket on the node. A mirror sits under its bucket, in brown; a public bucket wears a blue tag.', 'ms' => 3400],
            ['img' => 'buckets', 'cam' => [1.7, .3, .68], 'cur' => [.109, .679], 'click' => true, 'cap' => 'Open one: media-library.', 'ms' => 2000],
            ['img' => 'objects', 'cam' => [1.4, .7, .35], 'cur' => [.904, .315], 'cap' => 'A file browser: folders, drag and drop of whole folders, uploads in chunks with no php.ini limit.', 'ms' => 3200],
            ['img' => 'objects', 'cam' => [1.6, .3, .6], 'cur' => [.132, .657], 'click' => true, 'cap' => 'Click a file to see it.', 'ms' => 2000],
            ['img' => 'preview', 'cam' => [1.5, .82, .35], 'cur' => [.88, .3], 'cap' => 'Images, video, audio, PDF and text, with the key, size, type and ETag.', 'ms' => 3000],
            ['img' => 'preview', 'cam' => [1.7, .82, .9], 'cur' => [.761, .958], 'click' => true, 'cap' => 'Share link: a presigned URL that expires, up to seven days. Rename, move or delete beside it.', 'ms' => 3200],
        ],
    ],
    'keys' => [
        'title' => 'Hand out keys',
        'sub' => 'One scope per bucket, or on all of them',
        'shots' => [
            ['img' => 'permissions', 'cam' => [1.3, .3, .4], 'cur' => [.103, .525], 'cap' => 'A bucket’s Access keys tab: a new key for this bucket alone, or a scope for a key you have.', 'ms' => 3200],
            ['img' => 'permissions', 'cam' => [1.5, .5, .78], 'cur' => [.64, .773], 'cap' => 'Read only, read and write, write only, full control: one scope per key and bucket.', 'ms' => 3000],
            ['img' => 'keys', 'cam' => [1.25, .7, .2], 'cur' => [.909, .245], 'cap' => 'A new key: copy the secret now — the panel never shows it again.', 'ms' => 3000],
            ['img' => 'keys', 'cam' => [1.5, .4, .38], 'cur' => [.16, .334], 'click' => true, 'cap' => 'Ready to paste: Laravel, the AWS CLI, rclone, Python and Node.js.', 'ms' => 3000],
            ['img' => 'keys', 'cam' => [1.4, .35, .63], 'cur' => [.274, .633], 'click' => true, 'cap' => 'Where it works: the buckets you pick, or all of them — the ones created later too.', 'ms' => 3200],
            ['img' => 'key', 'cam' => [1.3, .6, .72], 'cur' => [.79, .722], 'cap' => 'A key’s page: each bucket with its scope, changed or revoked one by one.', 'ms' => 3000],
        ],
    ],
    'transfers' => [
        'title' => 'Move data in and out',
        'sub' => 'Imports, exports, syncs every minute',
        'shots' => [
            ['img' => 'transfers', 'cam' => [1, .5, 0], 'cur' => [.735, .102], 'cap' => 'Transfers: connections to other providers, scheduled syncs, history.', 'ms' => 3000],
            ['img' => 'sftp', 'cam' => [1.3, .5, .35], 'cur' => [.64, .237], 'click' => true, 'cap' => 'A connection: AWS S3, R2, Spaces, B2 or any S3 provider — or an SFTP server, a NAS, a storage box.', 'ms' => 3400],
            ['img' => 'connection', 'cam' => [1.35, .3, .35], 'cur' => [.115, .55], 'cap' => 'Its buckets, ready to import — several at once, each into a bucket of the same name.', 'ms' => 3000],
            ['img' => 'transfer-new', 'cam' => [1.35, .35, .25], 'cur' => [.2, .215], 'click' => true, 'cap' => 'A new transfer: in, to import into Johnny, or out, to export from it.', 'ms' => 2800],
            ['img' => 'transfer-new', 'cam' => [1.4, .35, .72], 'cur' => [.372, .747], 'click' => true, 'cap' => 'Copy or mirror, once or kept in sync.', 'ms' => 2600],
            ['img' => 'transfer-new', 'cam' => [1.6, .25, .85], 'cur' => [.2, .838], 'cap' => 'Every minute, every 15 minutes, every day — or any interval you type.', 'ms' => 2800],
            ['img' => 'transfer', 'cam' => [1.2, .5, .22], 'cur' => [.5, .21], 'cap' => 'rclone runs it on the server: progress, speed, time left and the log, live. You can close the page.', 'ms' => 3400],
            ['img' => 'sync', 'cam' => [1.2, .6, .3], 'cur' => [.922, .127], 'click' => true, 'cap' => 'A sync: run it now, pause it, change it, and its latest runs underneath.', 'ms' => 3000],
        ],
    ],
    'protect' => [
        'title' => 'Backups you can trust',
        'sub' => 'Mirrors, backup checks, alerts',
        'shots' => [
            ['img' => 'mirror', 'cam' => [1.3, .6, .22], 'cur' => [.907, .208], 'click' => true, 'cap' => 'A mirror: a second bucket, copied on a schedule, that no access key can write to or delete from.', 'ms' => 3600],
            ['img' => 'mirror', 'cam' => [1.4, .5, .29], 'cur' => [.563, .29], 'cap' => 'Files deleted or overwritten in the bucket stay in the mirror’s history.', 'ms' => 3000],
            ['img' => 'mirror', 'cam' => [1.3, .5, .57], 'cur' => [.3, .571], 'cap' => 'Rules: how often it runs, and for how many days each run is kept. A stolen key cannot reach it.', 'ms' => 3400],
            ['img' => 'backup-checks', 'cam' => [1.3, .6, .45], 'cur' => [.647, .441], 'cap' => 'Backup checks: last night’s folder is there, the dump has a size, the archive opens.', 'ms' => 3400],
            ['img' => 'backup-checks', 'cam' => [1.6, .8, .25], 'cur' => [.912, .222], 'click' => true, 'cap' => 'Add a check for any bucket, on any schedule.', 'ms' => 2400],
            ['img' => 'notifications', 'cam' => [1.3, .6, .4], 'cur' => [.603, .252], 'click' => true, 'cap' => 'Unusual activity: a burst of deletes, a bucket that loses its files, a flood of uploads.', 'ms' => 3400],
            ['img' => 'bell', 'cam' => [1.2, .5, .3], 'cur' => [.467, .258], 'cap' => 'The bell — and email, Slack, Discord, Telegram or a webhook, event by event.', 'ms' => 3200],
        ],
    ],
    'share' => [
        'title' => 'Publish and measure',
        'sub' => 'Public buckets, usage charts',
        'shots' => [
            ['img' => 'public', 'cam' => [1.4, .4, .17], 'cur' => [.325, .165], 'cap' => 'A public bucket: anyone reads its files over HTTPS, without a key. Only admins turn it on.', 'ms' => 3400],
            ['img' => 'public', 'cam' => [1.5, .35, .18], 'cur' => [.255, .179], 'cap' => 'Johnny’s address, or your own domain with its certificate from Let’s Encrypt.', 'ms' => 3000],
            ['img' => 'public', 'cam' => [1.4, .55, .21], 'cur' => [.563, .214], 'cap' => 'A cache on the server and in browsers, with rules by folder or extension…', 'ms' => 3000],
            ['img' => 'public', 'cam' => [1.5, .3, .83], 'cur' => [.09, .834], 'click' => true, 'cap' => '…and a purge: everything, or the paths you name.', 'ms' => 2600],
            ['img' => 'usage', 'cam' => [1.3, .5, .25], 'cur' => [.349, .193], 'click' => true, 'cap' => 'Every bucket has its charts: the last 24 hours, 3, 7 or 30 days.', 'ms' => 3000],
            ['img' => 'usage', 'cam' => [1.25, .5, .38], 'cur' => [.5, .4], 'cap' => 'Storage, measured every five minutes…', 'ms' => 2600],
            ['img' => 'usage', 'cam' => [1.25, .5, .65], 'cur' => [.5, .68], 'cap' => '…and the calls on the S3 API: reads, listings, writes and deletions.', 'ms' => 3000],
        ],
    ],
    'operate' => [
        'title' => 'It looks after itself',
        'sub' => 'Settings, updates, confirmations',
        'shots' => [
            ['img' => 'palette', 'cam' => [1.3, .5, .2], 'cur' => [.32, .218], 'click' => true, 'cap' => 'Jump to… (⌘K or /): any page or bucket by name.', 'ms' => 2800],
            ['img' => 'bucket-settings', 'cam' => [1.4, .4, .45], 'cur' => [.171, .603], 'cap' => 'Bucket settings, in sections: a limit in GB, any size you type, and on the number of objects…', 'ms' => 3200],
            ['img' => 'expiry', 'cam' => [1.4, .45, .45], 'cur' => [.3, .459], 'cap' => '…expiry rules that say in plain words what they will do…', 'ms' => 3000],
            ['img' => 'expiry', 'cam' => [1.4, .45, .5], 'cur' => [.12, .512], 'click' => true, 'cap' => '…with an example of how expiry works.', 'ms' => 2600],
            ['img' => 'confirm', 'cam' => [1.3, .5, .55], 'cur' => [.5, .55], 'cap' => 'What cannot be undone asks first: type the name of the bucket to delete it.', 'ms' => 3200],
            ['img' => 'updates', 'cam' => [1.3, .65, .15], 'cur' => [.913, .124], 'cap' => 'Updates: the build installed, the newest release of the channel, a check now.', 'ms' => 3000],
            ['img' => 'updates', 'cam' => [1.3, .65, .62], 'cur' => [.832, .64], 'cap' => 'Every night the server’s packages at 02:00, Johnny at 02:30 — and back to the previous build if it does not answer.', 'ms' => 3400],
            ['img' => 'objects-dark', 'cam' => [1, .5, 0], 'cur' => [.914, .033], 'click' => true, 'cap' => 'Light or dark: it follows the system, or the toggle in the bar.', 'ms' => 2800],
        ],
    ],
    'access' => [
        'title' => 'Who gets in',
        'sub' => 'Roles, single sign-on, the audit log',
        'shots' => [
            ['img' => 'login', 'cam' => [1.7, .25, .55], 'cur' => [.244, .688], 'cap' => 'The password, a passkey with no password at all — or Entra ID, Google, Okta, Keycloak, Checkin.', 'ms' => 3200],
            ['img' => 'two-factor-challenge', 'cam' => [1.8, .25, .52], 'cur' => [.244, .548], 'click' => true, 'cap' => 'After the password, the second factor: a passkey, the authenticator app, or a code by email.', 'ms' => 3200],
            ['img' => 'settings-security', 'cam' => [1.3, .45, .35], 'cur' => [.31, .36], 'cap' => 'Settings: the app, passkeys and security keys, codes by email — each one on or off.', 'ms' => 3000],
            ['img' => 'sso', 'cam' => [1.3, .5, .15], 'cur' => [.433, .199], 'cap' => 'Single sign-on: the provider, the callback to register, who may come in and with which role.', 'ms' => 3200],
            ['img' => 'users', 'cam' => [1.3, .55, .45], 'cur' => [.606, .534], 'cap' => 'Admins run the server. A user works in the buckets assigned to them, and with S3 only.', 'ms' => 3400],
            ['img' => 'audit', 'cam' => [1.25, .55, .45], 'cur' => [.603, .525], 'cap' => 'The audit log: who signed in, who tried, who changed what. Kept 365 days, deleted accounts pseudonymised.', 'ms' => 3400],
            ['img' => 'audit', 'cam' => [1.8, .8, .2], 'cur' => [.915, .211], 'click' => true, 'cap' => 'Filter it and export it as CSV.', 'ms' => 2400],
        ],
    ],
];
