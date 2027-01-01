# Changelog

All notable changes to Johnny. Versions follow the release tags; the updater installs them on the stable channel.

## 2.6.4 — 2027-01-01

A security update of one package of the panel.

### Security

- **`spomky-labs/cbor-php` 3.5.2**: it reads what a passkey sends at sign-in, and the version before had a known vulnerability (the advisory is public).

## 2.6.3 — 2026-12-31

When a mirror or a check runs, and how long the history stays: now the page says it.

### Schedules

- A rule of a mirror asks only what its frequency needs. Every hour, that is a minute: before it asked for a time, and `04:00` meant nothing there. Every 6 or 12 hours it lists the times: from 04:00, also at 10:00, 16:00 and 22:00.
- The history of a mirror is kept for **days, weeks or months**: before it was always days, a sum to do for a rule of every week. The API still has `keep_days`: nothing changes for who uses it.
- The checks of the backups ask in the same way when to run, and the age of the newest file is in **hours, days or weeks**.
- The page says what time it is where you are, if the panel lives by another time zone.
- A rule with a frequency and no time to keep is an error that says so. Before, it was left out without a word.
- Syncs say from when the time counts: with *Every day*, a new one runs each day at about the time it was started, and a change counts from the latest run.

## 2.6.2 — 2026-12-31

The Mirror tab of a bucket shows what a mirror is and how it is made, and the S3 domain says how to connect.

### Mirrors

- **Before you turn it on**, a drawing: your bucket, when it is copied, and the new bucket that will hold the latest copy in `current/` and what was deleted or overwritten in `history/`. Below it, what happens when you press the button, step by step, with the files and the size of the first copy.
- **The first copy can be followed**, and so can every other run: which step it is at, how many files and how much of them. It goes on in the background if you leave the page.
- **Once it is on**, a sentence says when the last copy was, what it did and when the next one is; the same drawing has the files and the size, with links into the mirror.
- **Get files back**: the copy as it was at the last run, and the latest runs that kept something, each with the day it expires.
- The rules read as sentences. Add and remove them; the day shows up for weekly ones only, and the drawing follows while you type.
- A bucket that cannot be mirrored says why before you try: a name too long, or a bucket that already has the name of the mirror.
- A run cut short, by a restart for example, says so. Before, the page said that it was waiting for the first run.
- API: a mirror has `progress` while it runs, and `stats.latest`, the newest folders of its history.

### The page of the S3 domain

- Whoever opens the S3 domain in a browser finds the three settings to connect with, the endpoint ready to copy, and a link to the guide. Small and quiet, light or dark; it loads nothing from other servers. On the address of a private file, it says that the file is private.

### Ready-made pages of public buckets

- The first page and the 404 page have a new look, the same as the page of the S3 domain: a thin line that moves slowly, a sentence, nothing else. Buckets that show them get the new ones with the update.

### Fixed

- The icon of your account, top right, had the first letter of your email. It has the initials of your name: change it in **Settings**.
- The docs said that a mirror takes the size of its bucket. It takes hardly any disk: Garage keeps equal data once. What was deleted or overwritten takes space until it expires.

### After the update

- Nothing to do. The update replaces `/var/www/johnny-static/404.html`: if you had changed it by hand, change it again.

## 2.6.1 — 2026-12-31

Deleting a bucket takes its mirror with it, for certain: a mirror with files in it is emptied in the background and then deleted, and you can see it happen.

### Mirrors

- **Deleting a bucket empties and deletes its mirror**, from the panel and from the API. It is an operation like the others: progress on every page and in **Operations**, *Stop*, a notification at the end. It goes on after a restart of the server, of the workers or an update. A mirror that is empty already goes at once.
- **Turning a mirror off** does the same, and leaves the bucket alone.
- A copy under way stops within seconds, instead of writing to a mirror that is being deleted. No new one starts.
- If it fails, or you stop it, the mirror stays readable, and **Try again** finishes the work. Nothing starts it again by itself.
- The confirmation says which mirror goes with the bucket, and warns when it is frozen: what it holds may be the only copy left.
- A mirror whose bucket was deleted elsewhere, with an S3 client or on the command line of the server, is still kept. Its page now says so, and lets an admin delete it.

### Fixed

- The deletion of a mirror ran in a process nobody followed. When that process died, with a restart or an update, the mirror and its files stayed on the disk, marked as being deleted, with no message; when it failed, there was no way to try again, because the bucket was gone. Mirrors left halfway are **taken up again by themselves** within minutes of the update; one that had failed can be deleted from its page.
- When Garage did not answer, a mirror could be taken for already deleted: its bucket stayed, and was not protected as a mirror any more.
- Deleting a bucket through the API now also deletes its ZIPs waiting to be downloaded, as the panel does.

