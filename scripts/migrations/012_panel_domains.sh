#!/usr/bin/env bash
# Migration 012 — Settings → Domains in the panel (scripts/johnny-domains): the domains of the
# S3 API and of the panel, changed from the panel or with `sudo johnny domains set`.
#   - /etc/sudoers.d/johnny-panel: the panel may run `johnny domains status` and
#     `johnny domains start` as root (exact lines; the new domain comes on standard input)
#   - /var/lib/johnny-domains and a first status, so the page has something to show
# Only where the panel is installed. Safe to run more than once.
set -euo pipefail

REPO_ROOT="${REPO_ROOT:?REPO_ROOT must be set}"
SUDOERS="/etc/sudoers.d/johnny-panel"
SUDOERS_EXAMPLE="${REPO_ROOT}/config/johnny-panel.sudoers.example"

# The panel's sudoers file, for the PHP-FPM user it already names (www-data unless it was changed by hand).
if [[ -f "$SUDOERS" && -f "$SUDOERS_EXAMPLE" ]] && ! grep -q 'johnny domains status' "$SUDOERS"; then
  fpm_user="$(sed -n 's/^\([a-z_][a-z0-9_-]*\)[[:space:]]\{1,\}ALL=(johnny).*/\1/p' "$SUDOERS" | head -n1)"
  fpm_user="${fpm_user:-www-data}"
  tmp="$(mktemp)"
  sed "s/^www-data\([[:space:]]\)/${fpm_user}\1/" "$SUDOERS_EXAMPLE" >"$tmp"
  if visudo -cf "$tmp" >/dev/null; then
    install -m 0440 "$tmp" "$SUDOERS"
    echo "012: $SUDOERS → the panel may read and change the domains (user $fpm_user)"
  else
    echo "012: the new sudoers rules did not validate — $SUDOERS left unchanged." >&2
  fi
  rm -f "$tmp"
fi

install -d -m 0755 /var/lib/johnny-domains

# The first status writes where the S3 API and the panel answer now.
if [[ -x /usr/local/bin/johnny ]]; then
  /usr/local/bin/johnny domains status >/dev/null 2>&1 \
    || echo "012: the domains could not be read this time; the panel reads them again when Settings → Domains is opened."
fi

echo "012: Done. Domains: Settings → Domains in the panel, or sudo johnny domains status | set --s3 DOMAIN --panel DOMAIN."
