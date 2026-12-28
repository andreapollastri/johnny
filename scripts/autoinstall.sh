#!/usr/bin/env bash
# Interactive first-time setup: Garage + layout + default S3 keys + Caddy TLS + backup.json + cron.
# Run from repo root: sudo bash scripts/autoinstall.sh
# Point DNS A/AAAA for your chosen domain to this server BEFORE running (Let's Encrypt).
set -euo pipefail

die() { echo "Error: $*" >&2; exit 1; }

[[ "$(id -u)" -eq 0 ]] || die "Run as root (sudo)."

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

echo "=== Johnny autoinstall ==="
echo "This will install Garage, Caddy (HTTPS), rclone, and the johnny CLI."
read -r -p "Continue? [y/N] " ok
[[ "${ok,,}" == "y" ]] || exit 0

export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y python3 caddy rclone openssh-client curl ca-certificates openssl git jq

bash "${SCRIPT_DIR}/install.sh"

systemctl start johnny-garage.service
systemctl enable johnny-garage.service

bash "${SCRIPT_DIR}/bootstrap-single-node.sh"

parse_key_create() {
  local name="$1"
  local out
  out="$(sudo -u johnny johnny key create "$name" 2>&1)" || die "Failed to create key $name"
  KEY_ID="$(echo "$out" | sed -n 's/^[[:space:]]*Key ID:[[:space:]]*//p' | head -1 | tr -d '\r')"
  SECRET="$(echo "$out" | sed -n 's/^[[:space:]]*Secret key:[[:space:]]*//p' | head -1 | tr -d '\r')"
  [[ -n "$KEY_ID" && -n "$SECRET" ]] || die "Could not parse key output for $name"
}

sudo -u johnny johnny bucket create default 2>/dev/null || echo "Bucket 'default' may already exist."

install -d -m 0700 -o root -g root /etc/johnny/credentials

parse_key_create johnny-default
DEFAULT_KEY_ID="$KEY_ID"
DEFAULT_SECRET="$SECRET"

parse_key_create johnny-backup
BACKUP_KEY_ID="$KEY_ID"
BACKUP_SECRET="$SECRET"

umask 077
cat > /etc/johnny/credentials/default-s3.env <<EOF
# johnny-default — use with AWS CLI / SDK (HTTPS endpoint set after domain step)
export AWS_ACCESS_KEY_ID=${DEFAULT_KEY_ID}
export AWS_SECRET_ACCESS_KEY=${DEFAULT_SECRET}
export AWS_DEFAULT_REGION=johnny
export AWS_ENDPOINT_URL=https://PLACEHOLDER_DOMAIN
EOF

cat > /etc/johnny/credentials/backup-internal-s3.env <<EOF
# johnny-backup — used by nightly SFTP sync (local S3 only)
export JOHNNY_S3_ACCESS_KEY_ID=${BACKUP_KEY_ID}
export JOHNNY_S3_SECRET_ACCESS_KEY=${BACKUP_SECRET}
EOF
umask 022
chmod 600 /etc/johnny/credentials/default-s3.env /etc/johnny/credentials/backup-internal-s3.env

sudo -u johnny johnny bucket allow --read --write --owner default --key johnny-default
sudo -u johnny johnny bucket allow --read --key johnny-backup default

echo
echo "=== TLS / domain (Caddy + Let's Encrypt) ==="
read -r -p "Public domain for S3 API (DNS must already point here), e.g. storage.example.com: " DOMAIN
[[ -n "$DOMAIN" ]] || die "Domain is required."

sed -i.bak "s|https://PLACEHOLDER_DOMAIN|https://${DOMAIN}|" /etc/johnny/credentials/default-s3.env

install -d -m 0755 /var/www/johnny-static
install -m 0644 "${REPO_ROOT}/config/caddy-static/404.html" /var/www/johnny-static/404.html

if [[ -f /etc/caddy/Caddyfile ]]; then
  cp -a /etc/caddy/Caddyfile "/etc/caddy/Caddyfile.bak.$(date +%s)"
fi

# The access log exists before Caddy opens it: 0640, group www-data (the panel reads it), kept when rolled.
install -d -m 0755 /var/log/caddy
[[ -f /var/log/caddy/johnny-s3-access.log ]] || install -m 0640 -o caddy -g www-data /dev/null /var/log/caddy/johnny-s3-access.log 2>/dev/null || true

cat > /etc/caddy/johnny.caddy <<EOF
${DOMAIN} {
    # Signed calls on each bucket, for the usage charts of the panel (read by group www-data).
    log {
        output file /var/log/caddy/johnny-s3-access.log {
            roll_size 50MiB
            roll_keep 5
        }
        format json
    }

    # Public buckets: /_public/<bucket>/… through the local cache to Garage's website endpoint.
    @public_root path_regexp public_root ^/_public/([a-z0-9][a-z0-9.-]{1,61}[a-z0-9])$
    redir @public_root {path}/ 308
    @public_site path_regexp public_site ^/_public/([a-z0-9][a-z0-9.-]{1,61}[a-z0-9])(/.*)$
    handle @public_site {
        rewrite * {re.public_site.2}?{query}
        reverse_proxy 127.0.0.1:3920 {
            header_up Host {re.public_site.1}.web.localhost
        }
    }

    root * /var/www/johnny-static

    @friendly_anon {
        not header Authorization *
        not query X-Amz-Algorithm=*
        not query X-Amz-Credential=*
        not query X-Amz-Signature=*
    }
    handle @friendly_anon {
        rewrite * /404.html
        file_server
    }

    reverse_proxy 127.0.0.1:3900
}
EOF

