"""Tests for scripts/johnny_public.py: the nginx and Caddy side of public buckets.

Run from the repo root: python3 -m unittest discover -s scripts/tests
"""
from __future__ import annotations

import contextlib
import importlib.util
import io
import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

SCRIPT = Path(__file__).resolve().parents[1] / "johnny_public.py"


def run(root: str, command: str, payload) -> dict:
    env = {**os.environ, "JOHNNY_PUBLIC_ROOT": root, "JOHNNY_PUBLIC_DRY": "1"}
    result = subprocess.run([sys.executable, str(SCRIPT), command], input=json.dumps(payload) if not isinstance(payload, str) else payload,
                            capture_output=True, text=True, env=env, timeout=30)
    return json.loads(result.stdout)


SITE = {
    "bucket": "site-assets",
    "domain": "cdn.example.com",
    "cache_ttl": 86400,
    "browser_ttl": 3600,
    "max_size_mb": 2048,
    "rules": [
        {"match": "prefix", "value": "/assets/", "cache_ttl": 31536000, "browser_ttl": 31536000},
        {"match": "extension", "value": "html", "cache_ttl": 300, "browser_ttl": 0},
    ],
}


class ApplyTest(unittest.TestCase):
    def setUp(self) -> None:
        self.dir = tempfile.TemporaryDirectory()
        self.root = self.dir.name

    def tearDown(self) -> None:
        self.dir.cleanup()

    def read(self, path: str) -> str:
        return (Path(self.root) / path).read_text()

    def test_nginx_and_caddy_are_written(self) -> None:
        answer = run(self.root, "apply", {"buckets": [SITE, {"bucket": "docs", "domain": None}]})
        self.assertTrue(answer["ok"])
        self.assertEqual(answer["buckets"], ["site-assets", "docs"])

        nginx = self.read("etc/nginx/conf.d/johnny-public.conf")
        self.assertIn("listen 127.0.0.1:3920 default_server;", nginx)
        self.assertIn("server_name site-assets.web.localhost cdn.example.com;", nginx)
        self.assertIn("server_name docs.web.localhost;", nginx)
        self.assertIn("location ^~ /assets/ {", nginx)
        self.assertIn("location ~* \\.html$ {", nginx)
        self.assertIn('add_header Cache-Control "no-cache" always;', nginx)
        self.assertIn("max_size=2048m", nginx)
        self.assertIn("limit_except GET HEAD { deny all; }", nginx)

        caddy = self.read("etc/caddy/johnny-public.caddy")
        self.assertIn("cdn.example.com {\n    reverse_proxy 127.0.0.1:3920\n}", caddy)
        self.assertNotIn("docs", caddy)
        self.assertIn("import", self.read("etc/caddy/Caddyfile"))

    def test_ready_made_pages_stand_in_for_the_missing_ones(self) -> None:
        self.assertTrue(run(self.root, "apply", {"buckets": [
            SITE, {"bucket": "docs", "index_document": "inizio.html", "error_document": "/errors/lost.html", "page_theme": "dark"},
        ]})["ok"])
        site, docs = self.read("etc/nginx/conf.d/johnny-public.conf").split("\nserver {")[2:]

        # Without documents in the request (a panel not updated yet): the usual names.
        for expected in ("location = / {", "location = /index.html {", "rewrite ^ /404.html? break;", "try_files /index-auto.html =404;", "try_files /404-auto.html =404;"):
            self.assertIn(expected, site)
        for expected in ("location = /inizio.html {", "rewrite ^ /errors/lost.html? break;", "try_files /index-dark.html =404;", "try_files /404-dark.html =404;"):
            self.assertIn(expected, docs)
        # The rule for html also holds for the first page; its address without a name has the times of the bucket.
        self.assertIn("proxy_cache_valid 200 206 301 302 300s;", site.split("location = /index.html {")[1].split("}")[0])
        self.assertIn("proxy_cache_valid 200 206 301 302 86400s;", site.split("location = / {")[1].split("}")[0])

        pages = Path(self.root) / "var/lib/johnny-public/pages"
        self.assertEqual(sorted(p.name for p in pages.iterdir()), sorted(f"{page}-{theme}.html" for page in ("index", "404") for theme in ("auto", "light", "dark")))
        self.assertIn('<html lang="en" data-theme="dark">', (pages / "404-dark.html").read_text())
        self.assertEqual((pages / "index-auto.html").stat().st_mode & 0o777, 0o644)

    def test_nothing_unchecked_gets_through(self) -> None:
        bad = [
            {"buckets": [{"bucket": "a b"}]},
            {"buckets": [{"bucket": "ok-bucket", "domain": "cdn.example.com;\n}"}]},
            {"buckets": [{"bucket": "ok-bucket", "domain": "x.localhost"}]},
            {"buckets": [{"bucket": "ok-bucket", "rules": [{"match": "prefix", "value": "/a; }", "cache_ttl": 1, "browser_ttl": 1}]}]},
            {"buckets": [{"bucket": "ok-bucket", "rules": [{"match": "extension", "value": "h$", "cache_ttl": 1, "browser_ttl": 1}]}]},
            {"buckets": [{"bucket": "ok-bucket", "cache_ttl": -1}]},
            {"buckets": [{"bucket": "ok-bucket", "index_document": "a;b"}]},
            {"buckets": [{"bucket": "ok-bucket", "error_document": "../../etc/passwd"}]},
            {"buckets": [{"bucket": "ok-bucket", "page_theme": "pink"}]},
            {"buckets": [{"bucket": "ok-bucket"}, {"bucket": "ok-bucket"}]},
        ]
        for payload in bad:
            self.assertFalse(run(self.root, "apply", payload)["ok"], payload)
        self.assertFalse(run(self.root, "apply", "not json")["ok"])

    def test_purge_by_path_or_all(self) -> None:
        run(self.root, "apply", {"buckets": [SITE]})
        cache = Path(self.root) / "var/cache/johnny-public/site-assets"
        for name, key in (("a", "/index.html"), ("b", "/assets/app.css?v=2"), ("c", "/img/logo.png")):
            path = cache / "1" / "ab" / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(b"\x00" * 40 + f"\nKEY: {key}\nHTTP/1.1 200 OK\n".encode())

        self.assertEqual(run(self.root, "purge", {"bucket": "site-assets", "paths": ["/index.html", "/assets/"]})["removed"], 2)
        self.assertEqual(run(self.root, "purge", {"bucket": "site-assets"})["removed"], 1)
        self.assertFalse(run(self.root, "purge", {"bucket": "../etc"})["ok"])


