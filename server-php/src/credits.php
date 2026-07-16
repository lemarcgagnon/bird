<?php

declare(strict_types=1);

const DEFAULT_EXPORT_APP_ID = 'nichoir';
const EXPORT_TYPES = ['svg', 'png', 'pdf', 'stl', 'zip', 'txt'];
const EXPORT_TYPE_DEFAULT_COSTS = [
    'svg' => 1,
    'png' => 1,
    'pdf' => 2,
    'stl' => 3,
    'zip' => 5,
    'txt' => 1,
];

// Commercial identity is always (app_id, product_code). Add a future WASM app
// here with its own stable id, entry point and closed product catalog.
const EXPORT_APPS = [
    'nichoir' => [
        'name' => 'Nichoir',
        'entry_path' => '/app/',
        'description' => 'Calculateur maison d oiseau Rust/WASM.',
        'products' => [
            'house_stl' => [
                'name' => 'House STL',
                'export_type' => 'stl',
                'credit_cost' => 3,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'door_stl' => [
                'name' => 'Door STL',
                'export_type' => 'stl',
                'credit_cost' => 3,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'female_wall_receiver_stl' => [
                'name' => 'Female wall receiver STL',
                'export_type' => 'stl',
                'credit_cost' => 3,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'panels_zip' => [
                'name' => 'Panel ZIP',
                'export_type' => 'zip',
                'credit_cost' => 5,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'plan_svg' => [
                'name' => 'Cut plan SVG',
                'export_type' => 'svg',
                'credit_cost' => 1,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'plan_png' => [
                'name' => 'Cut plan PNG',
                'export_type' => 'png',
                'credit_cost' => 1,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'explosion_png' => [
                'name' => 'Exploded assembly PNG',
                'export_type' => 'png',
                'credit_cost' => 1,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'plan_pdf' => [
                'name' => 'Cut plan PDF',
                'export_type' => 'pdf',
                'credit_cost' => 2,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
            'calculations_pdf' => [
                'name' => 'Calculations PDF',
                'export_type' => 'pdf',
                'credit_cost' => 2,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'model_fingerprint',
            ],
        ],
    ],
    'hello_wasm' => [
        'name' => 'Hello World WASM',
        'entry_path' => '/hello-app/',
        'description' => 'Application de validation du portefeuille multi-WASM.',
        'products' => [
            'hello_world' => [
                'name' => 'Write Hello World',
                'export_type' => 'txt',
                'credit_cost' => 1,
                'billable' => true,
                'admin_only' => false,
                'entitlement_policy' => 'always_charge',
            ],
        ],
    ],
];

function normalize_export_app_id(mixed $value = null): ?string
{
    $appId = strtolower(trim((string) ($value ?? DEFAULT_EXPORT_APP_ID)));
    if ($appId === '') {
        $appId = DEFAULT_EXPORT_APP_ID;
    }
    if (!preg_match('/^[a-z0-9_-]{1,64}$/', $appId)) {
        return null;
    }
    return array_key_exists($appId, EXPORT_APPS) ? $appId : null;
}

function export_app(string $appId): ?array
{
    $appId = normalize_export_app_id($appId) ?? '';
    return $appId !== '' ? (EXPORT_APPS[$appId] ?? null) : null;
}

function export_product_catalog_definition(string $appId = DEFAULT_EXPORT_APP_ID): array
{
    $app = export_app($appId);
    $products = $app['products'] ?? [];
    return is_array($products) ? $products : [];
}

function export_product(string $appId, string $productCode): ?array
{
    $productCode = strtolower(trim($productCode));
    $products = export_product_catalog_definition($appId);
    return $products[$productCode] ?? null;
}

function export_product_accepts_fingerprint(array $product): bool
{
    return (string) ($product['entitlement_policy'] ?? '') === 'model_fingerprint';
}

function normalize_export_product_code(
    mixed $value = null,
    mixed $legacyType = null,
    string $appId = DEFAULT_EXPORT_APP_ID
): ?string {
    if (normalize_export_app_id($appId) === null) {
        return null;
    }
    $productCode = strtolower(trim((string) ($value ?? '')));
    if ($productCode !== '') {
        if (!preg_match('/^[a-z0-9_-]{1,80}$/', $productCode)) {
            return null;
        }
        return export_product($appId, $productCode) !== null ? $productCode : null;
    }

    $type = strtolower(trim((string) ($legacyType ?? '')));
    $legacyProduct = match ($type) {
        'stl' => 'house_stl',
        'zip' => 'panels_zip',
        'svg' => 'plan_svg',
        'png' => 'plan_png',
        'pdf' => 'plan_pdf',
        default => '',
    };
    return $legacyProduct !== '' && export_product($appId, $legacyProduct) !== null
        ? $legacyProduct
        : null;
}

function credit_policy_settings(PDO $pdo): array
{
    return [
        'partial_bonus_enabled' => setting_get($pdo, 'partial_credit_bonus_enabled', '1') === '1',
    ];
}

function export_type_default_credit_cost(string $type): ?int
{
    $type = strtolower(trim($type));
    return EXPORT_TYPE_DEFAULT_COSTS[$type] ?? null;
}

function export_product_default_credit_cost(array $product): int
{
    if (!(bool) ($product['billable'] ?? false)) {
        return 0;
    }
    return max(0, (int) ($product['credit_cost']
        ?? export_type_default_credit_cost((string) ($product['export_type'] ?? ''))
        ?? 0));
}

function export_product_cost_setting_key(string $appId, string $productCode): string
{
    $appId = normalize_export_app_id($appId) ?? '';
    $productCode = strtolower(trim($productCode));
    if ($appId === '' || export_product($appId, $productCode) === null) {
        throw new InvalidArgumentException('invalid_export_product_cost_key');
    }
    return 'export_product_cost_' . $appId . '_' . $productCode;
}

function export_product_credit_cost(PDO $pdo, string $productCode, string $appId = DEFAULT_EXPORT_APP_ID): ?int
{
    $appId = normalize_export_app_id($appId) ?? '';
    if ($appId === '') {
        return null;
    }
    $product = export_product($appId, $productCode);
    if ($product === null || (bool) ($product['admin_only'] ?? false)) {
        return null;
    }
    if (!(bool) ($product['billable'] ?? false)) {
        return 0;
    }
    $defaultCost = export_product_default_credit_cost($product);
    return max(1, (int) setting_get(
        $pdo,
        export_product_cost_setting_key($appId, $productCode),
        (string) $defaultCost
    ));
}

function export_app_catalog(PDO $pdo): array
{
    $apps = [];
    foreach (EXPORT_APPS as $appId => $app) {
        $products = [];
        foreach (export_product_catalog_definition($appId) as $productCode => $product) {
            $products[] = [
                'product_code' => $productCode,
                'name' => $product['name'],
                'export_type' => $product['export_type'],
                'billable' => (bool) $product['billable'],
                'admin_only' => (bool) $product['admin_only'],
                'entitlement_policy' => $product['entitlement_policy'],
                'credit_cost' => export_product_credit_cost($pdo, $productCode, $appId),
            ];
        }
        $apps[] = [
            'app_id' => $appId,
            'name' => $app['name'],
            'entry_path' => $app['entry_path'],
            'description' => $app['description'],
            'export_types' => EXPORT_TYPES,
            'products' => $products,
        ];
    }
    return $apps;
}

function export_credit_cost(PDO $pdo, string $type, string $appId = DEFAULT_EXPORT_APP_ID): ?int
{
    $appId = normalize_export_app_id($appId) ?? '';
    $type = strtolower(trim($type));
    if ($appId === '' || !in_array($type, EXPORT_TYPES, true)) {
        return null;
    }
    foreach (export_product_catalog_definition($appId) as $productCode => $product) {
        if ((string) ($product['export_type'] ?? '') === $type && !(bool) ($product['admin_only'] ?? false)) {
            return export_product_credit_cost($pdo, $productCode, $appId);
        }
    }
    return null;
}

function export_partial_bonus_amount(PDO $pdo, int $availableCredits, int $cost): int
{
    if (!credit_policy_settings($pdo)['partial_bonus_enabled']) {
        return 0;
    }
    if ($availableCredits <= 0 || $availableCredits >= $cost) {
        return 0;
    }
    return $cost - $availableCredits;
}

function credit_begin_write_transaction(PDO $pdo): bool
{
    if ($pdo->inTransaction()) {
        return false;
    }
    // Production MySQL serializes wallet mutations with credit_lock_user().
    // SQLite remains the disposable local/test driver; concurrent writers are
    // serialized by SQLite and one conflicting writer fails closed.
    $pdo->beginTransaction();
    return true;
}

function credit_lock_user(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    $sql = 'SELECT * FROM users WHERE id = ?';
    if (db_driver_name($pdo) === 'mysql') {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    return is_array($user) ? $user : null;
}

function credit_wallet_summary(PDO $pdo, int $userId, ?array $user = null): array
{
    if ($userId <= 0) {
        return ['total' => 0, 'reserved' => 0, 'available' => 0, 'usable' => 0];
    }
    if ($user === null) {
        $stmt = $pdo->prepare('SELECT credits FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $total = max(0, (int) $stmt->fetchColumn());
    } else {
        $total = max(0, (int) ($user['credits'] ?? 0));
    }
    $now = sql_utc_datetime();
    $exportStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(credit_cost), 0) FROM export_authorizations
         WHERE user_id = ? AND status = 'authorized' AND expires_at > ?"
    );
    $exportStmt->execute([$userId, $now]);
    $libraryStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(credit_cost), 0) FROM library_download_authorizations
         WHERE user_id = ? AND status = 'authorized' AND expires_at > ?"
    );
    $libraryStmt->execute([$userId, $now]);
    $reserved = max(0, (int) $exportStmt->fetchColumn())
        + max(0, (int) $libraryStmt->fetchColumn());
    $available = max(0, $total - $reserved);
    return [
        'total' => $total,
        'reserved' => $reserved,
        'available' => $available,
        'usable' => $available,
    ];
}

function credit_wallet_response_fields(array $wallet): array
{
    return [
        // Legacy clients read credits as the amount they can spend now.
        'credits' => (int) ($wallet['available'] ?? 0),
        'credits_total' => (int) ($wallet['total'] ?? 0),
        'credits_reserved' => (int) ($wallet['reserved'] ?? 0),
        'credits_available' => (int) ($wallet['available'] ?? 0),
        'credits_usable' => (int) ($wallet['usable'] ?? 0),
        'credit_wallet' => $wallet,
    ];
}

function normalize_export_fingerprint(mixed $value): string
{
    $fingerprint = strtolower(trim((string) $value));
    return preg_match('/^[a-f0-9]{64}$/', $fingerprint) ? $fingerprint : '';
}

function export_entitlement_exists(PDO $pdo, int $userId, string $appId, string $productCode, string $fingerprint): bool
{
    $fingerprint = normalize_export_fingerprint($fingerprint);
    if ($userId <= 0 || $fingerprint === '') {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT id FROM export_entitlements
         WHERE user_id = ? AND app_id = ? AND product_code = ? AND export_fingerprint = ?
         LIMIT 1'
    );
    $stmt->execute([$userId, $appId, strtolower(trim($productCode)), $fingerprint]);
    return (bool) $stmt->fetchColumn();
}

function export_effective_credit_cost(PDO $pdo, int $userId, string $appId, string $productCode, int $baseCost, string $fingerprint): int
{
    if ($baseCost <= 0) {
        return 0;
    }
    return export_entitlement_exists($pdo, $userId, $appId, $productCode, $fingerprint) ? 0 : $baseCost;
}

function export_record_entitlement(PDO $pdo, int $userId, string $appId, string $productCode, string $type, string $fingerprint, int $authorizationId, int $creditCost): void
{
    $fingerprint = normalize_export_fingerprint($fingerprint);
    if ($userId <= 0 || $fingerprint === '') {
        return;
    }

    $productCode = strtolower(trim($productCode));
    $type = strtolower(trim($type));
    $creditCost = max(0, $creditCost);
    if (db_driver_name($pdo) === 'mysql') {
        $stmt = $pdo->prepare(
            'INSERT INTO export_entitlements
                (user_id, app_id, product_code, export_type, export_fingerprint, first_authorization_id, first_credit_cost, download_count, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE download_count = download_count + 1, updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([$userId, $appId, $productCode, $type, $fingerprint, $authorizationId, $creditCost]);
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO export_entitlements
            (user_id, app_id, product_code, export_type, export_fingerprint, first_authorization_id, first_credit_cost, download_count, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
         ON CONFLICT(user_id, app_id, product_code, export_fingerprint)
         DO UPDATE SET download_count = download_count + 1, updated_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute([$userId, $appId, $productCode, $type, $fingerprint, $authorizationId, $creditCost]);
}
