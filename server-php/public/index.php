<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/helpers.php';

app_apply_runtime_security();

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/logger.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/admin_core.php';
require_once __DIR__ . '/../src/credits.php';
require_once __DIR__ . '/../src/mail.php';
require_once __DIR__ . '/../src/stripe.php';
require_once __DIR__ . '/../src/library.php';
require_once __DIR__ . '/../src/pages.php';
require_once __DIR__ . '/../src/response.php';
require_once __DIR__ . '/../src/stripe_webhook.php';

$requestStartedAt = microtime(true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

emit_security_headers();
if ($path === '/account') {
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
}

try {
    app_validate_runtime_config();
    $runtimeDb = db();
    if (app_is_production()) {
        schema_require_current($runtimeDb);
    } else {
        run_migrations_for_pdo($runtimeDb);
    }
    log_register_shutdown($runtimeDb, $requestStartedAt);
} catch (Throwable $e) {
    error_log('Nichoir bootstrap failed: ' . $e->getMessage());
    $env = 'unknown';
    try {
        $env = app_environment();
    } catch (Throwable) {
        $env = 'invalid';
    }
    if ($path === '/api/health') {
        json_response([
            'ok' => false,
            'service' => 'nichoir-php',
            'env' => $env,
            'db' => false,
            'error' => 'configuration_error',
        ], 500);
        exit;
    }
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Nichoir production configuration is incomplete.\n";
    exit;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = array_values(array_filter(array_map(
    static fn (string $value): string => trim($value),
    explode(',', app_config_value('NICHOIR_CORS_ORIGINS', 'http://127.0.0.1:8016'))
)));
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($method === 'GET' && ($path === '/favicon.svg' || $path === '/favicon.ico')) {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
        . '<rect width="64" height="64" rx="12" fill="#c27612"/>'
        . '<path d="M14 32 32 16l18 16v22H14z" fill="#fff8ec"/>'
        . '<path d="M22 54V35h20v19" fill="#2b2118"/>'
        . '<circle cx="32" cy="39" r="5" fill="#c27612"/>'
        . '</svg>';
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Content-Length: ' . (string) strlen($svg));
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    echo $svg;
    exit;
}

if ($method === 'GET' && $path === '/assets/three.module.min.js') {
    $threePath = dirname(__DIR__, 2) . '/app/vendor/three.module.min.js';
    if (!is_file($threePath) || !is_readable($threePath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "three.js asset not found\n";
        exit;
    }
    header('Content-Type: application/javascript; charset=utf-8');
    header('Content-Length: ' . (string) filesize($threePath));
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($threePath);
    exit;
}

if ($method === 'GET' && $path === '/assets/bird-chirp.mp3') {
    $birdPath = __DIR__ . '/assets/bird-chirp.mp3';
    if (!is_file($birdPath) || !is_readable($birdPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Bird sound asset not found\n";
        exit;
    }
    header('Content-Type: audio/mpeg');
    header('Content-Length: ' . (string) filesize($birdPath));
    header('Cache-Control: public, max-age=600');
    header('X-Content-Type-Options: nosniff');
    readfile($birdPath);
    exit;
}

if ($method === 'GET' && $path === '/library-preview.js') {
    $previewPath = __DIR__ . '/library-preview.js';
    if (!is_file($previewPath) || !is_readable($previewPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "library preview asset not found\n";
        exit;
    }
    header('Content-Type: application/javascript; charset=utf-8');
    header('Content-Length: ' . (string) filesize($previewPath));
    header('Cache-Control: public, max-age=600');
    header('X-Content-Type-Options: nosniff');
    readfile($previewPath);
    exit;
}

if ($method === 'GET' && $path === '/landing-home.css') {
    $landingCssPath = __DIR__ . '/landing-home.css';
    if (!is_file($landingCssPath) || !is_readable($landingCssPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "landing stylesheet not found\n";
        exit;
    }
    header('Content-Type: text/css; charset=utf-8');
    header('Content-Length: ' . (string) filesize($landingCssPath));
    header('Cache-Control: public, max-age=600');
    header('X-Content-Type-Options: nosniff');
    readfile($landingCssPath);
    exit;
}

if ($method === 'GET' && $path === '/site.css') {
    $cssPath = __DIR__ . '/site.css';
    if (!is_file($cssPath) || !is_readable($cssPath)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo "site stylesheet not found\n";
        exit;
    }
    header('Content-Type: text/css; charset=utf-8');
    header('Content-Length: ' . (string) filesize($cssPath));
    header('Cache-Control: public, max-age=600');
    header('X-Content-Type-Options: nosniff');
    readfile($cssPath);
    exit;
}

if ($method === 'GET' && $path === '/') {
    render_landing_page();
    exit;
}

if ($method === 'GET' && $path === '/pricing') {
    render_pricing_page();
    exit;
}

if ($method === 'GET' && $path === '/library') {
    render_library_page();
    exit;
}

if ($method === 'GET' && $path === '/about') {
    render_about_page();
    exit;
}

if ($method === 'GET' && $path === '/contact') {
    render_contact_page();
    exit;
}

if ($method === 'GET' && $path === '/terms') {
    render_terms_page();
    exit;
}

if ($method === 'GET' && $path === '/legal') {
    render_legal_page();
    exit;
}

if ($method === 'GET' && $path === '/account') {
    render_account_page();
    exit;
}

$adminPath = admin_base_path();
$adminLoginPath = admin_login_path();
$adminLogoutPath = admin_logout_path();
$adminExportsPath = admin_exports_path();

if ($method === 'GET' && $path === $adminLoginPath) {
    render_admin_login_page();
    exit;
}

if ($method === 'POST' && $path === $adminLoginPath) {
    handle_admin_login();
    exit;
}

if ($method === 'POST' && $path === $adminLogoutPath) {
    handle_admin_logout();
    exit;
}

if ($method === 'GET' && $path === $adminPath) {
    if (!admin_allowed()) {
        header('Location: ' . $adminLoginPath);
        exit;
    }
    render_admin_page();
    exit;
}

if ($method === 'GET' && $path === $adminExportsPath) {
    if (!admin_allowed()) {
        header('Location: ' . $adminLoginPath);
        exit;
    }
    handle_admin_exports_download();
    exit;
}

if ($method === 'POST' && $path === $adminPath) {
    handle_admin_post();
    exit;
}

if ($method === 'POST' && $path === '/contact') {
    handle_contact_post();
    exit;
}

if ($method === 'POST' && $path === '/stripe/webhook') {
    handle_stripe_webhook();
    exit;
}

function valid_ticket_status(string $status): bool
{
    return in_array($status, ['open', 'closed'], true);
}

function account_activation_email_body(string $displayName, string $code): string
{
    $name = $displayName !== '' ? $displayName : 'Client Nichoir';
    return "Bonjour " . $name . ",\n\n"
        . "Voici ton code d'autorisation Nichoir: " . $code . "\n\n"
        . "Entre ce code dans la section Activation du compte pour activer ton compte. "
        . "Le code expire dans 24 heures.\n\n"
        . "Si tu n'as pas cree ce compte, ignore ce message.";
}

function send_account_activation_email(PDO $pdo, string $email, string $displayName, string $code): void
{
    smtp_send_email(
        $pdo,
        $email,
        'Code d activation Nichoir',
        account_activation_email_body($displayName, $code)
    );
}

function account_email_change_body(string $displayName, string $code): string
{
    $hello = trim($displayName) !== '' ? 'Bonjour ' . trim($displayName) . ',' : 'Bonjour,';
    return $hello . "\n\nConfirmez votre nouveau courriel Nichoir avec ce code : " . $code
        . "\n\nCe code expire dans 24 heures. Votre courriel actuel reste actif tant que ce code n'est pas confirme."
        . "\n\nSi vous n'avez pas demande ce changement, gardez votre mot de passe actuel et contactez le support.";
}

function send_account_email_change(PDO $pdo, string $email, string $displayName, string $code): void
{
    smtp_send_email(
        $pdo,
        $email,
        'Confirmez votre nouveau courriel Nichoir',
        account_email_change_body($displayName, $code)
    );
}

function auth_activation_response(string $email, int $status = 202): void
{
    json_response(['ok' => true, 'requires_activation' => true, 'email' => $email], $status);
}

function auth_activation_failed_response(): void
{
    json_response(['ok' => false, 'error' => 'activation_failed'], 400);
}

function password_reset_requested_response(float $startedAt): void
{
    $remainingSeconds = PASSWORD_RESET_RESPONSE_MIN_SECONDS - (microtime(true) - $startedAt);
    if ($remainingSeconds > 0) {
        usleep((int) ceil($remainingSeconds * 1000000));
    }
    json_response(['ok' => true, 'status' => 'password_reset_requested'], 202);
}

function load_user_ticket(PDO $pdo, int $ticketId, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT id, user_id, subject, status, priority, assigned_to, created_at, updated_at, closed_at FROM tickets WHERE id = ? AND user_id = ?');
    $stmt->execute([$ticketId, $userId]);
    $ticket = $stmt->fetch();
    return is_array($ticket) ? $ticket : null;
}

function ticket_detail_payload(PDO $pdo, array $ticket): array
{
    $messages = $pdo->prepare('SELECT id, user_id, author_role, body, created_at FROM ticket_messages WHERE ticket_id = ? ORDER BY id ASC');
    $messages->execute([(int) $ticket['id']]);
    return [
        'ticket' => $ticket,
        'messages' => $messages->fetchAll(),
    ];
}

if ($method === 'GET' && $path === '/api/health') {
    $driver = db_driver();
    $env = app_environment();
    $dbOk = false;
    try {
        db()->query('SELECT 1')->fetchColumn();
        $dbOk = $driver === 'sqlite' ? file_exists(db_path()) : true;
    } catch (Throwable) {
        $dbOk = false;
    }
    $ok = $dbOk && ($env !== 'production' || $driver === 'mysql');
    json_response([
        'ok' => $ok,
        'service' => 'nichoir-php',
        'env' => $env,
        'db' => $dbOk,
        'db_driver' => $driver,
        'schema_release' => NICHOIR_SCHEMA_RELEASE,
    ], $ok ? 200 : 500);
    exit;
}

if ($method === 'GET' && $path === '/api/admin/session') {
    json_response(['ok' => true, 'admin' => admin_logged_in()]);
    exit;
}

if ($method === 'GET' && $path === '/api/apps') {
    json_response(['ok' => true, 'apps' => export_app_catalog(db())]);
    exit;
}

if ($method === 'GET' && $path === '/api/library') {
    $items = array_map('library_public_item', library_list_items(db(), true));
    json_response(['ok' => true, 'items' => $items]);
    exit;
}

if ($method === 'GET' && $path === '/api/library/downloads') {
    $user = require_user();
    $rows = [];
    foreach (library_user_downloads(db(), (int) $user['id'], 50) as $download) {
        $rows[] = [
            'id' => (int) $download['id'],
            'item_id' => (int) $download['library_item_id'],
            'authorization_id' => (int) $download['authorization_id'],
            'title' => (string) ($download['title'] ?: $download['original_filename']),
            'original_filename' => (string) $download['original_filename'],
            'media_type' => (string) $download['media_type'],
            'file_ext' => (string) $download['file_ext'],
            'file_size_bytes' => (int) $download['file_size_bytes'],
            'credit_cost' => (int) $download['credit_cost'],
            'downloaded_at' => (string) $download['downloaded_at'],
            'archived' => trim((string) ($download['deleted_at'] ?? '')) !== '',
        ];
    }
    json_response(['ok' => true, 'downloads' => $rows]);
    exit;
}

if ($method === 'GET' && $path === '/api/library/thumbnail') {
    $itemId = (int) ($_GET['item_id'] ?? 0);
    $view = trim((string) ($_GET['view'] ?? ''));
    $item = $itemId > 0 ? library_find_item(db(), $itemId, !admin_logged_in()) : null;
    if ($item === null) {
        json_response(['ok' => false, 'error' => 'library_thumbnail_not_found'], 404);
        exit;
    }
    try {
        if ($view !== '' && !library_is_stl_item($item)) {
            throw new RuntimeException('invalid_stl_preview_view');
        }
        $png = library_thumbnail_png($item, 512, $view);
        header('Content-Type: image/png');
        header('Content-Length: ' . strlen($png));
        $viewSuffix = $view !== '' ? '-' . library_stl_preview_view($view) : '';
        header('Content-Disposition: inline; filename="library-preview-' . (int) $item['id'] . $viewSuffix . '.png"');
        header('Cache-Control: public, max-age=600');
        header('X-Content-Type-Options: nosniff');
        echo $png;
    } catch (Throwable $e) {
        app_log(db(), 'warning', 'api', 'library_thumbnail_failed', 'Miniature librairie refusee', ['item_id' => $itemId, 'error' => $e->getMessage()], null, 422);
        json_response(['ok' => false, 'error' => 'library_thumbnail_failed'], 422);
    }
    exit;
}

if ($method === 'GET' && $path === '/api/library/preview') {
    if (!admin_logged_in()) {
        json_response(['ok' => false, 'error' => 'admin_required'], 403);
        exit;
    }
    $itemId = (int) ($_GET['item_id'] ?? 0);
    $item = $itemId > 0 ? library_find_item(db(), $itemId, false) : null;
    if ($item === null || !library_is_image_item($item)) {
        json_response(['ok' => false, 'error' => 'library_preview_not_found'], 404);
        exit;
    }
    $filePath = library_item_path($item);
    if (!is_file($filePath) || !is_readable($filePath)) {
        json_response(['ok' => false, 'error' => 'library_file_missing'], 404);
        exit;
    }
    header('Content-Type: ' . (string) $item['mime_type']);
    header('Content-Length: ' . (string) filesize($filePath));
    header('Content-Disposition: inline; filename="' . (preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string) $item['original_filename']) ?: 'image') . '"');
    header('Cache-Control: private, max-age=300');
    header('X-Content-Type-Options: nosniff');
    readfile($filePath);
    exit;
}

if ($method === 'GET' && $path === '/api/library/stl-preview') {
    if (!admin_logged_in()) {
        json_response(['ok' => false, 'error' => 'admin_required'], 403);
        exit;
    }
    $itemId = (int) ($_GET['item_id'] ?? 0);
    $item = $itemId > 0 ? library_find_item(db(), $itemId, false) : null;
    if ($item === null || !library_is_stl_item($item)) {
        json_response(['ok' => false, 'error' => 'library_stl_preview_not_found'], 404);
        exit;
    }
    try {
        $maxTriangles = (string) ($_GET['detail'] ?? '') === 'high'
            ? LIBRARY_STL_PREVIEW_HIGH_MAX_TRIANGLES
            : LIBRARY_STL_PREVIEW_MAX_TRIANGLES;
        json_response(library_stl_preview_payload($item, $maxTriangles));
    } catch (Throwable $e) {
        app_log(db(), 'warning', 'api', 'library_stl_preview_failed', 'Preview STL librairie refuse', ['item_id' => $itemId, 'error' => $e->getMessage()], null, 422);
        json_response(['ok' => false, 'error' => 'library_stl_preview_failed'], 422);
    }
    exit;
}

if ($method === 'GET' && $path === '/api/library/stl-original-preview') {
    if (!admin_logged_in()) {
        json_response(['ok' => false, 'error' => 'admin_required'], 403);
        exit;
    }
    $itemId = (int) ($_GET['item_id'] ?? 0);
    $item = $itemId > 0 ? library_find_item(db(), $itemId, false) : null;
    if ($item === null || !library_is_stl_item($item)) {
        json_response(['ok' => false, 'error' => 'library_stl_not_found'], 404);
        exit;
    }
    $filePath = library_item_path($item);
    if (!is_file($filePath) || !is_readable($filePath)) {
        json_response(['ok' => false, 'error' => 'library_file_missing'], 404);
        exit;
    }
    header('Content-Type: model/stl');
    header('Content-Length: ' . (string) filesize($filePath));
    header('Content-Disposition: inline; filename="' . (preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string) $item['original_filename']) ?: 'decor.stl') . '"');
    header('Cache-Control: private, max-age=60');
    header('X-Content-Type-Options: nosniff');
    readfile($filePath);
    exit;
}

if ($method === 'GET' && $path === '/api/admin/library/stl-file') {
    if (!admin_logged_in()) {
        json_response(['ok' => false, 'error' => 'admin_required'], 403);
        exit;
    }
    $itemId = (int) ($_GET['item_id'] ?? 0);
    $item = $itemId > 0 ? library_find_item(db(), $itemId, false) : null;
    if ($item === null || !library_is_stl_item($item)) {
        json_response(['ok' => false, 'error' => 'library_stl_not_found'], 404);
        exit;
    }
    $filePath = library_item_path($item);
    if (!is_file($filePath) || !is_readable($filePath)) {
        json_response(['ok' => false, 'error' => 'library_file_missing'], 404);
        exit;
    }
    header('Content-Type: model/stl');
    header('Content-Length: ' . (string) filesize($filePath));
    header('Content-Disposition: inline; filename="' . (preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string) $item['original_filename']) ?: 'decor.stl') . '"');
    header('Cache-Control: private, max-age=60');
    header('X-Content-Type-Options: nosniff');
    readfile($filePath);
    exit;
}

