<?php

/**
 * The clips of the site: short scenes played over the real screenshots of docs/img/shots/ (assets/site.js).
 *
 * A shot: img (the screenshot), cam [scale, focus x, focus y] (the camera: 1 shows the whole width, the focus is
 * a fraction of the picture that the stage centres on), cur [x, y] (where the cursor goes, fractions of the
 * picture, or null), click (the cursor clicks), cap (the caption), ms (how long it lasts).
 *
 * Each clip tells one story, and each shot frames what its caption talks about, with the cursor on the thing it
 * names: a reader who only watches should learn something true about Johnny from every frame.
 *
 * Coordinates come from the screenshots of demo/screenshots.mjs (docs/img/*.jpg): when one is taken again and its
 * layout moves, check the clips that use it (python3 tools/videos/clipsheet.py draws every shot as the player does).
 */

return [
    'files' => [
        'title' => 'Find a file, share it',
        'sub' => 'Buckets, previews, links that expire',
        'shots' => [
            ['img' => 'dashboard', 'cam' => [1.15, .45, .28], 'cur' => [.3, .27], 'cap' => 'The dashboard: what this server stores, the disk left, the largest buckets.', 'ms' => 3200],
            ['img' => 'buckets', 'cam' => [1.35, .35, .66], 'cur' => [.12, .725], 'click' => true, 'cap' => 'Every bucket in one list. Open media-library.', 'ms' => 2600],
            ['img' => 'photos', 'cam' => [1.45, .35, .45], 'cur' => [.14, .495], 'click' => true, 'cap' => 'A real file browser: folders, drag and drop, uploads of any size. Click a photo…', 'ms' => 3200],
            ['img' => 'preview', 'cam' => [1.55, .8, .38], 'cur' => [.81, .29], 'cap' => '…and see it: the preview, its key, size, type and ETag.', 'ms' => 3000],
            ['img' => 'share', 'cam' => [1.55, .5, .5], 'cur' => [.6, .475], 'cap' => 'Share link: choose how long it works — up to seven days.', 'ms' => 2800],
            ['img' => 'share', 'cam' => [1.75, .5, .6], 'cur' => [.63, .675], 'click' => true, 'cap' => 'Anyone with the link downloads that one file until it expires — nothing else in the bucket.', 'ms' => 3400],
        ],
    ],
    'keys' => [
        'title' => 'A key for every app',
        'sub' => 'Scoped, shown once, ready to paste',
        'shots' => [
            ['img' => 'permissions', 'cam' => [1.45, .3, .37], 'cur' => [.1, .51], 'click' => true, 'cap' => 'From a bucket: a new key that works on website-assets and nowhere else.', 'ms' => 3200],
            ['img' => 'keys', 'cam' => [1.3, .42, .2], 'cur' => [.45, .205], 'cap' => 'The secret, shown once: copy it now — Johnny never shows it again.', 'ms' => 3000],
            ['img' => 'keys', 'cam' => [1.5, .35, .31], 'cur' => [.16, .3], 'cap' => 'With the lines to paste: Laravel’s .env, the AWS CLI, rclone, Python, Node.js.', 'ms' => 3200],
            ['img' => 'keys', 'cam' => [1.4, .38, .87], 'cur' => [.6, .873], 'cap' => 'Or one key for every bucket — read only here — including the buckets created later.', 'ms' => 3200],
            ['img' => 'key', 'cam' => [1.25, .42, .62], 'cur' => [.75, .63], 'cap' => 'A key’s page: each bucket with its scope — read, read and write, write only, full control.', 'ms' => 3400],
            ['img' => 'key', 'cam' => [1.25, .42, .76], 'cur' => [.58, .79], 'click' => true, 'cap' => 'Add a bucket or revoke one, without touching the app’s other buckets.', 'ms' => 2800],
        ],
    ],
    'transfers' => [
        'title' => 'Bring a client home',
        'sub' => 'Imports, live progress, syncs',
        'shots' => [
            ['img' => 'transfers', 'cam' => [1.2, .45, .2], 'cur' => [.13, .3], 'cap' => 'Connections to the providers you leave or keep: DigitalOcean, R2, AWS, an office NAS.', 'ms' => 3400],
            ['img' => 'transfer-new', 'cam' => [1.4, .38, .22], 'cur' => [.2, .21], 'click' => true, 'cap' => 'A new transfer: in from Spaces production…', 'ms' => 2600],
            ['img' => 'transfer-new', 'cam' => [1.4, .38, .38], 'cur' => [.18, .388], 'cap' => '…the bucket cernusco-media into media-library…', 'ms' => 2600],
            ['img' => 'transfer-new', 'cam' => [1.4, .4, .73], 'cur' => [.4, .71], 'click' => true, 'cap' => '…kept in sync every hour while you switch the app over.', 'ms' => 3000],
            ['img' => 'transfer', 'cam' => [1.2, .45, .16], 'cur' => [.33, .19], 'cap' => 'rclone moves it on the server: 17 MB/s, four minutes left. Close the page if you like.', 'ms' => 3400],
            ['img' => 'transfer', 'cam' => [1.4, .35, .4], 'cur' => [.3, .45], 'cap' => 'The log, live: the last lines rclone wrote.', 'ms' => 2600],
            ['img' => 'transfers', 'cam' => [1.2, .45, .55], 'cur' => [.13, .52], 'cap' => 'Syncs go out too: backups to R2 every 15 minutes, invoices to the office NAS every day.', 'ms' => 3400],
            ['img' => 'sync', 'cam' => [1.3, .42, .62], 'cur' => [.24, .655], 'cap' => 'Each with its runs: a failed one is retried at the next run, and the admins hear about it.', 'ms' => 3400],
        ],
    ],
    'protect' => [
        'title' => 'The night a key was stolen',
        'sub' => 'Mirrors, alerts, backup checks',
        'shots' => [
            ['img' => 'mirror', 'cam' => [1.2, .5, .26], 'cur' => [.55, .262], 'cap' => 'Server A sends its database dumps to db-backups every night. A mirror copies them where no key can write.', 'ms' => 3800],
            ['img' => 'mirror', 'cam' => [1.25, .45, .63], 'cur' => [.665, .655], 'cap' => 'Its rules: every day, kept 7 days; every week, kept 2 months.', 'ms' => 2600],
            ['img' => 'bell', 'cam' => [1.2, .45, .45], 'cur' => [.17, .54], 'cap' => 'One night server A is hacked, and its key deletes every backup. Johnny sees it at once.', 'ms' => 3800],
            ['img' => 'usage-attack', 'cam' => [1.3, .6, .42], 'cur' => [.87, .5], 'cap' => 'db-backups: 456 MB, then nothing.', 'ms' => 2600],
            ['img' => 'mirror-frozen', 'cam' => [1.15, .45, .17], 'cur' => [.1, .15], 'cap' => 'The mirror did not follow: it froze. Nothing in its history expires until an admin unlocks it.', 'ms' => 3600],
            ['img' => 'mirror-history', 'cam' => [1.35, .4, .62], 'cur' => [.14, .645], 'cap' => 'Last night’s dumps, all there in the mirror’s history: download them, or copy them back.', 'ms' => 3600],
            ['img' => 'backup-checks', 'cam' => [1.35, .62, .3], 'cur' => [.63, .43], 'cap' => 'And the morning’s backup checks say what is missing — before anyone needs it.', 'ms' => 3200],
        ],
    ],
    'share' => [
        'title' => 'A website from a bucket',
        'sub' => 'Public buckets, cache, usage',
        'shots' => [
            ['img' => 'public', 'cam' => [1.35, .4, .12], 'cur' => [.32, .115], 'cap' => 'Make website-assets public: its files on Johnny’s address, readable without a key.', 'ms' => 3200],
            ['img' => 'public', 'cam' => [1.5, .35, .13], 'cur' => [.26, .125], 'cap' => 'Or on your own domain, with its certificate from Let’s Encrypt.', 'ms' => 2800],
            ['img' => 'public', 'cam' => [1.3, .42, .4], 'cur' => [.2, .42], 'cap' => 'A cache on the server and in browsers: a day here, an hour there…', 'ms' => 2800],
            ['img' => 'public', 'cam' => [1.35, .5, .57], 'cur' => [.3, .56], 'cap' => '…a year for /css/ and /js/, five minutes for HTML.', 'ms' => 2800],
            ['img' => 'public', 'cam' => [1.45, .3, .79], 'cur' => [.09, .835], 'click' => true, 'cap' => 'Changed the site? Purge everything, or only the paths you name.', 'ms' => 2800],
            ['img' => 'usage', 'cam' => [1.2, .47, .2], 'cur' => [.55, .26], 'cap' => 'And every bucket has its numbers: stored, objects, calls, traffic — 24 hours to 30 days.', 'ms' => 3200],
            ['img' => 'usage', 'cam' => [1.25, .5, .4], 'cur' => [.7, .38], 'cap' => 'Storage, measured every five minutes…', 'ms' => 2400],
            ['img' => 'usage', 'cam' => [1.25, .5, .72], 'cur' => [.39, .7], 'cap' => '…and the calls on the S3 API: reads, listings, writes and deletions.', 'ms' => 3000],
        ],
    ],
    'operate' => [
        'title' => 'It looks after itself',
        'sub' => 'Updates, limits, expiry, safety',
        'shots' => [
            ['img' => 'updates', 'cam' => [1.2, .55, .2], 'cur' => [.8, .225], 'cap' => 'Every night at 02:30 Johnny installs its newest release — and goes back if it does not answer.', 'ms' => 3600],
            ['img' => 'updates', 'cam' => [1.3, .55, .65], 'cur' => [.8, .66], 'cap' => 'At 02:00 the server’s own packages: Ubuntu, PHP, Caddy, with or without a reboot.', 'ms' => 3200],
            ['img' => 'bucket-settings', 'cam' => [1.4, .4, .5], 'cur' => [.17, .6], 'cap' => 'A limit for each bucket: any size in GB, and a number of objects.', 'ms' => 2800],
            ['img' => 'expiry', 'cam' => [1.25, .47, .34], 'cur' => [.4, .335], 'cap' => 'Expiry rules that say in plain words what they will delete, and when.', 'ms' => 3200],
            ['img' => 'expiry', 'cam' => [1.25, .47, .45], 'cur' => [.11, .37], 'click' => true, 'cap' => 'How expiry works, with an example — before anything is deleted.', 'ms' => 2800],
            ['img' => 'confirm', 'cam' => [1.45, .5, .55], 'cur' => [.5, .525], 'cap' => 'What cannot be undone asks first: type the bucket’s name to delete it.', 'ms' => 3000],
            ['img' => 'palette', 'cam' => [1.3, .5, .2], 'cur' => [.32, .21], 'click' => true, 'cap' => 'Jump to… (⌘K or /): any page or bucket by name.', 'ms' => 2600],
            ['img' => 'objects-dark', 'cam' => [1, .5, 0], 'cur' => [.914, .033], 'click' => true, 'cap' => 'Light or dark: it follows the system, or the toggle in the bar.', 'ms' => 2600],
        ],
    ],
    'access' => [
        'title' => 'Who gets in',
        'sub' => 'Roles, sign-in, the audit log',
        'shots' => [
            ['img' => 'login', 'cam' => [1.7, .25, .55], 'cur' => [.244, .688], 'cap' => 'Sign in with a password, a passkey with no password at all — or your company’s single sign-on.', 'ms' => 3400],
            ['img' => 'two-factor-challenge', 'cam' => [1.8, .25, .52], 'cur' => [.244, .548], 'click' => true, 'cap' => 'After the password, the second factor: a passkey, the authenticator app, or a code by email.', 'ms' => 3200],
            ['img' => 'settings-security', 'cam' => [1.35, .6, .45], 'cur' => [.32, .36], 'cap' => 'Each person turns on the second factors they want, in Settings.', 'ms' => 2800],
            ['img' => 'sso', 'cam' => [1.3, .5, .15], 'cur' => [.433, .199], 'cap' => 'Single sign-on: Entra ID, Google, Okta, Keycloak, Checkin or any OpenID Connect provider.', 'ms' => 3400],
            ['img' => 'users', 'cam' => [1.35, .55, .5], 'cur' => [.606, .534], 'cap' => 'Admins run the server. A user sees only the buckets assigned to them, and uses S3.', 'ms' => 3400],
            ['img' => 'audit', 'cam' => [1.25, .55, .5], 'cur' => [.6, .525], 'cap' => 'The audit log: who signed in, who tried, who changed what. 365 days, then deleted.', 'ms' => 3400],
            ['img' => 'audit', 'cam' => [1.8, .8, .2], 'cur' => [.915, .211], 'click' => true, 'cap' => 'Filter it, and export it as CSV for whoever asks.', 'ms' => 2400],
        ],
    ],
];
