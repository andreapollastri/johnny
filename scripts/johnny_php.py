#!/usr/bin/env python3
"""Which PHP versions the panel can run on, among those apt offers. Newest first.

Usage: php_candidates | python3 johnny_php.py /path/to/johnny/panel
Reads one "8.6 8.6.1-1+debsuryorg24.04.1+1" per line (scripts/lib/johnny-php-repo.sh) and prints
the versions (8.6) that are final releases and that composer.json and composer.lock accept,
without the development packages. Newer ones left out are named on stderr, with the reason.

It runs before any PHP is installed, so it reads Composer's version constraints itself. A
constraint it cannot read counts as accepted: switch-php.sh asks Composer again on the new PHP.
"""
from __future__ import annotations

import json
import re
import sys
from pathlib import Path

Version = tuple[int, int, int]

NUMBER = r"v?\d+(?:\.(?:\d+|[*xX]))*"
HYPHEN = re.compile(rf"({NUMBER})\s+-\s+({NUMBER})")
TOKEN = re.compile(rf"(\^|~|>=|<=|!=|<>|==|=|>|<)?\s*({NUMBER}|\*)(?:-\w+(?:\.\d+)?)?(?:@\w+)?[\s,]*")
# 8.6.1-1+…, 1:8.6.1-1+…; not 8.7.0~rc2-1+…
FINAL = re.compile(r"^(?:\d+:)?(\d+)\.(\d+)\.(\d+)[-+]")


def parts(text: str) -> list[int]:
    return [int(part) for part in text.lstrip("v").split(".") if part.isdigit()][:3]


def bounds(text: str) -> tuple[Version, Version]:
    """The first version `text` stands for, and the first one after it: 8.6 → 8.6.0, 8.7.0."""
    numbers = parts(text)
    after = numbers[:-1] + [numbers[-1] + 1]
    return pad(numbers), pad(after)


def pad(numbers: list[int]) -> Version:
    major, minor, patch = (numbers + [0, 0, 0])[:3]
    return major, minor, patch


def matches(version: Version, operator: str, text: str) -> bool:
    if text == "*":
        return True
    first, after = bounds(text)
    if operator == "^":
        numbers = parts(text)
        # ^8.5 stops at 9; ^0.3 at 0.4
        position = next((i for i, number in enumerate(numbers) if number), len(numbers) - 1)
        return first <= version < pad(numbers[:position] + [numbers[position] + 1])
    if operator == "~":
        numbers = parts(text)
        # ~8.5 stops at 9, ~8.5.0 at 8.6
        kept = numbers[:-1] or numbers
        return first <= version < pad(kept[:-1] + [kept[-1] + 1])
    if operator == ">=":
        return version >= first
    if operator == "<":
        return version < first
    if operator == ">":
        return version > first
    if operator == "<=":
        return version <= first
    if operator in ("!=", "<>"):
        return version != first
    if re.search(r"[*xX]", text):
        return first <= version < after
    return version == first


def accepts(constraint: str, version: Version) -> bool:
    for alternative in re.split(r"\s*\|\|?\s*", constraint.strip()):
        # "8.1 - 8.6" includes every 8.6.x
        def spread(match: re.Match[str]) -> str:
            low, high = match.groups()
            end = f"<={high}" if len(high.split(".")) >= 3 else "<" + ".".join(map(str, bounds(high)[1]))
            return f">={low} {end}"

        rest, terms = HYPHEN.sub(spread, alternative.strip()), []
        while rest:
            token = TOKEN.match(rest)
            if token is None:
                return True
            terms.append((token.group(1) or "", token.group(2)))
            rest = rest[token.end():]
        if all(matches(version, operator, text) for operator, text in terms):
            return True
    return False


def requirements(panel: Path) -> list[tuple[str, str]]:
    """Who needs which PHP: the panel itself, then each package of its lock file."""
    found = [("the panel", json.loads((panel / "composer.json").read_text())["require"].get("php", "*"))]
    lock = panel / "composer.lock"
    if lock.is_file():
        for package in json.loads(lock.read_text())["packages"]:
            found.append((package["name"], package.get("require", {}).get("php", "*")))
    return found


def main() -> int:
    if len(sys.argv) != 2:
        print("usage: php_candidates | johnny_php.py /path/to/johnny/panel", file=sys.stderr)
        return 2
    needs = requirements(Path(sys.argv[1]))
    offered = []
    for line in sys.stdin:
        name, _, package_version = line.strip().partition(" ")
        final = FINAL.match(package_version.strip())
        if final:
            offered.append((pad([int(part) for part in final.groups()]), name))

    supported = False
    for version, name in sorted(offered, reverse=True):
        against = next(((who, php) for who, php in needs if not accepts(php, version)), None)
        if against is None:
            supported = True
            print(name)
        elif not supported:
            print(f"PHP {name} is available, but {against[0]} needs PHP {against[1]}", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