class ServerTest(unittest.TestCase):
    """What `apply` meets on a server: PHP-FPM's read-only /etc, no nginx, a file it cannot write."""

    def setUp(self) -> None:
        self.dir = tempfile.TemporaryDirectory()
        self.addCleanup(self.dir.cleanup)
        (Path(self.dir.name) / "etc").mkdir()
        spec = importlib.util.spec_from_file_location("johnny_public", SCRIPT)
        self.public = importlib.util.module_from_spec(spec)
        with mock.patch.dict(os.environ, {"JOHNNY_PUBLIC_ROOT": self.dir.name}):
            spec.loader.exec_module(self.public)

    def answer(self, function) -> dict:
        out = io.StringIO()
        with contextlib.redirect_stdout(out), self.assertRaises(SystemExit) as stopped:
            function()
        self.assertEqual(stopped.exception.code, 1)
        return json.loads(out.getvalue())

    def test_a_read_only_etc_is_left_with_a_unit(self) -> None:
        with mock.patch.object(self.public.os, "statvfs", return_value=SimpleNamespace(f_flag=os.ST_RDONLY)), \
                mock.patch.object(self.public.os, "execvp") as execvp:
            self.public.leave_sandbox()
            command = execvp.call_args.args[1]
            self.assertEqual(command[0], "systemd-run")
            self.assertLessEqual({"--wait", "--pipe", "JOHNNY_PUBLIC_DETACHED=1", "HOME=/root"}, set(command))
            self.assertEqual(command[-2:], [str(SCRIPT), "apply"])

            execvp.reset_mock()
            self.public.DETACHED = True  # in the unit: never again, whatever /etc is
            self.public.leave_sandbox()
            execvp.assert_not_called()

    def test_a_writable_etc_stays_here(self) -> None:
        with mock.patch.object(self.public.os, "statvfs", return_value=SimpleNamespace(f_flag=0)), \
                mock.patch.object(self.public.os, "execvp") as execvp:
            self.public.leave_sandbox()
            execvp.assert_not_called()

    def test_no_nginx_is_said_and_nothing_is_written(self) -> None:
        with mock.patch.object(self.public.shutil, "which", return_value=None):
            answer = self.answer(self.public.cmd_apply)
        self.assertFalse(answer["ok"])
        self.assertIn("nginx", answer["error"])
        self.assertIn("sudo johnny update ensure", answer["error"])
        self.assertEqual(list((Path(self.dir.name) / "etc").iterdir()), [])

    def test_a_file_that_cannot_be_written_puts_the_others_back(self) -> None:
        self.public.DRY = True
        conf = self.public.NGINX_CONF
        conf.parent.mkdir(parents=True)
        conf.write_text("as it was")
        with mock.patch.object(self.public, "ensure_import", side_effect=OSError(30, "Read-only file system")), \
                mock.patch.object(self.public.sys, "stdin", io.StringIO(json.dumps({"buckets": [SITE]}))):
            answer = self.answer(self.public.cmd_apply)
        self.assertIn("Read-only file system", answer["error"])
        self.assertEqual(conf.read_text(), "as it was")
        self.assertFalse(self.public.CADDY_SITES.exists())


if __name__ == "__main__":
    unittest.main()