if [[ ! -f /etc/caddy/Caddyfile ]]; then
  echo "import /etc/caddy/johnny.caddy" > /etc/caddy/Caddyfile
elif ! grep -q 'import /etc/caddy/johnny.caddy' /etc/caddy/Caddyfile; then
  echo "" >> /etc/caddy/Caddyfile
  echo "import /etc/caddy/johnny.caddy" >> /etc/caddy/Caddyfile
fi

systemctl enable caddy
systemctl restart caddy

echo
echo "=== Laravel panel (optional) ==="
PANEL_INSTALLED=0
read -r -p "Install web panel hostname [panel.${DOMAIN}]: " PANEL_DOMAIN_IN
PANEL_DOMAIN="${PANEL_DOMAIN_IN:-panel.$DOMAIN}"
read -r -p "Install Laravel panel now? [y/N] " panel_ok
if [[ "${panel_ok,,}" == "y" ]]; then
  PANEL_INSTALLED=1
  bash "${SCRIPT_DIR}/install-panel.sh" "$REPO_ROOT" "https://${PANEL_DOMAIN}"
  # The version install-panel.sh chose.
  PANEL_PHP="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
  cat > /etc/caddy/johnny-panel.caddy <<EOF
${PANEL_DOMAIN} {
    root * ${REPO_ROOT}/panel/public
    encode gzip zstd
    php_fastcgi unix//run/php/php${PANEL_PHP}-fpm.sock
    file_server
}
EOF
  if [[ -f /etc/caddy/Caddyfile ]] && ! grep -q 'import /etc/caddy/johnny-panel.caddy' /etc/caddy/Caddyfile; then
    echo "" >> /etc/caddy/Caddyfile
    echo "import /etc/caddy/johnny-panel.caddy" >> /etc/caddy/Caddyfile
  fi
  systemctl restart "php${PANEL_PHP}-fpm"
  systemctl reload caddy
  echo "Panel URL: https://${PANEL_DOMAIN}"
  echo "Create admin: sudo -u www-data php ${REPO_ROOT}/panel/artisan johnny:admin your@email.com 'password'"
fi

if [[ ! -f /etc/johnny/backup.json ]]; then
  install -m 0600 /dev/stdin /etc/johnny/backup.json <<'JSON'
{
  "version": 1,
  "retention_days": 90,
  "remote_base_path": "johnny-backups",
  "targets": []
}
JSON
fi

CRON_FILE="/etc/cron.d/johnny-nightly"
cat > "$CRON_FILE" <<'CRON'
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
SHELL=/bin/bash
# Nightly server update: every package to its newest version (SYSTEM_UPDATE in /etc/johnny/update.env)
0 2 * * * root /usr/local/bin/johnny update system --auto >> /var/log/johnny-update.log 2>&1
# Nightly Johnny update: the newest build of the channel (AUTO_UPDATE in /etc/johnny/update.env)
30 2 * * * root /usr/local/bin/johnny update apply --auto >> /var/log/johnny-update.log 2>&1
# Nightly SFTP backup + retention (primary VPS only)
0 3 * * * root /usr/local/share/johnny/scripts/johnny-nightly-backup.sh >> /var/log/johnny-nightly.log 2>&1
CRON
chmod 644 "$CRON_FILE"

touch /var/log/johnny-nightly.log /var/log/johnny-update.log
chmod 640 /var/log/johnny-nightly.log /var/log/johnny-update.log

echo
echo "=== Done ==="
echo "S3 endpoint: https://${DOMAIN}"
echo "Default app credentials: /etc/johnny/credentials/default-s3.env  (source before aws s3 ...)"
echo "Internal backup key file: /etc/johnny/credentials/backup-internal-s3.env"
echo "Manage SFTP backups: sudo johnny backup list | create | delete | update | run"
echo "Retention (days): sudo johnny backup set-retention 90"
echo "Logs: /var/log/johnny-nightly.log (backup), /var/log/johnny-update.log (updates)"
echo "Updates: the newest release every night at 02:30, server packages at 02:00 — sudo johnny update status | channel beta | auto off"
echo "Domains: to move the S3 API or the panel to another domain later — sudo johnny domains set --s3 DOMAIN --panel DOMAIN (or Settings → Domains in the panel)"
if [[ "${PANEL_INSTALLED:-0}" -eq 1 ]]; then
  echo "Web panel: https://${PANEL_DOMAIN}"
fi