## 2.6.0 — 2026-12-31

Long work on buckets runs in the background: emptying a bucket, deleting folders, preparing and extracting ZIPs. It has a queue, workers that supervisor keeps running, a state you can see from every page and notifications. **Empty bucket** works on the buckets where it did not. Public buckets have a first page and a 404 page without uploading any. The panel's navigation is in order, with Settings last.

**After the update:**

- The update installs `supervisor` and starts two workers, `johnny-worker`. Where it cannot, the panel's scheduler does the same work, one operation at a time, and the next update (or `sudo johnny update ensure`) tries again.
- Email, webhook, Slack, Discord and Telegram channels keep the events they had: tick the new ones, *Operations on files*, in **Settings → Notifications**. The bell of the panel has them already.
- Buckets already public get the ready-made pages where they have no index or error document of their own. One without an error document now uses `404.html`, if it is there.

### Operations in the background

- **Empty bucket**, **deleting folders** or many files, **Download ZIP** and **Extract ZIP** start at once and go on without the page: close it, or go elsewhere in the panel. A box at the bottom of every page shows progress, speed and what is left, with **Stop**; the new **Operations** page lists those of the last 30 days.
- They survive a restart of the server, of the workers and an update: the next worker goes on from where the last one was. When Garage does not answer they try again before giving up, and then say why.
- **Emptying from the panel is announced**, once when it starts and once when it ends, to the admins and the users of the bucket. Those deletions were asked for: they raise no *unusual activity* alert and do not freeze the bucket's mirror, whose history keeps the files as always. Any other mass deletion still does both.
- What is uploaded while a bucket is being emptied stays. For a public bucket the cache is emptied too.
- Deleting is faster: 1,000 objects took 1.4 seconds and take 0.5, on a test server.
- **Download ZIP** also works on a selection of files and folders. The ZIP is prepared on the server, downloads by itself when it is ready and stays there for 24 hours. Preparing it always leaves 2 GB of the disk free.
- **Extract ZIP** takes up to 100,000 files and 50 GB, from 5,000 and 2 GiB. The limits are in `panel/.env`: see the README.

### Ready-made pages for public buckets

- Visitors of a public bucket without an `index.html`, or without the index document it declares, see a small page instead of an error; so do those who follow a link to a file that is not there, with the status 404. In English, light or dark, animated, with no name and no brand, and nothing loaded from other servers.
- Nothing is written in the bucket. Upload a page with the name of the index or error document and it takes over within seconds.
- **Buckets → Public** shows both, which of them visitors get now, and lets you choose light, dark or as the visitor's device. In the API: `page_theme` and `ready_pages`.

### The panel

- Settings is the last item of the menu, and the last tab of a bucket: Objects, Usage, Access keys, Connect, Public, Mirror, Settings.
- The actions of the file browser are together above the list, on small screens too. The icon of the updates is there only when there is one.
- `php artisan johnny:bucket-empty` shows its progress in the panel as well.

### Fixed

- **Empty bucket did nothing** when a file or folder name held a control character, which some S3 clients write: Garage's answer was not valid XML, and the first page of the list stopped everything. Those names can now be listed, deleted, downloaded and extracted. It also stopped when the page was closed, and answered *Objects remain* when something was being uploaded.
- **ZIPs with empty files in them** came out damaged in 2.5.4 and 2.5.5: some programs refused the files after the first empty one.
- **Files and folders whose name starts or ends with a space** could not be opened or deleted.
- **Notifications** did not open the page they are about, and the messages of the channels had half an address.
- **The audit log** did not record that a bucket was made public, changed or made private.
- **`PUT /api/buckets/{bucket}/public`** without `error_document` removed it.
- The link to the API documentation was shown to users who cannot open it.

Two panel migrations: the table `operations` and the look of the ready-made pages in `public_buckets`. Johnny runs on PHP 8.6, or on 8.5 until the server has it.

## 2.5.5 — 2026-12-31

Admins can **Force stop** a running transfer even if rclone ignores **Cancel transfer**. The API accepts `{"force": true}` on `POST /api/transfers/{transfer}/cancel`. Completed changes stay in place. Incomplete uploads may need manual cleanup. Future scheduled runs are unaffected.

One panel migration adds `force_stop_requested_at` to `transfers`. Only transfers started after the update can respond to a force stop.

## 2.5.4 — 2026-12-31

- **Download** in the file browser streams a ZIP of the current folder and its subfolders across all pages. At the root it downloads the whole bucket. A name filter also applies to the ZIP.
- **Empty bucket** in **Settings → Danger zone** lets admins permanently delete all files and folders after typing the bucket name. The bucket, access keys and settings stay in place. The panel command `php artisan johnny:bucket-empty BUCKET` does the same. Neither action can empty the protected default bucket or a mirror.

