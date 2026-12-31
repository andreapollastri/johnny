#!/usr/bin/env bash
# Migration 015 — Johnny 2.6.2: the new page a browser finds on the S3 domain, which says how to connect.
# Copies config/caddy-static/404.html over the one Caddy serves. Safe to run more than once.
set -euo pipefail

REPO_ROOT="${REPO_ROOT:?REPO_ROOT must be set}"
SRC="$REPO_ROOT/config/caddy-static/404.html"
DEST_DIR="/var/www/johnny-static"

[[ -f "$SRC" ]] || {
  echo "015: Source missing ($SRC) — skipping."
  exit 0
}

install -d -m 0755 "$DEST_DIR"
install -m 0644 "$SRC" "$DEST_DIR/404.html"

echo "015: Done. The S3 domain shows how to connect, to whoever opens it in a browser."
