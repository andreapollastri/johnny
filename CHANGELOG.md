# Changelog

All notable changes to Johnny. Versions follow the release tags; the updater installs them on the stable channel.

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
