<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/server-php/src/helpers.php';
require_once $root . '/server-php/src/db.php';
require_once $root . '/server-php/src/credits.php';
require_once $root . '/server-php/src/auth.php';
require_once $root . '/server-php/src/admin_pages.php';

function credit_test_fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function credit_test_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        credit_test_fail($message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$databasePath = trim((string) getenv('NICHOIR_SQLITE_PATH'));
if ($databasePath === '' || !str_contains($databasePath, '/tmp/') || !str_contains($databasePath, 'test')) {
    credit_test_fail('Refusing to run without a disposable test database under /tmp.');
}

run_migrations();
$pdo = db();
$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, credits, status, email_verified_at)
     VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
)->execute(['wallet@example.com', password_hash('Wallet-2026!', PASSWORD_DEFAULT), 'Wallet', 10, 'active']);
$userId = (int) $pdo->lastInsertId();
$future = sql_utc_datetime('+10 minutes');
$past = sql_utc_datetime('-1 minute');

$insertExport = $pdo->prepare(
    'INSERT INTO export_authorizations
        (user_id, app_id, product_code, export_type, export_fingerprint, credit_cost, auth_token_hash, status, expires_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$insertExport->execute([$userId, 'nichoir', 'house_stl', 'stl', '', 3, hash('sha256', 'nichoir-active'), 'authorized', $future]);
$insertExport->execute([$userId, 'hello_wasm', 'hello_world', 'txt', '', 4, hash('sha256', 'hello-active'), 'authorized', $future]);
$insertExport->execute([$userId, 'nichoir', 'panels_zip', 'zip', '', 8, hash('sha256', 'expired'), 'authorized', $past]);

$pdo->prepare(
    'INSERT INTO library_items
        (filename, original_filename, title, description, media_type, mime_type, file_ext, file_size_bytes, cost, is_active)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
)->execute(['wallet.stl', 'wallet.stl', 'Wallet', 'Wallet fixture', 'stl', 'model/stl', 'stl', 84, 2, 1]);
$itemId = (int) $pdo->lastInsertId();
$pdo->prepare(
    'INSERT INTO library_download_authorizations
        (user_id, library_item_id, credit_cost, auth_token_hash, status, expires_at)
     VALUES (?, ?, ?, ?, ?, ?)'
)->execute([$userId, $itemId, 2, hash('sha256', 'library-active'), 'authorized', $future]);

$user = credit_lock_user($pdo, $userId);
$wallet = credit_wallet_summary($pdo, $userId, $user);
credit_test_same(10, $wallet['total'], 'Wallet total must come from users.credits');
credit_test_same(9, $wallet['reserved'], 'Reservations must include every app plus the shared library');
credit_test_same(1, $wallet['available'], 'Wallet available amount must subtract all active reservations');
credit_test_same(1, $wallet['usable'], 'Usable credits must equal available credits');

$_POST = ['delta' => '-2', 'note' => 'must not consume reservations'];
admin_adjust_credits($pdo, $user);
$_POST = [];
credit_test_same(10, (int) $pdo->query('SELECT credits FROM users WHERE id = ' . $userId)->fetchColumn(), 'Admin adjustment must not lower total below active reservations');

$public = public_user($user, $pdo);
credit_test_same(10, $public['credits_total'], 'Public user must expose total credits');
credit_test_same(9, $public['credits_reserved'], 'Public user must expose reserved credits');
credit_test_same(1, $public['credits_available'], 'Public user must expose usable credits');

credit_test_same('hello_wasm', normalize_export_app_id('hello_wasm'), 'The second WASM app must be registered');
credit_test_same(null, normalize_export_app_id('unknown_wasm'), 'Unregistered WASM apps must fail closed');
credit_test_same(true, export_product_accepts_fingerprint(export_product('nichoir', 'house_stl') ?? []), 'Nichoir model products must accept fingerprints');
credit_test_same(false, export_product_accepts_fingerprint(export_product('hello_wasm', 'hello_world') ?? []), 'Hello World must charge every use regardless of client fingerprints');
$submittedCosts = [];
foreach (EXPORT_APPS as $appId => $_app) {
    foreach (export_product_catalog_definition((string) $appId) as $productCode => $product) {
        if ((bool) ($product['billable'] ?? false) && !(bool) ($product['admin_only'] ?? false)) {
            $submittedCosts[$appId][$productCode] = match ($appId . ':' . $productCode) {
                'nichoir:house_stl' => '9',
                'hello_wasm:hello_world' => '7',
                default => (string) export_product_default_credit_cost($product),
            };
        }
    }
}
$_POST = [
    'export_product_costs' => $submittedCosts,
    'partial_credit_bonus_enabled' => '1',
];
admin_update_credit_policy_settings($pdo);
$_POST = [];
credit_test_same(9, export_product_credit_cost($pdo, 'house_stl', 'nichoir'), 'Per-app product setting must override the default cost');
credit_test_same(3, export_product_credit_cost($pdo, 'door_stl', 'nichoir'), 'Changing one product must not alter another product');
credit_test_same(7, export_product_credit_cost($pdo, 'hello_world', 'hello_wasm'), 'The second app must own an independent product cost');
$adminPanel = render_credit_policy_settings_panel($pdo);
credit_test_same(true, str_contains($adminPanel, 'export_product_costs[nichoir][house_stl]'), 'Admin must expose an app/product-specific cost field');
credit_test_same(true, str_contains($adminPanel, 'export_product_costs[hello_wasm][hello_world]'), 'Admin must expose the second app product cost field');
$catalog = export_app_catalog($pdo);
$nichoir = array_values(array_filter($catalog, static fn (array $app): bool => $app['app_id'] === 'nichoir'))[0] ?? null;
$house = is_array($nichoir)
    ? (array_values(array_filter($nichoir['products'], static fn (array $product): bool => $product['product_code'] === 'house_stl'))[0] ?? null)
    : null;
credit_test_same(9, $house['credit_cost'] ?? null, '/api/apps catalog source must expose the configured product cost');
$hello = array_values(array_filter($catalog, static fn (array $app): bool => $app['app_id'] === 'hello_wasm'))[0] ?? null;
$helloProduct = is_array($hello)
    ? (array_values(array_filter($hello['products'], static fn (array $product): bool => $product['product_code'] === 'hello_world'))[0] ?? null)
    : null;
credit_test_same(7, $helloProduct['credit_cost'] ?? null, 'The catalog must expose the independently configured Hello World cost');

$helloClient = file_get_contents($root . '/hello-app/app.js');
credit_test_same(true, is_string($helloClient), 'Hello World browser client must exist');
$helloConsume = strpos((string) $helloClient, "await apiRequest('/api/exports/consume'");
$helloReveal = strpos((string) $helloClient, 'output.textContent = message');
credit_test_same(true, $helloConsume !== false && $helloReveal !== false && $helloConsume < $helloReveal, 'Hello World must remain hidden until consumption succeeds');
credit_test_same(true, str_contains((string) $helloClient, "apiRequest('/api/exports/cancel'"), 'Hello World must release failed reservations');
credit_test_same(false, str_contains((string) $helloClient, 'export_fingerprint'), 'The always-charge client must not request a fingerprint entitlement');

echo "Credit wallet unit contract: PASS\n";
echo "- reservations aggregate every app and the shared library\n";
echo "- expired authorizations do not reserve credits\n";
echo "- per-app product costs do not leak to other products\n";
