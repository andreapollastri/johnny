"""Tests for scripts/johnny-domains: moving the S3 API and the panel to another domain.

Each test builds a server of its own in a sandbox (JOHNNY_DOMAINS_SANDBOX stands in for /):
the Caddy files, the env files and a panel as scripts/autoinstall.sh leaves them. What the
script runs — caddy, systemctl, curl, getent, sudo, php, systemd-run, sleep — are stand-ins
first in PATH: they write down how they were called, and curl answers for a domain only
when Caddy was reloaded with it and a "certificate" was issued for it. Needs bash and jq.

Run from the repo root: python3 -m unittest discover -s scripts/tests
"""
from __future__ import annotations

import json
import os
import shutil
import stat
import subprocess
import tempfile
import textwrap
import unittest
from pathlib import Path

SCRIPT = Path(__file__).resolve().parents[1] / "johnny-domains"

S3_SITE = """\
{domain} {{
    root * /var/www/johnny-static

    @friendly_anon {{
        not header Authorization *
        not query X-Amz-Algorithm=*
        not query X-Amz-Credential=*
        not query X-Amz-Signature=*
    }}
    handle @friendly_anon {{
        rewrite * /404.html
        file_server
    }}

    reverse_proxy 127.0.0.1:3900
}}
"""

PANEL_SITE = """\
{domain} {{
    root * {repo}/panel/public
    encode gzip zstd
    php_fastcgi unix//run/php/php8.6-fpm.sock
    file_server
}}
"""

STUBS = {
    # Accepts the configuration unless the test says otherwise.
    "caddy": """
        echo "caddy $*" >> "$STUBS/calls.log"
        if [ -e "$STUBS/caddy.invalid" ]; then echo "Error: adapting config using caddyfile: boom" >&2; exit 1; fi
        echo "Valid configuration"
    """,
    # reload caddy: from now on Caddy answers on the addresses its files name.
    "systemctl": """
        export LC_ALL=C
        echo "systemctl $*" >> "$STUBS/calls.log"
        case "$1 ${2:-}" in
            "is-active --quiet") [ ! -e "$STUBS/caddy.down" ] ;;
            "reload caddy")
                [ ! -e "$STUBS/caddy.noreload" ] || exit 1
                grep -hE '^[A-Za-z0-9.-]+(, *[A-Za-z0-9.-]+)* *\\{' "$JOHNNY_DOMAINS_SANDBOX"/etc/caddy/*.caddy | tr -d '{ ' > "$STUBS/served"
                cat "$STUBS/served" >> "$STUBS/reloads.log" ;;
            "list-units "*) echo "php8.6-fpm.service loaded active running The PHP 8.6 FastCGI Process Manager" ;;
        esac
    """,
    # A domain answers when Caddy serves it and its certificate was issued; certs/<domain> holds
    # how many more times it is asked for before the certificate is there.
    "curl": """
        echo "curl $*" >> "$STUBS/calls.log"
        url=""; for a in "$@"; do case "$a" in https://*) url=$a ;; esac; done
        rest=${url#https://}; domain=${rest%%/*}; path=/${rest#*/}; [ "$rest" != "$domain" ] || path=/
        if ! tr ',' '\\n' < "$STUBS/served" 2>/dev/null | grep -qxF "$domain" || [ ! -e "$STUBS/certs/$domain" ]; then printf 000; exit 35; fi
        left=$(cat "$STUBS/certs/$domain"); left=${left:-0}
        if [ "$left" -gt 0 ]; then echo $((left - 1)) > "$STUBS/certs/$domain"; printf 000; exit 35; fi
        if [ "$path" = /up ] && [ -e "$STUBS/up.status" ]; then cat "$STUBS/up.status"; else printf 200; fi
    """,
    "getent": """
        echo "getent $*" >> "$STUBS/calls.log"
        [ "$1" = ahosts ] && [ -e "$STUBS/dns/$2" ] || exit 2
        printf '192.0.2.10      STREAM %s\n192.0.2.10      DGRAM\n' "$2"
    """,
    # sudo -u USER COMMAND…: the command, as whoever runs the tests.
    "sudo": """
        echo "sudo $*" >> "$STUBS/calls.log"
        [ "$1" = -u ] && shift 2
        exec "$@"
    """,
    "php": """
        echo "php $*" >> "$STUBS/calls.log"
        case "$2" in
            config:cache) [ ! -e "$STUBS/artisan.fails" ] || { echo "config:cache failed" >&2; exit 1; } ;;
        esac
    """,
    "systemd-run": """
        echo "systemd-run $*" >> "$STUBS/calls.log"
        [ ! -e "$STUBS/systemd-run.fails" ]
    """,
    # The waits between two tries are skipped; the short pause that lets the log settle is not.
    "sleep": """
        case "$1" in 0.*) exec /bin/sleep "$1" ;; esac
        exit 0
    """,
}


