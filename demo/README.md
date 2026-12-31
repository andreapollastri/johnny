# Johnny local demo

A throwaway, fully local Johnny stack for trying the panel, developing it, and regenerating the
screenshots used in the README and on the website. Everything is real: a single-node **Garage**
cluster, about 1 GB of sample objects uploaded over the S3 API, keys and permissions created with the
Garage CLI, and a tenant provisioned through the panel's own REST API.

Nothing is installed system-wide. Garage data, credentials and the panel database live in
`demo/.state/`; the panel reads its settings from `panel/.env.demo` (both are git-ignored).

## Requirements

- [Garage](https://garagehq.deuxfleurs.fr/) 2.x in `PATH` (macOS: `brew install garage`; elsewhere use the
  release binary and set `GARAGE_BIN`)
- PHP 8.5 or 8.6, and Composer
- `curl` (7.75+, for `--aws-sigv4`) and `openssl`
- For screenshots only: Node.js 20+ and Google Chrome

## Start and stop

```bash
bash demo/up.sh            # first run: boots Garage, seeds data, starts the panel
bash demo/down.sh          # stop Garage and the panel, keep the data
bash demo/down.sh --wipe   # stop and delete everything (next up.sh starts from scratch)
```

`up.sh` is idempotent: run it again after `down.sh` and the same data comes back.

| What | Where |
|---|---|
| Panel | <http://127.0.0.1:8099> — `demo@johnny.test` / `johnny-demo` |
| S3 endpoint | `http://127.0.0.1:13900`, region `johnny`, path-style |
| App credentials | `demo/.state/credentials/default-s3.env` |
| Tenant credentials (from the API) | `demo/.state/credentials/tenant-acme.json` |
| Garage CLI | `demo/.state/bin/johnny bucket list` |
| Logs | `demo/.state/logs/` |

Ports avoid a real install (3900–3903) and can be changed with `JOHNNY_DEMO_S3_PORT`,
`JOHNNY_DEMO_RPC_PORT`, `JOHNNY_DEMO_ADMIN_PORT` and `JOHNNY_DEMO_PANEL_PORT`.

## What gets seeded

| Bucket | Content | Keys with access |
|---|---|---|
| `default` | avatars, contracts, a quarterly report | system keys |
| `website-assets` | HTML, CSS/JS bundles, images, fonts | `web-frontend` (R), `ci-pipeline` (RWO) |
| `media-library` | product videos, 30 photos, podcast episodes (~500 MB) | `web-frontend` (R) |
| `db-backups` | a week of Postgres dumps + a Redis snapshot (~430 MB) | `backup-agent` (RW) |
| `invoices-2026` | 140 PDF invoices in monthly folders | `billing-service` (RW) |
| `app-logs` | nginx, Laravel and worker logs | `log-shipper` (W), `analytics-etl` (R) |
| `customer-exports` | CSV exports | `billing-service` (RW), `analytics-etl` (R) |
| `tenant-acme` | created with `POST /api/buckets/provision`, files uploaded with the returned key | its own key (RWO) |

Object contents are random bytes, except the 30 photos, which are the six landscapes of
`demo/photos/` so the file browser has pictures to preview; names, folders and sizes are realistic and
deterministic, so screenshots look the same on every machine.

Then `demo/seed-panel.php` fills the panel:

- **Users**: Marta Rossi (*user*, on `invoices-2026` and `website-assets`) and Luca Bianchi (*admin*).
- **A mirror** of `db-backups`, run for real with rclone (every day kept 7 days, every week kept 60).
- **A public bucket**: `website-assets` on `cdn.acme.test`, with cache rules. The nginx cache and the
  Caddy sites of a server are not there: the page shows the settings, the address does not answer.
- **Three backup checks**, run for real — the Postgres dumps, the Redis snapshot (a real gzip) and the
  October invoices: all three pass, until `demo/attack.php`.
- **A size limit** on `website-assets` (2.5 GB, 5,000 objects) and an **expiry rule** on `app-logs`
  (`nginx/` after 30 days, unfinished uploads after 7).
- **Notifications** and **30 days of usage history** (generated, the same on every machine), so the
  Usage tab has charts from the first minute.
- **The Updates page** reads `demo/.state/update-state.json`, a quiet night written by `up.sh`; its
  buttons answer with an error, as the demo cannot update itself.

## How the panel talks to Garage here

On a server the panel runs `sudo -n -u johnny /usr/local/bin/johnny …`. The demo points
`JOHNNY_CLI_BINARY` at `demo/.state/bin/johnny` (a two-line wrapper around `garage -c …`) and leaves
`JOHNNY_CLI_SUDO_USER` empty, so the exact same code paths run without root.

## Regenerate the screenshots

```bash
bash demo/up.sh
npm --prefix demo install
node demo/screenshots.mjs            # writes docs/img/*.jpg
```

Run it on a fresh demo (`bash demo/down.sh --wipe && bash demo/up.sh`): it ends with `demo/attack.php`,
for the pictures of the night db-backups is emptied. `NO_ATTACK=1` skips that part.

The script signs in, captures every page in light mode (plus dashboard, file browser and
transfers in dark mode), creates and deletes a temporary read-only key for all buckets to show
the one-time credentials card, and starts and cancels a 2FA enrolment to show the QR code. For
the Transfers pages it connects the demo to itself as "another Johnny", creates a sync from
`website-assets` into `website-assets-copy`, captures it and removes sync and connection again;
this part needs `rclone` and is skipped with a message when something is missing.

The pictures in `docs/img` for 2.0 were first made from the panel's views with sample data;
running the script replaces them with captures of the live demo, with the same file names. Set `CHROME_PATH` to use a Chromium build instead of
Google Chrome.

## Transfers and scheduled syncs in the demo

Transfers need `rclone` on the `PATH` (`brew install rclone`, `apt install rclone`). To try them
without another provider, add a connection of type **Johnny** that points at the demo's own S3
endpoint with the demo key, and copy one bucket into another.

`demo/up.sh` also starts the panel's scheduler (`php artisan schedule:work`, stopped by `down.sh`), as
cron does on a server: scheduled syncs, mirror runs, backup checks, the activity check and the usage
charts run on their own. A queue worker runs beside it, for the operations in the background: empty a
bucket, delete a folder, download or extract a ZIP, and follow it from any page.

## The night a key is stolen

```bash
php demo/attack.php
```

Server A backs up to `db-backups` with the `backup-agent` key. The script plays the night someone breaks
into it: with that key it deletes every object in `db-backups` through the S3 API, as an attacker would.
Then the panel does what it does on a server, with its own code: the activity check raises *Many files
deleted from db-backups*, the mirror runs and freezes its history instead of following the deletion,
and the backup checks fail. Open the bell, the Mirror tab of `db-backups` and `db-backups-mirror` →
`history/`: last night's dumps are all there. `bash demo/down.sh --wipe && bash demo/up.sh` starts over.

## Sample transfers for the screenshots

A laptop has no DigitalOcean Spaces, R2 or office NAS, so the Transfers pages would show nothing to
look at. `php demo/showcase.php transfers` writes four sample connections, four syncs, their runs and
one import at work straight into the panel's database; `php demo/showcase.php clean` removes them.
`demo/screenshots.mjs` stages them, takes its pictures and cleans up — none of them is due while they
exist, so the scheduler never tries to reach those providers.
