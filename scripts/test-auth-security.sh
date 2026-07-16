#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TMP_ROOT="$(mktemp -d /tmp/nichoir-auth-security-test.XXXXXX)"
pick_free_port() {
  local candidate
  for _ in $(seq 1 200); do
    candidate=$((20000 + RANDOM % 35000))
    if ! ss -ltn | rg -q ":${candidate}[[:space:]]"; then
      echo "$candidate"
      return 0
    fi
  done
  return 1
}
PORT="${NICHOIR_AUTH_TEST_PORT:-$(pick_free_port)}"
SMTP_PORT="${NICHOIR_AUTH_SMTP_TEST_PORT:-$(pick_free_port)}"
BASE_URL="http://127.0.0.1:${PORT}"
SERVER_PID=""
SMTP_PID=""

cleanup() {
  if [ -n "$SERVER_PID" ] && kill -0 "$SERVER_PID" 2>/dev/null; then
    kill "$SERVER_PID" 2>/dev/null || true
    wait "$SERVER_PID" 2>/dev/null || true
  fi
  if [ -n "$SMTP_PID" ] && kill -0 "$SMTP_PID" 2>/dev/null; then
    kill "$SMTP_PID" 2>/dev/null || true
    wait "$SMTP_PID" 2>/dev/null || true
  fi
  rm -rf "$TMP_ROOT"
}
trap cleanup EXIT

export NICHOIR_ENV=development
export NICHOIR_DB_DRIVER=sqlite
export NICHOIR_SQLITE_PATH="$TMP_ROOT/test.sqlite"
export NICHOIR_LOG_HASH_SALT=auth-security-test
export NICHOIR_TEST_SMTP_PORT="$SMTP_PORT"

mkdir -p "$TMP_ROOT/sessions" "$TMP_ROOT/mail"
php "$ROOT/tests/support/seed-auth-security.php" > "$TMP_ROOT/fixture.json"
export NICHOIR_ADMIN_PASSWORD_HASH
NICHOIR_ADMIN_PASSWORD_HASH="$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo $d["admin_password_hash"];' "$TMP_ROOT/fixture.json")"

php "$ROOT/tests/support/fake-smtp-server.php" "$SMTP_PORT" "$TMP_ROOT/mail" 1 > "$TMP_ROOT/smtp.log" 2>&1 &
SMTP_PID=$!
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
  echo "PHP auth test server did not become ready." >&2
  sed -n '1,180p' "$TMP_ROOT/server.log" >&2
  exit 1
fi

fixture_value() {
  php -r '$d=json_decode(file_get_contents($argv[1]),true); echo $d[$argv[2]] ?? "";' "$TMP_ROOT/fixture.json" "$1"
}

assert_status() {
  local expected="$1"
  local actual="$2"
  local label="$3"
  if [ "$actual" != "$expected" ]; then
    echo "$label: expected HTTP $expected, got $actual" >&2
    sed -n '1,140p' "$TMP_ROOT/body" >&2 || true
    exit 1
  fi
}

EMAIL="$(fixture_value email)"
PASSWORD="$(fixture_value password)"
ADMIN_PASSWORD="$(fixture_value admin_password)"
STALE_TOKEN="$(fixture_value stale_token)"
BEARER_TOKEN="$(fixture_value bearer_token)"
IDLE_TOKEN="$(fixture_value idle_token)"

STATUS="$(curl --silent --show-error --header "Authorization: Bearer $BEARER_TOKEN" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/me")"
assert_status 401 "$STATUS" "Removed bearer fallback"

STATUS="$(curl --silent --show-error --cookie "nichoir_account_session=$IDLE_TOKEN" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/me")"
assert_status 401 "$STATUS" "Idle account session"

STATUS="$(curl --silent --show-error --cookie-jar "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/auth/login")"
assert_status 200 "$STATUS" "Account login"

STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"display_name":"Auth Security","email":"auth-security@example.com","current_password":"wrong","password":"ReplacementSecurity-2026!"}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/profile")"
assert_status 403 "$STATUS" "Profile reauthentication"

STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data "{\"display_name\":\"Auth Security\",\"email\":\"$EMAIL\",\"current_password\":\"$PASSWORD\",\"password\":\"ReplacementSecurity-2026!\"}" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/profile")"
assert_status 200 "$STATUS" "Password change"