if ($method === 'POST' && $path === '/api/admin/library/thumbnail') {
    if (!admin_logged_in()) {
        json_response(['ok' => false, 'error' => 'admin_required'], 403);
        exit;
    }
    $data = read_json_body(3145728);
    if (!admin_csrf_valid((string) ($data['csrf_token'] ?? ''))) {
        json_response(['ok' => false, 'error' => 'csrf_invalid'], 403);
        exit;
    }
    $itemId = (int) ($data['item_id'] ?? 0);
    $item = $itemId > 0 ? library_find_item(db(), $itemId, false) : null;
    $dataUrl = (string) ($data['png_data_url'] ?? '');
    if ($item === null || !library_is_stl_item($item) || !preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
        json_response(['ok' => false, 'error' => 'invalid_thumbnail_request'], 400);
        exit;
    }
    $pngBytes = base64_decode($matches[1], true);
    if (!is_string($pngBytes)) {
        json_response(['ok' => false, 'error' => 'invalid_thumbnail_png'], 400);
        exit;
    }
    try {
        library_save_custom_png_thumbnail($item, $pngBytes);
        library_touch_item_thumbnail(db(), $itemId);
        app_log(db(), 'info', 'admin', 'library_thumbnail_saved', 'Miniature STL librairie sauvegardee', ['item_id' => $itemId], null);
        json_response([
            'ok' => true,
            'item_id' => $itemId,
            'thumbnail_url' => '/api/library/thumbnail?item_id=' . $itemId . '&v=' . rawurlencode((string) time()),
        ]);
    } catch (Throwable $e) {
        app_log(db(), 'warning', 'admin', 'library_thumbnail_save_failed', 'Miniature STL librairie refusee', ['item_id' => $itemId, 'error' => $e->getMessage()], null, 422);
        json_response(['ok' => false, 'error' => 'thumbnail_save_failed'], 422);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/library/authorize') {
    $data = read_json_body();
    $itemId = (int) ($data['item_id'] ?? 0);
    $item = $itemId > 0 ? library_find_item(db(), $itemId, true) : null;
    if ($item === null) {
        json_response(['ok' => false, 'error' => 'library_item_not_found'], 404);
        exit;
    }

    if (admin_logged_in()) {
        $authorization = library_create_admin_authorization($item);
        app_log(db(), 'info', 'api', 'admin_library_authorized', 'Telechargement librairie admin autorise sans credit', ['item_id' => $itemId], null);
        json_response($authorization + ['download_url' => library_authorization_download_url($authorization)]);
        exit;
    }

    $user = require_user();
    if (!auth_rate_limit_hit(db(), 'library_authorize:user', 'user:' . (int) $user['id'], 30, 60)) {
        app_log(db(), 'security', 'api', 'rate_limit_triggered', 'Rate limit autorisation librairie atteint', ['scope' => 'user'], (int) $user['id'], 429);
        json_response(['ok' => false, 'error' => 'too_many_requests'], 429);
        exit;
    }
    $authorization = library_create_authorization(db(), $user, $item);
    if (($authorization['ok'] ?? false) !== true) {
        $status = (int) ($authorization['status'] ?? 400);
        unset($authorization['status']);
        json_response($authorization, $status);
        exit;
    }
    app_log(db(), 'info', 'api', 'library_authorized', 'Telechargement librairie autorise', ['item_id' => $itemId, 'cost' => (int) $authorization['cost']], (int) $user['id']);
    json_response($authorization + ['download_url' => library_authorization_download_url($authorization)]);
    exit;
}

if ($method === 'GET' && $path === '/api/library/download') {
    $itemId = (int) ($_GET['item_id'] ?? 0);
    $authorization = (string) ($_GET['authorization'] ?? '');
    if ($itemId <= 0 || $authorization === '') {
        json_response(['ok' => false, 'error' => 'invalid_authorization'], 400);
        exit;
    }
    $item = library_find_item(db(), $itemId, true);
    if ($item === null) {
        json_response(['ok' => false, 'error' => 'library_item_not_found'], 404);
        exit;
    }
    $filePath = library_item_path($item);
    if (!is_file($filePath) || !is_readable($filePath)) {
        app_log(db(), 'error', 'api', 'library_file_missing', 'Fichier librairie introuvable', ['item_id' => $itemId], null, 404);
        json_response(['ok' => false, 'error' => 'library_file_missing'], 404);
        exit;
    }

    if (admin_logged_in()) {
        app_secure_session_start();
        $hash = token_hash($authorization);
        $authorizations = $_SESSION['nichoir_admin_library_authorizations'] ?? [];
        $auth = is_array($authorizations) ? ($authorizations[$hash] ?? null) : null;
        if (!is_array($auth) || (int) ($auth['item_id'] ?? 0) !== $itemId || (string) ($auth['expires_at'] ?? '') <= sql_utc_datetime()) {
            json_response(['ok' => false, 'error' => 'invalid_authorization'], 400);
            exit;
        }
        unset($_SESSION['nichoir_admin_library_authorizations'][$hash]);
        db()->prepare('UPDATE library_items SET download_count = download_count + 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$itemId]);
        app_log(db(), 'info', 'api', 'admin_library_downloaded', 'Telechargement librairie admin sans debit', ['item_id' => $itemId], null);
    } else {
        $user = require_user();
        $pdo = db();
        credit_begin_write_transaction($pdo);
        try {
            $freshUser = credit_lock_user($pdo, (int) $user['id']);
            if (!is_array($freshUser) || (string) ($freshUser['status'] ?? 'active') !== 'active') {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'account_suspended'], 403);
                exit;
            }
            $stmt = $pdo->prepare(
                'SELECT * FROM library_download_authorizations
                 WHERE auth_token_hash = ? AND user_id = ? AND library_item_id = ? AND status = ? AND expires_at > ?'
            );
            $stmt->execute([token_hash($authorization), (int) $user['id'], $itemId, 'authorized', sql_utc_datetime()]);
            $auth = $stmt->fetch();
            if (!is_array($auth)) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'invalid_authorization'], 400);
                exit;
            }
            $claim = $pdo->prepare('UPDATE library_download_authorizations SET status = ? WHERE id = ? AND status = ?');
            $claim->execute(['processing', (int) $auth['id'], 'authorized']);
            if ($claim->rowCount() !== 1) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'invalid_authorization'], 409);
                exit;
            }
            $cost = (int) $auth['credit_cost'];
            $debit = $pdo->prepare('UPDATE users SET credits = credits - ? WHERE id = ? AND credits >= ?');
            $debit->execute([$cost, (int) $user['id'], $cost]);
            if ($debit->rowCount() !== 1) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'insufficient_credits'], 402);
                exit;
            }
            $pdo->prepare('UPDATE library_download_authorizations SET status = ?, consumed_at = CURRENT_TIMESTAMP, downloaded_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?')
                ->execute(['downloaded', (int) $auth['id'], 'processing']);
            $pdo->prepare('UPDATE library_items SET download_count = download_count + 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$itemId]);
            $pdo->prepare('INSERT INTO library_downloads (user_id, library_item_id, library_download_authorization_id, ip_hash, user_agent, request_uri) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([
                    (int) $user['id'],
                    $itemId,
                    (int) $auth['id'],
                    function_exists('log_client_ip_hash') ? (log_client_ip_hash() ?? '') : '',
                    substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    library_download_request_reference($itemId),
                ]);
            $pdo->prepare('INSERT INTO credit_ledger (user_id, delta, reason, reference) VALUES (?, ?, ?, ?)')
                ->execute([(int) $user['id'], -$cost, 'library_download', 'library:' . $itemId . ':auth:' . (int) $auth['id']]);
            app_log($pdo, 'info', 'api', 'library_downloaded', 'Telechargement librairie consomme', ['item_id' => $itemId, 'cost' => $cost, 'authorization_id' => (int) $auth['id']], (int) $user['id']);
            audit_log($pdo, (int) $user['id'], 'client', 'library_downloaded', 'library_item', (string) $itemId, 'success', '', ['cost' => $cost, 'authorization_id' => (int) $auth['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_response(['ok' => false, 'error' => 'library_download_failed'], 500);
            exit;
        }
    }

    $downloadName = preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string) $item['original_filename']) ?: 'decor.stl';
    header('Content-Type: ' . (string) $item['mime_type']);
    header('Content-Length: ' . (string) filesize($filePath));
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($filePath);
    exit;
}