No migrations.

## 2.5.3 — 2026-12-31

In **Transfers → Out**, enter `*` in **Bucket on Johnny** to back up all buckets. Johnny always excludes mirror buckets, even when selected by name. Each bucket gets its own folder at the destination. Scheduled exports pick up new buckets automatically on the next run. No migrations.

## 2.5.2 — 2026-12-31

In a bucket’s **Objects** tab, choose **Extract ZIP** to unpack one or more archives into the current folder. Johnny keeps the folder structure and overwrites files with matching paths. Use **Upload** to keep the ZIP itself. No migrations.

Each archive can contain up to 5,000 entries and 2 GiB of uncompressed data. Johnny rejects unsafe paths and password-protected entries before writing any files. If an upload stops partway through, files already written stay in the bucket.

## 2.5.1 — 2026-12-28

A line in the footer of the documentation site. Nothing changes in the panel or on the server. No migrations.

## 2.5.0 — 2026-12-28

PHP that stays current on its own, and a panel that can change its server again: public buckets, the switches of the Updates page and interrupted changes of domains all met the same read-only `/etc`. No database migrations.

**After the update:** the panel moves to PHP 8.6 if it still runs on 8.5 (changes made by hand to `php.ini` are not carried over; the log names the file). Where making a bucket public had failed, save its Public tab again.

### PHP, always the newest

- **New servers and existing ones** run the panel on the newest PHP it supports, 8.6 today, and move to the next ones on their own: every Johnny update and every server update looks for a newer final release on packages.sury.org. A server that stayed on 8.5 because migrations `010` and `011` could not switch it moves with this update; until now nothing tried again.
- A new PHP waits until the panel's packages accept it (`composer.lock`): installed earlier, it would stop every following update at `composer install`. Release candidates are never used.
- `scripts/switch-php.sh` takes `latest`, now the default, and never goes back to an older version unless you name it. It asks Composer about the new version, keeps the `php` command on the current one until every check has passed, puts Caddy back if the panel stops answering, and leaves no FPM of a refused version running.
- `install-panel.sh` names the PHP socket for the web server when it ends.

### Fixed

- **Making a bucket public from the panel** stopped with *The server is not set up* and a Python traceback (`No such file or directory: '/etc/nginx/conf.d'`), for two reasons:
  - the PHP-FPM service has `ProtectSystem=full`, so `/etc` is read-only for whatever the panel starts, root included: `johnny public apply` now runs as a systemd unit of its own, as updates and domains do;
  - nginx, the cache of public buckets, came only with migration `014`, so a server installed with 2.4 had none until its first update, and an installation of nginx that failed was never tried again. `install-panel.sh` installs it, and every update (or `sudo johnny update ensure`) does where it is missing.
- `johnny public` answers with the reason when nginx is missing or a file cannot be written, never with a traceback, and puts back what it had changed.
- **The channel, automatic updates and nightly server updates** can be changed on the Updates page again: they stopped with *Read-only file system* on `/etc/johnny/update.env`, for the same reason. By hand, on the server, they always worked.
- **A change of domains cut short** (a reboot) is really put back when the panel is the first to notice. It could not write to `/etc`, deleted the copies it had kept, and still said that the domains were as they were.
- **The filters of the audit log** stay on one line on a desktop, with the two dates in one field that looks like the others; on smaller screens the dates are never split.
- Small search fields are as tall as the buttons beside them (the list of buckets, the file browser), the file browser's tools and the *Add a bucket* form of a key fit small screens, and the note under a public bucket's domain no longer breaks words.
- **Decrypting OpenSSL files** could offer noise as the decrypted file: a wrong password passed about 1.5% of the time with CBC, and always with CTR and ChaCha20, where *Try them all* also never got past PBKDF2. The panel now looks at what came out and says when the password is wrong. Random data without a signature looks the same as noise and may be refused even with the right password: the message points to the `openssl` command.

### Security and dependencies

- Guzzle 8.9.1, league/commonmark 2.12.0, Carbon 3.17.0, spomky-labs/pki-framework 1.7.0 and Symfony 8.2.2, for the advisories `composer audit` reported.

## 2.4.1 — 2026-12-12

A fix to the sizes the panel shows, and a demo that tells real stories. No migrations.

### Fixed

- **Sizes and size limits read from Garage.** Garage prints each size twice, in decimal and binary units (`8.4 MB (8.0 MiB)`), and recent releases print the decimal one first: the panel read it as binary, so stored sizes, usage charts and limits came out up to 7% too large, and a limit of 2.5 GB showed as 2.75. It now reads the binary value whatever the order.

