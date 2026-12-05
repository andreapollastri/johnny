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
            ['img' => 'dashboard', 'cam' => [1, .5, 0], 'cur' => [.5, .32], 'cap' => 'The dashboard: what the node stores, the disk left, the largest buckets, the latest transfers.', 'ms' => 3000],
            ['img' => 'dashboard', 'cam' => [1.9, .25, .03], 'cur' => [.235, .026], 'click' => true, 'cap' => 'Dashboard, Buckets, Access keys, Transfers: one light bar on top, no sidebar.', 'ms' => 2400],
            ['img' => 'buckets', 'cam' => [1, .5, 0], 'cur' => [.13, .522], 'cap' => 'Every bucket on the node. The default bucket is protected.', 'ms' => 2600],
            ['img' => 'buckets', 'cam' => [1.7, .3, .55], 'cur' => [.13, .522], 'click' => true, 'cap' => 'Open one: media-library.', 'ms' => 2000],
            ['img' => 'objects', 'cam' => [1.4, .7, .35], 'cur' => [.905, .28], 'cap' => 'A file browser: folders, drag and drop of whole folders, uploads in chunks with no php.ini limit.', 'ms' => 3200],
            ['img' => 'objects', 'cam' => [1.6, .3, .55], 'cur' => [.135, .539], 'click' => true, 'cap' => 'Click a file to see it.', 'ms' => 2000],
            ['img' => 'preview', 'cam' => [1.5, .82, .35], 'cur' => [.88, .52], 'cap' => 'Images, video, audio, PDF and text, with the key, size, type and ETag.', 'ms' => 3000],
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
    'operate' => [
        'title' => 'It looks after itself',
        'sub' => 'Settings, updates, two-factor',
        'shots' => [
            ['img' => 'palette', 'cam' => [1.3, .5, .2], 'cur' => [.32, .218], 'click' => true, 'cap' => 'Jump to… (⌘K or /): any page or bucket by name.', 'ms' => 2800],
            ['img' => 'bucket-settings', 'cam' => [1.3, .4, .22], 'cur' => [.106, .315], 'cap' => 'Bucket settings: a quota on size and objects…', 'ms' => 2600],
            ['img' => 'bucket-settings', 'cam' => [1.3, .4, .45], 'cur' => [.13, .556], 'cap' => '…expiry rules that clean up old logs, exports and unfinished uploads…', 'ms' => 2600],
            ['img' => 'bucket-settings', 'cam' => [1.3, .4, .72], 'cur' => [.14, .787], 'cap' => '…and the CORS rule a browser needs to upload straight to the bucket.', 'ms' => 2600],
            ['img' => 'updates', 'cam' => [1.3, .7, .15], 'cur' => [.884, .176], 'cap' => 'Updates: the build installed, the newest release of the channel, and a button.', 'ms' => 3000],
            ['img' => 'updates', 'cam' => [1.4, .7, .66], 'cur' => [.87, .598], 'cap' => 'Every night the server’s packages at 02:00, Johnny at 02:30 — and back to the previous build if it does not answer.', 'ms' => 3400],
            ['img' => 'settings', 'cam' => [1.3, .4, .3], 'cur' => [.103, .359], 'click' => true, 'cap' => 'Settings: two-factor authentication, and tokens for the API.', 'ms' => 2800],
            ['img' => 'objects-dark', 'cam' => [1, .5, 0], 'cur' => [.914, .033], 'click' => true, 'cap' => 'Light or dark: it follows the system, or the toggle in the bar.', 'ms' => 2800],
        ],
    ],
    'access' => [
        'title' => 'Who gets in',
        'sub' => 'Single sign-on, second factors, the audit log',
        'shots' => [
            ['img' => 'login', 'cam' => [1.7, .25, .4], 'cur' => [.244, .353], 'click' => true, 'cap' => 'Continue with Checkin — or Entra ID, Google, Okta, Keycloak, any OpenID Connect provider.', 'ms' => 3200],
            ['img' => 'login', 'cam' => [1.7, .25, .6], 'cur' => [.244, .717], 'cap' => 'Or the password, or a passkey with no password at all.', 'ms' => 2600],
            ['img' => 'two-factor-challenge', 'cam' => [1.8, .25, .52], 'cur' => [.244, .548], 'click' => true, 'cap' => 'After the password, the second factor: a passkey, the authenticator app, or a code by email.', 'ms' => 3200],
            ['img' => 'settings-security', 'cam' => [1.3, .4, .45], 'cur' => [.196, .587], 'cap' => 'Settings: the app, passkeys and security keys, codes by email — each one on or off.', 'ms' => 3000],
            ['img' => 'sso', 'cam' => [1.3, .45, .35], 'cur' => [.13, .298], 'cap' => 'Single sign-on: the provider, the callback to register, who may come in and with which role.', 'ms' => 3200],
            ['img' => 'audit', 'cam' => [1.25, .45, .4], 'cur' => [.3, .424], 'cap' => 'The audit log: who signed in, who tried, who changed what. Kept 365 days, deleted accounts pseudonymised.', 'ms' => 3400],
            ['img' => 'audit', 'cam' => [1.8, .8, .15], 'cur' => [.868, .154], 'click' => true, 'cap' => 'Filter it and export it as CSV.', 'ms' => 2400],
        ],
    ],
];
