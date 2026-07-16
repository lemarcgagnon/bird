#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-cpanel-http-test.XXXXXX)"
ARTIFACT="$TMP_ROOT/artifact"
PORT="${NICHOIR_CPANEL_TEST_PORT:-$((20000 + RANDOM % 20000))}"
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
export NICHOIR_LOG_HASH_SALT=cpanel-http-smoke-test
export NICHOIR_ADMIN_PASSWORD_HASH='$2y$10$5pMfCAlSbhYH9x2b6La94euyrGn7x3n4Z.R2TfrWpKjoGMc4dH2Bq'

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

assert_content_type() {
  local pattern="$1"
  local label="$2"
  if ! grep -Eqi "^Content-Type: (${pattern})" "$TMP_ROOT/headers"; then
    echo "$label: unexpected content type" >&2
    sed -n '1,80p' "$TMP_ROOT/headers" >&2
    exit 1
  fi
}

start_server() {
  local document_root="$1"
  local router="$2"
  php -S "127.0.0.1:${PORT}" -t "$document_root" "$router" > "$TMP_ROOT/server.log" 2>&1 &
  SERVER_PID=$!

  local ready=0
  for _ in $(seq 1 50); do
    if curl --silent --fail "$BASE_URL/api/health" > /dev/null 2>&1; then
      ready=1
      break
    fi
    sleep 0.1
  done
  if [ "$ready" -ne 1 ]; then
    echo "PHP HTTP smoke server did not become ready." >&2
    sed -n '1,160p' "$TMP_ROOT/server.log" >&2
    exit 1
  fi
}

stop_server() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  SERVER_PID=""
}

request_asset() {
  local route="$1"
  local content_type="$2"
  local label="$3"
  local status
  status="$(curl --silent --show-error \
    --dump-header "$TMP_ROOT/headers" \
    --output "$TMP_ROOT/body" \
    --write-out '%{http_code}' \
    "$BASE_URL$route")"
  assert_status 200 "$status" "$label"
  if [ ! -s "$TMP_ROOT/body" ]; then
    echo "$label: response body is empty" >&2
    exit 1
  fi
  assert_content_type "$content_type" "$label"
}

start_server "$ROOT/server-php/public" "$ROOT/server-php/public/index.php"
request_asset '/site.css' 'text/css' 'Source site stylesheet'
request_asset '/landing-home.css' 'text/css' 'Source landing stylesheet'
request_asset '/library-preview.js' '(application|text)/javascript' 'Source library preview script'
request_asset '/assets/three.module.min.js' '(application|text)/javascript' 'Source Three.js module'
request_asset '/assets/bird-chirp.mp3' 'audio/mpeg' 'Source bird audio'
stop_server

"$ROOT/scripts/build-cpanel-artifact.sh" "$ARTIFACT" > "$TMP_ROOT/artifact-path"

for required in \
  public_html/site.css \
  public_html/landing-home.css \
  public_html/library-preview.js \
  public_html/assets/three.module.min.js \
  public_html/assets/bird-chirp.mp3 \
  public_html/app/index.html \
  public_html/app/bootstrap.js \
  public_html/app/app.js \
  public_html/app/stl-preview-worker.js \
  public_html/app/style.css \
  public_html/app/vendor/three.module.min.js \
  public_html/wasm/pkg/wasm.js \
  public_html/wasm/pkg/wasm_bg.wasm \
  public_html/hello-app/index.html \
  public_html/hello-app/app.js \
  public_html/hello-app/style.css \
  public_html/hello-wasm/pkg/hello_wasm.js \
  public_html/hello-wasm/pkg/hello_wasm_bg.wasm \
  nichoir_private/server-php/bin/migrate.php \
  nichoir_private/server-php/bin/run-retention-cleanup.php; do
  if [ ! -s "$ARTIFACT/$required" ]; then
    echo "Artifact is missing required runtime file: $required" >&2
    exit 1
  fi
done

cmp "$ROOT/server-php/public/landing-home.css" "$ARTIFACT/public_html/landing-home.css"
cmp "$ROOT/server-php/public/library-preview.js" "$ARTIFACT/public_html/library-preview.js"
cmp "$ROOT/app/vendor/three.module.min.js" "$ARTIFACT/public_html/assets/three.module.min.js"
cmp "$ROOT/server-php/public/assets/bird-chirp.mp3" "$ARTIFACT/public_html/assets/bird-chirp.mp3"

export NICHOIR_PRIVATE_ROOT="$ARTIFACT/nichoir_private"
start_server "$ARTIFACT/public_html" "$ROOT/tests/support/cpanel-artifact-router.php"