if ($method === 'POST' && $path === '/api/exports/quote') {
    $data = read_json_body();
    $appId = normalize_export_app_id($data['app_id'] ?? null);
    if ($appId === null) {
        json_response(['ok' => false, 'error' => 'invalid_app_id'], 400);
        exit;
    }
    $productCode = normalize_export_product_code($data['product_code'] ?? null, $data['export_type'] ?? null, $appId);
    if ($productCode === null) {
        json_response(['ok' => false, 'error' => 'invalid_product_code'], 400);
        exit;
    }
    $product = export_product($appId, $productCode);
    $type = (string) $product['export_type'];
    $fingerprint = export_product_accepts_fingerprint($product)
        ? normalize_export_fingerprint($data['export_fingerprint'] ?? '')
        : '';
    $baseCost = export_product_credit_cost(db(), $productCode, $appId);
    if ($baseCost === null) {
        json_response(['ok' => false, 'error' => 'invalid_product_code'], 400);
        exit;
    }

    if (admin_logged_in()) {
        json_response([
            'ok' => true,
            'admin' => true,
            'app_id' => $appId,
            'product_code' => $productCode,
            'export_type' => $type,
            'cost' => 0,
            'base_cost' => $baseCost,
            'credits' => null,
            'bonus_credits' => 0,
            'previously_purchased' => false,
        ]);
        exit;
    }

    $user = require_user();
    api_rate_limit_or_exit(db(), 'export_quote', 'user:' . (int) $user['id'], 120, 60, (int) $user['id']);
    if (($user['status'] ?? 'active') !== 'active') {
        json_response(['ok' => false, 'error' => 'account_suspended'], 403);
        exit;
    }
    $wallet = credit_wallet_summary(db(), (int) $user['id'], $user);
    $credits = (int) $wallet['available'];
    $cost = export_effective_credit_cost(db(), (int) $user['id'], $appId, $productCode, $baseCost, $fingerprint);
    $previouslyPurchased = $fingerprint !== '' && $baseCost > 0 && $cost === 0;
    $bonusCredits = export_partial_bonus_amount(db(), $credits, $cost);
    if ($credits + $bonusCredits < $cost) {
        json_response(['ok' => false, 'error' => 'insufficient_credits', 'cost' => $cost]
            + credit_wallet_response_fields($wallet), 402);
        exit;
    }
    json_response([
        'ok' => true,
        'app_id' => $appId,
        'product_code' => $productCode,
        'export_type' => $type,
        'cost' => $cost,
        'base_cost' => $baseCost,
        'bonus_credits' => $bonusCredits,
        'previously_purchased' => $previouslyPurchased,
    ] + credit_wallet_response_fields($wallet));
    exit;
}

if ($method === 'POST' && $path === '/api/client-log') {
    $pdo = db();
    $user = current_user();
    $key = $user ? 'user:' . (int) $user['id'] : 'ip:' . auth_client_ip();
    if (!auth_rate_limit_hit($pdo, 'client_log', $key, 10, 60)) {
        app_log($pdo, 'security', 'client', 'rate_limit_triggered', 'Rate limit client-log atteint', ['scope' => $user ? 'user' : 'ip'], $user ? (int) $user['id'] : null, 429);
        json_response(['ok' => false, 'error' => 'too_many_requests'], 429);
        exit;
    }
    $data = read_json_body();
    $level = (string) ($data['level'] ?? 'error');
    $eventCode = preg_replace('/[^a-zA-Z0-9_.-]+/', '_', (string) ($data['event_code'] ?? 'client_error')) ?: 'client_error';
    $message = trim((string) ($data['message'] ?? 'Client log'));
    $context = $data['context'] ?? [];
    app_log(
        $pdo,
        in_array($level, ['debug', 'info', 'warning', 'error', 'critical'], true) ? $level : 'error',
        'client',
        substr($eventCode, 0, 100),
        $message === '' ? 'Client log' : substr($message, 0, 500),
        is_array($context) ? $context : [],
        $user ? (int) $user['id'] : null,
        202
    );
    json_response(['ok' => true], 202);
    exit;
}

