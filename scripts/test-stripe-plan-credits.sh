#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-stripe-plan-test.XXXXXX)"

cleanup() {
  rm -rf "$TMP_ROOT"
}
trap cleanup EXIT

export NICHOIR_ENV=development
export NICHOIR_DB_DRIVER=sqlite
export NICHOIR_SQLITE_PATH="$TMP_ROOT/test.sqlite"
export NICHOIR_LOG_HASH_SALT=stripe-plan-credit-test

mkdir -p "$TMP_ROOT/sessions"
php -d "session.save_path=$TMP_ROOT/sessions" "$ROOT/tests/stripe-plan-credits.php"
