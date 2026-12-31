#!/usr/bin/env bash
# The panel's queue workers, kept running by supervisor: they empty buckets, delete folders, and
# prepare and extract ZIPs. Without them the scheduler does that work, one operation at a time.
# Sourced by install-panel.sh, update.sh and switch-php.sh.

WORKER_CONF="/etc/supervisor/conf.d/johnny-worker.conf"

# ensure_worker /path/to/panel [user] — supervisor installed, and the workers running the code and
# the PHP of now. What goes wrong is said on stderr and never stops the caller. Safe to rerun.
ensure_worker() {
  local panel_dir="$1" user="${2:-www-data}" log tmp
  if ! command -v supervisorctl >/dev/null 2>&1; then
    log="$(mktemp)"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q >/dev/null 2>&1 || true
    if apt-get install -y -q -o DPkg::Lock::Timeout=120 supervisor >"$log" 2>&1; then
      echo "operations: supervisor installed (it runs their queue workers)"
    else
      echo "operations: supervisor could not be installed, the scheduler runs them until it is (sudo johnny update ensure tries again):" >&2
      tail -n 5 "$log" >&2
    fi
    rm -f "$log"
  fi
  command -v supervisorctl >/dev/null 2>&1 || return 0

  tmp="$(mktemp)"
  # --timeout=0: a large bucket takes what it takes. On a stop the worker leaves the operation at a
  # safe point, well within stopwaitsecs, and the next one carries on from there. --max-time: a
  # fresh process every hour. /usr/bin/php is the version switch-php.sh chose.
  cat >"$tmp" <<CONF
; Johnny panel: the queue workers of long operations on buckets.
; Written by Johnny (scripts/lib/johnny-worker.sh): changes are overwritten on update.
[program:johnny-worker]
command=/usr/bin/php ${panel_dir}/artisan queue:work operations --queue=operations --name=supervisor --sleep=1 --tries=1 --timeout=0 --max-time=3600 --memory=256
process_name=%(program_name)s_%(process_num)02d
numprocs=2
directory=${panel_dir}
user=${user}
autostart=true
autorestart=true
startsecs=1
startretries=10
stopsignal=TERM
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/log/johnny-worker.log
stdout_logfile_maxbytes=5MB
stdout_logfile_backups=2
CONF
  install -d -m 0755 /etc/supervisor/conf.d
  install -m 0644 "$tmp" "$WORKER_CONF"
  rm -f "$tmp"

  systemctl enable --now supervisor >/dev/null 2>&1 || true
  # Only Johnny's program: the server may run others.
  if supervisorctl reread >/dev/null 2>&1 && supervisorctl update johnny-worker >/dev/null 2>&1; then
    restart_worker
  else
    echo "operations: supervisor does not answer, the scheduler runs them until it does; see systemctl status supervisor." >&2
  fi
}

# restart_worker — the workers again, with the code, the settings and the PHP of now.
restart_worker() {
  [[ -f "$WORKER_CONF" ]] && command -v supervisorctl >/dev/null 2>&1 || return 0
  supervisorctl restart 'johnny-worker:*' >/dev/null 2>&1 || true
  if ! supervisorctl status 'johnny-worker:*' 2>/dev/null | grep -qE 'RUNNING|STARTING'; then
    echo "operations: the queue workers did not start, the scheduler runs them until they do; see /var/log/johnny-worker.log." >&2
  fi
}
