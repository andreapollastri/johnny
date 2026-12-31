#!/usr/bin/env bash
# Move the panel to another PHP version, side by side with the one it runs on now.
#   sudo bash scripts/switch-php.sh [/path/to/johnny] [latest|8.6]
#
# latest (the default) is the newest final release that packages.sury.org has for this system and
# that the panel's composer.lock accepts. It never goes back to an older one; where the newest does
# not work, the next one is tried. Every Johnny update and every server update runs it, so a new
# PHP arrives on its own. To stay on a version, pin the newer ones to -1 in /etc/apt/preferences.d.
#
# Installs the new php-fpm with the same extensions, carries the FPM pools over, checks that the
# panel boots on it, points Caddy at the new socket, checks that the panel answers, points the
# `php` command at the new binary, and stops the old php-fpm (its packages stay). If a step fails,
# the server keeps running the old version.
# Exit codes: 0 switched or nothing to do, 2 not switched (the reason is printed). Safe to rerun.
set -euo pipefail

REPO_ROOT="${1:-${REPO_ROOT:-/opt/johnny}}"
TARGET="${2:-latest}"
PANEL_DIR="${REPO_ROOT}/panel"
INSTALLED=0
WAS_ACTIVE=0

say() { echo "php ${TARGET}: $*"; }
keep() {
  # Nothing of the new version is left running, unless something else was using it already.
  if (( INSTALLED == 1 && WAS_ACTIVE == 0 )); then systemctl disable --now "php${TARGET}-fpm" >/dev/null 2>&1 || true; fi
  say "$* — the panel stays on PHP ${CURRENT:-its current version}."
  exit 2
}

[[ "$(id -u)" -eq 0 ]] || { echo "Run as root." >&2; exit 1; }
[[ "$TARGET" == latest || "$TARGET" =~ ^[0-9]+\.[0-9]+$ ]] || { echo "Not a PHP version: $TARGET" >&2; exit 1; }

if [[ ! -f "${PANEL_DIR}/artisan" || ! -f "${PANEL_DIR}/.env" ]]; then
  say "the panel is not installed here — nothing to switch."
  exit 0
fi

# shellcheck source=lib/johnny-php-repo.sh
source "${REPO_ROOT}/scripts/lib/johnny-php-repo.sh"

# The version the panel runs on: the php-fpm socket Caddy talks to, or the newest php-fpm installed.
CURRENT="$(caddy_php_version)"
if [[ -z "$CURRENT" ]]; then
  CURRENT="$(ls -d /etc/php/*/fpm 2>/dev/null | sed -E 's#/etc/php/([0-9.]+)/fpm#\1#' | sort -V | tail -n1 || true)"
fi

if [[ "$CURRENT" == "$TARGET" ]]; then
  say "already in use."
  exit 0
fi

export DEBIAN_FRONTEND=noninteractive
apt_get() { apt-get -o DPkg::Lock::Timeout=120 "$@"; }

# The packages come from packages.sury.org/php; the retired ondrej/php PPA is taken out of the
# sources.
ensure_php_repo || keep "the PHP repository (packages.sury.org/php) could not be set up"
apt_get update -q >/dev/null || keep "apt-get update failed"

if [[ "$TARGET" == latest ]]; then
  versions="$(panel_php_versions "$REPO_ROOT")" || keep "the versions of PHP could not be read"
  [[ -n "$versions" ]] || keep "the PHP repository has no version the panel supports for this system"
  missed=0
  for version in $versions; do
    # From here on they are the one in use, or older.
    if [[ -n "$CURRENT" && "$(printf '%s\n%s\n' "$CURRENT" "$version" | sort -V | tail -n1)" == "$CURRENT" ]]; then break; fi
    if bash "$0" "$REPO_ROOT" "$version"; then exit 0; fi
    missed=1
  done
  (( missed == 0 )) || exit 2
  say "the panel already runs on the newest one it supports (${CURRENT})."
  exit 0
fi

# 1. The packages: the same extensions the current version has, plus what the panel needs.
apt-cache show "php${TARGET}-fpm" >/dev/null 2>&1 || keep "php${TARGET}-fpm is not in the PHP repository for this system yet"

