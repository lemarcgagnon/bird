#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-security-controls-test.XXXXXX)"
PORT="${NICHOIR_SECURITY_TEST_PORT:-$((20000 + RANDOM % 30000))}"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  rm -rf "$TMP_ROOT"
}
trap cleanup EXIT

php "$ROOT/tests/security-controls.php"

export NICHOIR_ENV=production
php -S "127.0.0.1:${PORT}" "$ROOT/tests/support/security-header-router.php" > "$TMP_ROOT/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 50); do
  if curl --silent --show-error --dump-header "$TMP_ROOT/headers" --output "$TMP_ROOT/body" "http://127.0.0.1:${PORT}/cookie" 2>/dev/null; then
    break
  fi
  sleep 0.1
done
if [ ! -s "$TMP_ROOT/headers" ]; then
  echo "Security header test server did not become ready." >&2
  sed -n '1,120p' "$TMP_ROOT/server.log" >&2
  exit 1
fi

php -r '
  $headers = file_get_contents($argv[1]);
  $body = file_get_contents($argv[2]);
  preg_match("/^Content-Security-Policy:\\s*(.+)$/mi", $headers, $match);
  $csp = trim($match[1] ?? "");
  if ($csp === "" || !preg_match("/script-src [^;]*nonce-[^;]+/", $csp)) exit(1);
  if (preg_match("/script-src [^;]*unsafe-inline/", $csp)) exit(2);
  if (stripos($headers, "Strict-Transport-Security: max-age=31536000; includeSubDomains") === false) exit(3);
  if (!preg_match("/^Set-Cookie: nichoir_account_session=.*secure; HttpOnly; SameSite=Lax/mi", $headers)) exit(4);
  if (!preg_match("/<script nonce=\"[^\"]+\">/", $body)) exit(5);
' "$TMP_ROOT/headers" "$TMP_ROOT/body"

echo "Runtime security headers: PASS"