### Local demo and site

- The demo runs the panel's **scheduler** (`schedule:work`), so syncs, mirrors, backup checks, alerts and usage run as on a server, and the Transfers pages no longer warn that the scheduler is off.
- **`php demo/attack.php`**: the night server A is hacked. The `backup-agent` key deletes every backup in `db-backups` through S3; the activity check raises *Many files deleted*, the mirror freezes its history with the dumps still in it, and the backup checks fail — all from the panel's own code.
- `demo/showcase.php` stages sample connections, syncs and an import at work for the screenshots of the Transfers pages, and cleans them up.
- Sample data that shows something: real photos to preview, a size limit, an expiry rule on `app-logs`, backup checks that pass until the attack, a usage history that grows.
- The site's clips, quickstart terminal, tour and cartoon have new storyboards around those stories; `tools/videos` has the scripts that make the videos and draw the clips' frames.

## 2.4.0 — 2026-12-12

Buckets on the web, and a panel easier to find your way in: public buckets with their own domain and cache, usage charts for every bucket, Settings in sections, and confirmations that never come from the browser. Two new database migrations for the panel, and shell migration `014`, run by the updater.

### Public buckets

- **Buckets → Public** (admins): anyone reads the bucket over HTTPS, without a key, at `https://<S3 domain>/_public/<bucket>/` — or on a domain or subdomain of its own, with its Let's Encrypt certificate (its state is on the page). Reading only, file by file: the list of files is never shown. An index document and an error document make it a static website.
- **A cache on the server**: nginx, on `127.0.0.1:3920` only, in front of Garage's website endpoint; how long on the server, how long in browsers (`Cache-Control`), its largest size, and up to 20 rules per folder or extension. **Purge** the whole cache or some paths.
- Not the default bucket, not mirrors. A bucket nginx does not know answers 404. Deleting a bucket makes it private.
- `johnny public status | apply | purge`, as root for the panel (three exact sudoers lines, JSON on standard input, every value checked again; a configuration nginx or Caddy refuses is put back).
- API: `GET /api/public-buckets`, `GET|PUT|DELETE /api/buckets/{bucket}/public`, `POST /api/buckets/{bucket}/public/purge`.

### Usage charts

- **Buckets → Usage**, for everyone with the bucket: the size and objects (every five minutes) and the calls on the S3 API — reads, listings, writes, deletions, errors, traffic — over 24 hours, 3, 7 or 30 days, drawn on the server as SVG. Five-minute points are kept 3 days, hourly ones 30 days.
- The calls come from Caddy's JSON access log of the S3 site, `/var/log/caddy/johnny-s3-access.log`, which migration `014` turns on (created `0640`, group `www-data`, so the panel reads it).
- API: `GET /api/buckets/{bucket}/usage?range=24h|3d|7d|30d`.

### Settings and the panel

- **Settings** has a side menu in groups — Your account; People and sign-in; Alerts and backups; Server — and every admin page sits in it. Long pages have tabs: Profile / Sign-in and security / API tokens; Notifications → Channels, In the panel, Unusual activity; the Settings of a bucket → Usage and limits, Expiry, CORS, Danger zone.
- **Danger zones** for what cannot be undone, and **the panel's own confirmation dialog everywhere**: no `confirm()` or `alert()` of the browser left. Deleting a bucket, turning a mirror off or making a bucket private asks to type its name. Disabling two-factor authentication now asks first too.
- **Settings → Buckets**: the `default` bucket is hidden from the list, the dashboard and *Jump to…* unless shown; it stays protected and counts in the totals.
- **Mirrors under their bucket** in the list, smaller, with a brown *mirror* tag; public buckets have a blue *public* tag.
- **Size limits**: a free field — `0,75`, `150`, `250 GB` — in steps of 0.25 GB, with suggestions up to 5 TB.
- **Expiry** says in words what the rule does now, with *How expiry works* and an example.
- **The version** at the bottom of every page, and on the sign-in page and Updates, links to johnny.web.ap.it.

### Notifications

- Admins hear about one-off **transfers**: started, finished (with the number of errors), cancelled — besides failed. The bell of servers already installed gets the new events.

### Fixes

- The Settings tab of a mirror no longer shows `CORS rules could not be read: … AccessDenied`: the panel's key only reads a mirror, and a mirror has no CORS or expiry rules to read.
- The API tokens section and *API docs* in *Jump to…* are for admins only, as the API is.

### Server

- Migration `014`: nginx (without its default site, on the loopback only), the access log and the `/_public/` route of the S3 site (checked with `caddy validate`, put back when refused), and the sudoers lines of `johnny public`.

## 2.3.0 — 2026-12-12

