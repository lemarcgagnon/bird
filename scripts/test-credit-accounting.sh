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
  $hello=array_values(array_filter($p["apps"]??[],fn($a)=>($a["app_id"]??"")==="hello_wasm"))[0]??null;
  $costs=[]; foreach(($app["products"]??[]) as $product){$costs[$product["product_code"]]=$product["credit_cost"];}
  $helloCosts=[]; foreach(($hello["products"]??[]) as $product){$helloCosts[$product["product_code"]]=$product["credit_cost"];}
  if(($costs["house_stl"]??null)!==4 || ($costs["door_stl"]??null)!==2 || ($helloCosts["hello_world"]??null)!==1) exit(1);
' "$TMP_ROOT/body"

FINGERPRINT="$(printf 'a%.0s' $(seq 1 64))"
HOUSE_BODY="{\"app_id\":\"nichoir\",\"product_code\":\"house_stl\",\"export_type\":\"stl\",\"export_fingerprint\":\"$FINGERPRINT\"}"
DOOR_BODY='{"app_id":"nichoir","product_code":"door_stl","export_type":"stl"}'
HELLO_BODY="{\"app_id\":\"hello_wasm\",\"product_code\":\"hello_world\",\"export_type\":\"txt\",\"export_fingerprint\":\"$FINGERPRINT\"}"

request_json 200 "House quote" POST "/api/exports/quote" "$HOUSE_BODY"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==4 || ($p["credits_total"]??null)!==6 || ($p["credits_reserved"]??null)!==0 || ($p["credits_available"]??null)!==6) exit(1);' "$TMP_ROOT/body"

request_json 200 "House authorization" POST "/api/exports/authorize" "$HOUSE_BODY"
cp "$TMP_ROOT/body" "$TMP_ROOT/house-auth.json"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_total"]??null)!==6 || ($p["credits_reserved"]??null)!==4 || ($p["credits_available"]??null)!==2) exit(1);' "$TMP_ROOT/body"

request_json 200 "Hello authorization" POST "/api/exports/authorize" "$HELLO_BODY"
cp "$TMP_ROOT/body" "$TMP_ROOT/hello-auth.json"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==1 || ($p["credits_reserved"]??null)!==5 || ($p["credits_available"]??null)!==1) exit(1);' "$TMP_ROOT/body"

request_json 409 "Hello token cannot be cancelled by Nichoir" POST "/api/exports/cancel" "{\"app_id\":\"nichoir\",\"authorization\":\"$(php -r '$p=json_decode(file_get_contents($argv[1]),true); echo $p["authorization"]??"";' "$TMP_ROOT/hello-auth.json")\"}"

request_json 402 "Cross-app reservation prevents overspend" POST "/api/exports/authorize" "$DOOR_BODY"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["error"]??"")!=="insufficient_credits" || ($p["credits_reserved"]??null)!==5 || ($p["credits_available"]??null)!==1) exit(1);' "$TMP_ROOT/body"

HELLO_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); echo $p["authorization"]??"";' "$TMP_ROOT/hello-auth.json")"
request_json 200 "Hello consumption" POST "/api/exports/consume" "{\"app_id\":\"hello_wasm\",\"authorization\":\"$HELLO_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==1 || ($p["credits_total"]??null)!==5 || ($p["credits_reserved"]??null)!==4 || ($p["credits_available"]??null)!==1) exit(1);' "$TMP_ROOT/body"

request_json 400 "Consumed Hello authorization is one-shot" POST "/api/exports/consume" "{\"app_id\":\"hello_wasm\",\"authorization\":\"$HELLO_AUTH\"}"

HOUSE_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); echo $p["authorization"]??"";' "$TMP_ROOT/house-auth.json")"
request_json 200 "House cancellation" POST "/api/exports/cancel" "{\"app_id\":\"nichoir\",\"authorization\":\"$HOUSE_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_total"]??null)!==5 || ($p["credits_reserved"]??null)!==0 || ($p["credits_available"]??null)!==5) exit(1);' "$TMP_ROOT/body"

request_json 200 "Second house authorization" POST "/api/exports/authorize" "$HOUSE_BODY"
HOUSE_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); echo $p["authorization"]??"";' "$TMP_ROOT/body")"
request_json 200 "House consumption" POST "/api/exports/consume" "{\"app_id\":\"nichoir\",\"authorization\":\"$HOUSE_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==4 || ($p["credits_total"]??null)!==1 || ($p["credits_reserved"]??null)!==0 || ($p["credits_available"]??null)!==1) exit(1);' "$TMP_ROOT/body"

request_json 200 "Entitled repeat quote" POST "/api/exports/quote" "$HOUSE_BODY"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==0 || ($p["previously_purchased"]??false)!==true) exit(1);' "$TMP_ROOT/body"
request_json 200 "Entitled repeat authorization" POST "/api/exports/authorize" "$HOUSE_BODY"
REPEAT_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_reserved"]??null)!==0) exit(1); echo $p["authorization"]??"";' "$TMP_ROOT/body")"
request_json 200 "Entitled repeat consumption" POST "/api/exports/consume" "{\"app_id\":\"nichoir\",\"authorization\":\"$REPEAT_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==0 || ($p["credits_total"]??null)!==1) exit(1);' "$TMP_ROOT/body"

request_json 200 "Hello repeat still costs one despite fingerprint" POST "/api/exports/quote" "$HELLO_BODY"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==1 || ($p["previously_purchased"]??true)!==false) exit(1);' "$TMP_ROOT/body"
request_json 200 "Hello repeat authorization" POST "/api/exports/authorize" "$HELLO_BODY"
HELLO_REPEAT_AUTH="$(php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["credits_reserved"]??null)!==1 || ($p["credits_available"]??null)!==0) exit(1); echo $p["authorization"]??"";' "$TMP_ROOT/body")"
request_json 200 "Hello repeat consumption" POST "/api/exports/consume" "{\"app_id\":\"hello_wasm\",\"authorization\":\"$HELLO_REPEAT_AUTH\"}"
php -r '$p=json_decode(file_get_contents($argv[1]),true); if(($p["cost"]??null)!==1 || ($p["credits_total"]??null)!==0 || ($p["credits_available"]??null)!==0) exit(1);' "$TMP_ROOT/body"

php -r '
  require $argv[1] . "/server-php/src/helpers.php";
  require $argv[1] . "/server-php/src/db.php";
  $pdo=db();
  if((int)$pdo->query("SELECT COALESCE(SUM(delta),0) FROM credit_ledger WHERE reason LIKE \"export_%\"")->fetchColumn()!==-6) exit(1);
  if((int)$pdo->query("SELECT download_count FROM export_entitlements LIMIT 1")->fetchColumn()!==2) exit(2);
  if((int)$pdo->query("SELECT COUNT(*) FROM export_entitlements WHERE app_id = \"hello_wasm\"")->fetchColumn()!==0) exit(3);
' "$ROOT"

echo "Credit accounting HTTP contract: PASS"
echo "- product costs come from the app/product admin settings"
echo "- Nichoir and Hello WASM reservations share one wallet and stay app-bound"
echo "- Hello charges every write while Nichoir fingerprint entitlements remain free"