request_asset '/site.css' 'text/css' 'Artifact site stylesheet'
request_asset '/landing-home.css' 'text/css' 'Artifact landing stylesheet'
request_asset '/library-preview.js' '(application|text)/javascript' 'Artifact library preview script'
request_asset '/assets/three.module.min.js' '(application|text)/javascript' 'Artifact public Three.js module'
request_asset '/assets/bird-chirp.mp3' 'audio/mpeg' 'Artifact bird audio'
request_asset '/app/index.html' 'text/html' 'Artifact WASM app shell'
request_asset '/app/bootstrap.js' '(application|text)/javascript' 'Artifact app bootstrap JavaScript'
request_asset '/app/app.js' '(application|text)/javascript' 'Artifact WASM app JavaScript'
request_asset '/app/stl-preview-worker.js' '(application|text)/javascript' 'Artifact STL preview worker'
request_asset '/app/style.css' 'text/css' 'Artifact WASM app stylesheet'
request_asset '/app/vendor/three.module.min.js' '(application|text)/javascript' 'Artifact app Three.js module'
request_asset '/wasm/pkg/wasm.js' '(application|text)/javascript' 'Artifact WASM loader'
request_asset '/wasm/pkg/wasm_bg.wasm' 'application/wasm' 'Artifact WASM binary'
request_asset '/hello-app/index.html' 'text/html' 'Artifact Hello WASM app shell'
request_asset '/hello-app/app.js' '(application|text)/javascript' 'Artifact Hello app JavaScript'
request_asset '/hello-app/style.css' 'text/css' 'Artifact Hello app stylesheet'
request_asset '/hello-wasm/pkg/hello_wasm.js' '(application|text)/javascript' 'Artifact Hello WASM loader'
request_asset '/hello-wasm/pkg/hello_wasm_bg.wasm' 'application/wasm' 'Artifact Hello WASM binary'

for route in '/' '/pricing' '/library' '/about' '/contact' '/terms' '/legal' '/account' '/gestion-nichoir/login'; do
  STATUS="$(curl --silent --show-error --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL$route")"
  assert_status 200 "$STATUS" "Artifact page $route"
done

STATUS="$(curl --silent --show-error --output "$TMP_ROOT/terms-page" --write-out '%{http_code}' "$BASE_URL/terms?lang=en")"
assert_status 200 "$STATUS" 'Artifact structured Terms page'
for text in 'Launch draft' 'Service and account' 'Credits and subscriptions' 'Files and fabrication'; do
  if ! grep -q "$text" "$TMP_ROOT/terms-page"; then
    echo "Artifact Terms page is missing structured content: $text" >&2
    exit 1
  fi
done
STATUS="$(curl --silent --show-error --output "$TMP_ROOT/legal-page" --write-out '%{http_code}' "$BASE_URL/legal?lang=en")"
assert_status 200 "$STATUS" 'Artifact structured privacy page'
for text in 'Service operator' 'Data processed' 'Retention' 'Access, correction, and deletion'; do
  if ! grep -q "$text" "$TMP_ROOT/legal-page"; then
    echo "Artifact privacy page is missing structured content: $text" >&2
    exit 1
  fi
done

STATUS="$(curl --silent --show-error --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/")"
assert_status 200 "$STATUS" 'Artifact homepage'
if ! grep -q '/landing-home.css' "$TMP_ROOT/body"; then
  echo "Artifact homepage does not reference the landing stylesheet." >&2
  exit 1
fi

STATUS="$(curl --silent --show-error --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/health")"
assert_status 200 "$STATUS" 'Artifact development health smoke'
php -r '
  $payload = json_decode(file_get_contents($argv[1]), true);
  if (($payload["ok"] ?? false) !== true || ($payload["db_driver"] ?? "") !== "sqlite") exit(1);
' "$TMP_ROOT/body"

BROWSER_BIN="${NICHOIR_BROWSER_BIN:-}"
if [ -z "$BROWSER_BIN" ]; then
  BROWSER_BIN="$(command -v chromium || command -v chromium-browser || command -v google-chrome || true)"
