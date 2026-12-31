#!/usr/bin/env python3
"""Public buckets, as root: `johnny public status | apply | purge`.

The panel decides which buckets are public, on which domain and with which cache rules; this tool
writes the web servers' side of it, and is the only part that runs as root:

  - /etc/nginx/conf.d/johnny-public.conf: a cache in front of Garage's website endpoint
    (127.0.0.1:3902), on 127.0.0.1:3920 only. One server and one cache zone per public bucket,
    reached as <bucket>.web.localhost (the default address, /_public/<bucket>/ on the S3 domain)
    and as its own domain. Anything else answers 404: a bucket nginx does not know is not public.
  - /var/lib/johnny-public/pages: the ready-made first page and 404 page (scripts/public-pages),
    which nginx serves for as long as a bucket has no index or error document of its own.
  - /etc/caddy/johnny-public.caddy: a Caddy site per custom domain, with its Let's Encrypt
    certificate, in front of that cache.
  - /var/lib/johnny-public/state.json: what was applied, and the certificate of each domain.

`apply` and `purge` read JSON on standard input, never arguments: the sudoers file allows the
exact command lines and nothing the panel sends reaches a shell. Every value is checked here
again. A configuration nginx or Caddy refuses is put back as it was.

From the panel, `apply` runs as a unit of its own (systemd-run): PHP-FPM's service has
ProtectSystem=full, and its read-only /etc is read-only for what it starts through sudo too.
"""

from __future__ import annotations

import hashlib
import json
import os
import re
import shutil
import socket
import ssl
import subprocess
import sys
import time
from pathlib import Path

ROOT = Path(os.environ.get("JOHNNY_PUBLIC_ROOT", "/"))
NGINX_CONF = ROOT / "etc/nginx/conf.d/johnny-public.conf"
CADDY_SITES = ROOT / "etc/caddy/johnny-public.caddy"
CADDYFILE = ROOT / "etc/caddy/Caddyfile"
STATE = ROOT / "var/lib/johnny-public/state.json"
CACHE = ROOT / "var/cache/johnny-public"
PAGES = ROOT / "var/lib/johnny-public/pages"
PAGES_SOURCE = Path(__file__).resolve().parent / "public-pages"
THEMES = ("auto", "light", "dark")
LISTEN = "127.0.0.1:3920"
GARAGE_WEB = "127.0.0.1:3902"
WEB_ROOT = "web.localhost"
DRY = os.environ.get("JOHNNY_PUBLIC_DRY") == "1"  # tests: write files, run nothing
DETACHED = os.environ.get("JOHNNY_PUBLIC_DETACHED") == "1"  # already in a unit of its own

BUCKET = re.compile(r"^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$")
DOMAIN = re.compile(r"^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$")
DOC = re.compile(r"^[A-Za-z0-9._/-]{1,200}$")
PREFIX = re.compile(r"^/[A-Za-z0-9._~/-]{0,200}$")
EXT = re.compile(r"^[a-z0-9]{1,10}$")
MAX_TTL = 365 * 86400


def fail(message: str, code: int = 1) -> None:
    print(json.dumps({"ok": False, "error": message}))
    sys.exit(code)


def read_state() -> dict:
    try:
        return json.loads(STATE.read_text())
    except (OSError, ValueError):
        return {}


def write_state(state: dict) -> None:
    STATE.parent.mkdir(parents=True, exist_ok=True)
    tmp = STATE.with_suffix(".tmp")
    tmp.write_text(json.dumps(state, indent=2))
    tmp.chmod(0o644)
    tmp.replace(STATE)


def ttl(value, name: str) -> int:
    if not isinstance(value, int) or isinstance(value, bool) or value < 0 or value > MAX_TTL:
        fail(f"{name}: seconds from 0 to {MAX_TTL}.")
    return value


def zone(bucket: str) -> str:
    return "jp_" + hashlib.sha1(bucket.encode()).hexdigest()[:12]


