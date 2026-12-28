#!/usr/bin/env bash
# The cache of public buckets: nginx, on 127.0.0.1:3920 only, in front of Garage's website endpoint.
# Caddy keeps ports 80 and 443. Its real configuration is written by scripts/johnny_public.py.
# Sourced by install-panel.sh, update.sh and migration 014.

PUBLIC_CACHE_CONF="/etc/nginx/conf.d/johnny-public.conf"

# public_cache_ready — nginx is here and has its part for public buckets.
public_cache_ready() {
  command -v nginx >/dev/null 2>&1 && [[ -f "$PUBLIC_CACHE_CONF" ]]
}

# ensure_public_cache — nginx installed, without its default site, answering 404 on 127.0.0.1:3920
# until a bucket is public. What goes wrong is said on stderr and never stops the caller: only
# public buckets depend on it. Safe to run more than once.
ensure_public_cache() {
  if ! command -v nginx >/dev/null 2>&1; then
    local policy=/usr/sbin/policy-rc.d had_policy=0 log
    export DEBIAN_FRONTEND=noninteractive
    log="$(mktemp)"
    # Do not let the package start nginx on port 80, which Caddy holds.
    [[ -e "$policy" ]] && had_policy=1
    [[ $had_policy = 1 ]] || { printf '#!/bin/sh\nexit 101\n' > "$policy"; chmod 0755 "$policy"; }
    apt-get update -q >/dev/null 2>&1 || true
    if apt-get install -y -q -o DPkg::Lock::Timeout=120 nginx-light >"$log" 2>&1 \
      || apt-get install -y -q -o DPkg::Lock::Timeout=120 nginx >"$log" 2>&1; then
      echo "public buckets: nginx installed (their cache)"
    else
      echo "public buckets: nginx could not be installed, they are not available until it is (sudo johnny update ensure tries again):" >&2
      tail -n 5 "$log" >&2
    fi
    rm -f "$log"
    [[ $had_policy = 1 ]] || rm -f "$policy"
  fi
  command -v nginx >/dev/null 2>&1 || return 0

  rm -f /etc/nginx/sites-enabled/default
  install -d -m 0755 -o www-data -g www-data /var/cache/johnny-public
  install -d -m 0755 /var/lib/johnny-public /etc/nginx/conf.d
  if [[ ! -f "$PUBLIC_CACHE_CONF" ]]; then
    printf 'server {\n    listen 127.0.0.1:3920 default_server;\n    server_name _;\n    return 404;\n}\n' > "$PUBLIC_CACHE_CONF"
  fi
  if nginx -t >/dev/null 2>&1; then
    systemctl enable --now nginx >/dev/null 2>&1 && systemctl reload-or-restart nginx >/dev/null 2>&1 || echo "public buckets: nginx did not start; see journalctl -u nginx." >&2
  else
    echo "public buckets: nginx -t refused its configuration; see nginx -t." >&2
  fi
}
