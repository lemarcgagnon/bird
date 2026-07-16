<?php

declare(strict_types=1);

$dbPath = sys_get_temp_dir() . '/nichoir-retention-test-' . bin2hex(random_bytes(6)) . '.sqlite';
putenv('NICHOIR_ENV=development');
putenv('NICHOIR_DB_DRIVER=sqlite');
putenv('NICHOIR_SQLITE_PATH=' . $dbPath);
register_shutdown_function(static function () use ($dbPath): void {
    if (is_file($dbPath)) {
        unlink($dbPath);
    }
});

require_once dirname(__DIR__) . '/server-php/src/helpers.php';
require_once dirname(__DIR__) . '/server-php/src/db.php';
require_once dirname(__DIR__) . '/server-php/src/retention.php';

function retention_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

run_migrations();
$pdo = db();
$old = '2020-01-01 00:00:00';
$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, status, email_verified_at, pending_email,
                        email_verification_code_hash, email_verification_expires_at)
     VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, ?, ?, ?)'
)->execute(['retention@example.test', password_hash('Retention-2026!', PASSWORD_DEFAULT), 'Retention', 'active', 'new@example.test', 'secret-hash', $old]);
$userId = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO sessions (user_id, token_hash, expires_at, last_seen_at) VALUES (?, ?, ?, ?)')
    ->execute([$userId, hash('sha256', 'old-session'), $old, $old]);
$pdo->prepare('INSERT INTO auth_rate_limits (scope, key_hash, attempts, reset_at, updated_at) VALUES (?, ?, ?, ?, ?)')
    ->execute(['test', hash('sha256', 'test'), 5, $old, $old]);
$pdo->prepare('INSERT INTO app_logs (created_at, level, channel, event_code, message) VALUES (?, ?, ?, ?, ?)')
    ->execute([$old, 'info', 'test', 'old_log', 'old']);
$pdo->prepare('INSERT INTO audit_logs (created_at, action) VALUES (?, ?)')->execute([$old, 'old_audit']);
$pdo->prepare('INSERT INTO stripe_events (event_id, type, status, payload, created_at) VALUES (?, ?, ?, ?, ?)')
    ->execute(['evt_retention_test', 'test.event', 'processed', '{"secret":"discard"}', $old]);
$pdo->prepare(
    'INSERT INTO export_authorizations
        (user_id, app_id, product_code, export_type, export_fingerprint, credit_cost, auth_token_hash, status, expires_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
)->execute([$userId, 'nichoir', 'house_stl', 'stl', '', 3, hash('sha256', 'cancelled-retention'), 'cancelled', $old]);

$result = retention_cleanup($pdo);
retention_test_assert(($result['sessions_deleted'] ?? 0) === 1, 'Old session was not deleted.');
retention_test_assert(($result['verification_secrets_cleared'] ?? 0) === 1, 'Expired verification secret was not cleared.');
retention_test_assert(($result['export_authorizations_deleted'] ?? 0) === 1, 'Old cancelled export reservation was not deleted.');
retention_test_assert(($result['rate_limits_deleted'] ?? 0) === 1, 'Old rate limit was not deleted.');
retention_test_assert(($result['app_logs_deleted'] ?? 0) === 1, 'Old app log was not deleted.');
retention_test_assert(($result['audit_logs_deleted'] ?? 0) === 1, 'Old audit log was not deleted.');
retention_test_assert(($result['stripe_payloads_cleared'] ?? 0) === 1, 'Old Stripe payload was not cleared.');
$user = $pdo->query('SELECT pending_email, email_verification_code_hash FROM users WHERE id = ' . $userId)->fetch();
retention_test_assert(is_array($user) && $user['pending_email'] === '' && $user['email_verification_code_hash'] === '', 'User verification fields remain populated.');
retention_test_assert((string) $pdo->query("SELECT payload FROM stripe_events WHERE event_id = 'evt_retention_test'")->fetchColumn() === '', 'Stripe event idempotency row did not remain redacted.');

echo "Retention cleanup regression: PASS\n";
