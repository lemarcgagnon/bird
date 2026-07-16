#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-credit-accounting-test.XXXXXX)"
PORT="${NICHOIR_CREDIT_TEST_PORT:-$((20000 + RANDOM % 20000))}"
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
export NICHOIR_LOG_HASH_SALT=credit-accounting-test
mkdir -p "$TMP_ROOT/sessions" "$TMP_ROOT/library" "$TMP_ROOT/app-images"

php -d "session.save_path=$TMP_ROOT/sessions" "$ROOT/tests/credit-accounting.php"
rm -f "$NICHOIR_SQLITE_PATH"
php "$ROOT/tests/support/seed-credit-accounting.php" > "$TMP_ROOT/fixture.json"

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
  echo "PHP credit test server did not become ready." >&2
  sed -n '1,160p' "$TMP_ROOT/server.log" >&2
  exit 1
fi

assert_status() {
  local expected="$1"
  local actual="$2"
  local label="$3"
  if [ "$actual" != "$expected" ]; then
    echo "$label: expected HTTP $expected, got $actual" >&2
    sed -n '1,160p' "$TMP_ROOT/body" >&2 || true
    sed -n '1,200p' "$TMP_ROOT/server.log" >&2 || true
    php -r '
      require $argv[1] . "/server-php/src/helpers.php";
      require $argv[1] . "/server-php/src/db.php";
      $rows=db()->query("SELECT event_code, message, context_json FROM app_logs ORDER BY id DESC LIMIT 5")->fetchAll();
      fwrite(STDERR, json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) . "\n");
    ' "$ROOT" || true
    exit 1
  fi
}

request_json() {
  local expected="$1"
  local label="$2"
  local method="$3"
  local route="$4"
  local data="${5:-}"
  local args=(--silent --show-error --cookie "$TMP_ROOT/cookies" --output "$TMP_ROOT/body" --write-out '%{http_code}')
  if [ "$method" = "POST" ]; then
    args+=(--header 'Content-Type: application/json' --data "$data")
  fi
  local status
  status="$(curl "${args[@]}" "$BASE_URL$route")"
  assert_status "$expected" "$status" "$label"
}

STATUS="$(curl --silent --show-error \
  --cookie-jar "$TMP_ROOT/cookies" \
  --header 'Content-Type: application/json' \
  --data '{"email":"credit-accounting@example.com","password":"CreditAccounting-2026!"}' \
  --output "$TMP_ROOT/body" \
  --write-out '%{http_code}' \
  "$BASE_URL/api/auth/login")"
assert_status 200 "$STATUS" "Credit account login"

request_json 200 "App catalog" GET "/api/apps"
php -r '
  $p=json_decode(file_get_contents($argv[1]),true);
  $app=array_values(array_filter($p["apps"]??[],fn($a)=>($a["app_id"]??"")==="nichoir"))[0]??null;
  $costs=[]; foreach(($app["products"]??[]) as $product){$costs[$product["product_code"]]=$product["credit_cost"];}
  if(($costs["house_stl"]??null)!==4 || ($costs["door_stl"]??null)!==2) exit(1);
' "$TMP_ROOT/body"

FINGERPRINT="$(printf 'a%.0s' $(seq 1 64))"
HOUSE_BODY="{\"app_id\":\"nichoir\",\"product_code\":\"house_stl\",\"export_type\":\"stl\",\"export_fingerprint\":\"$FINGERPRINT\"}"
DOOR_BODY='{"app_id":"nichoir","product_code":"door_stl","export_type":"stl"}'

request_json 200 "House quote" POST "/api/exports/quote" "$HOUSE_BODY"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==4 || ($p["credits_total"]??null)!==6 || ($p["credits_reserved"]??null)!==0 || ($p["credits_available"]??null)!==6) exit(1);' "$TMP_ROOT/body"

request_json 200 "House authorization" POST "/api/exports/authorize" "$HOUSE_BODY"
cp "$TMP_ROOT/body" "$TMP_ROOT/house-auth.json"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_total"]??null)!==6 || ($p["credits_reserved"]??null)!==4 || ($p["credits_available"]??null)!==2) exit(1);' "$TMP_ROOT/body"

request_json 200 "Door authorization" POST "/api/exports/authorize" "$DOOR_BODY"
cp "$TMP_ROOT/body" "$TMP_ROOT/door-auth.json"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_reserved"]??null)!==6 || ($p["credits_available"]??null)!==0) exit(1);' "$TMP_ROOT/body"

request_json 402 "Third authorization refused" POST "/api/exports/authorize" '{"app_id":"nichoir","product_code":"plan_svg","export_type":"svg"}'
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["error"]??"")!=="insufficient_credits" || ($p["credits_available"]??null)!==0) exit(1);' "$TMP_ROOT/body"

DOOR_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); echo $p["authorization"]??"";' "$TMP_ROOT/door-auth.json")"
request_json 200 "Door cancellation" POST "/api/exports/cancel" "{\"app_id\":\"nichoir\",\"authorization\":\"$DOOR_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_reserved"]??null)!==4 || ($p["credits_available"]??null)!==2) exit(1);' "$TMP_ROOT/body"

HOUSE_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); echo $p["authorization"]??"";' "$TMP_ROOT/house-auth.json")"
request_json 200 "House consumption" POST "/api/exports/consume" "{\"app_id\":\"nichoir\",\"authorization\":\"$HOUSE_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==4 || ($p["credits_total"]??null)!==2 || ($p["credits_reserved"]??null)!==0 || ($p["credits_available"]??null)!==2) exit(1);' "$TMP_ROOT/body"

request_json 400 "Consumed authorization is one-shot" POST "/api/exports/consume" "{\"app_id\":\"nichoir\",\"authorization\":\"$HOUSE_AUTH\"}"

request_json 200 "Entitled repeat quote" POST "/api/exports/quote" "$HOUSE_BODY"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==0 || ($p["previously_purchased"]??false)!==true) exit(1);' "$TMP_ROOT/body"
request_json 200 "Entitled repeat authorization" POST "/api/exports/authorize" "$HOUSE_BODY"
REPEAT_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_reserved"]??null)!==0) exit(1); echo $p["authorization"]??"";' "$TMP_ROOT/body")"
request_json 200 "Entitled repeat consumption" POST "/api/exports/consume" "{\"app_id\":\"nichoir\",\"authorization\":\"$REPEAT_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==0 || ($p["credits_total"]??null)!==2) exit(1);' "$TMP_ROOT/body"

php -r '
  require $argv[1] . "/server-php/src/helpers.php";
  require $argv[1] . "/server-php/src/db.php";
  $pdo=db();
  if((int)$pdo->query("SELECT COALESCE(SUM(delta),0) FROM credit_ledger WHERE reason LIKE \"export_%\"")->fetchColumn()!==-4) exit(1);
  if((int)$pdo->query("SELECT download_count FROM export_entitlements LIMIT 1")->fetchColumn()!==2) exit(2);
' "$ROOT"

echo "Credit accounting HTTP contract: PASS"
echo "- product costs come from the app/product admin settings"
echo "- authorizations reserve a shared wallet and cancellation releases it"
echo "- consumption debits once and repeat entitlements remain free"