packages=("php${TARGET}-fpm" "php${TARGET}-cli" "php${TARGET}-mbstring" "php${TARGET}-xml" "php${TARGET}-curl" \
  "php${TARGET}-zip" "php${TARGET}-sqlite3" "php${TARGET}-bcmath" "php${TARGET}-intl")
if [[ -n "$CURRENT" ]]; then
  while read -r pkg; do
    candidate="php${TARGET}-${pkg#php"${CURRENT}"-}"
    # Only what exists for the new version (some extensions arrive later, or never).
    if apt-cache show "$candidate" >/dev/null 2>&1; then packages+=("$candidate"); fi
  done < <(dpkg-query -W -f='${binary:Package} ${Status}\n' "php${CURRENT}-*" 2>/dev/null \
    | awk '$NF == "installed" {print $1}' | grep -vE -- "-(fpm|cli|common|dev|dbg)$" || true)
fi
mapfile -t packages < <(printf '%s\n' "${packages[@]}" | sort -u)

# Left to itself, the `php` command (cron, artisan, composer) follows the newest package: it stays
# on the current version until the new one has passed every check.
if [[ -n "$CURRENT" && -x "/usr/bin/php${CURRENT}" ]]; then
  update-alternatives --set php "/usr/bin/php${CURRENT}" >/dev/null 2>&1 || true
fi
if systemctl is-active --quiet "php${TARGET}-fpm"; then WAS_ACTIVE=1; fi

say "installing ${packages[*]}"
INSTALLED=1
apt_get install -y -q "${packages[@]}" >/dev/null || keep "the packages could not be installed"
command -v "php${TARGET}" >/dev/null || keep "php${TARGET} is not on the PATH after the install"

# 2. The FPM pools: the ones of the current version, pointed at the new socket.
if [[ -n "$CURRENT" && -d "/etc/php/${CURRENT}/fpm/pool.d" ]]; then
  for pool in "/etc/php/${CURRENT}/fpm/pool.d/"*.conf; do
    [[ -f "$pool" ]] || continue
    sed "s#php${CURRENT}#php${TARGET}#g; s#/php/${CURRENT}/#/php/${TARGET}/#g" "$pool" > "/etc/php/${TARGET}/fpm/pool.d/$(basename "$pool")"
  done
  if [[ -f "/usr/lib/php/${CURRENT}/php.ini-production" ]] && ! cmp -s "/etc/php/${CURRENT}/fpm/php.ini" "/usr/lib/php/${CURRENT}/php.ini-production"; then
    say "note: /etc/php/${CURRENT}/fpm/php.ini has changes of yours, which are not carried over: add them to /etc/php/${TARGET}/fpm/php.ini"
  fi
fi
"php-fpm${TARGET}" -t >/dev/null 2>&1 || keep "the FPM configuration does not validate (php-fpm${TARGET} -t)"

# 3. Composer must accept the new version, or the next update stops at `composer install`; and the
# panel must boot on it before anything points at it.
if composer="$(command -v composer)" && [[ -f "${PANEL_DIR}/composer.lock" ]]; then
  COMPOSER_ALLOW_SUPERUSER=1 "php${TARGET}" "$composer" check-platform-reqs --lock --no-dev --no-plugins --no-interaction \
    --working-dir="$PANEL_DIR" >/dev/null 2>&1 \
    || keep "the panel's packages do not support it (php${TARGET} composer check-platform-reqs --lock --no-dev)"
fi
# shellcheck source=lib/johnny-wwwdata.sh
source "${REPO_ROOT}/scripts/lib/johnny-wwwdata.sh"
run_wwwdata "php${TARGET}" "${PANEL_DIR}/artisan" about --only=environment >/dev/null 2>&1 \
  || keep "the panel does not boot on PHP ${TARGET} (php${TARGET} artisan about)"

