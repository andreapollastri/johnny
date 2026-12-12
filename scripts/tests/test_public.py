"""Tests for scripts/johnny_public.py: the nginx and Caddy side of public buckets.

Run from the repo root: python3 -m unittest discover -s scripts/tests
"""
from __future__ import annotations

import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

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

    def test_nothing_unchecked_gets_through(self) -> None:
        bad = [
            {"buckets": [{"bucket": "a b"}]},
            {"buckets": [{"bucket": "ok-bucket", "domain": "cdn.example.com;\n}"}]},
            {"buckets": [{"bucket": "ok-bucket", "domain": "x.localhost"}]},
            {"buckets": [{"bucket": "ok-bucket", "rules": [{"match": "prefix", "value": "/a; }", "cache_ttl": 1, "browser_ttl": 1}]}]},
            {"buckets": [{"bucket": "ok-bucket", "rules": [{"match": "extension", "value": "h$", "cache_ttl": 1, "browser_ttl": 1}]}]},
            {"buckets": [{"bucket": "ok-bucket", "cache_ttl": -1}]},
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


if __name__ == "__main__":
    unittest.main()
