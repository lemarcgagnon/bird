#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-library-preview-test.XXXXXX)"
PORT="${NICHOIR_LIBRARY_TEST_PORT:-$((20000 + RANDOM % 20000))}"
BASE_URL="http://127.0.0.1:${PORT}"
SERVER_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  rm -rf "$TMP_ROOT"
}
trap cleanup EXIT

export NICHOIR_ENV=development
export NICHOIR_DB_DRIVER=sqlite
export NICHOIR_SQLITE_PATH="$TMP_ROOT/test.sqlite"
export NICHOIR_LIBRARY_DIR="$TMP_ROOT/library"
export NICHOIR_LIBRARY_APP_IMAGE_DIR="$TMP_ROOT/app-images"
export NICHOIR_LOG_HASH_SALT=library-preview-security-test

mkdir -p "$TMP_ROOT/sessions"
php "$ROOT/tests/support/seed-library-preview-security.php" > "$TMP_ROOT/fixture.json"

ITEM_ID="$(php -r '$data = json_decode(file_get_contents($argv[1]), true); echo (int) $data["item_id"];' "$TMP_ROOT/fixture.json")"
STORED_PATH="$(php -r '$data = json_decode(file_get_contents($argv[1]), true); echo $data["stored_path"];' "$TMP_ROOT/fixture.json")"

php -d "session.save_path=$TMP_ROOT/sessions" \
  -S "127.0.0.1:${PORT}" \
  -t "$ROOT/server-php/public" \
  "$ROOT/server-php/public/index.php" \
  > "$TMP_ROOT/server.log" 2>&1 &
SERVER_PID=$!

READY=0
for _ in $(seq 1 50); do
  if curl --silent --fail "$BASE_URL/api/health" > /dev/null 2>&1; then
    READY=1
    break
  fi
  sleep 0.1
done
if [ "$READY" -ne 1 ]; then
  echo "PHP test server did not become ready." >&2
  sed -n '1,160p' "$TMP_ROOT/server.log" >&2
  exit 1
fi

assert_status() {
  local expected="$1"
  local actual="$2"
  local label="$3"
  if [ "$actual" != "$expected" ]; then
    echo "$label: expected HTTP $expected, got $actual" >&2
    sed -n '1,120p' "$TMP_ROOT/body" >&2 || true
    exit 1
  fi
}

STATUS="$(curl --silent --show-error --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/library")"
assert_status 200 "$STATUS" "Public library list"
php -r '
  $payload = json_decode(file_get_contents($argv[1]), true);
  if (!is_array($payload) || count($payload["items"] ?? []) !== 1) exit(1);
  if (array_key_exists("app_original_url", $payload["items"][0])) exit(2);
  $views = $payload["items"][0]["preview_views"] ?? [];
  foreach (["iso", "front", "top", "side"] as $view) {
    if (!is_string($views[$view] ?? null) || !str_contains($views[$view], "view=" . $view)) exit(3);
  }
' "$TMP_ROOT/body"

STATUS="$(curl --silent --show-error --dump-header "$TMP_ROOT/headers" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/library/thumbnail?item_id=$ITEM_ID")"
assert_status 200 "$STATUS" "Public PNG thumbnail"
php -r '
  $bytes = file_get_contents($argv[1]);
  if (!is_string($bytes) || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) exit(1);
' "$TMP_ROOT/body"
if ! grep -qi '^Content-Type: image/png' "$TMP_ROOT/headers"; then
  echo "Public PNG thumbnail returned the wrong content type." >&2
  exit 1
fi

for view in iso front top side; do
  STATUS="$(curl --silent --show-error --dump-header "$TMP_ROOT/headers" --output "$TMP_ROOT/preview-$view.png" --write-out '%{http_code}' "$BASE_URL/api/library/thumbnail?item_id=$ITEM_ID&view=$view")"
  assert_status 200 "$STATUS" "Public $view PNG preview"
  php -r '
    $bytes = file_get_contents($argv[1]);
    $size = is_string($bytes) ? getimagesizefromstring($bytes) : false;
    if (!is_array($size) || $size[0] !== 512 || $size[1] !== 512 || ($size["mime"] ?? "") !== "image/png") exit(1);
  ' "$TMP_ROOT/preview-$view.png"
done
UNIQUE_PREVIEW_HASHES="$(sha256sum "$TMP_ROOT"/preview-*.png | awk '{print $1}' | sort -u | wc -l)"
if [ "$UNIQUE_PREVIEW_HASHES" -lt 2 ]; then
  echo "Multi-angle public previews did not produce distinct images." >&2
  exit 1
fi

for route in \
  "/api/library/stl-original-preview?item_id=$ITEM_ID" \
  "/api/library/stl-preview?item_id=$ITEM_ID" \
  "/api/admin/library/stl-file?item_id=$ITEM_ID"; do
  STATUS="$(curl --silent --show-error --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL$route")"
  assert_status 403 "$STATUS" "Unauthenticated geometry route $route"
  php -r '
    $payload = json_decode(file_get_contents($argv[1]), true);
    if (($payload["error"] ?? "") !== "admin_required") exit(1);
  ' "$TMP_ROOT/body"
done