systemctl enable "php${TARGET}-fpm" >/dev/null 2>&1 || true
systemctl restart "php${TARGET}-fpm" || keep "php${TARGET}-fpm does not start"
for _ in $(seq 1 20); do [[ -S "/run/php/php${TARGET}-fpm.sock" ]] && break; sleep 0.5; done
[[ -S "/run/php/php${TARGET}-fpm.sock" ]] || keep "php${TARGET}-fpm has no socket at /run/php/php${TARGET}-fpm.sock"

# panel_code — what the panel answers on /up through this server's Caddy (000: nothing)
panel_code() {
  local url host port=80
  url="$(sed -n 's/^APP_URL=//p' "${PANEL_DIR}/.env" | tail -n1 | tr -d "\"'")"
  host="$(sed -E 's#^[a-z]+://([^/:]+).*#\1#' <<<"$url")"
  [[ "$url" == https://* ]] && port=443
  curl -s -o /dev/null -w '%{http_code}' --max-time 10 --resolve "${host}:${port}:127.0.0.1" "${url%/}/up" || true
}

# 4. Caddy: every php-fpm socket of the old version becomes the new one, validated before reload.
# If the panel answered before and no longer does, everything goes back.
if [[ -n "$CURRENT" ]]; then
  mapfile -t caddy_files < <(grep -rlE "php${CURRENT//./\\.}-fpm\.sock" /etc/caddy 2>/dev/null || true)
  if (( ${#caddy_files[@]} > 0 )); then
    before="$(panel_code)"
    backup="$(mktemp -d)"
    put_back() {
      local f
      for f in "${caddy_files[@]}"; do cp -p "$backup/$(echo "$f" | tr '/' '_')" "$f"; done
      rm -rf "$backup"
    }
    for f in "${caddy_files[@]}"; do
      cp -p "$f" "$backup/$(echo "$f" | tr '/' '_')"
      sed -i "s#php${CURRENT}-fpm\.sock#php${TARGET}-fpm.sock#g" "$f"
    done
    if ! caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile >/dev/null 2>&1; then
      put_back
      keep "the Caddy configuration did not validate with the new socket (put back as it was)"
    fi
    systemctl reload caddy || systemctl restart caddy
    if [[ "$before" == 200 ]]; then
      for _ in 1 2 3 4 5; do after="$(panel_code)"; [[ "$after" == 200 ]] && break; sleep 2; done
      if [[ "$after" != 200 ]]; then
        put_back
        systemctl reload caddy || systemctl restart caddy
        keep "the panel answered ${after} on PHP ${TARGET} (Caddy put back as it was)"
      fi
    fi
    rm -rf "$backup"
    say "Caddy now talks to php${TARGET}-fpm (${caddy_files[*]})"
  fi
fi

# 5. The `php` command (cron, artisan, composer, the queue workers) and the panel's caches.
update-alternatives --set php "/usr/bin/php${TARGET}" >/dev/null 2>&1 || true
run_wwwdata php "${PANEL_DIR}/artisan" config:cache >/dev/null 2>&1 || true
# The queue workers are still on the old one.
# shellcheck source=lib/johnny-worker.sh
source "${REPO_ROOT}/scripts/lib/johnny-worker.sh"
restart_worker

# 6. The old php-fpm stops, unless another web server of this machine still talks to it; its
# packages stay.
if [[ -n "$CURRENT" ]] && systemctl list-unit-files "php${CURRENT}-fpm.service" >/dev/null 2>&1; then
  # Only what is enabled: the package itself leaves a file in apache2/conf-available.
  if grep -RqsF "php${CURRENT}-fpm.sock" /etc/nginx/nginx.conf /etc/nginx/conf.d /etc/nginx/sites-enabled \
    /etc/apache2/apache2.conf /etc/apache2/conf-enabled /etc/apache2/sites-enabled; then
    say "php${CURRENT}-fpm keeps running: nginx or Apache still uses it."
  else
    systemctl disable --now "php${CURRENT}-fpm" >/dev/null 2>&1 || true
  fi
fi

say "done: the panel runs on PHP $(php -r 'echo PHP_VERSION;')${CURRENT:+ (was ${CURRENT}; to remove it: apt-get purge 'php${CURRENT}-*')}."
