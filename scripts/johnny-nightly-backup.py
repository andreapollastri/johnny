#!/usr/bin/env python3
"""
Nightly job: for each SFTP target in /etc/johnny/backup.json, sync all Garage buckets to
remote_base_path/YYYY-MM-DD/bucket/ and purge dated folders older than retention_days.
Run as root on the primary Johnny VPS.
"""
from __future__ import annotations

import json
import os
import re
import subprocess
import sys
from datetime import datetime, timedelta
from pathlib import Path

from johnny_garage_bucket_list import parse_bucket_list_stdout

CONFIG = Path("/etc/johnny/backup.json")
# How the last run went, for the panel's notifications: readable by the PHP user.
STATE = Path("/var/lib/johnny-backup/state.json")
CRED = Path("/etc/johnny/credentials/backup-internal-s3.env")
GARAGE = "/usr/local/bin/garage"
GARAGE_CFG = "/etc/johnny/garage.toml"
RUN_USER = "johnny"
RCLONE_CONF = Path("/etc/johnny/rclone-nightly.conf")


def die(msg: str, code: int = 1) -> None:
    print(f"johnny-nightly: {msg}", file=sys.stderr)
    sys.exit(code)


def johnny_local_rclone_block(access_key: str, secret_key: str) -> str:
    """rclone [johnny_local] — must match what S3 clients use (global bucket aliases)."""
    return f"""[johnny_local]
type = s3
provider = Other
env_auth = false
access_key_id = {access_key}
secret_access_key = {secret_key}
endpoint = http://127.0.0.1:3900
region = johnny
force_path_style = true
"""


def _list_buckets_rclone_fallback() -> list[str]:
    """If `garage bucket list` parsing yields nothing, list via S3 (backup key may see a subset)."""
    if not CRED.is_file():
        return []
    r = subprocess.run(
        ["rclone", "lsd", "johnny_local:", "--config", str(RCLONE_CONF)],
        capture_output=True,
        text=True,
    )
    if r.returncode != 0:
        return []
    buckets: list[str] = []
    name_pat = re.compile(r"^[a-zA-Z0-9][a-zA-Z0-9._-]*$")
    for line in r.stdout.splitlines():
        line = line.strip()
        if not line:
            continue
        parts = line.split()
        if len(parts) < 2:
            continue
        name = parts[-1]
        if name_pat.match(name):
            buckets.append(name)
    return list(dict.fromkeys(buckets))


def list_buckets() -> list[str]:
    """Global bucket names from `garage bucket list` (Garage 2.x table); optional rclone fallback."""
    r = subprocess.run(
        ["sudo", "-u", RUN_USER, GARAGE, "-c", GARAGE_CFG, "bucket", "list"],
        capture_output=True,
        text=True,
    )
    if r.returncode != 0:
        msg = (r.stderr or r.stdout or "").strip() or f"exit {r.returncode}"
        print(f"johnny-nightly: garage bucket list failed: {msg}", file=sys.stderr)
        return _list_buckets_rclone_fallback()
    buckets = parse_bucket_list_stdout(r.stdout or "")
    if not buckets:
        fb = _list_buckets_rclone_fallback()
        if fb:
            print(
                "johnny-nightly: garage bucket list parsed no names; using rclone lsd fallback.",
                file=sys.stderr,
            )
        return fb
    return buckets


def ensure_backup_key_on_buckets(buckets: list[str]) -> None:
    for b in buckets:
        subprocess.run(
            [
                "sudo",
                "-u",
                RUN_USER,
                GARAGE,
                "-c",
                GARAGE_CFG,
                "bucket",
                "allow",
                "--read",
                b,
                "--key",
                "johnny-backup",
            ],
            capture_output=True,
        )


def load_cred() -> tuple[str, str]:
    data = CRED.read_text(encoding="utf-8")
    ak = sk = ""
    for line in data.splitlines():
        line = line.strip()
        if line.startswith("export "):
            line = line[7:]
        if "=" not in line:
            continue
        k, v = line.split("=", 1)
        k, v = k.strip(), v.strip().strip('"').strip("'")
        if k == "JOHNNY_S3_ACCESS_KEY_ID":
            ak = v
        elif k == "JOHNNY_S3_SECRET_ACCESS_KEY":
            sk = v
    if not ak or not sk:
        die(f"Missing keys in {CRED}")
    return ak, sk


def write_rclone_conf(sftp_name: str, host: str, port: int, user: str, password: str, access_key: str, secret_key: str) -> None:
    obs = subprocess.check_output(["rclone", "obscure", password], text=True).strip()
    RCLONE_CONF.write_text(
        f"""{johnny_local_rclone_block(access_key, secret_key)}
[{sftp_name}]
type = sftp
host = {host}
user = {user}
port = {port}
pass = {obs}
shell_type = unix
""",
        encoding="utf-8",
    )
    RCLONE_CONF.chmod(0o600)