def check(config: dict) -> list[dict]:
    """The buckets of the request, every field checked."""
    buckets = config.get("buckets")
    if not isinstance(buckets, list) or len(buckets) > 500:
        fail("buckets: a list.")
    seen_buckets, seen_domains, out = set(), set(), []
    for item in buckets:
        if not isinstance(item, dict):
            fail("buckets: objects.")
        bucket = item.get("bucket", "")
        if not isinstance(bucket, str) or not BUCKET.match(bucket) or ".." in bucket or bucket in seen_buckets:
            fail(f"Not a bucket name: {bucket!r}.")
        seen_buckets.add(bucket)
        domain = item.get("domain")
        if domain is not None:
            if not isinstance(domain, str) or not DOMAIN.match(domain) or domain.endswith(".localhost") or domain in seen_domains:
                fail(f"Not a domain: {domain!r}.")
            seen_domains.add(domain)
        size = item.get("max_size_mb", 1024)
        if not isinstance(size, int) or isinstance(size, bool) or not 16 <= size <= 1024 * 1024:
            fail("max_size_mb: 16 to 1048576.")
        documents = {}
        for name, default in (("index_document", "index.html"), ("error_document", "404.html")):
            value = item.get(name) or default
            if not isinstance(value, str) or not DOC.match(value) or ".." in value:
                fail(f"{name}: a file like {default}.")
            documents[name] = value.lstrip("/") or default
        theme = item.get("page_theme") or "auto"
        if theme not in THEMES:
            fail("page_theme: " + ", ".join(THEMES) + ".")
        rules = []
        for rule in item.get("rules") or []:
            match = rule.get("match") if isinstance(rule, dict) else None
            value = rule.get("value", "") if isinstance(rule, dict) else ""
            if match == "prefix" and isinstance(value, str) and PREFIX.match(value) and ".." not in value:
                pass
            elif match == "extension" and isinstance(value, str) and EXT.match(value):
                pass
            else:
                fail(f"A cache rule is not valid: {rule!r}.")
            rules.append({"match": match, "value": value, "cache_ttl": ttl(rule.get("cache_ttl"), "cache_ttl"), "browser_ttl": ttl(rule.get("browser_ttl"), "browser_ttl")})
        if len(rules) > 20:
            fail("At most 20 cache rules per bucket.")
        out.append({
            "bucket": bucket,
            "domain": domain,
            "cache_ttl": ttl(item.get("cache_ttl", 3600), "cache_ttl"),
            "browser_ttl": ttl(item.get("browser_ttl", 300), "browser_ttl"),
            "max_size_mb": size,
            "rules": rules,
            **documents,
            "page_theme": theme,
        })
    return out


def proxy(cache_zone: str, host: str, cache_ttl: int, key: str) -> str:
    # What is not there is asked again soon: a page just uploaded takes the place of the ready-made one.
    cache = (
        f"        proxy_cache {cache_zone};\n"
        f"        proxy_cache_valid 200 206 301 302 {cache_ttl}s;\n"
        f"        proxy_cache_valid 404 {min(cache_ttl, 5)}s;\n"
        if cache_ttl > 0 else "        proxy_cache off;\n"
    )
    return (
        f"        proxy_pass http://{GARAGE_WEB};\n"
        f"        proxy_set_header Host {host};\n"
        "        proxy_set_header Authorization \"\";\n"
        "        proxy_hide_header Set-Cookie;\n"
        "        proxy_hide_header Cache-Control;\n"
        "        proxy_ignore_headers Cache-Control Expires Set-Cookie;\n"
        "        proxy_intercept_errors on;\n"
        f"{cache}"
        f"        proxy_cache_key {key};\n"
        "        proxy_cache_lock on;\n"
        "        proxy_cache_use_stale error timeout updating http_500 http_502 http_503 http_504;\n"
        "        proxy_cache_background_update on;\n"
    )


def headers(browser_ttl: int) -> str:
    control = f"public, max-age={browser_ttl}" if browser_ttl > 0 else "no-cache"
    return (
        "        add_header X-Cache $upstream_cache_status always;\n"
        f"        add_header Cache-Control \"{control}\" always;\n"
    )


