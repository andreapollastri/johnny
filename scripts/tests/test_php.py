"""Tests for scripts/johnny_php.py: which PHP versions the panel can run on.

Run from the repo root: python3 -m unittest discover -s scripts/tests
"""
from __future__ import annotations

import importlib.util
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
SCRIPT = REPO / "scripts" / "johnny_php.py"

spec = importlib.util.spec_from_file_location("johnny_php", SCRIPT)
johnny_php = importlib.util.module_from_spec(spec)
spec.loader.exec_module(johnny_php)

OFFERED = """\
7.4 1:7.4.33-44+debsuryorg24.04.1+1
8.5 8.5.14-1+debsuryorg24.04.1+1
8.10 8.10.0-1+debsuryorg24.04.1+1
8.7 8.7.2-1+debsuryorg24.04.1+1
8.6 8.6.1-1+debsuryorg24.04.1+1
8.11 8.11.0~rc2-1+debsuryorg24.04.1+1
"""


def pick(panel: Path, offered: str = OFFERED) -> tuple[list[str], str]:
    result = subprocess.run([sys.executable, str(SCRIPT), str(panel)], input=offered, capture_output=True, text=True, check=True, timeout=30)
    return result.stdout.split(), result.stderr


class ConstraintTest(unittest.TestCase):
    def check(self, constraint: str, accepted: list[str], refused: list[str]) -> None:
        for versions, expected in ((accepted, True), (refused, False)):
            for version in versions:
                with self.subTest(constraint=constraint, version=version):
                    self.assertIs(johnny_php.accepts(constraint, tuple(map(int, version.split(".")))), expected)

    def test_the_kinds_of_constraint(self) -> None:
        self.check("^8.5", ["8.5.0", "8.12.1"], ["8.4.9", "9.0.0"])
        self.check("^7.2|^8.0", ["7.4.1", "8.6.0"], ["7.1.0", "9.0.0"])
        self.check("~8.4.0 || ~8.5.0", ["8.4.3", "8.5.9"], ["8.3.1", "8.6.0"])
        self.check("~8.4", ["8.4.0", "8.9.0"], ["9.0.0"])
        self.check(">=8.2, <8.6", ["8.2.0", "8.5.14"], ["8.6.0"])
        self.check(">= 8.2 <9.0", ["8.6.1"], ["9.0.0"])
        self.check("8.1 - 8.6", ["8.1.0", "8.6.14"], ["8.0.30", "8.7.0"])
        self.check("8.5.*", ["8.5.14"], ["8.6.0"])
        self.check("*", ["5.6.0", "9.0.0"], [])

    def test_an_unreadable_constraint_is_left_to_composer(self) -> None:
        self.check("dev-main", ["8.6.1"], [])


class PickTest(unittest.TestCase):
    def setUp(self) -> None:
        self.dir = tempfile.TemporaryDirectory()
        self.panel = Path(self.dir.name)

    def tearDown(self) -> None:
        self.dir.cleanup()

    def lock(self, package: str | None = None, dev: str = "*") -> None:
        (self.panel / "composer.json").write_text(json.dumps({"require": {"php": "^8.5"}}))
        packages = [{"name": "psr/log", "require": {"php": ">=8.0.0"}}, {"name": "no/php", "require": {}}]
        if package:
            packages.append({"name": "nette/utils", "require": {"php": package}})
        (self.panel / "composer.lock").write_text(json.dumps({
            "packages": packages, "packages-dev": [{"name": "dev/tool", "require": {"php": dev}}],
        }))

    def test_the_newest_final_release_first(self) -> None:
        self.lock()
        versions, notes = pick(self.panel)
        self.assertEqual(versions, ["8.10", "8.7", "8.6", "8.5"])
        self.assertEqual(notes, "")

    def test_a_package_that_does_not_support_it_yet_holds_it_back(self) -> None:
        self.lock(package="8.2 - 8.6")
        versions, notes = pick(self.panel)
        self.assertEqual(versions, ["8.6", "8.5"])
        self.assertIn("PHP 8.7 is available, but nette/utils needs PHP 8.2 - 8.6", notes)

    def test_development_packages_do_not_count(self) -> None:
        self.lock(dev="<8.6")
        self.assertEqual(pick(self.panel)[0][0], "8.10")

    def test_nothing_to_offer(self) -> None:
        self.lock()
        self.assertEqual(pick(self.panel, "")[0], [])

    def test_the_panel_of_this_repository_runs_on_8_6(self) -> None:
        self.assertIn("8.6", pick(REPO / "panel")[0])


if __name__ == "__main__":
    unittest.main()
