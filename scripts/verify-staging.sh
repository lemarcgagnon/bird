#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${1:-${NICHOIR_STAGING_URL:-}}"
if [ -z "$BASE_URL" ]; then
  echo "Usage: $0 https://staging.example.com" >&2
  exit 2
fi
BASE_URL="${BASE_URL%/}"
if [[ "$BASE_URL" != https://* ]] && [ "${NICHOIR_ALLOW_LOCAL_STAGING:-0}" != "1" ]; then
  echo "Staging verification requires an HTTPS origin." >&2
  exit 2
fi

TMP_ROOT="$(mktemp -d /tmp/nichoir-staging-verify.XXXXXX)"
trap 'rm -rf "$TMP_ROOT"' EXIT

status="$(curl --silent --show-error --dump-header "$TMP_ROOT/headers" --output "$TMP_ROOT/health.json" --write-out '%{http_code}' "$BASE_URL/api/health")"
if [ "$status" != "200" ]; then
  echo "Staging health returned HTTP $status." >&2
  exit 1
fi
php -r '
  $payload = json_decode(file_get_contents($argv[1]), true);
  if (!is_array($payload)
      || ($payload["ok"] ?? false) !== true
      || ($payload["env"] ?? "") !== "production"
      || ($payload["db"] ?? false) !== true
      || ($payload["db_driver"] ?? "") !== "mysql"
      || !str_starts_with((string) ($payload["schema_release"] ?? ""), "release:")) {
      fwrite(STDERR, "Health payload is not a current production/MySQL release.\n");
      exit(1);
  }
' "$TMP_ROOT/health.json"

for route in / /pricing /library /account /terms /legal /app/; do
  status="$(curl --silent --show-error --location --output /dev/null --write-out '%{http_code}' "$BASE_URL$route")"
  if [ "$status" != "200" ]; then
    echo "Staging route $route returned HTTP $status." >&2
    exit 1
  fi
done

curl --silent --show-error --dump-header "$TMP_ROOT/page-headers" --output /dev/null "$BASE_URL/"
for header in \
  '^strict-transport-security:' \
  '^content-security-policy:' \
  '^permissions-policy:' \
  '^cross-origin-opener-policy:' \
  '^x-content-type-options: nosniff'; do
  if ! grep -Eiq "$header" "$TMP_ROOT/page-headers"; then
    echo "Staging response is missing required header: $header" >&2
    exit 1
  fi
done
if grep -Ei '^content-security-policy:' "$TMP_ROOT/page-headers" | grep -Eq "script-src[^;]*'unsafe-inline'"; then
  echo "Staging CSP still permits inline scripts." >&2
  exit 1
fi

echo "Production-like staging verifier: PASS"
echo "- HTTPS health is production/MySQL on the current schema release"
echo "- public, legal, account, library and app routes return 200"
echo "- HSTS, CSP, permissions, opener and nosniff headers are active"
echo "Manual SMTP/account/export/library evidence is still required in docs/staging-evidence-template.md."