def location(where: str, bucket: dict, cache_ttl: int, browser_ttl: int, missing: str = "") -> str:
    return (
        f"    location {where} {{\n"
        + proxy(zone(bucket["bucket"]), web_host(bucket), cache_ttl, "$request_uri")
        + headers(browser_ttl)
        + (f"        error_page 404 {missing};\n" if missing else "")
        + "        limit_except GET HEAD { deny all; }\n"
        "    }\n"
    )


def ready_page(name: str, file: str) -> str:
    """A page of PAGES. Never kept by browsers: a page of the bucket can take its place at any time."""
    return (
        f"    location {name} {{\n"
        f"        root {PAGES};\n"
        "        types { }\n"
        "        default_type \"text/html; charset=utf-8\";\n"
        "        add_header Cache-Control \"no-cache\" always;\n"
        f"        try_files /{file} =404;\n"
        "    }\n"
    )


def web_host(bucket: dict) -> str:
    return f"{bucket['bucket']}.{WEB_ROOT}"


def ttls(bucket: dict, path: str) -> tuple[int, int]:
    """The times nginx would pick for a path: the longest folder, then the first extension."""
    folders = [r for r in bucket["rules"] if r["match"] == "prefix" and path.startswith(r["value"])]
    kinds = [r for r in bucket["rules"] if r["match"] == "extension" and path.lower().endswith("." + r["value"])]
    rule = max(folders, key=lambda r: len(r["value"])) if folders else (kinds[0] if kinds else bucket)
    return rule["cache_ttl"], rule["browser_ttl"]


def site(b: dict) -> str:
    """The server of a bucket. What Garage does not have goes to the error document of the bucket
    and, without one, to the ready-made page; the address of the bucket and its index document go
    to the ready-made first page."""
    names = " ".join([web_host(b)] + ([b["domain"]] if b["domain"] else []))
    index, error = "/" + b["index_document"], "/" + b["error_document"]
    parts = [
        "server {\n"
        f"    listen {LISTEN};\n"
        f"    server_name {names};\n"
        "    server_tokens off;\n"
        "    client_max_body_size 0;\n"
        "    recursive_error_pages on;\n"
        "    error_page 404 @error_document;\n",
    ]
    for rule in b["rules"]:
        where = f"^~ {rule['value']}" if rule["match"] == "prefix" else f"~* \\.{rule['value']}$"
        parts.append(location(where, b, rule["cache_ttl"], rule["browser_ttl"]))
    parts.append(location("/", b, b["cache_ttl"], b["browser_ttl"]))
    parts.append(location("= /", b, *ttls(b, "/"), missing="=200 @ready_index"))
    parts.append(location(f"= {index}", b, *ttls(b, index), missing="=200 @ready_index"))
    # The conditions and the range of the visitor are about another file.
    parts.append(
        "    location @error_document {\n"
        f"        rewrite ^ {error}? break;\n"
        + proxy(zone(b["bucket"]), web_host(b), ttls(b, error)[0], error)
        + "".join(f"        proxy_set_header {name} \"\";\n" for name in ("Range", "If-Range", "If-None-Match", "If-Modified-Since"))
        + headers(0)
        + "        error_page 404 @ready_error;\n"
        "    }\n"
    )
    parts.append(ready_page("@ready_index", f"index-{b['page_theme']}.html"))
    parts.append(ready_page("@ready_error", f"404-{b['page_theme']}.html"))
    return "\n".join(parts) + "}"


def nginx_conf(buckets: list[dict]) -> str:
    lines = [
        "# Written by `johnny public apply` from the panel: do not edit, it is replaced.",
        "# Public buckets: a cache in front of Garage's website endpoint, local only.",
        "",
    ]
    for b in buckets:
        lines.append(f"proxy_cache_path {CACHE / b['bucket']} levels=1:2 keys_zone={zone(b['bucket'])}:10m max_size={b['max_size_mb']}m inactive=30d use_temp_path=off;")
    lines += [
        "",
        "server {",
        f"    listen {LISTEN} default_server;",
        "    server_name _;",
        "    return 404;",
        "}",
    ]
    for b in buckets:
        lines += ["", site(b)]
    return "\n".join(lines) + "\n"