if ($method === 'POST' && $path === '/api/auth/register') {
    $data = read_json_body();
    require_fields($data, ['email', 'password']);
    $email = strtolower(trim((string) $data['email']));
    $password = (string) $data['password'];
    $name = trim((string) ($data['display_name'] ?? ''));
    $pdo = db();
    auth_cleanup_security_state($pdo);
    auth_rate_limit_or_exit($pdo, 'register', $email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        json_response(['ok' => false, 'error' => 'invalid_email'], 400);
        exit;
    }
    if (!string_length_between($password, 8, 200)) {
        json_response(['ok' => false, 'error' => 'weak_password'], 400);
        exit;
    }
    if (strlen($name) > 120) {
        json_response(['ok' => false, 'error' => 'invalid_display_name'], 400);
        exit;
    }

    $existing = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $existing->execute([$email]);
    if ($existing->fetchColumn()) {
        app_log($pdo, 'security', 'auth', 'register_existing_hidden', 'Inscription masquee pour courriel existant', ['email_hash' => log_hash_value($email)], null, 202);
        auth_activation_response($email);
        exit;
    }

    auth_email_quota_or_exit($pdo, $email);
    $code = email_verification_code();
    $now = email_verification_timestamp();
    $expires = email_verification_timestamp(EMAIL_VERIFICATION_TTL);

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'INSERT INTO users (email, password_hash, display_name, credits, status, email_verification_code_hash, email_verification_expires_at, email_verification_sent_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$email, password_hash($password, PASSWORD_DEFAULT), $name, 0, 'pending', token_hash($code), $expires, $now]);
        $userId = (int) $pdo->lastInsertId();
        send_account_activation_email($pdo, $email, $name, $code);
        app_log($pdo, 'security', 'auth', 'email_verification_sent', 'Code activation envoye', ['email_hash' => log_hash_value($email)], $userId, 202);
        audit_log($pdo, $userId, 'client', 'account_registered', 'user', (string) $userId, 'success', 'pending_activation', ['email_hash' => log_hash_value($email)]);
        $pdo->commit();
        auth_activation_response($email);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'security', 'auth', 'register_existing_hidden', 'Inscription masquee apres collision unique', ['email_hash' => log_hash_value($email)], null, 202);
        auth_activation_response($email);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'email', 'email_failed', 'Echec envoi code activation', ['email_hash' => log_hash_value($email), 'error' => $e->getMessage()], null, 503);
        json_response(['ok' => false, 'error' => 'activation_unavailable'], 503);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/auth/activate') {
    $data = read_json_body();
    require_fields($data, ['email', 'code']);
    $email = strtolower(trim((string) $data['email']));
    $code = normalize_email_verification_code((string) $data['code']);
    $pdo = db();
    auth_cleanup_security_state($pdo);
    auth_rate_limit_or_exit($pdo, 'activate', $email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        auth_activation_failed_response();
        exit;
    }
    if (strlen($code) !== EMAIL_VERIFICATION_CODE_DIGITS) {
        auth_activation_failed_response();
        exit;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!is_array($user) || (string) ($user['status'] ?? '') !== 'pending') {
        app_log($pdo, 'security', 'auth', 'email_verification_failed', 'Activation refusee', ['email_hash' => log_hash_value($email), 'reason' => 'not_pending_or_missing'], null, 400);
        auth_activation_failed_response();
        exit;
    }
    if (auth_activation_blocked($user)) {
        app_log($pdo, 'security', 'auth', 'rate_limit_triggered', 'Activation bloquee temporairement', ['user_id' => (int) $user['id']], (int) $user['id'], 429);
        json_response(['ok' => false, 'error' => 'too_many_requests'], 429);
        exit;
    }
    if ((string) ($user['email_verification_code_hash'] ?? '') === '' || !hash_equals((string) $user['email_verification_code_hash'], token_hash($code))) {
        auth_record_activation_failure($pdo, $user);
        app_log($pdo, 'security', 'auth', 'email_verification_failed', 'Code activation invalide', ['user_id' => (int) $user['id']], (int) $user['id'], 400);
        auth_activation_failed_response();
        exit;
    }
    $expiresAt = (string) ($user['email_verification_expires_at'] ?? '');
    if ($expiresAt === '' || $expiresAt < email_verification_timestamp()) {
        auth_record_activation_failure($pdo, $user);
        app_log($pdo, 'security', 'auth', 'email_verification_failed', 'Code activation expire', ['user_id' => (int) $user['id']], (int) $user['id'], 400);
        auth_activation_failed_response();
        exit;
    }

    $userId = (int) $user['id'];
    $pdo->beginTransaction();
    try {
        $updated = $pdo->prepare(
            "UPDATE users
             SET status = 'active',
                 credits = credits + ?,
                 email_verified_at = CURRENT_TIMESTAMP,
                 email_verification_code_hash = '',
                 email_verification_expires_at = NULL,
                 email_verification_sent_at = NULL,
                 email_verification_attempts = 0,
                 email_verification_blocked_until = NULL
             WHERE id = ? AND status = 'pending'"
        );
        $updated->execute([WELCOME_CREDITS, $userId]);
        if ($updated->rowCount() !== 1) {
            throw new RuntimeException('activation_already_used');
        }
        $pdo->prepare('INSERT INTO credit_ledger (user_id, delta, reason, reference) VALUES (?, ?, ?, ?)')
            ->execute([$userId, WELCOME_CREDITS, 'welcome_credits', 'email_activation']);
        app_log($pdo, 'security', 'auth', 'email_verified', 'Compte active par code email', ['user_id' => $userId], $userId);
        audit_log($pdo, $userId, 'client', 'email_verified', 'user', (string) $userId);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'activation_failed'], 500);
        exit;
    }

    $token = create_session($userId);
    set_account_session_cookie($token);
    $fresh = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $fresh->execute([$userId]);
    json_response(['ok' => true, 'user' => public_user($fresh->fetch())]);
    exit;
}

if ($method === 'POST' && $path === '/api/auth/resend-activation') {
    $data = read_json_body();
    require_fields($data, ['email']);
    $email = strtolower(trim((string) $data['email']));
    $pdo = db();
    auth_cleanup_security_state($pdo);
    auth_rate_limit_or_exit($pdo, 'resend_activation', $email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        json_response(['ok' => false, 'error' => 'invalid_email'], 400);
        exit;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!is_array($user) || (string) ($user['status'] ?? '') !== 'pending') {
        auth_activation_response($email);
        exit;
    }
    if (auth_activation_blocked($user)) {
        auth_activation_response($email);
        exit;
    }
    $sentAt = (string) ($user['email_verification_sent_at'] ?? '');
    if ($sentAt !== '' && $sentAt > sql_utc_datetime('-60 seconds')) {
        auth_activation_response($email);
        exit;
    }

    auth_email_quota_or_exit($pdo, $email);
    $code = email_verification_code();
    $now = email_verification_timestamp();
    $expires = email_verification_timestamp(EMAIL_VERIFICATION_TTL);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET email_verification_code_hash = ?, email_verification_expires_at = ?, email_verification_sent_at = ?, email_verification_attempts = 0, email_verification_blocked_until = NULL WHERE id = ?')
            ->execute([token_hash($code), $expires, $now, (int) $user['id']]);
        send_account_activation_email($pdo, $email, (string) ($user['display_name'] ?? ''), $code);
        app_log($pdo, 'security', 'auth', 'email_verification_sent', 'Code activation renvoye', ['user_id' => (int) $user['id']], (int) $user['id'], 202);
        $pdo->commit();
        auth_activation_response($email);
    } catch (Throwable $e) {
        $pdo->rollBack();
        app_log($pdo, 'error', 'email', 'email_failed', 'Echec renvoi code activation', ['email_hash' => log_hash_value($email), 'error' => $e->getMessage()], null, 503);
        json_response(['ok' => false, 'error' => 'activation_unavailable'], 503);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/auth/forgot-password') {
    $passwordResetRequestStartedAt = microtime(true);
    $data = read_json_body();
    $email = strtolower(trim((string) ($data['email'] ?? '')));
    $lang = password_reset_language((string) ($data['lang'] ?? 'fr'));
    $pdo = db();
    auth_cleanup_security_state($pdo);
    auth_rate_limit_or_exit($pdo, 'forgot_password', $email);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        password_reset_requested_response($passwordResetRequestStartedAt);
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!is_array($user)) {
        app_log($pdo, 'security', 'auth', 'password_reset_requested_hidden', 'Demande de reset masquee', ['email_hash' => log_hash_value($email)], null, 202);
        password_reset_requested_response($passwordResetRequestStartedAt);
        exit;
    }

    $token = random_token();
    try {
        $pdo->beginTransaction();
        invalidate_password_reset_tokens($pdo, (int) $user['id']);
        $pdo->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')
            ->execute([(int) $user['id'], token_hash($token), sql_utc_datetime(PASSWORD_RESET_TTL)]);
        send_password_reset_email($pdo, $user, $token, $lang);
        audit_log($pdo, null, 'anonymous', 'password_reset_requested', 'user', (string) $user['id']);
        app_log($pdo, 'security', 'auth', 'password_reset_email_sent', 'Lien de reset envoye', ['user_id' => (int) $user['id']], (int) $user['id'], 202);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'auth', 'password_reset_email_failed', 'Echec envoi lien de reset', [
            'user_id' => (int) $user['id'],
            'error' => $e->getMessage(),
        ], (int) $user['id'], 202);
    }
    password_reset_requested_response($passwordResetRequestStartedAt);
    exit;
}