fi
if [ -n "$BROWSER_BIN" ]; then
  "$BROWSER_BIN" \
    --headless \
    --no-sandbox \
    --disable-dev-shm-usage \
    --virtual-time-budget=5000 \
    --dump-dom \
    "$BASE_URL/" \
    > "$TMP_ROOT/home-dom.html" \
    2> "$TMP_ROOT/home-browser.log"
  if ! grep -q 'id="hero-title"' "$TMP_ROOT/home-dom.html"; then
    echo "Artifact homepage did not render in Chromium." >&2
    sed -n '1,120p' "$TMP_ROOT/home-browser.log" >&2
    exit 1
  fi

  "$BROWSER_BIN" \
    --headless \
    --no-sandbox \
    --disable-dev-shm-usage \
    --virtual-time-budget=8000 \
    --dump-dom \
    "$BASE_URL/app/?lang=en" \
    > "$TMP_ROOT/app-dom.html" \
    2> "$TMP_ROOT/app-browser.log"
  if ! grep -q 'id="viewer"' "$TMP_ROOT/app-dom.html"; then
    echo "Artifact WASM app did not replace its loading shell in Chromium." >&2
    sed -n '1,160p' "$TMP_ROOT/app-browser.log" >&2
    sed -n '1,220p' "$TMP_ROOT/app-dom.html" >&2
    exit 1
  fi

  "$BROWSER_BIN" \
    --headless \
    --no-sandbox \
    --disable-dev-shm-usage \
    --virtual-time-budget=5000 \
    --dump-dom \
    "$BASE_URL/hello-app/" \
    > "$TMP_ROOT/hello-app-dom.html" \
    2> "$TMP_ROOT/hello-app-browser.log"
  if ! grep -q 'data-wasm-ready="true"' "$TMP_ROOT/hello-app-dom.html" || \
     ! grep -q 'data-app-id="hello_wasm"' "$TMP_ROOT/hello-app-dom.html" || \
     ! grep -q '<span data-product-cost="">1</span>' "$TMP_ROOT/hello-app-dom.html"; then
    echo "Artifact Hello app did not initialize its WASM/catalog contract in Chromium." >&2
    sed -n '1,160p' "$TMP_ROOT/hello-app-browser.log" >&2
    sed -n '1,220p' "$TMP_ROOT/hello-app-dom.html" >&2
    exit 1
  fi
  for pattern in \
    'role="tablist"' \
    'role="tab" aria-selected="true"' \
    'role="tabpanel" aria-labelledby="app-tab-dim"' \
    'aria-pressed="true"' \
    'data-viewer-controls' \
    'role="region" aria-labelledby="viewer-controls-title"'; do
    if ! grep -q "$pattern" "$TMP_ROOT/app-dom.html"; then
      echo "Artifact WASM app is missing rendered accessibility contract: $pattern" >&2
      exit 1
    fi
  done

  "$BROWSER_BIN" \
    --headless \
    --no-sandbox \
    --disable-dev-shm-usage \
    --virtual-time-budget=8000 \
    --window-size=320,900 \
    --dump-dom \
    "$BASE_URL/app/?lang=en" \
    > "$TMP_ROOT/app-mobile-dom.html" \
    2> "$TMP_ROOT/app-mobile-browser.log"
  if ! grep -q 'class="app-shell"' "$TMP_ROOT/app-mobile-dom.html" || \
     ! grep -q 'id="viewer" class="viewer"' "$TMP_ROOT/app-mobile-dom.html"; then
    echo "Artifact WASM app did not render its viewer/editor layout at 320 px." >&2
    sed -n '1,160p' "$TMP_ROOT/app-mobile-browser.log" >&2
    exit 1
  fi

  if [ -n "${NICHOIR_CPANEL_SCREENSHOT_DIR:-}" ]; then
    mkdir -p "$NICHOIR_CPANEL_SCREENSHOT_DIR"
    "$BROWSER_BIN" \
      --headless \
      --no-sandbox \
      --disable-dev-shm-usage \
      --run-all-compositor-stages-before-draw \
      --virtual-time-budget=5000 \
      --window-size=1440,1000 \
      --screenshot="$NICHOIR_CPANEL_SCREENSHOT_DIR/home-desktop.png" \
      "$BASE_URL/" \
      > /dev/null 2> "$TMP_ROOT/home-screenshot.log"
    "$BROWSER_BIN" \
      --headless \
      --no-sandbox \
      --disable-dev-shm-usage \
      --run-all-compositor-stages-before-draw \
      --virtual-time-budget=5000 \
      --window-size=320,900 \
      --screenshot="$NICHOIR_CPANEL_SCREENSHOT_DIR/home-mobile.png" \
      "$BASE_URL/" \
      > /dev/null 2> "$TMP_ROOT/mobile-screenshot.log"
    "$BROWSER_BIN" \
      --headless \
      --no-sandbox \
      --disable-dev-shm-usage \
      --run-all-compositor-stages-before-draw \
      --virtual-time-budget=8000 \
      --window-size=1440,1000 \
      --screenshot="$NICHOIR_CPANEL_SCREENSHOT_DIR/app-desktop.png" \
      "$BASE_URL/app/?lang=en" \
      > /dev/null 2> "$TMP_ROOT/app-desktop-screenshot.log"
    "$BROWSER_BIN" \
      --headless \
      --no-sandbox \
      --disable-dev-shm-usage \
      --run-all-compositor-stages-before-draw \
      --virtual-time-budget=8000 \
      --window-size=320,900 \
      --screenshot="$NICHOIR_CPANEL_SCREENSHOT_DIR/app-mobile.png" \
      "$BASE_URL/app/?lang=en" \
      > /dev/null 2> "$TMP_ROOT/app-mobile-screenshot.log"
  fi
else
  if [ "${NICHOIR_REQUIRE_BROWSER:-0}" = "1" ]; then
    echo "Chromium/Chrome is required for this browser gate but was not found." >&2
    exit 1
  fi
  echo "Browser render smoke skipped: Chromium/Chrome not available." >&2
fi

echo "cPanel artifact HTTP smoke: PASS"
echo "- source runtime asset routes return 200"
echo "- packaged public assets are present and byte-identical"
echo "- packaged asset routes and public pages return 200"
if [ -n "$BROWSER_BIN" ]; then
  echo "- Chromium renders the homepage and initialized WASM viewer at desktop and 320 px"
  echo "- Chromium initializes the second Hello World WASM and its one-credit catalog product"
  echo "- rendered tab, panel, toggle and movable viewer palette semantics are present"
fi
