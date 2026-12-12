#!/usr/bin/env bash
# Migration 013 — Johnny 2.3: mirrored buckets, backup checks, decrypting files for download and
# alerts on unusual activity.
#   - the tools that test and open archives: 7z, zstd, bzip2, xz, gpg, age, openssl
#   - GARAGE_METRICS_TOKEN in panel/.env (from /etc/johnny/garage.toml): the panel counts the
#     delete and write calls on the S3 API
#   - /var/lib/johnny-backup, where the nightly backup writes how it went (read by the panel)
# Safe to run more than once.
set -euo pipefail

REPO_ROOT="${REPO_ROOT:?REPO_ROOT must be set}"
PANEL_DIR="$REPO_ROOT/panel"
ENV_FILE="$PANEL_DIR/.env"
GARAGE_TOML="/etc/johnny/garage.toml"

missing=()
for tool in 7z:p7zip-full zstd:zstd bzip2:bzip2 xz:xz-utils gpg:gnupg openssl:openssl; do
  command -v "${tool%%:*}" >/dev/null 2>&1 || missing+=("${tool#*:}")
done
if ((${#missing[@]})); then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -q >/dev/null 2>&1 || true
  apt-get install -y -q "${missing[@]}" >/dev/null && echo "013: installed ${missing[*]}" \
    || echo "013: could not install ${missing[*]}: archives of those kinds cannot be tested or opened." >&2
fi
if ! command -v age >/dev/null 2>&1; then
  DEBIAN_FRONTEND=noninteractive apt-get install -y -q age >/dev/null 2>&1 && echo "013: installed age" \
    || echo "013: age is not available on this release: .age files cannot be decrypted in the panel."
fi

install -d -m 0755 /var/lib/johnny-backup

if [[ -f "$ENV_FILE" && -f "$GARAGE_TOML" ]] && ! grep -q '^GARAGE_METRICS_TOKEN=' "$ENV_FILE"; then
  token="$(sed -n 's/^metrics_token[[:space:]]*=[[:space:]]*"\(.*\)"/\1/p' "$GARAGE_TOML" | head -n1)"
  if [[ -n "$token" ]]; then
    printf '%s\n' "GARAGE_METRICS_TOKEN=${token}" >> "$ENV_FILE"
    chown www-data:www-data "$ENV_FILE" 2>/dev/null || true
    chmod 600 "$ENV_FILE"
    echo "013: GARAGE_METRICS_TOKEN set in panel/.env"
  else
    echo "013: no metrics_token in $GARAGE_TOML: only drops in the buckets are watched, not the S3 calls."
  fi
fi

echo "013: Done. New in the panel: Mirror tab on buckets, Settings → Backup checks, Unusual activity in Settings → Notifications."