if ($method === 'POST' && $path === '/api/auth/reset-password') {
    $data = read_json_body();
    $token = trim((string) ($data['token'] ?? ''));
    $password = (string) ($data['password'] ?? '');
    $passwordConfirmation = (string) ($data['password_confirmation'] ?? '');
    $lang = password_reset_language((string) ($data['lang'] ?? 'fr'));
    $pdo = db();
    auth_cleanup_security_state($pdo);
    auth_rate_limit_or_exit($pdo, 'reset_password');

    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
        json_response(['ok' => false, 'error' => 'password_reset_invalid'], 400);
        exit;
    }
    if (!auth_rate_limit_hit($pdo, 'auth:reset_password:token', $token, 5, 900)) {
        app_log($pdo, 'security', 'auth', 'rate_limit_triggered', 'Rate limit token reset atteint', ['scope' => 'token'], null, 429);
        json_response(['ok' => false, 'error' => 'too_many_requests'], 429);
        exit;
    }
    if (!string_length_between($password, 8, 200)) {
        json_response(['ok' => false, 'error' => 'weak_password'], 400);
        exit;
    }
    if (!hash_equals($password, $passwordConfirmation)) {
        json_response(['ok' => false, 'error' => 'password_confirmation_mismatch'], 400);
        exit;
    }

    $tokenHash = token_hash($token);
    $user = null;
    $revokedSessions = 0;
    try {
        $pdo->beginTransaction();
        $claim = $pdo->prepare(
            'UPDATE password_reset_tokens
             SET used_at = CURRENT_TIMESTAMP
             WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?'
        );
        $claim->execute([$tokenHash, sql_utc_datetime()]);
        if ($claim->rowCount() !== 1) {
            $pdo->rollBack();
            app_log($pdo, 'security', 'auth', 'password_reset_rejected', 'Lien de reset invalide ou expire', [], null, 400);
            json_response(['ok' => false, 'error' => 'password_reset_invalid'], 400);
            exit;
        }
        $stmt = $pdo->prepare(
            'SELECT users.* FROM password_reset_tokens
             JOIN users ON users.id = password_reset_tokens.user_id
             WHERE password_reset_tokens.token_hash = ? LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch();
        if (!is_array($user) || (string) ($user['status'] ?? '') !== 'active') {
            throw new RuntimeException('password_reset_user_invalid');
        }
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        $revokedSessions = revoke_all_account_sessions($pdo, (int) $user['id']);
        invalidate_password_reset_tokens($pdo, (int) $user['id']);
        audit_log($pdo, (int) $user['id'], 'client', 'password_reset_completed', 'user', (string) $user['id'], 'success', '', [
            'revoked_sessions' => $revokedSessions,
        ]);
        app_log($pdo, 'security', 'auth', 'password_reset_completed', 'Mot de passe reinitialise', [
            'user_id' => (int) $user['id'],
            'revoked_sessions' => $revokedSessions,
        ], (int) $user['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'auth', 'password_reset_failed', 'Echec reset mot de passe', ['error' => $e->getMessage()], is_array($user) ? (int) $user['id'] : null, 500);
        json_response(['ok' => false, 'error' => 'password_reset_failed'], 500);
        exit;
    }

    clear_account_session_cookie();
    try {
        send_password_changed_email($pdo, $user, $lang);
    } catch (Throwable $e) {
        app_log($pdo, 'warning', 'auth', 'password_changed_email_failed', 'Confirmation changement mot de passe non envoyee', [
            'user_id' => (int) $user['id'],
            'error' => $e->getMessage(),
        ], (int) $user['id']);
    }
    json_response(['ok' => true, 'revoked_sessions' => $revokedSessions]);
    exit;
}

if ($method === 'POST' && $path === '/api/auth/login') {
    $data = read_json_body();
    require_fields($data, ['email', 'password']);
    $email = strtolower(trim((string) $data['email']));
    $pdo = db();
    auth_cleanup_security_state($pdo);
    auth_rate_limit_or_exit($pdo, 'login', $email);
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!is_array($user) || !password_verify((string) $data['password'], $user['password_hash'])) {
        app_log($pdo, 'security', 'auth', 'login_failed', 'Connexion refusee', ['email_hash' => log_hash_value($email), 'reason' => 'invalid_credentials'], null, 401);
        json_response(['ok' => false, 'error' => 'invalid_credentials'], 401);
        exit;
    }
    if ((string) ($user['status'] ?? '') === 'pending') {
        app_log($pdo, 'security', 'auth', 'login_failed', 'Connexion refusee pour compte non active', ['user_id' => (int) $user['id'], 'reason' => 'pending'], (int) $user['id'], 401);
        json_response(['ok' => false, 'error' => 'invalid_credentials'], 401);
        exit;
    }
    $token = create_session((int) $user['id']);
    set_account_session_cookie($token);
    app_log($pdo, 'security', 'auth', 'login_success', 'Connexion reussie', ['user_id' => (int) $user['id']], (int) $user['id']);
    audit_log($pdo, (int) $user['id'], 'client', 'login_success', 'user', (string) $user['id']);
    json_response(['ok' => true, 'user' => public_user($user)]);
    exit;
}

if ($method === 'POST' && $path === '/api/auth/logout') {
    $tokens = array_values(array_unique(array_filter([account_session_cookie_token()])));
    $user = current_user();
    foreach ($tokens as $token) {
        $stmt = db()->prepare('DELETE FROM sessions WHERE token_hash = ?');
        $stmt->execute([token_hash($token)]);
    }
    clear_account_session_cookie();
    if ($user !== null) {
        app_log(db(), 'info', 'auth', 'logout', 'Deconnexion', ['user_id' => (int) $user['id']], (int) $user['id']);
        audit_log(db(), (int) $user['id'], 'client', 'logout', 'user', (string) $user['id']);
    }
    json_response(['ok' => true]);
    exit;
}

if ($method === 'GET' && $path === '/api/me') {
    $user = require_user();
    json_response(['ok' => true, 'user' => public_user($user)]);
    exit;
}

if ($method === 'POST' && $path === '/api/profile') {
    $user = require_user();
    $data = read_json_body();
    $email = strtolower(trim((string) ($data['email'] ?? $user['email'])));
    $name = trim((string) ($data['display_name'] ?? $user['display_name']));
    $newPassword = (string) ($data['password'] ?? '');
    $currentPassword = (string) ($data['current_password'] ?? '');
    $emailChanged = $email !== (string) $user['email'];
    $passwordChanged = $newPassword !== '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || strlen($name) > 120) {
        json_response(['ok' => false, 'error' => 'invalid_profile'], 400);
        exit;
    }
    if ($passwordChanged && !string_length_between($newPassword, 8, 200)) {
        json_response(['ok' => false, 'error' => 'weak_password'], 400);
        exit;
    }
    if (($emailChanged || $passwordChanged)
        && ($currentPassword === '' || !password_verify($currentPassword, (string) $user['password_hash']))) {
        app_log(db(), 'security', 'auth', 'profile_reauthentication_failed', 'Reauthentification profil refusee', ['user_id' => (int) $user['id']], (int) $user['id'], 403);
        json_response(['ok' => false, 'error' => 'reauthentication_required'], 403);
        exit;
    }
    $pdo = db();
    $code = '';
    if ($emailChanged) {
        $existing = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $existing->execute([$email, (int) $user['id']]);
        if ($existing->fetchColumn()) {
            json_response(['ok' => false, 'error' => 'email_exists'], 409);
            exit;
        }
        auth_email_quota_or_exit($pdo, $email);
        $code = email_verification_code();
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET display_name = ? WHERE id = ?')
            ->execute([$name, (int) $user['id']]);
        if ($passwordChanged) {
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $user['id']]);
            $currentToken = account_session_cookie_token();
            if ($currentToken === null) {
                throw new RuntimeException('current_session_missing');
            }
            $revokedSessions = revoke_other_account_sessions($pdo, (int) $user['id'], $currentToken);
            invalidate_password_reset_tokens($pdo, (int) $user['id']);
            app_log($pdo, 'security', 'auth', 'password_changed', 'Mot de passe modifie', ['user_id' => (int) $user['id']], (int) $user['id']);
            audit_log($pdo, (int) $user['id'], 'client', 'password_changed', 'user', (string) $user['id'], 'success', '', ['revoked_sessions' => $revokedSessions]);
        }
        if ($emailChanged) {
            invalidate_password_reset_tokens($pdo, (int) $user['id']);
            $pdo->prepare(
                'UPDATE users
                 SET pending_email = ?, email_verification_code_hash = ?, email_verification_expires_at = ?,
                     email_verification_sent_at = ?, email_verification_attempts = 0,
                     email_verification_blocked_until = NULL
                 WHERE id = ?'
            )->execute([
                $email,
                token_hash($code),
                email_verification_timestamp(EMAIL_VERIFICATION_TTL),
                email_verification_timestamp(),
                (int) $user['id'],
            ]);
            send_account_email_change($pdo, $email, $name, $code);
            app_log($pdo, 'security', 'auth', 'email_change_verification_sent', 'Verification changement courriel envoyee', ['user_id' => (int) $user['id'], 'email_hash' => log_hash_value($email)], (int) $user['id']);
            audit_log($pdo, (int) $user['id'], 'client', 'email_change_requested', 'user', (string) $user['id'], 'success', 'pending_verification', ['email_hash' => log_hash_value($email)]);
        }
        $pdo->commit();
        $fresh = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $fresh->execute([(int) $user['id']]);
        json_response([
            'ok' => true,
            'user' => public_user($fresh->fetch()),
            'requires_email_verification' => $emailChanged,
        ]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['ok' => false, 'error' => 'email_exists'], 409);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'auth', 'profile_update_failed', 'Modification profil refusee', ['user_id' => (int) $user['id'], 'error' => $e->getMessage()], (int) $user['id'], 503);
        json_response(['ok' => false, 'error' => $emailChanged ? 'email_verification_unavailable' : 'profile_update_failed'], 503);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/profile/verify-email') {
    $user = require_user();
    $data = read_json_body();
    $code = normalize_email_verification_code((string) ($data['code'] ?? ''));
    $pendingEmail = strtolower(trim((string) ($user['pending_email'] ?? '')));
    $pdo = db();
    auth_rate_limit_or_exit($pdo, 'verify_email_change', $pendingEmail);
    if ($pendingEmail === '' || strlen($code) !== EMAIL_VERIFICATION_CODE_DIGITS || auth_activation_blocked($user)) {
        json_response(['ok' => false, 'error' => 'email_verification_failed'], 400);
        exit;
    }
    $expiresAt = (string) ($user['email_verification_expires_at'] ?? '');
    $validHash = (string) ($user['email_verification_code_hash'] ?? '');
    if ($expiresAt === '' || $expiresAt < email_verification_timestamp()
        || $validHash === '' || !hash_equals($validHash, token_hash($code))) {
        auth_record_activation_failure($pdo, $user);
        app_log($pdo, 'security', 'auth', 'email_change_verification_failed', 'Verification changement courriel refusee', ['user_id' => (int) $user['id']], (int) $user['id'], 400);
        json_response(['ok' => false, 'error' => 'email_verification_failed'], 400);
        exit;
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare(
            "UPDATE users
             SET email = pending_email, pending_email = '', email_verified_at = CURRENT_TIMESTAMP,
                 email_verification_code_hash = '', email_verification_expires_at = NULL,
                 email_verification_sent_at = NULL, email_verification_attempts = 0,
                 email_verification_blocked_until = NULL
             WHERE id = ?"
        )->execute([(int) $user['id']]);
        invalidate_password_reset_tokens($pdo, (int) $user['id']);
        app_log($pdo, 'security', 'auth', 'email_changed', 'Courriel modifie apres verification', ['user_id' => (int) $user['id'], 'email_hash' => log_hash_value($pendingEmail)], (int) $user['id']);
        audit_log($pdo, (int) $user['id'], 'client', 'email_changed', 'user', (string) $user['id'], 'success', 'verified', ['email_hash' => log_hash_value($pendingEmail)]);
        $pdo->commit();
        $fresh = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $fresh->execute([(int) $user['id']]);
        json_response(['ok' => true, 'user' => public_user($fresh->fetch())]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['ok' => false, 'error' => 'email_exists'], 409);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'auth', 'email_change_failed', 'Changement courriel refuse', [
            'user_id' => (int) $user['id'],
            'error' => $e->getMessage(),
        ], (int) $user['id'], 500);
        json_response(['ok' => false, 'error' => 'profile_update_failed'], 500);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/account/deletion-request') {
    $user = require_user();
    $data = read_json_body();
    $password = (string) ($data['current_password'] ?? '');
    $confirmation = strtoupper(trim((string) ($data['confirmation'] ?? '')));
    if ($password === '' || !password_verify($password, (string) $user['password_hash'])) {
        app_log(db(), 'security', 'auth', 'deletion_request_reauthentication_failed', 'Reauthentification suppression refusee', [], (int) $user['id'], 403);
        json_response(['ok' => false, 'error' => 'reauthentication_required'], 403);
        exit;
    }
    if (!in_array($confirmation, ['DELETE', 'SUPPRIMER'], true)) {
        json_response(['ok' => false, 'error' => 'invalid_deletion_confirmation'], 400);
        exit;
    }
    $pdo = db();
    api_rate_limit_or_exit($pdo, 'account_deletion_request', 'user:' . (int) $user['id'], 2, 86400, (int) $user['id']);
    $subject = '[ACCOUNT_DELETION] Account closure/deletion request';
    $existing = $pdo->prepare("SELECT id FROM tickets WHERE user_id = ? AND subject = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
    $existing->execute([(int) $user['id'], $subject]);
    $existingId = (int) ($existing->fetchColumn() ?: 0);
    if ($existingId > 0) {
        json_response(['ok' => true, 'ticket_id' => $existingId, 'existing' => true]);
        exit;
    }
    $notificationId = 0;
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO tickets (user_id, subject, priority) VALUES (?, ?, ?)')
            ->execute([(int) $user['id'], $subject, 'high']);
        $ticketId = (int) $pdo->lastInsertId();
        $message = 'The authenticated account holder requested account closure/deletion. '
            . 'Verify identity, determine required financial/legal retention, document the decision, '
            . 'then confirm completion through this ticket.';
        $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, author_role, body) VALUES (?, ?, ?, ?)')
            ->execute([$ticketId, (int) $user['id'], 'client', $message]);
        $notificationId = ticket_notification_create(
            $pdo,
            $ticketId,
            (int) $user['id'],
            (string) mail_settings($pdo)['support_email'],
            'Account deletion request #' . $ticketId,
            "Account: " . (string) $user['email'] . "\nTicket: #" . $ticketId . "\n\n" . $message
        );
        audit_log($pdo, (int) $user['id'], 'client', 'account_deletion_requested', 'ticket', (string) $ticketId);
        app_log($pdo, 'security', 'privacy', 'account_deletion_requested', 'Demande de suppression creee', ['ticket_id' => $ticketId], (int) $user['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'privacy', 'account_deletion_request_failed', 'Demande de suppression refusee', ['error' => $e->getMessage()], (int) $user['id'], 500);
        json_response(['ok' => false, 'error' => 'deletion_request_failed'], 500);
        exit;
    }
    ticket_notification_send($pdo, $notificationId);
    json_response(['ok' => true, 'ticket_id' => $ticketId, 'existing' => false], 201);
    exit;
}