Johnny for teams, and for backups you can trust: users who see only their buckets, mirrors that no stolen key can empty, checks that last night's backup is there and opens, and notifications when something is wrong. Seven new database migrations and shell migration `013`, run by the updater.

### Users and roles

- **Admins and users.** An admin does everything. A user works in the buckets assigned to them — the file browser, keys on those buckets, their own dashboard — and sees no transfers, syncs, connections, updates, domains, audit log or server settings. Accounts that existed before 2.3 are admins; `artisan johnny:admin` makes admins.
- **Settings → Users** (behind *confirm it is you*): add an account with a password or a link to set one, its role and its buckets (1 to N); change, remove. An admin cannot delete their own account or change their own role. Taking a bucket away revokes, there, every key the user made; deleting a user can delete their keys too. All of it in the audit log.
- **Keys of users**: a user sees and deletes only the keys they made, on their buckets; keys for all buckets stay with the admins.
- **The API is for admins.** Only the tokens of admins are accepted; users work in the panel, cannot create tokens (in Settings or with `artisan johnny:api-token`), and an admin made a user loses theirs.
- **New endpoints** (52 in all, in the OpenAPI spec): `/api/users` to list, create, change and delete accounts, `PUT /api/users/{user}/buckets` to assign buckets, `POST /api/users/{user}/reset-link`; `/api/mirrors` and `/api/buckets/{bucket}/mirror` to turn mirrors on and off, change their rules, run, unlock; `max_size_gb` on `/api/buckets/{bucket}/quotas`.
- **Single sign-on**: accounts created at the first sign-in get the provider's default role (*user* by default, no bucket until an admin assigns one); the role can come from a claim, updated at each sign-in if you want, and the last admin is never demoted.

### Mirrored buckets

- **Buckets → Mirror** (admins), off by default: Johnny copies the bucket into `<bucket>-mirror` with `rclone sync … --backup-dir`. `current/` is the latest copy; whatever a run would delete or overwrite is moved first to `history/<time>-keep<N>d/`, kept for the days of the rule.
- **Rules**: every hour, 6 hours, 12 hours, day or week, at a time, each with its days of history — every day at 04:00 for 7 days by default; up to six; a run called by several rules keeps its history for the longest. *Run now*; the first copy starts when the mirror is turned on.
- **No key writes to a mirror** but `johnny-mirror`, a key the panel makes for this and keeps encrypted: every other key, the panel's own and keys for all buckets included, at most reads. Admins attach read-only keys. In the panel a mirror cannot be uploaded to, changed, limited in size, given expiry rules or CORS, deleted, or imported into; users never see it. It is deleted only when its mirror is turned off or its bucket is deleted.
- **Frozen history**: a run that deletes or overwrites more than 25% of the copy (or finds the bucket emptied) freezes the history — nothing expires — and alerts the admins until one unlocks it.

### Backup checks

- **Settings → Backup checks** (admins): a bucket, a path with the date (`backups/{dd}-{mm}-{yyyy}/`, `db/{date}*.sql.gz`; `<dd>`, `{aaaa}` and `{gg}` work too) for today, yesterday or a week ago, and conditions: at least a size, at least a number of files, the newest at most so many hours old, and the newest archive opens — zip (checksums of every entry), tar and its compressions, gz, bz2, xz, zst, 7z — downloaded to a temporary file and deleted. On a schedule, with *Run now*. A failing check notifies once a day while it fails, and again when it passes.

### Notifications

