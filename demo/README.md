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
- **Three backup checks**, run for real: the Postgres dumps pass, this month's invoices and the Redis
  snapshot (random bytes, not gzip) fail — so the bell has something to say.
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

The demo has no cron: scheduled syncs start while a Transfers page is open. To run them like a
server does, keep the scheduler going in another terminal:

```bash
cd panel && php artisan schedule:work
```