def write_pages() -> None:
    """The ready-made pages, one file for each look."""
    PAGES.mkdir(parents=True, exist_ok=True)
    PAGES.chmod(0o755)
    for page in ("index", "404"):
        html = (PAGES_SOURCE / f"{page}.html").read_text(encoding="utf-8")
        for theme in THEMES:
            path = PAGES / f"{page}-{theme}.html"
            tmp = path.with_suffix(".tmp")
            tmp.write_text(html.replace('data-theme="auto"', f'data-theme="{theme}"', 1), encoding="utf-8")
            tmp.chmod(0o644)
            tmp.replace(path)


def caddy_sites(buckets: list[dict]) -> str:
    out = ["# Written by `johnny public apply` from the panel: do not edit, it is replaced.", ""]
    for b in buckets:
        if b["domain"]:
            out += [
                f"{b['domain']} {{",
                f"    reverse_proxy {LISTEN}",
                "}",
                "",
            ]
    return "\n".join(out)


def run(cmd: list[str]) -> subprocess.CompletedProcess:
    if DRY:
        return subprocess.CompletedProcess(cmd, 0, "", "")
    return subprocess.run(cmd, capture_output=True, text=True, timeout=120)


def ensure_import() -> None:
    line = f"import {CADDY_SITES}"
    try:
        text = CADDYFILE.read_text()
    except OSError:
        text = ""
    if line not in text:
        CADDYFILE.parent.mkdir(parents=True, exist_ok=True)
        with CADDYFILE.open("a") as handle:
            handle.write(("" if text.endswith("\n") or not text else "\n") + line + "\n")


def certificate(domain: str, wait: float = 0) -> str:
    """ok when Caddy answers for the domain with a certificate a browser accepts."""
    if DRY:
        return "pending"
    deadline = time.time() + wait
    while True:
        try:
            context = ssl.create_default_context()
            with socket.create_connection(("127.0.0.1", 443), timeout=5) as sock:
                with context.wrap_socket(sock, server_hostname=domain):
                    return "ok"
        except (OSError, ssl.SSLError):
            if time.time() >= deadline:
                return "pending"
            time.sleep(3)


def leave_sandbox() -> None:
    """Where /etc is read-only (PHP-FPM's service), start again outside, on the same input and output."""
    if DETACHED or not os.statvfs(ROOT / "etc").f_flag & os.ST_RDONLY:
        return
    # A unit has no HOME, which caddy validate looks for.
    os.execvp("systemd-run", [
        "systemd-run", "--quiet", "--collect", "--wait", "--pipe", "--description", "Johnny public buckets",
        "--setenv", "JOHNNY_PUBLIC_DETACHED=1", "--setenv", "HOME=/root",
        sys.executable, os.path.abspath(__file__), "apply",
    ])


def need_servers() -> None:
    if shutil.which("nginx") is None:
        fail("nginx, the cache of public buckets, is not installed on this server: run `sudo johnny update ensure`, then save again.")
    if shutil.which("caddy") is None:
        fail("Caddy is not installed on this server: public buckets are served through it.")