STATUS="$(curl --silent --show-error --cookie "nichoir_account_session=$STALE_TOKEN" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/me")"
assert_status 401 "$STATUS" "Other session revocation"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/me")"
assert_status 200 "$STATUS" "Current session retained"

NEW_EMAIL="auth-security-updated@example.com"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data "{\"display_name\":\"Auth Security\",\"email\":\"$NEW_EMAIL\",\"current_password\":\"ReplacementSecurity-2026!\"}" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/profile")"
assert_status 200 "$STATUS" "Email change request"
php -r '
  $d=json_decode(file_get_contents($argv[1]),true);
  if (($d["user"]["email"] ?? "") !== $argv[2]) exit(1);
  if (($d["user"]["pending_email"] ?? "") !== $argv[3]) exit(2);
  if (($d["requires_email_verification"] ?? false) !== true) exit(3);
' "$TMP_ROOT/body" "$EMAIL" "$NEW_EMAIL"

for _ in $(seq 1 30); do
  [ -f "$TMP_ROOT/mail/message-1.eml" ] && break
  sleep 0.1
done
if [ ! -f "$TMP_ROOT/mail/message-1.eml" ]; then
  echo "Email change verification message was not captured." >&2
  exit 1
fi
CODE="$(php -r '$m=file_get_contents($argv[1]); preg_match("/\\b[0-9]{6}\\b/", $m, $x); echo $x[0] ?? "";' "$TMP_ROOT/mail/message-1.eml")"
if [ -z "$CODE" ]; then
  echo "Email change verification code was not found." >&2
  exit 1
fi

STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data "{\"code\":\"$CODE\"}" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/profile/verify-email")"
assert_status 200 "$STATUS" "Verified email change"
php -r '
  $d=json_decode(file_get_contents($argv[1]),true);
  if (($d["user"]["email"] ?? "") !== $argv[2]) exit(1);
  if (($d["user"]["pending_email"] ?? "") !== "") exit(2);
' "$TMP_ROOT/body" "$NEW_EMAIL"

NICHOIR_ENV=development NICHOIR_DB_DRIVER=sqlite NICHOIR_SQLITE_PATH="$TMP_ROOT/test.sqlite" php -r '
  require $argv[1] . "/server-php/src/helpers.php";
  require $argv[1] . "/server-php/src/db.php";
  setting_set(db(), "smtp_enabled", "0");
' "$ROOT"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"current_password":"wrong","confirmation":"DELETE"}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/account/deletion-request")"
assert_status 403 "$STATUS" "Deletion request reauthentication"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"current_password":"ReplacementSecurity-2026!","confirmation":"DELETE"}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/account/deletion-request")"
assert_status 201 "$STATUS" "Deletion request creation"
DELETION_TICKET_ID="$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo (int) ($d["ticket_id"] ?? 0);' "$TMP_ROOT/body")"
if [ "$DELETION_TICKET_ID" -le 0 ]; then
  echo "Deletion request did not return an auditable ticket." >&2
  exit 1
fi
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"current_password":"ReplacementSecurity-2026!","confirmation":"DELETE"}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/account/deletion-request")"
assert_status 200 "$STATUS" "Deletion request idempotent reuse"
php -r '
  $pdo=new PDO("sqlite:" . $argv[1]);
  $ticket=(int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE subject LIKE \"[ACCOUNT_DELETION]%\"")->fetchColumn();
  $audit=(int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = \"account_deletion_requested\"")->fetchColumn();
  if ($ticket !== 1 || $audit !== 1) exit(1);
' "$TMP_ROOT/test.sqlite"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"offer":"credits"}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/checkout/stripe-link")"
assert_status 400 "$STATUS" "Checkout legal consent requirement"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"offer":"credits","legal_consent":true}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/checkout/stripe-link")"
assert_status 503 "$STATUS" "Checkout unapproved policy gate"
for index in $(seq 1 5); do
  STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data "{\"subject\":\"Rate test $index\",\"body\":\"Ticket rate-limit contract\"}" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/tickets")"
  assert_status 201 "$STATUS" "Allowed ticket creation"
done
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/account-cookies" --header 'Content-Type: application/json' --data '{"subject":"Rate test blocked","body":"Ticket rate-limit contract"}' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/tickets")"
assert_status 429 "$STATUS" "Ticket creation rate limit"