if ($method === 'GET' && $path === '/api/credits/ledger') {
    $user = require_user();
    $stmt = db()->prepare('SELECT delta, reason, reference, created_at FROM credit_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $stmt->execute([(int) $user['id']]);
    json_response(['ok' => true, 'ledger' => $stmt->fetchAll()]);
    exit;
}

if ($method === 'GET' && $path === '/api/billing/summary') {
    $user = require_user();
    $pdo = db();
    $subscription = $pdo->prepare('SELECT provider, plan, status, current_period_end, cancel_at_period_end, updated_at FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $subscription->execute([(int) $user['id']]);
    $payments = $pdo->prepare('SELECT id, amount_cents, currency, status, description, stripe_invoice_id, invoice_url, invoice_pdf, created_at FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 20');
    $payments->execute([(int) $user['id']]);
    json_response([
        'ok' => true,
        'subscription' => $subscription->fetch() ?: [
            'provider' => 'stripe',
            'plan' => 'none',
            'status' => (string) ($user['subscription_status'] ?? 'none'),
            'current_period_end' => null,
            'cancel_at_period_end' => 0,
            'updated_at' => null,
        ],
        'payments' => $payments->fetchAll(),
    ]);
    exit;
}

if ($method === 'POST' && $path === '/api/checkout/stripe-link') {
    $user = require_user();
    $data = read_json_body();
    $offer = strtolower(trim((string) ($data['offer'] ?? 'credits')));
    if (!in_array($offer, STRIPE_OFFERS, true)) {
        json_response(['ok' => false, 'error' => 'invalid_offer'], 400);
        exit;
    }
    if (($data['legal_consent'] ?? false) !== true) {
        json_response(['ok' => false, 'error' => 'legal_consent_required'], 400);
        exit;
    }
    $policyVersion = trim(app_config_value('NICHOIR_LEGAL_POLICY_VERSION'));
    $legalConfiguration = [
        trim(app_config_value('NICHOIR_LEGAL_BUSINESS_NAME')),
        trim(app_config_value('NICHOIR_LEGAL_BUSINESS_ADDRESS')),
        trim(app_config_value('NICHOIR_LEGAL_JURISDICTION')),
        trim(app_config_value('NICHOIR_PRIVACY_EMAIL')),
        $policyVersion,
        trim(app_config_value('NICHOIR_LEGAL_EFFECTIVE_DATE')),
    ];
    if (in_array('', $legalConfiguration, true)) {
        json_response(['ok' => false, 'error' => 'legal_policy_unconfigured'], 503);
        exit;
    }
    try {
        $pdo = db();
        $session = stripe_create_checkout_session($pdo, $user, $offer);
        $pdo->prepare('INSERT INTO legal_consents (user_id, policy_version, document_set) VALUES (?, ?, ?)')
            ->execute([(int) $user['id'], $policyVersion, 'terms_privacy_purchase']);
        audit_log($pdo, (int) $user['id'], 'client', 'legal_consent_recorded', 'checkout', (string) ($session['id'] ?? ''), 'success', '', ['policy_version' => $policyVersion, 'offer' => $offer]);
        app_log($pdo, 'info', 'stripe', 'checkout_session_created', 'Session Checkout creee', [
            'offer' => $offer,
            'session_id' => (string) ($session['id'] ?? ''),
            'mode' => (string) ($session['mode'] ?? ''),
        ], (int) $user['id']);
        json_response([
            'ok' => true,
            'checkout_url' => (string) ($session['url'] ?? ''),
            'session_id' => (string) ($session['id'] ?? ''),
            'mode' => (string) ($session['mode'] ?? ''),
            'offer' => $offer,
        ]);
    } catch (Throwable $e) {
        app_log(db(), 'error', 'stripe', 'checkout_session_failed', 'Session Checkout refusee', [
            'offer' => $offer,
            'error' => $e->getMessage(),
        ], (int) $user['id'], 502);
        json_response(['ok' => false, 'error' => 'stripe_checkout_failed'], 502);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/billing/portal') {
    $user = require_user();
    try {
        $session = stripe_create_portal_session(db(), $user);
        json_response([
            'ok' => true,
            'portal_url' => (string) ($session['url'] ?? ''),
            'session_id' => (string) ($session['id'] ?? ''),
        ]);
    } catch (Throwable $e) {
        app_log(db(), 'error', 'stripe', 'portal_session_failed', 'Session portail Stripe refusee', [
            'error' => $e->getMessage(),
        ], (int) $user['id'], 502);
        json_response(['ok' => false, 'error' => 'stripe_portal_failed'], 502);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/exports/authorize') {
    $data = read_json_body();
    $appId = normalize_export_app_id($data['app_id'] ?? null);
    if ($appId === null) {
        json_response(['ok' => false, 'error' => 'invalid_app_id'], 400);
        exit;
    }
    $productCode = normalize_export_product_code($data['product_code'] ?? null, $data['export_type'] ?? null, $appId);
    if ($productCode === null) {
        json_response(['ok' => false, 'error' => 'invalid_product_code'], 400);
        exit;
    }
    $product = export_product($appId, $productCode);
    $type = (string) $product['export_type'];
    $fingerprint = export_product_accepts_fingerprint($product)
        ? normalize_export_fingerprint($data['export_fingerprint'] ?? '')
        : '';
    $baseCost = export_product_credit_cost(db(), $productCode, $appId);
    if ($baseCost === null) {
        json_response(['ok' => false, 'error' => 'invalid_product_code'], 400);
        exit;
    }

    if (admin_logged_in()) {
        app_secure_session_start();
        $authToken = random_token();
        $expires = sql_utc_datetime('+10 minutes');
        if (!isset($_SESSION['nichoir_admin_export_authorizations']) || !is_array($_SESSION['nichoir_admin_export_authorizations'])) {
            $_SESSION['nichoir_admin_export_authorizations'] = [];
        }
        $_SESSION['nichoir_admin_export_authorizations'][token_hash($authToken)] = [
            'app_id' => $appId,
            'product_code' => $productCode,
            'export_type' => $type,
            'export_fingerprint' => $fingerprint,
            'expires_at' => $expires,
            'created_at' => sql_utc_datetime(),
        ];
        app_log(db(), 'info', 'api', 'admin_export_authorized', 'Export admin autorise sans credit', ['app_id' => $appId, 'product_code' => $productCode, 'export_type' => $type, 'cost' => 0], null);
        json_response([
            'ok' => true,
            'admin' => true,
            'authorization' => $authToken,
            'app_id' => $appId,
            'product_code' => $productCode,
            'export_type' => $type,
            'cost' => 0,
            'base_cost' => $baseCost,
            'bonus_credits' => 0,
            'previously_purchased' => false,
            'expires_at' => $expires,
        ]);
        exit;
    }

    $user = require_user();
    $pdo = db();
    api_rate_limit_or_exit($pdo, 'export_authorize', 'user:' . (int) $user['id'], 30, 60, (int) $user['id']);
    credit_begin_write_transaction($pdo);
    try {
        $freshUser = credit_lock_user($pdo, (int) $user['id']);
        if (!is_array($freshUser) || ($freshUser['status'] ?? 'active') !== 'active') {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'account_suspended'], 403);
            exit;
        }
        $cost = export_effective_credit_cost($pdo, (int) $user['id'], $appId, $productCode, $baseCost, $fingerprint);
        $previouslyPurchased = $fingerprint !== '' && $baseCost > 0 && $cost === 0;
        $walletBefore = credit_wallet_summary($pdo, (int) $user['id'], $freshUser);
        $bonusCredits = export_partial_bonus_amount($pdo, (int) $walletBefore['available'], $cost);
        if ((int) $walletBefore['available'] + $bonusCredits < $cost) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'insufficient_credits', 'cost' => $cost]
                + credit_wallet_response_fields($walletBefore), 402);
            exit;
        }

        $authToken = random_token();
        $expires = sql_utc_datetime('+10 minutes');
        $stmt = $pdo->prepare('INSERT INTO export_authorizations (user_id, app_id, product_code, export_type, export_fingerprint, credit_cost, auth_token_hash, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([(int) $user['id'], $appId, $productCode, $type, $fingerprint, $cost, token_hash($authToken), $expires]);
        $walletAfter = credit_wallet_summary($pdo, (int) $user['id'], $freshUser);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log($pdo, 'error', 'api', 'export_authorize_failed', 'Autorisation export refusee', [
            'app_id' => $appId,
            'product_code' => $productCode,
            'error' => $e->getMessage(),
        ], (int) $user['id'], 500);
        json_response(['ok' => false, 'error' => 'authorize_failed'], 500);
        exit;
    }
    app_log(db(), 'info', 'api', 'export_authorized', 'Export autorise', ['app_id' => $appId, 'product_code' => $productCode, 'export_type' => $type, 'cost' => $cost, 'base_cost' => $baseCost, 'bonus_credits' => $bonusCredits, 'previously_purchased' => $previouslyPurchased], (int) $user['id']);
    json_response(['ok' => true, 'authorization' => $authToken, 'app_id' => $appId, 'product_code' => $productCode, 'export_type' => $type, 'cost' => $cost, 'base_cost' => $baseCost, 'bonus_credits' => $bonusCredits, 'previously_purchased' => $previouslyPurchased, 'expires_at' => $expires]
        + credit_wallet_response_fields($walletAfter));
    exit;
}

