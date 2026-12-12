#!/usr/bin/env bash
# Migration 014 — Johnny 2.4: usage charts of the buckets, and public buckets.
#   - the S3 site of Caddy writes a JSON access log, /var/log/caddy/johnny-s3-access.log, that the
#     panel (group www-data) reads to count the calls on each bucket; created 0640 caddy:www-data
#     before Caddy opens it, so its rolled files keep that mode
#   - the S3 site serves public buckets at /_public/<bucket>/ through a local cache
#   - nginx, on 127.0.0.1:3920 only, is that cache (in front of Garage's website endpoint); its
#     default site is removed, Caddy keeps ports 80 and 443
#   - `johnny public status | apply | purge` as root for the panel: three exact sudoers lines
# Safe to run more than once. Every Caddy change is checked and put back when refused.
set -euo pipefail

REPO_ROOT="${REPO_ROOT:?REPO_ROOT must be set}"
S3_CADDY="/etc/caddy/johnny.caddy"
LOG="/var/log/caddy/johnny-s3-access.log"
SUDOERS="/etc/sudoers.d/johnny-panel"
SUDOERS_EXAMPLE="${REPO_ROOT}/config/johnny-panel.sudoers.example"
FPM_USER=www-data
if [[ -f "$SUDOERS" ]]; then
  FPM_USER="$(sed -n 's/^\([a-z_][a-z0-9_-]*\)[[:space:]]\{1,\}ALL=(johnny).*/\1/p' "$SUDOERS" | head -n1)"
  FPM_USER="${FPM_USER:-www-data}"
fi

# --- nginx, the cache of public buckets, without its default site and only on 127.0.0.1:3920
if ! command -v nginx >/dev/null 2>&1; then
  export DEBIAN_FRONTEND=noninteractive
  # Do not let the package start nginx on port 80, which Caddy holds.
  policy=/usr/sbin/policy-rc.d
  had_policy=0; [[ -e "$policy" ]] && had_policy=1
  [[ $had_policy = 1 ]] || { printf '#!/bin/sh\nexit 101\n' > "$policy"; chmod 0755 "$policy"; }
  apt-get update -q >/dev/null 2>&1 || true
  if apt-get install -y -q nginx-light >/dev/null 2>&1 || apt-get install -y -q nginx >/dev/null 2>&1; then
    echo "014: nginx installed (the cache of public buckets)"
  else
    echo "014: nginx could not be installed: public buckets are not available until it is." >&2
  fi
  [[ $had_policy = 1 ]] || rm -f "$policy"
fi
if command -v nginx >/dev/null 2>&1; then
  rm -f /etc/nginx/sites-enabled/default
  install -d -m 0755 -o www-data -g www-data /var/cache/johnny-public
  install -d -m 0755 /var/lib/johnny-public
  if [[ ! -f /etc/nginx/conf.d/johnny-public.conf ]]; then
    printf 'server {\n    listen 127.0.0.1:3920 default_server;\n    server_name _;\n    return 404;\n}\n' > /etc/nginx/conf.d/johnny-public.conf
  fi
  if nginx -t >/dev/null 2>&1; then
    systemctl enable --now nginx >/dev/null 2>&1 && systemctl reload-or-restart nginx >/dev/null 2>&1 || echo "014: nginx did not start; see journalctl -u nginx." >&2
  else
    echo "014: nginx -t refused its configuration; see nginx -t." >&2
  fi
fi

# --- the S3 site: access log and /_public/
if [[ -f "$S3_CADDY" ]] && grep -q 'reverse_proxy 127.0.0.1:3900' "$S3_CADDY"; then
  install -d -m 0755 /var/log/caddy
  if [[ ! -f "$LOG" ]]; then
    install -m 0640 -o caddy -g "$FPM_USER" /dev/null "$LOG" 2>/dev/null || install -m 0640 /dev/null "$LOG"
  fi

  if ! grep -q 'johnny-s3-access.log' "$S3_CADDY" || ! grep -q '/_public/' "$S3_CADDY"; then
    backup="${S3_CADDY}.bak.$(date +%s)"
    cp -a "$S3_CADDY" "$backup"
    tmp="$(mktemp)"
    awk -v log_block="$(grep -q 'johnny-s3-access.log' "$S3_CADDY" && echo 0 || echo 1)" \
        -v public_block="$(grep -q '/_public/' "$S3_CADDY" && echo 0 || echo 1)" '
      !done && /^[A-Za-z0-9.-]+(,[ \t]*[A-Za-z0-9.-]+)*[ \t]*\{[ \t]*$/ {
        print
        if (log_block == 1) {
          print ""
          print "    # Signed calls on each bucket, for the usage charts of the panel (read by group www-data)."
          print "    log {"
          print "        output file /var/log/caddy/johnny-s3-access.log {"
          print "            roll_size 50MiB"
          print "            roll_keep 5"
          print "        }"
          print "        format json"
          print "    }"
        }
        if (public_block == 1) {
          print ""
          print "    # Public buckets: /_public/<bucket>/… through the local cache to Garage'"'"'s website endpoint."
          print "    @public_root path_regexp public_root ^/_public/([a-z0-9][a-z0-9.-]{1,61}[a-z0-9])$"
          print "    redir @public_root {path}/ 308"
          print "    @public_site path_regexp public_site ^/_public/([a-z0-9][a-z0-9.-]{1,61}[a-z0-9])(/.*)$"
          print "    handle @public_site {"
          print "        rewrite * {re.public_site.2}?{query}"
          print "        reverse_proxy 127.0.0.1:3920 {"
          print "            header_up Host {re.public_site.1}.web.localhost"
          print "        }"
          print "    }"
        }
        done = 1
        next
      }
      { print }' "$S3_CADDY" > "$tmp"
    cat "$tmp" > "$S3_CADDY"
    rm -f "$tmp"
    if caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1; then
      systemctl reload caddy >/dev/null 2>&1 || true
      echo "014: $S3_CADDY → access log and /_public/ (backup: $backup)"
    else
      cp -a "$backup" "$S3_CADDY"
      echo "014: Caddy refused the new $S3_CADDY: left as it was. Usage charts show sizes only; public buckets have no default address." >&2
    fi
  fi
else
  echo "014: $S3_CADDY is not Johnny's (or was changed by hand): add the access log and /_public/ by hand, see config/caddy-johnny.caddy.example."
fi

# --- the panel may run `johnny public status | apply | purge` as root
if [[ -f "$SUDOERS" && -f "$SUDOERS_EXAMPLE" ]] && ! grep -q 'johnny public apply' "$SUDOERS"; then
  tmp="$(mktemp)"
  sed "s/^www-data\([[:space:]]\)/${FPM_USER}\1/" "$SUDOERS_EXAMPLE" >"$tmp"
  if visudo -cf "$tmp" >/dev/null; then
    install -m 0440 "$tmp" "$SUDOERS"
    echo "014: $SUDOERS → the panel may apply public buckets (user $FPM_USER)"
  else
    echo "014: the new sudoers rules did not validate — $SUDOERS left unchanged." >&2
  fi
  rm -f "$tmp"
fi

echo "014: Done. New in the panel: the Usage tab of each bucket, and public buckets (admins)."