curl --silent --show-error --cookie-jar "$TMP_ROOT/admin-cookies" --output "$TMP_ROOT/admin-login" "$BASE_URL/gestion-nichoir/login"
CSRF="$(php -r '$h=file_get_contents($argv[1]); preg_match("/name=\"csrf_token\" value=\"([^\"]+)\"/", $h, $m); echo html_entity_decode($m[1] ?? "", ENT_QUOTES);' "$TMP_ROOT/admin-login")"
if [ -z "$CSRF" ]; then
  echo "Admin login CSRF token missing." >&2
  exit 1
fi
for _ in $(seq 1 10); do
  STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/admin-cookies" --cookie-jar "$TMP_ROOT/admin-cookies" --data-urlencode "csrf_token=$CSRF" --data-urlencode 'password=wrong-password' --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/gestion-nichoir/login")"
  assert_status 302 "$STATUS" "Admin failed login"
done
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/admin-cookies" --data-urlencode "csrf_token=$CSRF" --data-urlencode "password=$ADMIN_PASSWORD" --dump-header "$TMP_ROOT/admin-blocked-headers" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/gestion-nichoir/login")"
assert_status 302 "$STATUS" "Admin throttle response"
if ! grep -qi '^Location: /gestion-nichoir/login?rate_limited=1' "$TMP_ROOT/admin-blocked-headers"; then
  echo "Admin login was not blocked after the configured attempt limit." >&2
  exit 1
fi

NICHOIR_ENV=development NICHOIR_DB_DRIVER=sqlite NICHOIR_SQLITE_PATH="$TMP_ROOT/test.sqlite" php -r '
  require $argv[1] . "/server-php/src/helpers.php";
  require $argv[1] . "/server-php/src/db.php";
  db()->exec("UPDATE auth_rate_limits SET reset_at = \"2000-01-01 00:00:00\"");
' "$ROOT"
OLD_ADMIN_SESSION="$(awk '$6=="PHPSESSID" {print $7}' "$TMP_ROOT/admin-cookies" | tail -n 1)"
STATUS="$(curl --silent --show-error --cookie "$TMP_ROOT/admin-cookies" --cookie-jar "$TMP_ROOT/admin-cookies" --data-urlencode "csrf_token=$CSRF" --data-urlencode "password=$ADMIN_PASSWORD" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/gestion-nichoir/login")"
assert_status 302 "$STATUS" "Admin login after rate window"
NEW_ADMIN_SESSION="$(awk '$6=="PHPSESSID" {print $7}' "$TMP_ROOT/admin-cookies" | tail -n 1)"
if [ -z "$NEW_ADMIN_SESSION" ] || [ "$NEW_ADMIN_SESSION" = "$OLD_ADMIN_SESSION" ]; then
  echo "Admin session ID did not rotate on login." >&2
  exit 1
fi

for mode in idle absolute; do
  SESSION_ID="authsecurity${mode}"
  php -d "session.save_path=$TMP_ROOT/sessions" -r '
    session_id($argv[1]); session_start();
    $_SESSION["nichoir_admin_authenticated"] = true;
    $_SESSION["nichoir_admin_login_at"] = time() - ($argv[2] === "absolute" ? 43201 : 100);
    $_SESSION["nichoir_admin_last_seen_at"] = time() - ($argv[2] === "idle" ? 1801 : 100);
    $_SESSION["nichoir_admin_rotated_at"] = time();
    session_write_close();
  ' "$SESSION_ID" "$mode"
  STATUS="$(curl --silent --show-error --cookie "PHPSESSID=$SESSION_ID" --output "$TMP_ROOT/body" --write-out '%{http_code}' "$BASE_URL/api/admin/session")"
  assert_status 200 "$STATUS" "Admin $mode expiry endpoint"
  php -r '$d=json_decode(file_get_contents($argv[1]),true); if (($d["admin"] ?? true) !== false) exit(1);' "$TMP_ROOT/body"
done

echo "Authentication security regression: PASS"
echo "- cookie-only account authentication with idle expiry"
echo "- current-password reauthentication and other-session revocation"
echo "- new email remains pending until code verification"
echo "- reauthenticated account-deletion request creates one auditable support ticket"
echo "- Checkout refuses missing consent and unapproved policy configuration"
echo "- ticket creation abuse is blocked after the hourly account limit"
echo "- admin login throttling, login rotation, idle and absolute expiry"