- **The bell** in the bar, and **channels** in *Settings → Notifications*: email, webhook (JSON, `X-Johnny-Signature` HMAC-SHA256), Slack, Discord and Telegram, each with its events and a test.
- **Events**: the nightly backup, a transfer, a sync, an update, a backup check or a mirror failed; the disk at 90%; a bucket at 90% of its size limit; an update available or installed; a user added, a key created, an admin signed in, too many failed sign-ins; many files deleted or overwritten; a mirror frozen. Conditions that last are said once.
- **Unusual activity**, every five minutes: a bucket losing 20% of its files (at least 50) or of its size in the last hour, 1,000 delete calls or 10,000 writes on the S3 API (from Garage's metrics), a mirror run seeing 10% of its copy changed — every threshold adjustable.

### Files

- **Decrypt and download** in the file browser: OpenSSL `enc` (PBKDF2 and the legacy SHA-256 and MD5 kinds, binary or base64, any common cipher), GPG with a passphrase, age with a passphrase (armored too), ZIP (ZipCrypto, AES) and 7z with a password. The password is typed once, handed to the tools on standard input, used by a run after the response and never stored, queued or logged; the clear copy waits an hour for whoever asked, then is deleted.

### Buckets

- **Size limits in GB**, in steps of 0.25 GB, set by admins, in the panel and the API.

### Email

- **Settings → Email** sends through SMTP, **Resend**, **Amazon SES**, **Postmark**, **Mailgun** (US or EU), **Cloudflare** or **sendmail**, or to the log. Their drivers are installed (resend/resend-php 1.20, symfony/postmark-mailer and mailgun-mailer 8.2, symfony/http-client 8.2); keys and tokens are stored encrypted and never shown again.

### Server

- Migration `013`: installs `p7zip-full`, `zstd`, `bzip2`, `xz-utils`, `gnupg` and `age` where missing, writes `GARAGE_METRICS_TOKEN` in `panel/.env` from `garage.toml`, and creates `/var/lib/johnny-backup`, where the nightly backup now writes how it went. New installs get the same.
- The panel's scheduler also runs the mirrors and the backup checks (every minute, when due), the notifications (every ten minutes), the alerts on unusual activity (every five) and the cleanup of decrypted copies.

### Docs

- New pages: Users and roles, Mirrored buckets, Backup checks, Notifications. Buckets (encrypted files, size limits), Email, API, Security, Single sign-on, Configuration and the README follow.

## 2.2.2 — 2026-12-12

Your account and the panel's email, both in Settings.

### Account

- **Settings → Account**, at the top of Settings: your name, the email you sign in with, and your password. They were only reachable from the server (`artisan johnny:admin`). Changing the email or the password asks for the current password; a password change is written to the audit log, without the password.

### Email

- **Settings → Email**, behind *confirm it is you*: send through SMTP or to the log; host, port, encryption (STARTTLS required on 587, TLS on 465, or none for a local relay), user name, password, sender address and name. What is saved wins over the `MAIL_*` lines of `panel/.env`, and *Use panel/.env* goes back to them. The password is stored encrypted with `APP_KEY` and never shown or audited.
- **Send test**: a message with the saved settings, to any address; when it fails, the mail server's own answer is shown on the page.
- **`MAIL_SCHEME=tls` no longer stops every message.** Johnny's `.env.example`, the docs and migration `001` wrote `MAIL_SCHEME=tls`, a value Symfony Mailer refuses (`The "tls" scheme is not supported`): SMTP set up that way sent nothing. `tls` and `ssl` are now read as `smtp` and `smtps`, so servers already installed send without touching their `.env`; new ones get `MAIL_SCHEME=smtp`.

### Dependencies

- web-auth/webauthn-lib 5.3.19.

## 2.2.1 — 2026-12-12

- **Domains: a domain that points here is no longer refused.** *Settings → Domains* and `johnny domains set` refused a new domain with "does not resolve" when the server's own resolver had no answer for it, even with the record in place: systemd-resolved keeps "no such domain" from before the record was added for as long as the zone says. The server's resolver no longer decides: its cache is flushed and what it answers only goes in the log. Where the DNS points is what Let's Encrypt checks — without the certificate, nothing changes and the old domain keeps answering.

## 2.2.0 — 2026-12-12

The domains are no longer forever: the S3 API and the panel can each move to another domain, from the panel or from a shell, with the certificate first and the switch after. One new migration, run by the updater.

### Domains

- **Settings → Domains** in the panel, behind *confirm it is you*, and `sudo johnny domains status | set [--s3 DOMAIN] [--panel DOMAIN]` on the server: move the S3 API, the panel, or both, to another domain.
- **Certificate first.** Caddy answers on the new domain *and* on the old one until Let's Encrypt has given the new certificate (up to `JOHNNY_DOMAINS_WAIT` seconds, 120); only then is the old domain dropped, and what names it follows: `AWS_ENDPOINT_URL` in `/etc/johnny/credentials/default-s3.env` and `GARAGE_ENDPOINT` in `panel/.env` for the S3 API, `APP_URL` for the panel. The configuration cache, PHP-FPM and Caddy reload, and the new domain must answer (the panel on `/up`).
- **Nothing half done.** No certificate in time, a configuration Caddy refuses, a panel that does not answer on the new domain: every file goes back as it was, and the old domain never stopped answering. A change cut short by a reboot is put back at the next run. A change and an update never run together.
- **Followed live.** The page shows the step and the log of the change; when the panel moves, it takes you to the same page on the new domain, where you sign in again.
- **Passkeys** only work on the domain they were added on: once the panel has moved they are removed (`php artisan johnny:passkeys:forget`) and added again in Settings. Authenticator apps, recovery codes and codes by email keep working. Single sign-on providers need the new callback address.
- Johnny changes only the address of its two Caddy sites (`/etc/caddy/johnny.caddy`, `/etc/caddy/johnny-panel.caddy`). A file changed by hand — more than one site or address — or a server where something else serves the panel is left alone, and the page says why.
- **Security.** The panel may run as root only `johnny domains status` and `johnny domains start` (two exact lines in `/etc/sudoers.d/johnny-panel`); the new domain goes on standard input, never as an argument, and nothing but a hostname is accepted. `panel/.env` is read and written as its owner, not as root. Each change is written to the audit log.
- Migration `012` adds the two sudoers lines on servers already installed, for the PHP-FPM user they already name.

### Security and dependencies

- Laravel 13.46.0, Guzzle 8.7.0, league/commonmark 2.10.12, Carbon 3.15.2, spomky-labs/cbor-php 3.5.0 and pki-framework 1.6.4, web-auth/webauthn-lib 5.3.18, with Symfony 8.2, for the advisories `composer audit` reported after 2.1.0.
- Every other dependency at its latest version: Fortify 1.45.0, AWS SDK 3.413.2, firebase/php-jwt 7.3.0, PHPUnit 13.5.2 and others.

### Docs

- A new page, Domains; the CLI, Configuration, Security, Sign-in and Quickstart pages and the README name the new commands, settings, files and sudoers lines.

## 2.1.0 — 2026-12-05

The panel gets sign-in for teams — single sign-on, passkeys, codes by email and an audit log — and the sign-in page every product of the family shares. Three new migrations, run by the updater.

### Panel sign-in

- **Single sign-on** with any OpenID Connect provider — Checkin, Microsoft Entra ID, Google, Okta, Keycloak, Authentik, Pocket ID, Zitadel or one of your own — set up in the interface or in the environment (`SSO_OIDC_*`): Authorization Code with PKCE, ID tokens checked against the provider's keys, accounts linked by the provider's subject, allowed domains, roles from a claim of the provider, single sign-on only, and sign-out at the provider.
- **Passkeys and security keys**: sign in without a password, or use one as the second factor after the password, beside the authenticator app (QR code, recovery codes) and the new **codes by email**.
- **Confirm it is you** — with the password, a passkey or the provider — before sensitive changes.
- **The sign-in page of the family.** The sign-in, the second factor, the code by email, the password reset and the confirmation share one full-screen layout with the other products: the form on one side and, from 1024px, a dark panel in Johnny's orange with the motto *Your S3. Nothing to rent.* It fits the window at any size — a 13" laptop included — and keeps still when the system asks for reduced motion.

### Audit log

- **Audit log** for administrators: sign-ins, failures, second factors, and every change made through the panel to buckets, keys, objects, transfers and settings, with filters and CSV export.
- **GDPR**: entries are kept `AUDIT_RETENTION_DAYS` (365) and pruned every night, addresses can be shortened (`AUDIT_MASK_IP`), no secrets are written, and deleted accounts keep their history under a pseudonym.

### Security

- Laravel 13.44.1 and Symfony 8.1.12–8.1.13 (http-kernel, http-foundation, mailer, routing, serializer) for the advisories `composer audit` reported.

### Docs

- New pages for single sign-on and the audit log, real screenshots of the sign-in, the second factor, single sign-on and the audit log, and the family of products in the footer.

## 2.0.2 — 2026-11-24

- **Updates started from the panel.** The *Update* button starts the update with `systemd-run`, where root has no `HOME`: the install steps stopped at once with `fatal: $HOME not set` (`git config --global`) and the previous build was put back. `scripts/update.sh` and `scripts/johnny-update` now take `HOME` from the user's entry in `/etc/passwd` when it is missing. The nightly update (cron) and `sudo johnny update apply` from a shell already had one.

## 2.0.1 — 2026-11-24

- No changes to Johnny itself: `VERSION`, changelog and documentation only. Published right after 2.0.0, so that servers have a newer release to update to.
- The `1.3.0` tag pointed at the code of 2.0.0, whose `VERSION` says `2.0.0`: the updater refused it (`the VERSION file of 1.3.0 says 2.0.0`). `1.3.0` is not a Johnny version; 2.0.0 and 2.0.1 install normally.

## 2.0.0 — 2026-11-24

A new panel: a new look, data that moves in and out of Johnny, keys with scopes, and an API that covers all of it.

### Panel

- **New design.** Neutral and minimal: white surfaces, hairline borders, one typeface (Inter), colour only for state. The sidebar is replaced by a light bar on top, with the pages, *Jump to…*, updates, theme and an account menu. Light and dark themes.
- **Jump to…** (`Ctrl`/`⌘` + `K`, or `/`): any page or bucket by name.
- **Dashboard:** stored data, disk space, largest buckets, latest transfers.
- **File browser:** drag and drop of files and whole folders; resumable uploads in chunks, with no `php.ini` limits to raise; previews of images, video, audio, PDF and text; rename and move; bulk delete; share links (presigned URLs, up to 7 days); filter by name prefix.
- **Bucket settings:** quotas (size, number of objects), expiry rules (delete after N days, optionally under one folder; clean up unfinished multipart uploads), CORS.
- **Connect tab:** ready-to-paste configuration for Laravel, the AWS CLI, rclone, Python and Node.js.
- Confirmations, toasts and dialogs of the panel's own instead of the browser's.

### Access keys and scopes

- Every key gets one **scope** per bucket: *read only*, *read and write*, *write only*, *full control*. Garage enforces read, write and owner and nothing finer: a key that can write can also overwrite and delete.
- Keys for **chosen buckets**, or for **all buckets**, including the ones created later (from the panel, the API, or within five minutes when created elsewhere: `php artisan johnny:keys:apply`).
- A page per key: its buckets and scopes, revoke, or one scope everywhere.
- From a bucket: create a key that works only there, or give an existing key a scope.

### Transfers and scheduled syncs

- **Connections** to other S3 providers (AWS S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Wasabi, Hetzner, Scaleway, MinIO, another Johnny, any S3 endpoint) and to **SFTP servers** (password or private key; the host key is pinned the first time the server answers). Secrets are stored encrypted.
- **Import** into Johnny and **export** out of it: a whole bucket or one folder, copy or mirror, dry run, several buckets at once. Run by rclone in the background, with live progress, speed, log, cancel and retry.
- **Scheduled syncs**, in or out: every minute, 5/15/30 minutes, hour, 6/12 hours, day, week, or any number of minutes, hours or days. Runs never overlap; pause, run now, change, delete. The latest 30 runs are kept.

### API

- From 11 to 38 endpoints, documented in the OpenAPI spec (`/api/openapi.yaml`, Swagger UI at `/api/docs`):
  - bucket settings: `GET /api/buckets/{bucket}/settings`, `PUT …/quotas`, `…/cors`, `…/lifecycle`; `GET /api/buckets/{bucket}` adds size, objects, quotas and the scope of each key;
  - scopes and global keys: `GET /api/scopes`, `POST /api/keys` with `access`, `scope` and `buckets`, `PUT|DELETE /api/keys/{keyId}/all-buckets`, `scope` on `POST /api/buckets/{bucket}/keys`, and the buckets of a key on `GET /api/keys/{keyId}`;
  - `GET /api/providers`, `/api/connections` (CRUD, `check`, `buckets`);
  - `/api/transfers` (list, start, progress and log, `cancel`, `retry`, remove);
  - `/api/syncs` (CRUD, pause and resume, `run`).
- `POST /api/buckets/provision` takes an optional `scope` for the dedicated key (default `full`, as before).

### Server

- Migration `009` installs `/etc/cron.d/johnny-panel`, which runs the panel's scheduler every minute (scheduled syncs, keys for all buckets). `scripts/install-panel.sh` installs it on new servers.
- New `panel/.env` settings: `GARAGE_INTERNAL_ENDPOINT`, `JOHNNY_RCLONE_BINARY`, `JOHNNY_PHP_BINARY`, `JOHNNY_TRANSFER_CONCURRENCY`.

- **PHP 8.6.** New servers get PHP 8.6. Migration `010` moves existing servers from 8.5 with `scripts/switch-php.sh`: same extensions, FPM pools carried over, the panel checked on 8.6 before Caddy and `php` are switched; the 8.5 packages stay. On any problem the server stays on PHP 8.5, still supported. CI runs on 8.5 and 8.6.

- **PHP from packages.sury.org.** The ondrej/php PPA is being retired: it has no packages for Ubuntu 26.04, and on 22.04/24.04 its new Label stops `apt-get update`. `install-panel.sh` and `switch-php.sh` take PHP from [packages.sury.org/php](https://packages.sury.org/php/README.txt) (same maintainer, same packages) and remove the PPA from the apt sources (`scripts/lib/johnny-php-repo.sh`). Migration `011` moves existing servers over and tries the PHP 8.6 switch again where it could not run.

- **Dependencies** refreshed within their constraints: Laravel 13.43, Symfony 8.1.11 (security fixes in http-foundation, http-kernel, routing, serializer, mime, filesystem), nette for PHP 8.6. `composer audit` is clean.

### Upgrading from 1.2.x

Nothing to do: the nightly update (or *Update* on the Updates page) migrates the panel's database and runs migrations `009` (scheduler), `010` (PHP 8.6) and `011` (PHP from packages.sury.org). Existing buckets, keys and permissions are not touched.

## 1.2.1

- Composer dependency updates.

## 1.2.0

- Updater with release channels (stable, beta), nightly updates of Johnny and of the server, manual and forced updates, automatic rollback; the panel's Updates page.