def rclone_run(args: list[str]) -> int:
    env = os.environ.copy()
    return subprocess.call(["rclone", *args, "--config", str(RCLONE_CONF)])


def prune_old(sftp_remote: str, base_path: str, retention_days: int) -> None:
    cutoff = datetime.now() - timedelta(days=retention_days)
    r = subprocess.run(
        ["rclone", "lsd", f"{sftp_remote}:{base_path}", "--config", str(RCLONE_CONF)],
        capture_output=True,
        text=True,
    )
    for line in r.stdout.splitlines():
        parts = line.split()
        if not parts:
            continue
        name = parts[-1]
        if not re.match(r"^\d{4}-\d{2}-\d{2}$", name):
            continue
        try:
            d = datetime.strptime(name, "%Y-%m-%d")
        except ValueError:
            continue
        if d.date() < cutoff.date():
            print(f"Pruning {sftp_remote}:{base_path}/{name}")
            subprocess.call(
                ["rclone", "purge", f"{sftp_remote}:{base_path}/{name}", "--config", str(RCLONE_CONF)],
                stderr=subprocess.DEVNULL,
            )


def write_state(ok: bool, failures: list[str], message: str = "") -> None:
    """Leave how the run went where the panel reads it; never stop the backup for it."""
    try:
        STATE.parent.mkdir(parents=True, exist_ok=True)
        STATE.parent.chmod(0o755)
        tmp = STATE.with_suffix(".tmp")
        tmp.write_text(json.dumps({
            "ok": ok,
            "failures": failures,
            "message": message,
            "finished_at": datetime.now().astimezone().isoformat(timespec="seconds"),
        }), encoding="utf-8")
        tmp.chmod(0o644)
        tmp.replace(STATE)
    except OSError as exc:
        print(f"Warning: could not write {STATE}: {exc}", file=sys.stderr)


def main() -> None:
    try:
        run()
    except SystemExit as exc:
        if exc.code not in (0, None):
            write_state(False, [], str(exc.code) if not isinstance(exc.code, int) else "The backup stopped early: see /var/log/johnny-nightly.log.")
        raise
    except Exception as exc:  # noqa: BLE001 — anything that stops the backup is worth a notification
        write_state(False, [], f"The backup stopped: {exc}")
        raise


def run() -> None:
    if os.geteuid() != 0:
        die("Run as root.")
    if not CONFIG.is_file():
        die(f"Missing {CONFIG}")
    if not CRED.is_file():
        die(f"Missing {CRED}")
    cfg = json.loads(CONFIG.read_text(encoding="utf-8"))
    targets = cfg.get("targets") or []
    retention = int(cfg.get("retention_days", 90))
    base_path = cfg.get("remote_base_path", "johnny-backups").strip("/") or "johnny-backups"
    date_str = datetime.now().strftime("%Y-%m-%d")

    access_key, secret_key = load_cred()
    RCLONE_CONF.write_text(johnny_local_rclone_block(access_key, secret_key), encoding="utf-8")
    RCLONE_CONF.chmod(0o600)
    buckets = list_buckets()
    ensure_backup_key_on_buckets(buckets)
    if not targets:
        print("No SFTP backup targets configured.")
        write_state(True, [], "No SFTP backup targets configured.")
        return
    if not buckets:
        print("No buckets in Garage; nothing to sync.")

    failures: list[str] = []
    for t in targets:
        name = t["name"]
        safe = re.sub(r"[^a-zA-Z0-9_]", "_", name)
        remote = f"sftp_{safe}"
        write_rclone_conf(remote, t["host"], int(t.get("port", 22)), t["user"], t["password"], access_key, secret_key)
        subprocess.call(
            ["rclone", "mkdir", f"{remote}:{base_path}/{date_str}", "--config", str(RCLONE_CONF)],
            stderr=subprocess.DEVNULL,
        )
        for bucket in buckets:
            print(f"Sync bucket '{bucket}' -> {name}:{base_path}/{date_str}/{bucket}/")
            code = rclone_run(
                [
                    "sync",
                    f"johnny_local:{bucket}",
                    f"{remote}:{base_path}/{date_str}/{bucket}",
                    "--transfers",
                    "4",
                    "--checkers",
                    "8",
                    "--stats",
                    "30s",
                    "--stats-one-line",
                ]
            )
            if code != 0:
                print(f"Warning: sync failed for bucket {bucket} on target {name}", file=sys.stderr)
                failures.append(f"{bucket} to {name}")
        prune_old(remote, base_path, retention)

    write_state(not failures, failures, "" if not failures else f"{len(failures)} bucket copies failed.")
    print(f"Johnny nightly backup finished at {datetime.now().isoformat()}")


if __name__ == "__main__":
    main()