def cmd_apply() -> None:
    if not DRY:
        need_servers()
        leave_sandbox()
    try:
        config = json.loads(sys.stdin.read() or "{}")
    except ValueError:
        fail("The configuration is not JSON.")
    buckets = check(config)

    saved = {}
    for path in (NGINX_CONF, CADDY_SITES, CADDYFILE):
        saved[path] = path.read_bytes() if path.exists() else None

    def restore() -> None:
        for path, content in saved.items():
            if content is None:
                path.unlink(missing_ok=True)
            else:
                path.write_bytes(content)

    try:
        NGINX_CONF.parent.mkdir(parents=True, exist_ok=True)
        CADDY_SITES.parent.mkdir(parents=True, exist_ok=True)
        write_pages()
        NGINX_CONF.write_text(nginx_conf(buckets))
        CADDY_SITES.write_text(caddy_sites(buckets))
        ensure_import()
        for b in buckets:
            path = CACHE / b["bucket"]
            path.mkdir(parents=True, exist_ok=True)
            if not DRY:
                shutil.chown(path, "www-data", "www-data")

        test = run(["nginx", "-t"])
        if test.returncode != 0:
            restore()
            fail("nginx refused the configuration: " + (test.stderr or test.stdout).strip()[-500:])
        test = run(["caddy", "validate", "--config", str(CADDYFILE), "--adapter", "caddyfile"])
        if test.returncode != 0:
            restore()
            fail("Caddy refused the configuration: " + (test.stderr or test.stdout).strip()[-500:])

        for cmd in (["systemctl", "reload-or-restart", "nginx"], ["systemctl", "reload", "caddy"]):
            result = run(cmd)
            if result.returncode != 0:
                restore()
                run(["systemctl", "reload-or-restart", "nginx"])
                run(["systemctl", "reload", "caddy"])
                fail(" ".join(cmd) + ": " + (result.stderr or result.stdout).strip()[-500:])
    except (OSError, subprocess.SubprocessError) as error:
        restore()
        fail(f"The web servers could not be set up: {error}")

    # Caches of buckets that are no longer public go.
    keep = {b["bucket"] for b in buckets}
    if CACHE.is_dir():
        for path in CACHE.iterdir():
            if path.is_dir() and path.name not in keep:
                shutil.rmtree(path, ignore_errors=True)

    state = read_state()
    certs = state.get("certificates", {})
    domains = {b["domain"] for b in buckets if b["domain"]}
    state = {
        "applied_at": int(time.time()),
        "buckets": [b["bucket"] for b in buckets],
        "certificates": {d: certificate(d, wait=20) if certs.get(d) != "ok" else "ok" for d in sorted(domains)},
    }
    write_state(state)
    print(json.dumps({"ok": True, **state}))


def cmd_status() -> None:
    state = read_state()
    # Certificates still on their way: look again, briefly.
    for domain, status in list(state.get("certificates", {}).items()):
        if status != "ok":
            state["certificates"][domain] = certificate(domain)
    if state:
        write_state(state)
    print(json.dumps({"ok": True, **state}))


def cmd_purge() -> None:
    """{"bucket": "site", "paths": ["/index.html", "/assets/"]}: those, or everything without paths."""
    try:
        request = json.loads(sys.stdin.read() or "{}")
    except ValueError:
        fail("The request is not JSON.")
    bucket = request.get("bucket", "")
    if not isinstance(bucket, str) or not BUCKET.match(bucket):
        fail("Not a bucket name.")
    paths = request.get("paths") or []
    if not isinstance(paths, list) or len(paths) > 200 or not all(isinstance(p, str) and p.startswith("/") and len(p) <= 1024 for p in paths):
        fail("paths: up to 200, each starting with /.")

    directory = CACHE / bucket
    removed = 0
    if directory.is_dir():
        for file in directory.rglob("*"):
            if not file.is_file():
                continue
            if paths and not matches(file, paths):
                continue
            try:
                file.unlink()
                removed += 1
            except OSError:
                pass
    print(json.dumps({"ok": True, "bucket": bucket, "removed": removed}))


def matches(file: Path, paths: list[str]) -> bool:
    """The KEY line nginx writes at the top of each cache file: the request URI."""
    try:
        with file.open("rb") as handle:
            head = handle.read(4096)
    except OSError:
        return False
    found = re.search(rb"\nKEY: ([^\n]*)\n", head)
    if not found:
        return False
    key = found.group(1).decode("utf-8", "replace").split("?", 1)[0]
    for path in paths:
        if path.endswith("/") or path.endswith("*"):
            if key.startswith(path.rstrip("*")):
                return True
        elif key == path:
            return True
    return False


def main() -> None:
    if os.geteuid() != 0 and not DRY:
        fail("Run as root: sudo johnny public …", 2)
    command = sys.argv[1] if len(sys.argv) > 1 else "status"
    run_command = {"apply": cmd_apply, "status": cmd_status, "purge": cmd_purge}.get(command)
    if run_command is None:
        fail("Usage: johnny public status | apply | purge (JSON on standard input).", 2)
    try:
        run_command()
    except OSError as error:
        fail(f"johnny public {command}: {error}")


if __name__ == "__main__":
    main()
