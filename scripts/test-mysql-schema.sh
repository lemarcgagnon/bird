#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

required=(NICHOIR_DB_HOST NICHOIR_DB_NAME NICHOIR_DB_USER NICHOIR_DB_PASSWORD)
for name in "${required[@]}"; do
  if [ -z "${!name:-}" ]; then
    echo "Missing required MySQL smoke variable: $name" >&2
    exit 2
  fi
done

export NICHOIR_ENV=production
export NICHOIR_DB_DRIVER=mysql
export NICHOIR_PUBLIC_BASE_URL="${NICHOIR_PUBLIC_BASE_URL:-https://staging.example.test}"
export NICHOIR_ADMIN_PASSWORD_HASH="${NICHOIR_ADMIN_PASSWORD_HASH:-test-only-configured-hash}"
export NICHOIR_LOG_HASH_SALT="${NICHOIR_LOG_HASH_SALT:-mysql-schema-smoke-salt}"
export NICHOIR_DEBUG=0
export NICHOIR_ALLOW_UNSIGNED_STRIPE_WEBHOOKS=0

php "$ROOT/tests/mysql-schema-smoke.php"
