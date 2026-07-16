<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root . '/server-php/src/helpers.php';
require_once $root . '/server-php/src/db.php';
require_once $root . '/server-php/src/credits.php';

$databasePath = trim((string) getenv('NICHOIR_SQLITE_PATH'));
if ($databasePath === '' || !str_contains($databasePath, '/tmp/') || !str_contains($databasePath, 'test')) {
    fwrite(STDERR, "Refusing to seed outside a disposable test database.\n");
    exit(1);
}

run_migrations();
$pdo = db();
setting_set($pdo, export_product_cost_setting_key('nichoir', 'house_stl'), '4');
setting_set($pdo, export_product_cost_setting_key('nichoir', 'door_stl'), '2');
setting_set($pdo, export_product_cost_setting_key('hello_wasm', 'hello_world'), '1');
setting_set($pdo, 'partial_credit_bonus_enabled', '0');
$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, credits, status, email_verified_at)
     VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
)->execute([
    'credit-accounting@example.com',
    password_hash('CreditAccounting-2026!', PASSWORD_DEFAULT),
    'Credit Accounting',
    6,
    'active',
]);

echo json_encode(['user_id' => (int) $pdo->lastInsertId()], JSON_UNESCAPED_SLASHES) . PHP_EOL;
