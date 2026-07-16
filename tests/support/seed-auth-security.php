<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/server-php/src/helpers.php';
require_once dirname(__DIR__, 2) . '/server-php/src/db.php';
require_once dirname(__DIR__, 2) . '/server-php/src/auth.php';

$smtpPort = (int) (getenv('NICHOIR_TEST_SMTP_PORT') ?: 0);
if ($smtpPort < 1024 || $smtpPort > 65535) {
    throw new RuntimeException('NICHOIR_TEST_SMTP_PORT is required.');
}

run_migrations();
$pdo = db();
setting_set($pdo, 'smtp_enabled', '1');
setting_set($pdo, 'smtp_host', '127.0.0.1');
setting_set($pdo, 'smtp_port', (string) $smtpPort);
setting_set($pdo, 'smtp_encryption', 'none');
setting_set($pdo, 'smtp_from_email', 'security-test@nichoir.local');
setting_set($pdo, 'smtp_from_name', 'Nichoir security test');

$email = 'auth-security@example.com';
$password = 'AccountSecurity-2026!';
$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, credits, status, email_verified_at)
     VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
)->execute([$email, password_hash($password, PASSWORD_DEFAULT), 'Auth Security', 20, 'active']);
$userId = (int) $pdo->lastInsertId();
$profileResetToken = random_token();
$pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')
    ->execute([$userId, token_hash($profileResetToken), sql_utc_datetime(PASSWORD_RESET_TTL)]);

$staleToken = create_session($userId);
$bearerToken = create_session($userId);
$idleToken = create_session($userId);
$pdo->prepare('UPDATE sessions SET last_seen_at = ? WHERE token_hash = ?')
    ->execute([sql_utc_datetime('-2 days'), token_hash($idleToken)]);

echo json_encode([
    'user_id' => $userId,
    'email' => $email,
    'password' => $password,
    'stale_token' => $staleToken,
    'bearer_token' => $bearerToken,
    'idle_token' => $idleToken,
    'profile_reset_token' => $profileResetToken,
    'admin_password' => 'AdminSecurity-2026!',
    'admin_password_hash' => password_hash('AdminSecurity-2026!', PASSWORD_DEFAULT),
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