@unittest.skipUnless(shutil.which("bash") and shutil.which("jq"), "bash and jq are needed")
class DomainsTest(unittest.TestCase):
    def setUp(self) -> None:
        self.tmp = Path(tempfile.mkdtemp(prefix="johnny-domains-test-")).resolve()
        self.root = self.tmp / "root"
        self.repo = self.tmp / "repo"
        self.stubs = self.tmp / "stubs"
        self.caddy_dir = self.root / "etc/caddy"
        self.s3_caddy = self.caddy_dir / "johnny.caddy"
        self.panel_caddy = self.caddy_dir / "johnny-panel.caddy"
        self.s3_env = self.root / "etc/johnny/credentials/default-s3.env"
        self.panel_env = self.repo / "panel/.env"
        self.state_dir = self.root / "var/lib/johnny-domains"

        self.caddy_dir.mkdir(parents=True)
        self.s3_env.parent.mkdir(parents=True)
        (self.root / "etc/johnny/repo.path").write_text(f"{self.repo}\n")
        (self.caddy_dir / "Caddyfile").write_text(f"import {self.s3_caddy}\nimport {self.panel_caddy}\n")
        self.s3_caddy.write_text(S3_SITE.format(domain="s3.example.com"))
        self.panel_caddy.write_text(PANEL_SITE.format(domain="panel.example.com", repo=self.repo))
        self.s3_env.write_text(
            "# johnny-default — use with AWS CLI / SDK\n"
            "export AWS_ACCESS_KEY_ID=GK1f8592d58bb63acea45ff5c7\n"
            "export AWS_SECRET_ACCESS_KEY=secret\n"
            "export AWS_DEFAULT_REGION=johnny\n"
            "export AWS_ENDPOINT_URL=https://s3.example.com\n"
        )
        self.s3_env.chmod(0o600)

        (self.repo / "panel/vendor").mkdir(parents=True)
        (self.repo / "panel/bootstrap/cache").mkdir(parents=True)
        (self.repo / "panel/artisan").write_text("#!/usr/bin/env php\n")
        (self.repo / "panel/bootstrap/cache/config.php").write_text("<?php return [];\n")
        self.panel_env.write_text(
            'APP_NAME="Johnny Panel"\n'
            "APP_KEY=base64:abc=\n"
            "SESSION_DRIVER=database\n"
            "APP_URL=https://panel.example.com\n"
            "GARAGE_ACCESS_KEY_ID=GK1f8592d58bb63acea45ff5c7\n"
            "GARAGE_ENDPOINT=https://s3.example.com\n"
        )

        (self.stubs / "bin").mkdir(parents=True)
        (self.stubs / "certs").mkdir()
        (self.stubs / "dns").mkdir()
        for name, body in STUBS.items():
            stub = self.stubs / "bin" / name
            stub.write_text("#!/usr/bin/env bash\n" + textwrap.dedent(body).strip() + "\n")
            stub.chmod(stub.stat().st_mode | stat.S_IEXEC)
        # Where the server stands when a test starts: Caddy answers on the two domains.
        for domain in ("s3.example.com", "panel.example.com"):
            self.issue(domain)
        (self.stubs / "served").write_text("s3.example.com\npanel.example.com\n")

    def tearDown(self) -> None:
        shutil.rmtree(self.tmp, ignore_errors=True)

    # --- helpers

    def point(self, *domains: str) -> None:
        """The DNS of these domains resolves."""
        for domain in domains:
            (self.stubs / "dns" / domain).touch()

    def issue(self, domain: str, after: int = 0) -> None:
        """Let's Encrypt gives a certificate for the domain, after it was asked for AFTER times."""
        (self.stubs / "certs" / domain).write_text(f"{after}\n")

    def ready(self, *domains: str) -> None:
        """Domains whose DNS points to this server: they resolve and get their certificate."""
        self.point(*domains)
        for domain in domains:
            self.issue(domain)

    def run_domains(self, *args: str, stdin: str | None = None, wait: int = 5) -> subprocess.CompletedProcess[str]:
        env = {
            **os.environ,
            "PATH": f"{self.stubs / 'bin'}{os.pathsep}{os.environ['PATH']}",
            "STUBS": str(self.stubs),
            "HOME": str(self.tmp),
            "JOHNNY_DOMAINS_SANDBOX": str(self.root),
            "JOHNNY_DOMAINS_WAIT": str(wait),
        }
        env.pop("JOHNNY_REPO_ROOT", None)
        return subprocess.run(
            ["bash", str(SCRIPT), *args], env=env, capture_output=True, text=True,
            input=stdin if stdin is not None else "",
        )

    def set(self, *args: str, **kwargs) -> subprocess.CompletedProcess[str]:
        return self.run_domains("set", *args, **kwargs)

    def status(self) -> dict:
        result = self.run_domains("status")
        self.assertEqual(result.returncode, 0, result.stderr)
        return json.loads(result.stdout)

    def state(self) -> dict:
        return json.loads((self.state_dir / "state.json").read_text())

    def calls(self) -> list[str]:
        log = self.stubs / "calls.log"
        return log.read_text().splitlines() if log.exists() else []

    def reloads(self) -> list[str]:
        """What Caddy answered on after each reload: one line per site."""
        log = self.stubs / "reloads.log"
        return log.read_text().splitlines() if log.exists() else []

    def files(self) -> dict[str, str]:
        return {str(path): path.read_text() for path in (self.s3_caddy, self.panel_caddy, self.s3_env, self.panel_env)}

    def address(self, caddy_file: Path) -> str:
        return caddy_file.read_text().splitlines()[0]

    # --- status

    def test_status_names_the_domains_of_a_standard_install(self) -> None:
        status = self.status()

        self.assertEqual(status["s3"], {"domain": "s3.example.com", "managed": True, "reason": ""})
        self.assertEqual(status["panel"], {"domain": "panel.example.com", "managed": True, "reason": ""})
        self.assertEqual(self.state()["s3"]["domain"], "s3.example.com")
        self.assertEqual(stat.S_IMODE((self.state_dir / "state.json").stat().st_mode), 0o644)

    def test_a_caddy_file_changed_by_hand_is_not_managed(self) -> None:
        self.s3_caddy.write_text(S3_SITE.format(domain="s3.example.com") + "\nextra.example.com {\n    respond 204\n}\n")
        self.panel_caddy.write_text(PANEL_SITE.format(domain="panel.example.com, www.example.com", repo=self.repo))

        status = self.status()

        # Still shown, as the env files name them.
        self.assertEqual(status["s3"], {"domain": "s3.example.com", "managed": False, "reason": "custom"})
        self.assertEqual(status["panel"], {"domain": "panel.example.com", "managed": False, "reason": "custom"})

        self.ready("new.example.com")
        result = self.set("--s3", "new.example.com")
        self.assertEqual(result.returncode, 2)
        self.assertIn("was changed by hand", result.stderr)
        self.assertEqual(self.reloads(), [])

    def test_without_caddy_files_or_a_panel_nothing_is_managed(self) -> None:
        self.s3_caddy.unlink()
        shutil.rmtree(self.repo / "panel")

        status = self.status()

        self.assertEqual(status["s3"], {"domain": "s3.example.com", "managed": False, "reason": "missing"})
        self.assertEqual(status["panel"], {"domain": "", "managed": False, "reason": "not-installed"})

        self.ready("new.example.com")
        self.assertIn("the panel is not installed", self.set("--panel", "new.example.com").stderr)

    def test_comments_and_a_changed_site_body_keep_a_file_managed(self) -> None:
        self.s3_caddy.write_text(
            "# The S3 API\ns3.example.com {\n    # more headers\n    header Server Johnny\n    reverse_proxy 127.0.0.1:3900\n}\n"
        )
        self.ready("new.example.com")

        self.assertTrue(self.status()["s3"]["managed"])
        self.assertEqual(self.set("--s3", "new.example.com").returncode, 0)
        self.assertEqual(
            self.s3_caddy.read_text(),
            "# The S3 API\nnew.example.com {\n    # more headers\n    header Server Johnny\n    reverse_proxy 127.0.0.1:3900\n}\n",
        )

    # --- a change that works

    def test_the_s3_api_moves_to_a_new_domain(self) -> None:
        self.ready("storage.example.org")
        before = self.files()

        result = self.set("--s3", "storage.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.s3_caddy.read_text(), S3_SITE.format(domain="storage.example.org"))
        self.assertIn("export AWS_ENDPOINT_URL=https://storage.example.org\n", self.s3_env.read_text())
        self.assertEqual(stat.S_IMODE(self.s3_env.stat().st_mode), 0o600)
        self.assertIn("GARAGE_ENDPOINT=https://storage.example.org\n", self.panel_env.read_text())
        self.assertIn("APP_URL=https://panel.example.com\n", self.panel_env.read_text())
        self.assertEqual(self.panel_caddy.read_text(), before[str(self.panel_caddy)])

        # First the two domains together, then the new one alone.
        self.assertEqual(self.reloads(), [
            "panel.example.com", "storage.example.org,s3.example.com",
            "panel.example.com", "storage.example.org",
        ])
        calls = self.calls()
        self.assertIn(f"php {self.repo}/panel/artisan config:cache", calls)
        self.assertIn("systemctl reload php8.6-fpm.service", calls)
        self.assertNotIn(f"php {self.repo}/panel/artisan johnny:passkeys:forget", calls)

        self.assertIn("Getting the certificate of storage.example.org (up to 5 seconds)", result.stdout)
        state = self.state()
        self.assertEqual(state["status"], "ok")
        self.assertEqual(state["message"], "The S3 API answers on storage.example.org (it was s3.example.com).")
        self.assertEqual(state["change"], {"s3": {"from": "s3.example.com", "to": "storage.example.org"}})
        self.assertEqual(state["s3"]["domain"], "storage.example.org")
        self.assertTrue(any("Getting the certificate of storage.example.org (up to" in line for line in state["log"]))
        self.assertFalse((self.state_dir / "saved").exists())

    def test_the_panel_moves_to_a_new_domain_and_its_passkeys_go(self) -> None:
        self.ready("admin.example.org")

        result = self.set("--panel", "admin.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.panel_caddy.read_text(), PANEL_SITE.format(domain="admin.example.org", repo=self.repo))
        self.assertEqual(
            self.panel_env.read_text(),
            'APP_NAME="Johnny Panel"\n'
            "APP_KEY=base64:abc=\n"
            "SESSION_DRIVER=database\n"
            "APP_URL=https://admin.example.org\n"
            "GARAGE_ACCESS_KEY_ID=GK1f8592d58bb63acea45ff5c7\n"
            "GARAGE_ENDPOINT=https://s3.example.com\n",
        )
        self.assertIn("AWS_ENDPOINT_URL=https://s3.example.com", self.s3_env.read_text())

        calls = self.calls()
        # The .env of the panel is read and written as its owner, never as root.
        self.assertTrue(any(call.startswith("sudo -u ") and call.endswith(f"cat {self.panel_env}") for call in calls), calls)
        self.assertTrue(any(call.startswith("sudo -u ") and call.endswith(f"tee {self.panel_env}") for call in calls), calls)
        self.assertIn(f"php {self.repo}/panel/artisan johnny:passkeys:forget", calls)
        self.assertTrue(any("https://admin.example.org/up" in call for call in calls))
        # Passkeys go last, once nothing can send the panel back to its old domain.
        self.assertGreater(
            calls.index(f"php {self.repo}/panel/artisan johnny:passkeys:forget"),
            max(i for i, call in enumerate(calls) if call == "systemctl reload caddy"),
        )

        state = self.state()
        self.assertEqual(state["status"], "ok")
        self.assertEqual(state["change"], {"panel": {"from": "panel.example.com", "to": "admin.example.org"}})
        self.assertEqual(state["panel"]["domain"], "admin.example.org")

    def test_both_move_at_once(self) -> None:
        self.ready("storage.example.org", "admin.example.org")

        result = self.set("--s3", "storage.example.org", "--panel", "admin.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.address(self.s3_caddy), "storage.example.org {")
        self.assertEqual(self.address(self.panel_caddy), "admin.example.org {")
        self.assertIn("APP_URL=https://admin.example.org\n", self.panel_env.read_text())
        self.assertIn("GARAGE_ENDPOINT=https://storage.example.org\n", self.panel_env.read_text())
        self.assertEqual(
            self.state()["message"],
            "The S3 API answers on storage.example.org (it was s3.example.com). "
            "The panel answers on admin.example.org (it was panel.example.com).",
        )

    def test_a_certificate_that_takes_a_while_is_waited_for(self) -> None:
        self.point("storage.example.org")
        self.issue("storage.example.org", after=3)

        result = self.set("--s3", "storage.example.org", wait=60)

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.address(self.s3_caddy), "storage.example.org {")

    def test_what_people_paste_is_tidied(self) -> None:
        self.ready("storage.example.org")

        result = self.set("--s3", "https://Storage.Example.org/")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.address(self.s3_caddy), "storage.example.org {")

    def test_an_endpoint_that_names_another_address_is_left_alone(self) -> None:
        self.panel_env.write_text(self.panel_env.read_text().replace("https://s3.example.com", "http://127.0.0.1:3900"))
        self.ready("storage.example.org")

        result = self.set("--s3", "storage.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("GARAGE_ENDPOINT=http://127.0.0.1:3900\n", self.panel_env.read_text())
        self.assertIn("left as it is", result.stdout)

    def test_root_never_opens_the_env_file_of_the_panel_itself(self) -> None:
        """The PHP user owns that file and its directory, and could swap it for a link to anything.

        Here `sudo -u USER` gives up its rights for real: every read and write of the file that
        goes through it fails, and none may succeed another way.
        """
        (self.stubs / "bin" / "sudo").write_text(
            '#!/usr/bin/env bash\necho "sudo $*" >> "$STUBS/calls.log"\n[ "$1" = -u ] && shift 2\n'
            'case "$1" in cat|tee) echo "$1: Permission denied" >&2; exit 1 ;; esac\nexec "$@"\n'
        )
        self.ready("admin.example.org", "storage.example.org")
        before = self.files()

        for args in (("--panel", "admin.example.org"), ("--s3", "storage.example.org")):
            with self.subTest(args=args):
                result = self.set(*args)
                self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
                self.assertEqual(self.files(), before)
                self.assertEqual(self.state()["status"], "failed")
                self.assertIn(f"{self.panel_env} could not be read: nothing was changed.", self.state()["message"])
                # It stopped before Caddy heard of the new domain.
                self.assertEqual(self.reloads()[-2:], ["panel.example.com", "s3.example.com"])
                self.assertFalse(any("," in line for line in self.reloads()))

    def test_a_panel_without_a_configuration_cache_gets_none(self) -> None:
        (self.repo / "panel/bootstrap/cache/config.php").unlink()
        self.ready("admin.example.org")

        self.assertEqual(self.set("--panel", "admin.example.org").returncode, 0)
        self.assertNotIn(f"php {self.repo}/panel/artisan config:cache", self.calls())

    # --- what is refused before anything is touched

    def assert_refused(self, result: subprocess.CompletedProcess[str], message: str) -> None:
        self.assertEqual(result.returncode, 2, result.stdout + result.stderr)
        self.assertIn(message, result.stderr)
        self.assertEqual(self.reloads(), [])
        self.assertFalse((self.state_dir / "saved").exists())

    def test_names_that_are_not_domains_are_refused(self) -> None:
        before = self.files()

        for name in ("localhost", "203.0.113.10", "exa mple.com", "-bad.example.com", "bad-.example.com", "a..example.com",
                     "example.com;reboot", "$(reboot).example.com", "example.com\nimport /etc/passwd", "*.example.com",
                     "under_score.example.com", "a" * 64 + ".example.com", ".".join(["a" * 60] * 5)):
            with self.subTest(name=name):
                self.assert_refused(self.set("--s3", name), "is not a domain name")
                self.assert_refused(self.set("--panel", name), "is not a domain name")

        self.assertEqual(self.files(), before)

    def test_a_domain_this_server_does_not_resolve_is_still_tried(self) -> None:
        """The server's resolver may keep "no such domain" from before the record: the certificate decides."""
        self.issue("storage.example.org")   # Let's Encrypt reaches it: the DNS points here

        result = self.set("--s3", "storage.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.address(self.s3_caddy), "storage.example.org {")
        self.assertIn("storage.example.org does not resolve on this server yet: going on", result.stdout)

    def test_a_domain_that_points_elsewhere_goes_back(self) -> None:
        before = self.files()

        result = self.set("--s3", "nowhere.example.org", wait=0)

        self.assert_back(result, before, "No certificate for nowhere.example.org after 0 seconds: the DNS must point to this server")

    def test_the_log_says_where_a_domain_resolves(self) -> None:
        self.ready("storage.example.org")

        result = self.set("--s3", "storage.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertIn("storage.example.org resolves to 192.0.2.10 on this server", result.stdout)

    def test_the_two_sites_cannot_share_a_domain(self) -> None:
        self.ready("one.example.org")

        self.assert_refused(self.set("--s3", "one.example.org", "--panel", "one.example.org"), "need a domain each")
        self.assert_refused(self.set("--s3", "panel.example.com"), "need a domain each")
        self.assert_refused(self.set("--panel", "s3.example.com"), "need a domain each")

    def test_the_domain_it_already_has_changes_nothing(self) -> None:
        before = self.files()

        result = self.set("--s3", "s3.example.com", "--panel", "PANEL.example.com")

        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("nothing to change", result.stdout)
        self.assertEqual(self.files(), before)
        self.assertEqual(self.reloads(), [])

    def test_caddy_must_be_running(self) -> None:
        (self.stubs / "caddy.down").touch()
        self.ready("storage.example.org")

        self.assert_refused(self.set("--s3", "storage.example.org"), "caddy is not running")

    def test_set_needs_a_domain(self) -> None:
        self.assert_refused(self.set(), "usage: johnny domains set")
        self.assert_refused(self.set("--s3"), "usage: johnny domains set")
        self.assert_refused(self.set("--everything", "x.example.org"), "usage: johnny domains set")
        self.assertEqual(self.run_domains("rename").returncode, 2)

    # --- a change that fails goes back

    def assert_back(self, result: subprocess.CompletedProcess[str], before: dict[str, str], message: str) -> None:
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual(self.files(), before)
        self.assertEqual(stat.S_IMODE(self.s3_env.stat().st_mode), 0o600)
        state = self.state()
        self.assertEqual(state["status"], "failed")
        self.assertIn(message, state["message"])
        self.assertEqual(state["s3"]["domain"], "s3.example.com")
        self.assertEqual(state["panel"]["domain"], "panel.example.com")
        self.assertFalse((self.state_dir / "saved").exists())
        self.assertNotIn(f"php {self.repo}/panel/artisan johnny:passkeys:forget", self.calls())
        # Caddy answers on the old domains again.
        self.assertEqual(sorted(self.reloads()[-2:]), ["panel.example.com", "s3.example.com"])

    def test_without_a_certificate_the_old_domain_stays(self) -> None:
        self.point("storage.example.org")   # it resolves, but not to this server: no certificate
        before = self.files()

        result = self.set("--s3", "storage.example.org", wait=0)

        self.assert_back(result, before, "No certificate for storage.example.org after 0 seconds")
        # The old domain answered the whole time: it was never out of Caddy's configuration.
        self.assertEqual(self.reloads()[:2], ["panel.example.com", "storage.example.org,s3.example.com"])
        self.assertTrue(any("FAILED" in line for line in self.state()["log"]))

    def test_one_certificate_out_of_two_is_not_enough(self) -> None:
        self.ready("storage.example.org")
        self.point("admin.example.org")
        before = self.files()

        result = self.set("--s3", "storage.example.org", "--panel", "admin.example.org", wait=0)

        self.assert_back(result, before, "No certificate for admin.example.org after")

    def test_two_missing_certificates_are_both_named(self) -> None:
        self.point("storage.example.org", "admin.example.org")
        before = self.files()

        result = self.set("--s3", "storage.example.org", "--panel", "admin.example.org", wait=0)

        self.assert_back(result, before, "No certificate for storage.example.org and admin.example.org after 0 seconds: the DNS must point to this server")

    def test_a_configuration_caddy_refuses_is_not_loaded(self) -> None:
        (self.stubs / "caddy.invalid").touch()
        self.ready("storage.example.org")
        before = self.files()

        result = self.set("--s3", "storage.example.org")

        self.assertEqual(result.returncode, 1)
        self.assertEqual(self.files(), before)
        self.assertEqual(self.reloads(), [])
        self.assertIn("Caddy does not accept its configuration", self.state()["message"])

    def test_a_panel_that_does_not_answer_on_the_new_domain_goes_back(self) -> None:
        self.ready("admin.example.org")
        (self.stubs / "up.status").write_text("500")
        before = self.files()

        result = self.set("--panel", "admin.example.org")

        self.assert_back(result, before, "The panel does not answer on admin.example.org")
        # The configuration cache was written again from the .env put back.
        self.assertEqual(self.calls().count(f"php {self.repo}/panel/artisan config:cache"), 2)

    def test_a_configuration_cache_that_fails_goes_back(self) -> None:
        self.ready("storage.example.org")
        (self.stubs / "artisan.fails").touch()
        before = self.files()

        result = self.set("--s3", "storage.example.org")

        self.assert_back(result, before, "configuration cache could not be written")

    def test_a_change_cut_short_is_put_back(self) -> None:
        """A reboot between the two reloads: the files are half way, their copies still aside."""
        before = self.files()
        saved = self.state_dir / "saved"
        saved.mkdir(parents=True)
        for index, path in enumerate((self.s3_caddy, self.panel_caddy, self.s3_env, self.panel_env)):
            shutil.copy2(path, saved / str(index))
        self.s3_caddy.write_text(S3_SITE.format(domain="storage.example.org, s3.example.com"))
        (self.state_dir / "state.json").write_text(json.dumps({"status": "running", "started_at": "2026-12-01T10:00:00Z"}))

        status = self.status()

        self.assertEqual(self.files(), before)
        self.assertEqual(status["status"], "failed")
        self.assertIn("interrupted", status["message"])
        self.assertEqual(status["s3"], {"domain": "s3.example.com", "managed": True, "reason": ""})
        self.assertFalse(saved.exists())
        self.assertEqual(self.reloads(), ["panel.example.com", "s3.example.com"])

    @unittest.skipIf(os.geteuid() == 0, "root writes in any directory: nothing looks read-only")
    def test_a_change_cut_short_is_put_back_outside_the_sandbox_of_the_panel(self) -> None:
        """PHP-FPM's /etc is read-only: putting the files back there would fail, and lose their copies."""
        saved = self.state_dir / "saved"
        saved.mkdir(parents=True)
        shutil.copy2(self.s3_caddy, saved / "0")
        self.s3_caddy.write_text(S3_SITE.format(domain="storage.example.org, s3.example.com"))
        before = self.files()
        (self.root / "etc").chmod(0o555)
        self.addCleanup((self.root / "etc").chmod, 0o755)

        self.run_domains("status")

        self.assertTrue((saved / "0").exists())
        self.assertEqual(self.files(), before)
        handed = [call for call in self.calls() if call.startswith("systemd-run ")]
        self.assertEqual(len(handed), 1)
        self.assertTrue(handed[0].endswith("--setenv JOHNNY_DOMAINS_DETACHED=1 /usr/local/bin/johnny domains status"), handed[0])

    @unittest.skipUnless(shutil.which("flock"), "flock is needed")
    def test_status_leaves_a_change_under_way_alone(self) -> None:
        """While a change runs (it holds the lock) the Caddy files name two domains: not a hand-made change."""
        import fcntl

        saved = self.state_dir / "saved"
        saved.mkdir(parents=True)
        shutil.copy2(self.s3_caddy, saved / "0")
        self.s3_caddy.write_text(S3_SITE.format(domain="storage.example.org, s3.example.com"))
        state = {"status": "running", "started_at": "2026-12-01T10:00:00Z", "s3": {"domain": "s3.example.com", "managed": True, "reason": ""}}
        (self.state_dir / "state.json").write_text(json.dumps(state))
        lock = self.root / "run/lock/johnny-update.lock"
        lock.parent.mkdir(parents=True)

        with open(lock, "w") as held:
            fcntl.flock(held, fcntl.LOCK_EX)
            self.assertEqual(self.status(), state)
            self.assertTrue(saved.exists())
            self.assertEqual(self.reloads(), [])

            # set and start wait their turn too.
            self.ready("other.example.org")
            for result in (self.set("--s3", "other.example.org"), self.run_domains("start", stdin='{"s3": "other.example.org"}')):
                self.assertEqual(result.returncode, 2)
                self.assertIn("an update or another change of domains is running", result.stderr)

    @unittest.skipUnless(shutil.which("flock"), "flock is needed")
    def test_status_reads_the_domains_during_an_update(self) -> None:
        """The updater holds the same lock, and migration 012 asks for the status under it."""
        import fcntl

        lock = self.root / "run/lock/johnny-update.lock"
        lock.parent.mkdir(parents=True)

        with open(lock, "w") as held:
            fcntl.flock(held, fcntl.LOCK_EX)
            self.assertEqual(self.status()["panel"], {"domain": "panel.example.com", "managed": True, "reason": ""})

    def test_a_change_that_never_started_stops_running(self) -> None:
        self.state_dir.mkdir(parents=True)
        (self.state_dir / "state.json").write_text(json.dumps({"status": "running", "started_at": "2026-12-01T10:00:00Z"}))

        status = self.status()

        self.assertEqual(status["status"], "failed")
        self.assertIn("interrupted before it started", status["message"])

    # --- start: what the panel runs

    def test_start_reads_the_domains_on_standard_input_and_hands_over(self) -> None:
        self.ready("storage.example.org", "admin.example.org")
        before = self.files()

        result = self.run_domains("start", stdin='{"s3": "Storage.example.org", "panel": "admin.example.org"}')

        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertTrue(json.loads(result.stdout)["ok"])
        started = [call for call in self.calls() if call.startswith("systemd-run ")]
        self.assertEqual(len(started), 1)
        self.assertTrue(started[0].endswith("/usr/local/bin/johnny domains set --s3 storage.example.org --panel admin.example.org"), started[0])
        # Nothing is touched by start itself; the state already says what moves, for the page that follows it.
        self.assertEqual(self.files(), before)
        self.assertEqual(self.reloads(), [])
        state = self.state()
        self.assertEqual(state["status"], "running")
        self.assertEqual(state["log"], [])
        self.assertEqual(state["change"], {
            "s3": {"from": "s3.example.com", "to": "storage.example.org"},
            "panel": {"from": "panel.example.com", "to": "admin.example.org"},
        })

    def test_start_passes_only_what_moves(self) -> None:
        self.ready("admin.example.org")

        result = self.run_domains("start", stdin='{"s3": "s3.example.com", "panel": "admin.example.org"}')

        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertTrue(any(call.endswith("johnny domains set --panel admin.example.org") for call in self.calls()))

    def test_start_refuses_at_once_what_cannot_work(self) -> None:
        cases = {
            '{"panel": "not a domain"}': "is not a domain name",
            '{"s3": "x.example.org; reboot"}': "is not a domain name",
            '{"s3": "s3.example.com"}': "nothing to change",
            '{"s3": 42, "panel": ["admin.example.org"]}': "nothing to change",
            "{}": "nothing to change",
            "": "nothing to change",
            "not json": "standard input",
        }
        for request, message in cases.items():
            with self.subTest(request=request):
                result = self.run_domains("start", stdin=request)
                self.assertEqual(result.returncode, 2, result.stdout + result.stderr)
                self.assertIn(message, result.stderr)

        self.assertFalse(any(call.startswith("systemd-run") for call in self.calls()))
        self.assertNotEqual(self.state().get("status"), "running")

    def test_start_that_cannot_hand_over_says_so(self) -> None:
        self.ready("storage.example.org")
        (self.stubs / "systemd-run.fails").touch()

        result = self.run_domains("start", stdin='{"s3": "storage.example.org"}')

        self.assertEqual(result.returncode, 1)
        self.assertEqual(self.state()["status"], "failed")
        self.assertIn("could not be started", self.state()["message"])


@unittest.skipUnless(shutil.which("bash") and shutil.which("jq") and shutil.which("caddy"), "bash, jq and caddy are needed")
class DomainsWithCaddyTest(DomainsTest):
    """The same server, with the real `caddy validate`: what the script writes is a Caddyfile."""

    def setUp(self) -> None:
        super().setUp()
        (self.stubs / "bin" / "caddy").unlink()
        self.validated = self.tmp / "validated"
        self.validated.mkdir()
        # Every configuration Caddy is reloaded with is kept, and validated by the test.
        reload = self.stubs / "bin" / "systemctl"
        reload.write_text(reload.read_text().replace(
            '"reload caddy")',
            '"reload caddy")\n        n=$(ls "$VALIDATED" | wc -l); mkdir "$VALIDATED/$n"; cp "$JOHNNY_DOMAINS_SANDBOX"/etc/caddy/*.caddy "$VALIDATED/$n/"',
        ))
        os.environ["VALIDATED"] = str(self.validated)

    def tearDown(self) -> None:
        os.environ.pop("VALIDATED", None)
        super().tearDown()

    def test_a_configuration_caddy_refuses_is_not_loaded(self) -> None:
        """Here Caddy itself refuses: the site of the panel is broken by hand."""
        self.panel_caddy.write_text("panel.example.com {\n    no_such_directive\n}\n")
        self.ready("storage.example.org")
        before = self.files()

        result = self.set("--s3", "storage.example.org")

        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual(self.files(), before)
        self.assertEqual(self.reloads(), [])
        self.assertIn("Caddy does not accept its configuration", self.state()["message"])

    def test_every_step_is_a_caddyfile_caddy_accepts(self) -> None:
        self.ready("storage.example.org", "admin.example.org")

        result = self.set("--s3", "storage.example.org", "--panel", "admin.example.org")

        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        steps = sorted(self.validated.iterdir())
        self.assertEqual(len(steps), 2)
        self.assertIn("storage.example.org, s3.example.com {", (steps[0] / "johnny.caddy").read_text())
        self.assertIn("admin.example.org, panel.example.com {", (steps[0] / "johnny-panel.caddy").read_text())
        for step in steps:
            caddyfile = step / "Caddyfile"
            caddyfile.write_text(f"import {step}/johnny.caddy\nimport {step}/johnny-panel.caddy\n")
            check = subprocess.run(
                ["caddy", "validate", "--adapter", "caddyfile", "--config", str(caddyfile)],
                capture_output=True, text=True, env={**os.environ, "HOME": str(self.tmp)},
            )
            self.assertEqual(check.returncode, 0, check.stderr)


if __name__ == "__main__":
    unittest.main()
