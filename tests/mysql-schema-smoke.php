<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/server-php/src/helpers.php';
require_once dirname(__DIR__) . '/server-php/src/db.php';
require_once dirname(__DIR__) . '/server-php/src/auth.php';

function mysql_smoke_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

app_validate_runtime_config();
$pdo = db();
mysql_smoke_assert(app_environment() === 'production', 'MySQL smoke must use production runtime rules.');
mysql_smoke_assert(db_driver_name($pdo) === 'mysql', 'MySQL smoke connected with a non-MySQL driver.');
run_migrations_for_pdo($pdo);
schema_require_current($pdo);

foreach ([
    ['users', 'pending_email'],
    ['sessions', 'last_seen_at'],
    ['password_reset_tokens', 'token_hash'],
    ['stripe_credit_grants', 'stripe_object_id'],
    ['library_items', 'filename'],
    ['legal_consents', 'policy_version'],
] as [$table, $column]) {
    mysql_smoke_assert(table_has_column($pdo, $table, $column), $table . '.' . $column . ' is missing.');
}

$email = 'mysql-smoke-' . bin2hex(random_bytes(5)) . '@example.test';
$pdo->beginTransaction();
try {
    $pdo->prepare(
        'INSERT INTO users (email, password_hash, display_name, credits, status, email_verified_at)
         VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
    )->execute([$email, password_hash('MySqlSmoke-2026!', PASSWORD_DEFAULT), 'MySQL Smoke', 5, 'active']);
    $userId = (int) $pdo->lastInsertId();
    $token = create_session($userId);
    $session = $pdo->prepare('SELECT user_id, last_seen_at FROM sessions WHERE token_hash = ?');
    $session->execute([token_hash($token)]);
    $row = $session->fetch();
    mysql_smoke_assert(is_array($row) && (int) $row['user_id'] === $userId, 'MySQL session write/read failed.');
    mysql_smoke_assert(trim((string) $row['last_seen_at']) !== '', 'MySQL session activity timestamp is empty.');
    $lockedUser = credit_lock_user($pdo, $userId);
    mysql_smoke_assert(is_array($lockedUser), 'MySQL wallet user lock failed.');
    $future = sql_utc_datetime('+10 minutes');
    $pdo->prepare(
        'INSERT INTO export_authorizations
            (user_id, app_id, product_code, export_type, export_fingerprint, credit_cost, auth_token_hash, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$userId, 'nichoir', 'house_stl', 'stl', '', 3, hash('sha256', 'mysql-nichoir'), $future]);
    $pdo->prepare(
        'INSERT INTO export_authorizations
            (user_id, app_id, product_code, export_type, export_fingerprint, credit_cost, auth_token_hash, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$userId, 'future_wasm', 'shared_product', 'stl', '', 1, hash('sha256', 'mysql-future'), $future]);
    $wallet = credit_wallet_summary($pdo, $userId, $lockedUser);
    mysql_smoke_assert($wallet['total'] === 5, 'MySQL wallet total is incorrect.');
    mysql_smoke_assert($wallet['reserved'] === 4, 'MySQL wallet must aggregate reservations across apps.');
    mysql_smoke_assert($wallet['available'] === 1, 'MySQL wallet available amount is incorrect.');
    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

echo "MySQL production-schema smoke: PASS\n";
echo "- production configuration connected only to MySQL\n";
echo "- launch-critical tables/columns exist\n";
echo "- account/session write and rollback succeeded\n";
echo "- FOR UPDATE wallet lock and cross-app reservations succeeded\n";
