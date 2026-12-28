#!/usr/bin/env bash
# Migration 010 — Johnny 2.0 moves the panel to PHP 8.6, or to a newer one it supports
# (scripts/switch-php.sh).
# Where it cannot (the packages are not there yet, an extension is missing, the panel does not
# boot on it), the server stays on its current PHP and the update goes on: every update tries
# again (scripts/update.sh).
set -euo pipefail

REPO_ROOT="${REPO_ROOT:?REPO_ROOT must be set}"

bash "${REPO_ROOT}/scripts/switch-php.sh" "$REPO_ROOT" || echo "010: the panel keeps its current PHP; the next update tries again."

exit 0