if ($method === 'POST' && $path === '/api/exports/cancel') {
    $data = read_json_body();
    require_fields($data, ['authorization']);
    $appId = normalize_export_app_id($data['app_id'] ?? null);
    if ($appId === null) {
        json_response(['ok' => false, 'error' => 'invalid_app_id'], 400);
        exit;
    }
    $authorizationHash = token_hash((string) $data['authorization']);

    if (admin_logged_in()) {
        app_secure_session_start();
        $authorizations = $_SESSION['nichoir_admin_export_authorizations'] ?? [];
        $auth = is_array($authorizations) ? ($authorizations[$authorizationHash] ?? null) : null;
        if (!is_array($auth) || ($auth['app_id'] ?? '') !== $appId) {
            json_response(['ok' => false, 'error' => 'invalid_authorization'], 400);
            exit;
        }
        unset($_SESSION['nichoir_admin_export_authorizations'][$authorizationHash]);
        json_response(['ok' => true, 'admin' => true, 'cancelled' => true, 'app_id' => $appId]);
        exit;
    }

    $user = require_user();
    $pdo = db();
    api_rate_limit_or_exit($pdo, 'export_cancel', 'user:' . (int) $user['id'], 60, 60, (int) $user['id']);
    credit_begin_write_transaction($pdo);
    try {
        $freshUser = credit_lock_user($pdo, (int) $user['id']);
        if (!is_array($freshUser)) {
            throw new RuntimeException('export_cancel_user_missing');
        }
        $cancel = $pdo->prepare(
            "UPDATE export_authorizations SET status = 'cancelled'
             WHERE auth_token_hash = ? AND user_id = ? AND app_id = ? AND status = 'authorized'"
        );
        $cancel->execute([$authorizationHash, (int) $user['id'], $appId]);
        if ($cancel->rowCount() !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'invalid_authorization'], 409);
            exit;
        }
        $wallet = credit_wallet_summary($pdo, (int) $user['id'], $freshUser);
        $pdo->commit();
        app_log($pdo, 'info', 'api', 'export_cancelled', 'Reservation export annulee', ['app_id' => $appId], (int) $user['id']);
        json_response(['ok' => true, 'cancelled' => true, 'app_id' => $appId, 'user' => public_user($freshUser, $pdo)]
            + credit_wallet_response_fields($wallet));
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['ok' => false, 'error' => 'cancel_failed'], 500);
    }
    exit;
}

if ($method === 'POST' && $path === '/api/exports/consume') {
    $data = read_json_body();
    require_fields($data, ['authorization']);
    $appId = normalize_export_app_id($data['app_id'] ?? null);
    if ($appId === null) {
        json_response(['ok' => false, 'error' => 'invalid_app_id'], 400);
        exit;
    }

    if (admin_logged_in()) {
        app_secure_session_start();
        $hash = token_hash((string) $data['authorization']);
        $authorizations = $_SESSION['nichoir_admin_export_authorizations'] ?? [];
        $auth = is_array($authorizations) ? ($authorizations[$hash] ?? null) : null;
        if (!is_array($auth)
            || ($auth['app_id'] ?? '') !== $appId
            || (string) ($auth['expires_at'] ?? '') <= sql_utc_datetime()) {
            json_response(['ok' => false, 'error' => 'invalid_authorization'], 400);
            exit;
        }
        unset($_SESSION['nichoir_admin_export_authorizations'][$hash]);
        $authProductCode = normalize_export_product_code($auth['product_code'] ?? null, $auth['export_type'] ?? null, $appId) ?? 'house_stl';
        $authProduct = export_product($appId, $authProductCode);
        $authType = (string) ($authProduct['export_type'] ?? (string) ($auth['export_type'] ?? ''));
        app_log(db(), 'info', 'api', 'admin_export_consumed', 'Export admin consomme sans debit', ['app_id' => $appId, 'product_code' => $authProductCode, 'export_type' => $authType, 'cost' => 0], null);
        json_response([
            'ok' => true,
            'admin' => true,
            'app_id' => $appId,
            'product_code' => $authProductCode,
            'export_type' => $authType,
            'cost' => 0,
            'bonus_credits' => 0,
        ]);
        exit;
    }

    $user = require_user();
    $pdo = db();
    api_rate_limit_or_exit($pdo, 'export_consume', 'user:' . (int) $user['id'], 60, 60, (int) $user['id']);
    credit_begin_write_transaction($pdo);
    try {
        $freshUser = credit_lock_user($pdo, (int) $user['id']);
        if (!is_array($freshUser) || ($freshUser['status'] ?? 'active') !== 'active') {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'account_suspended'], 403);
            exit;
        }
        $stmt = $pdo->prepare('SELECT * FROM export_authorizations WHERE auth_token_hash = ? AND user_id = ? AND app_id = ? AND status = ? AND expires_at > ?');
        $stmt->execute([token_hash((string) $data['authorization']), (int) $user['id'], $appId, 'authorized', sql_utc_datetime()]);
        $auth = $stmt->fetch();
        if (!is_array($auth)) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'invalid_authorization'], 400);
            exit;
        }
        $claim = $pdo->prepare('UPDATE export_authorizations SET status = ? WHERE id = ? AND status = ?');
        $claim->execute(['processing', (int) $auth['id'], 'authorized']);
        if ($claim->rowCount() !== 1) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'invalid_authorization'], 409);
            exit;
        }
        $fingerprint = normalize_export_fingerprint($auth['export_fingerprint'] ?? '');
        $authProductCode = normalize_export_product_code($auth['product_code'] ?? null, $auth['export_type'] ?? null, $appId) ?? 'house_stl';
        $authProduct = export_product($appId, $authProductCode);
        $authType = (string) ($authProduct['export_type'] ?? strtolower(trim((string) $auth['export_type'])));
        $authorizedCost = (int) $auth['credit_cost'];
        $cost = export_effective_credit_cost($pdo, (int) $user['id'], $appId, $authProductCode, $authorizedCost, $fingerprint);
        $previouslyPurchased = $fingerprint !== '' && $authorizedCost > 0 && $cost === 0;
        $currentCredits = (int) $freshUser['credits'];
        $bonusCredits = $cost > 0 ? export_partial_bonus_amount($pdo, $currentCredits, $cost) : 0;
        if ($currentCredits + $bonusCredits < $cost) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => 'insufficient_credits'], 402);
            exit;
        }
        if ($bonusCredits > 0) {
            $pdo->prepare('UPDATE users SET credits = credits + ? WHERE id = ?')->execute([$bonusCredits, (int) $user['id']]);
            $pdo->prepare('INSERT INTO credit_ledger (user_id, delta, reason, reference) VALUES (?, ?, ?, ?)')
                ->execute([(int) $user['id'], $bonusCredits, 'bonus_export_topup', $appId . ':' . (string) $auth['id']]);
            app_log($pdo, 'info', 'api', 'bonus_credits_granted', 'Bonus credits accordes pour solde partiel', ['app_id' => $appId, 'bonus_credits' => $bonusCredits, 'authorization_id' => (int) $auth['id']], (int) $user['id']);
            audit_log($pdo, (int) $user['id'], 'client', 'bonus_export_topup', 'export_authorization', (string) $auth['id'], 'success', '', ['app_id' => $appId, 'bonus_credits' => $bonusCredits]);
        }
        if ($cost > 0) {
            $debit = $pdo->prepare('UPDATE users SET credits = credits - ? WHERE id = ? AND credits >= ?');
            $debit->execute([$cost, (int) $user['id'], $cost]);
            if ($debit->rowCount() !== 1) {
                $pdo->rollBack();
                json_response(['ok' => false, 'error' => 'insufficient_credits'], 402);
                exit;
            }
        }
        $pdo->prepare('UPDATE export_authorizations SET status = ?, credit_cost = ?, consumed_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?')->execute(['consumed', $cost, (int) $auth['id'], 'processing']);
        if ($cost > 0) {
            $pdo->prepare('INSERT INTO credit_ledger (user_id, delta, reason, reference) VALUES (?, ?, ?, ?)')->execute([(int) $user['id'], -$cost, 'export_' . $appId . '_' . $authProductCode, (string) $auth['id']]);
        }
        export_record_entitlement($pdo, (int) $user['id'], $appId, $authProductCode, $authType, $fingerprint, (int) $auth['id'], $cost);
        app_log($pdo, 'info', 'api', 'export_consumed', 'Export consomme', ['app_id' => $appId, 'product_code' => $authProductCode, 'export_type' => $authType, 'cost' => $cost, 'bonus_credits' => $bonusCredits, 'previously_purchased' => $previouslyPurchased, 'authorization_id' => (int) $auth['id']], (int) $user['id']);
        audit_log($pdo, (int) $user['id'], 'client', 'export_consumed', 'export_authorization', (string) $auth['id'], 'success', '', ['app_id' => $appId, 'product_code' => $authProductCode, 'export_type' => $authType, 'cost' => $cost, 'bonus_credits' => $bonusCredits, 'previously_purchased' => $previouslyPurchased]);
        $pdo->commit();
        $freshStmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $freshStmt->execute([(int) $user['id']]);
        $fresh = $freshStmt->fetch();
        $wallet = credit_wallet_summary($pdo, (int) $user['id'], $fresh);
        json_response(['ok' => true, 'user' => public_user($fresh, $pdo), 'app_id' => $appId, 'product_code' => $authProductCode, 'export_type' => $authType, 'cost' => $cost, 'bonus_credits' => $bonusCredits, 'previously_purchased' => $previouslyPurchased]
            + credit_wallet_response_fields($wallet));
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_response(['ok' => false, 'error' => 'consume_failed'], 500);
    }
    exit;
}