STATUS="$(curl --silent --show-error \
  --cookie-jar "$TMP_ROOT/cookies" \
  --header 'Content-Type: application/json' \
  --data '{"email":"preview-security@example.com","password":"PreviewSecurity-2026!"}' \
  --output "$TMP_ROOT/body" \
  --write-out '%{http_code}' \
  "$BASE_URL/api/auth/login")"
assert_status 200 "$STATUS" "Account login"

for route in \
  "/api/library/stl-original-preview?item_id=$ITEM_ID" \
  "/api/library/stl-preview?item_id=$ITEM_ID"; do
  STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/cookies" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL$route")"
  assert_status 403 "$STATUS" "Account geometry route $route"
done

ADMIN_SESSION_ID="librarypreviewsecurityadmin"
php -d "session.save_path=$TMP_ROOT/sessions" -r '
  session_id($argv[1]);
  session_start();
  $_SESSION["nichoir_admin_authenticated"] = true;
  $_SESSION["nichoir_admin_login_at"] = time();
  session_write_close();
' "$ADMIN_SESSION_ID"

STATUS="$(curl --silent --show-error \
  --cookie "PHPSESSID=$ADMIN_SESSION_ID" \
  --output "$TMP_ROOT/admin-original.stl" \
  --write-out '%{http_code}' \
  "$BASE_URL/api/admin/library/stl-file?item_id=$ITEM_ID")"
assert_status 200 "$STATUS" "Admin original preview"
cmp "$STORED_PATH" "$TMP_ROOT/admin-original.stl"

STATUS="$(curl --silent --show-error \
  --cookie "PHPSESSID=$ADMIN_SESSION_ID" \
  --output "$TMP_ROOT/body" \
  --write-out '%{http_code}' \
  "$BASE_URL/api/library/stl-preview?item_id=$ITEM_ID")"
assert_status 200 "$STATUS" "Admin sampled geometry preview"
php -r '
  $payload = json_decode(file_get_contents($argv[1]), true);
  if (($payload["ok"] ?? false) !== true || (int) ($payload["sampled_triangles"] ?? 0) < 1) exit(1);
' "$TMP_ROOT/body"

STATUS="$(curl --silent --show-error \
  --cookie "$TMP_ROOT/cookies" \
  --header 'Content-Type: application/json' \
  --data "{\"item_id\":$ITEM_ID}" \
  --output "$TMP_ROOT/body" \
  --write-out '%{http_code}' \
  "$BASE_URL/api/library/authorize")"
assert_status 200 "$STATUS" "Authorized library purchase"
php -r '
  $payload = json_decode(file_get_contents($argv[1]), true);
  if ((int) ($payload["credits_total"] ?? -1) !== 10) exit(1);
  if ((int) ($payload["credits_reserved"] ?? -1) !== 3) exit(2);
  if ((int) ($payload["credits_available"] ?? -1) !== 7) exit(3);
' "$TMP_ROOT/body"
DOWNLOAD_URL="$(php -r '$data = json_decode(file_get_contents($argv[1]), true); echo $data["download_url"] ?? "";' "$TMP_ROOT/body")"
if [ -z "$DOWNLOAD_URL" ]; then
  echo "Authorized library purchase returned no download URL." >&2
  exit 1
fi

STATUS="$(curl --silent --show-error \
  --cookie "$TMP_ROOT/cookies" \
  --dump-header "$TMP_ROOT/headers" \
  --output "$TMP_ROOT/download.stl" \
  --write-out '%{http_code}' \
  "$BASE_URL$DOWNLOAD_URL")"
assert_status 200 "$STATUS" "Authorized original download"
cmp "$STORED_PATH" "$TMP_ROOT/download.stl"
if ! grep -qi '^Content-Disposition: attachment;' "$TMP_ROOT/headers"; then
  echo "Authorized original download was not an attachment." >&2
  exit 1
fi

STATUS="$(curl --silent --show-error \
  --cookie "$TMP_ROOT/cookies" \
  --output "$TMP_ROOT/body" \
  --write-out '%{http_code}' \
  "$BASE_URL$DOWNLOAD_URL")"
assert_status 400 "$STATUS" "Reused library authorization"

STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/cookies" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/me")"
assert_status 200 "$STATUS" "Account balance after download"
php -r '
  $payload = json_decode(file_get_contents($argv[1]), true);
  if ((int) ($payload["user"]["credits_total"] ?? -1) !== 7) exit(1);
  if ((int) ($payload["user"]["credits_reserved"] ?? -1) !== 0) exit(2);
  if ((int) ($payload["user"]["credits_available"] ?? -1) !== 7) exit(3);
' "$TMP_ROOT/body"

if rg -n 'stl-original-preview|app_original_url|/api/library/stl-preview' \
  "$ROOT/app/app.js" \
  "$ROOT/server-php/src/public_pages.php" \
  "$ROOT/server-php/public/library-preview.js"; then
  echo "A public client still references a geometry-bearing preview source." >&2
  exit 1
fi

echo "Library preview security regression: PASS"
echo "- public preview uses PNG only"
echo "- public/account geometry endpoints return 403"
echo "- admin original and sampled previews remain available"
echo "- authorized original download debits 3 credits and is one-shot"
echo "- library authorization reserves the shared wallet until download"