if ($method === 'GET' && $path === '/api/tickets') {
    $user = require_user();
    $stmt = db()->prepare('SELECT id, subject, status, priority, assigned_to, created_at, updated_at, closed_at FROM tickets WHERE user_id = ? ORDER BY id DESC');
    $stmt->execute([(int) $user['id']]);
    json_response(['ok' => true, 'tickets' => $stmt->fetchAll()]);
    exit;
}

if ($method === 'GET' && preg_match('#^/api/tickets/(\d+)$#', $path, $matches)) {
    $user = require_user();
    $pdo = db();
    $ticket = load_user_ticket($pdo, (int) $matches[1], (int) $user['id']);
    if ($ticket === null) {
        json_response(['ok' => false, 'error' => 'ticket_not_found'], 404);
        exit;
    }
    json_response(['ok' => true] + ticket_detail_payload($pdo, $ticket));
    exit;
}

if ($method === 'POST' && $path === '/api/tickets') {
    $user = require_user();
    api_rate_limit_or_exit(db(), 'ticket_create', 'user:' . (int) $user['id'], 5, 3600, (int) $user['id']);
    $data = read_json_body();
    require_fields($data, ['subject', 'body']);
    $subject = trim((string) $data['subject']);
    $body = trim((string) $data['body']);
    if (!string_length_between($subject, 1, 140) || !string_length_between($body, 1, 5000)) {
        json_response(['ok' => false, 'error' => 'invalid_ticket'], 400);
        exit;
    }
    $pdo = db();
    $notificationId = 0;
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO tickets (user_id, subject) VALUES (?, ?)');
        $stmt->execute([(int) $user['id'], $subject]);
        $ticketId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, author_role, body) VALUES (?, ?, ?, ?)')
            ->execute([$ticketId, (int) $user['id'], 'client', $body]);
        $notificationId = ticket_notification_create(
            $pdo,
            $ticketId,
            (int) $user['id'],
            mail_settings($pdo)['support_email'],
            'Nouveau ticket #' . $ticketId . ': ' . $subject,
            "Client: " . (string) $user['email'] . "\n\n" . $body
        );
        app_log($pdo, 'info', 'ticket', 'ticket_created', 'Ticket client cree', ['ticket_id' => $ticketId], (int) $user['id']);
        audit_log($pdo, (int) $user['id'], 'client', 'ticket_created', 'ticket', (string) $ticketId);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'ticket_create_failed'], 500);
        exit;
    }
    ticket_notification_send($pdo, $notificationId);
    json_response(['ok' => true, 'ticket_id' => $ticketId], 201);
    exit;
}

if ($method === 'POST' && preg_match('#^/api/tickets/(\d+)/messages$#', $path, $matches)) {
    $user = require_user();
    $pdo = db();
    api_rate_limit_or_exit($pdo, 'ticket_reply', 'user:' . (int) $user['id'], 20, 3600, (int) $user['id']);
    $ticket = load_user_ticket($pdo, (int) $matches[1], (int) $user['id']);
    if ($ticket === null) {
        json_response(['ok' => false, 'error' => 'ticket_not_found'], 404);
        exit;
    }
    if (($ticket['status'] ?? 'open') !== 'open') {
        json_response(['ok' => false, 'error' => 'ticket_closed'], 409);
        exit;
    }
    $data = read_json_body();
    require_fields($data, ['body']);
    $body = trim((string) $data['body']);
    if (!string_length_between($body, 1, 5000)) {
        json_response(['ok' => false, 'error' => 'invalid_ticket_message'], 400);
        exit;
    }
    $notificationId = 0;
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, author_role, body) VALUES (?, ?, ?, ?)')
            ->execute([(int) $ticket['id'], (int) $user['id'], 'client', $body]);
        $pdo->prepare('UPDATE tickets SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([(int) $ticket['id']]);
        $notificationId = ticket_notification_create(
            $pdo,
            (int) $ticket['id'],
            (int) $user['id'],
            mail_settings($pdo)['support_email'],
            'Reponse client ticket #' . (int) $ticket['id'],
            "Client: " . (string) $user['email'] . "\nTicket: #" . (int) $ticket['id'] . ' - ' . (string) $ticket['subject'] . "\n\n" . $body
        );
        app_log($pdo, 'info', 'ticket', 'ticket_replied', 'Reponse client ticket', ['ticket_id' => (int) $ticket['id']], (int) $user['id']);
        audit_log($pdo, (int) $user['id'], 'client', 'ticket_replied', 'ticket', (string) $ticket['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'ticket_reply_failed'], 500);
        exit;
    }
    ticket_notification_send($pdo, $notificationId);
    $fresh = load_user_ticket($pdo, (int) $ticket['id'], (int) $user['id']);
    json_response(['ok' => true] + ticket_detail_payload($pdo, $fresh ?: $ticket));
    exit;
}

if ($method === 'POST' && preg_match('#^/api/tickets/(\d+)/status$#', $path, $matches)) {
    $user = require_user();
    $pdo = db();
    api_rate_limit_or_exit($pdo, 'ticket_status', 'user:' . (int) $user['id'], 30, 3600, (int) $user['id']);
    $ticket = load_user_ticket($pdo, (int) $matches[1], (int) $user['id']);
    if ($ticket === null) {
        json_response(['ok' => false, 'error' => 'ticket_not_found'], 404);
        exit;
    }
    $data = read_json_body();
    $status = strtolower(trim((string) ($data['status'] ?? '')));
    if (!valid_ticket_status($status)) {
        json_response(['ok' => false, 'error' => 'invalid_ticket_status'], 400);
        exit;
    }
    $closedAt = $status === 'closed' ? 'CURRENT_TIMESTAMP' : 'NULL';
    $notificationId = 0;
    $pdo->beginTransaction();
    try {
        $updateTicket = $pdo->prepare('UPDATE tickets SET status = ?, updated_at = CURRENT_TIMESTAMP, closed_at = ' . $closedAt . ' WHERE id = ?');
        $updateTicket->execute([$status, (int) $ticket['id']]);
        $notificationId = ticket_notification_create(
            $pdo,
            (int) $ticket['id'],
            (int) $user['id'],
            mail_settings($pdo)['support_email'],
            'Statut ticket #' . (int) $ticket['id'] . ': ' . $status,
            "Client: " . (string) $user['email'] . "\nTicket: #" . (int) $ticket['id'] . ' - ' . (string) $ticket['subject'] . "\nNouveau statut: " . $status
        );
        $eventCode = $status === 'closed' ? 'ticket_closed' : 'ticket_reopened';
        app_log($pdo, 'info', 'ticket', $eventCode, 'Statut ticket client modifie', ['ticket_id' => (int) $ticket['id'], 'status' => $status], (int) $user['id']);
        audit_log($pdo, (int) $user['id'], 'client', $eventCode, 'ticket', (string) $ticket['id'], 'success', '', ['status' => $status]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'ticket_status_failed'], 500);
        exit;
    }
    ticket_notification_send($pdo, $notificationId);
    $fresh = load_user_ticket($pdo, (int) $ticket['id'], (int) $user['id']);
    json_response(['ok' => true] + ticket_detail_payload($pdo, $fresh ?: $ticket));
    exit;
}

json_response(['ok' => false, 'error' => 'not_found', 'path' => $path], 404);
