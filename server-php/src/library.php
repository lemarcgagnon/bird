<?php

declare(strict_types=1);

require_once __DIR__ . '/credits.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/logger.php';
require_once __DIR__ . '/auth.php';

const LIBRARY_DEFAULT_MAX_STL_MB = 25;
const LIBRARY_MAX_STL_MB = 100;
const LIBRARY_DEFAULT_MAX_IMAGE_MB = 2;
const LIBRARY_MAX_IMAGE_MB = 20;
const LIBRARY_DEFAULT_MAX_STL_TRIANGLES = 500000;
const LIBRARY_MAX_STL_TRIANGLES = 2000000;
const LIBRARY_IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
const LIBRARY_STL_PREVIEW_MAX_TRIANGLES = 700;
const LIBRARY_STL_PREVIEW_HIGH_MAX_TRIANGLES = 12000;
const LIBRARY_STL_THUMBNAIL_MAX_TRIANGLES = 60000;
const LIBRARY_STL_PREVIEW_VIEWS = ['iso', 'front', 'top', 'side'];

function library_stl_upload_max_mb(PDO $pdo): int
{
    return max(1, min(LIBRARY_MAX_STL_MB, (int) setting_get($pdo, 'library_stl_upload_max_mb', (string) LIBRARY_DEFAULT_MAX_STL_MB)));
}

function library_stl_upload_max_bytes(PDO $pdo): int
{
    return library_stl_upload_max_mb($pdo) * 1024 * 1024;
}

function library_image_upload_max_mb(PDO $pdo): int
{
    return max(1, min(LIBRARY_MAX_IMAGE_MB, (int) setting_get($pdo, 'library_image_upload_max_mb', (string) LIBRARY_DEFAULT_MAX_IMAGE_MB)));
}

function library_image_upload_max_bytes(PDO $pdo): int
{
    return library_image_upload_max_mb($pdo) * 1024 * 1024;
}

function library_stl_upload_max_triangles(PDO $pdo): int
{
    return max(1000, min(
        LIBRARY_MAX_STL_TRIANGLES,
        (int) setting_get($pdo, 'library_stl_upload_max_triangles', (string) LIBRARY_DEFAULT_MAX_STL_TRIANGLES)
    ));
}

function library_stl_triangle_count(string $path, int $size, int $maximum): int
{
    $handle = fopen($path, 'rb');
    if (!is_resource($handle)) {
        throw new RuntimeException('invalid_library_stl');
    }
    try {
        $header = fread($handle, 84);
        if (is_string($header) && strlen($header) === 84) {
            $countData = unpack('Vcount', substr($header, 80, 4));
            $binaryCount = (int) ($countData['count'] ?? 0);
            if ($binaryCount > 0 && 84 + ($binaryCount * 50) === $size) {
                if ($binaryCount > $maximum) {
                    throw new RuntimeException('library_stl_triangle_limit');
                }
                return $binaryCount;
            }
        }

        rewind($handle);
        $count = 0;
        while (($line = fgets($handle, 1048576)) !== false) {
            $count += preg_match_all('/\bfacet\s+normal\b/i', $line);
            if ($count > $maximum) {
                throw new RuntimeException('library_stl_triangle_limit');
            }
        }
        if ($count <= 0) {
            throw new RuntimeException('invalid_library_stl');
        }
        return $count;
    } finally {
        fclose($handle);
    }
}

function library_ini_upload_limit_label(): string
{
    return 'upload_max_filesize=' . (string) ini_get('upload_max_filesize') . ', post_max_size=' . (string) ini_get('post_max_size');
}

function library_upload_error_message(int $error): string
{
    return match ($error) {
        UPLOAD_ERR_INI_SIZE => 'upload_exceeds_php_upload_max_filesize:' . library_ini_upload_limit_label(),
        UPLOAD_ERR_FORM_SIZE => 'upload_exceeds_form_limit',
        UPLOAD_ERR_PARTIAL => 'upload_partial',
        UPLOAD_ERR_NO_FILE => 'upload_no_file',
        UPLOAD_ERR_NO_TMP_DIR => 'upload_missing_tmp_dir',
        UPLOAD_ERR_CANT_WRITE => 'upload_cannot_write_tmp',
        UPLOAD_ERR_EXTENSION => 'upload_blocked_by_php_extension',
        default => 'upload_failed:error=' . $error,
    };
}

function library_storage_dir(): string
{
    $env = trim(app_config_value('NICHOIR_LIBRARY_DIR', ''));
    if ($env !== '') {
        return rtrim($env, '/');
    }
    try {
        $configured = trim(setting_get(db(), 'library_storage_dir', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
    } catch (Throwable) {
        // Fall back during early bootstrap or database repair.
    }
    return dirname(__DIR__) . '/data/library';
}

function library_app_image_dir(): string
{
    $env = trim(app_config_value('NICHOIR_LIBRARY_APP_IMAGE_DIR', ''));
    if ($env !== '') {
        return rtrim($env, '/');
    }
    try {
        $configured = trim(setting_get(db(), 'library_app_image_dir', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }
    } catch (Throwable) {
        // Fall back during early bootstrap or database repair.
    }
    return dirname(__DIR__, 2) . '/app/images/library';
}

function library_admin_config_path(string $value, string $fallback): string
{
    $path = trim($value);
    if ($path === '') {
        $path = $fallback;
    }
    if (str_contains($path, "\0") || strlen($path) > 500) {
        throw new RuntimeException('invalid_library_path');
    }
    return rtrim($path, '/');
}

function library_ensure_storage_dir(): void
{
    $dir = library_storage_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('library_storage_unavailable');
    }
}

function library_ensure_app_image_dir(): void
{
    $dir = library_app_image_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('library_app_image_dir_unavailable');
    }
}

function library_safe_filename(string $filename): string
{
    if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $filename)) {
        throw new RuntimeException('invalid_library_filename');
    }
    return $filename;
}

function library_item_path(array $item): string
{
    $filename = library_safe_filename((string) ($item['filename'] ?? ''));
    return library_storage_dir() . '/' . $filename;
}

function library_thumbnail_path(array $item): string
{
    $filename = library_safe_filename((string) ($item['filename'] ?? ''));
    return library_storage_dir() . '/' . preg_replace('/\.[^.]+$/', '', $filename) . '.preview.png';
}

function library_stl_preview_view(string $view): string
{
    $view = strtolower(trim($view));
    if (!in_array($view, LIBRARY_STL_PREVIEW_VIEWS, true)) {
        throw new RuntimeException('invalid_stl_preview_view');
    }
    return $view;
}

function library_stl_thumbnail_variant_path(array $item, string $view): string
{
    $filename = library_safe_filename((string) ($item['filename'] ?? ''));
    $base = preg_replace('/\.[^.]+$/', '', $filename);
    return library_storage_dir() . '/' . $base . '.preview.' . library_stl_preview_view($view) . '.png';
}

function library_delete_stl_thumbnail_variants(array $item): void
{
    foreach (LIBRARY_STL_PREVIEW_VIEWS as $view) {
        $path = library_stl_thumbnail_variant_path($item, $view);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function library_app_image_path(string $filename): string
{
    return library_app_image_dir() . '/' . library_safe_filename($filename);
}

function library_app_image_thumbnail_filename(array $item): string
{
    $filename = library_safe_filename((string) ($item['filename'] ?? ''));
    return preg_replace('/\.[^.]+$/', '', $filename) . '.preview.png';
}

function library_copy_to_app_image_folder(string $sourcePath, string $filename): void
{
    if (!is_file($sourcePath) || !is_readable($sourcePath)) {
        throw new RuntimeException('library_source_file_missing');
    }
    library_ensure_app_image_dir();
    $target = library_app_image_path($filename);
    if (!copy($sourcePath, $target)) {
        throw new RuntimeException('library_app_image_copy_failed');
    }
    @chmod($target, 0664);
}

function library_mirror_item_to_app_images(array $item): void
{
    library_copy_to_app_image_folder(library_item_path($item), (string) $item['filename']);
}

function library_mirror_thumbnail_to_app_images(array $item): void
{
    library_copy_to_app_image_folder(library_thumbnail_path($item), library_app_image_thumbnail_filename($item));
}

function library_delete_app_image_assets(array $item): void
{
    $filename = (string) ($item['filename'] ?? '');
    if ($filename !== '') {
        $path = library_app_image_path($filename);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    $thumbnail = library_app_image_path(library_app_image_thumbnail_filename($item));
    if (is_file($thumbnail)) {
        @unlink($thumbnail);
    }
}

function library_public_item(array $item): array
{
    $public = [
        'id' => (int) $item['id'],
        'title' => (string) $item['title'],
        'description' => (string) ($item['description'] ?? ''),
        'original_filename' => (string) $item['original_filename'],
        'media_type' => (string) $item['media_type'],
        'file_ext' => (string) $item['file_ext'],
        'file_size_bytes' => (int) $item['file_size_bytes'],
        'cost' => (int) $item['cost'],
        'download_count' => (int) $item['download_count'],
        'created_at' => (string) $item['created_at'],
        'thumbnail_url' => '/api/library/thumbnail?item_id=' . (int) $item['id'] . '&v=' . rawurlencode((string) ($item['updated_at'] ?? $item['created_at'] ?? '')),
    ];
    if (library_is_stl_item($item)) {
        $version = rawurlencode((string) ($item['updated_at'] ?? $item['created_at'] ?? ''));
        $public['preview_views'] = [];
        foreach (LIBRARY_STL_PREVIEW_VIEWS as $view) {
            $public['preview_views'][$view] = '/api/library/thumbnail?item_id=' . (int) $item['id'] . '&view=' . $view . '&v=' . $version;
        }
    }
    return $public;
}

function library_item_is_deleted(array $item): bool
{
    return trim((string) ($item['deleted_at'] ?? '')) !== '';
}

function library_is_image_item(array $item): bool
{
    return (string) ($item['media_type'] ?? '') === 'image';
}

function library_is_stl_item(array $item): bool
{
    return (string) ($item['media_type'] ?? '') === 'stl' || strtolower((string) ($item['file_ext'] ?? '')) === 'stl';
}

function library_normalize_upload_files(array $files): array
{
    if (!isset($files['name'])) {
        return [];
    }
    if (!is_array($files['name'])) {
        return [$files];
    }

    $normalized = [];
    foreach ($files['name'] as $index => $name) {
        $normalized[] = [
            'name' => $name,
            'type' => $files['type'][$index] ?? '',
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$index] ?? 0,
        ];
    }
    return $normalized;
}

function library_file_kind(PDO $pdo, string $original, string $tmpName, int $size): array
{
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if ($ext === 'stl') {
        if ($size <= 84 || $size > library_stl_upload_max_bytes($pdo)) {
            throw new RuntimeException('invalid_library_stl');
        }
        library_stl_triangle_count($tmpName, $size, library_stl_upload_max_triangles($pdo));
        return ['media_type' => 'stl', 'mime_type' => 'model/stl', 'file_ext' => 'stl'];
    }

    if (in_array($ext, LIBRARY_IMAGE_EXTENSIONS, true)) {
        if ($size <= 0 || $size > library_image_upload_max_bytes($pdo)) {
            throw new RuntimeException('invalid_library_image');
        }
        $info = @getimagesize($tmpName);
        if (!is_array($info)) {
            throw new RuntimeException('invalid_library_image');
        }
        $mime = (string) ($info['mime'] ?? '');
        $allowedMime = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ][$ext] ?? '';
        if ($mime !== $allowedMime) {
            throw new RuntimeException('invalid_library_image');
        }
        return ['media_type' => 'image', 'mime_type' => $mime, 'file_ext' => $ext];
    }

    throw new RuntimeException('invalid_library_file_type');
}

function library_list_items(PDO $pdo, bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM library_items';
    if ($activeOnly) {
        $sql .= ' WHERE is_active = 1 AND (deleted_at IS NULL OR deleted_at = \'\')';
    }
    $sql .= ' ORDER BY updated_at DESC, id DESC';
    return $pdo->query($sql)->fetchAll();
}

function library_find_item(PDO $pdo, int $itemId, bool $activeOnly = true): ?array
{
    $sql = 'SELECT * FROM library_items WHERE id = ?';
    if ($activeOnly) {
        $sql .= ' AND is_active = 1 AND (deleted_at IS NULL OR deleted_at = \'\')';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$itemId]);
    $item = $stmt->fetch();
    return is_array($item) ? $item : null;
}

function library_clean_title(string $title, string $fallback): string
{
    $title = trim($title);
    if ($title === '') {
        $title = preg_replace('/\.[^.]+$/', '', $fallback) ?: $fallback;
    }
    return substr($title, 0, 140);
}

function library_admin_upload(PDO $pdo, array $file, string $title, string $description, int $cost, bool $active): int
{
    $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError !== UPLOAD_ERR_OK) {
        throw new RuntimeException(library_upload_error_message($uploadError));
    }
    $original = basename((string) ($file['name'] ?? 'decor.stl'));
    $size = (int) ($file['size'] ?? 0);
    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('invalid_library_upload');
    }
    $kind = library_file_kind($pdo, $original, $tmpName, $size);

    library_ensure_storage_dir();
    $stored = 'library_' . bin2hex(random_bytes(16)) . '.' . $kind['file_ext'];
    $target = library_storage_dir() . '/' . $stored;
    if (!move_uploaded_file($tmpName, $target)) {
        throw new RuntimeException('library_store_failed');
    }
    @chmod($target, 0664);
    try {
        library_copy_to_app_image_folder($target, $stored);
    } catch (Throwable $e) {
        @unlink($target);
        throw $e;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO library_items (filename, original_filename, title, description, media_type, mime_type, file_ext, file_size_bytes, cost, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $stored,
        substr($original, 0, 190),
        library_clean_title($title, $original),
        substr(trim($description), 0, 1000),
        $kind['media_type'],
        $kind['mime_type'],
        $kind['file_ext'],
        $size,
        max(1, $cost),
        $active ? 1 : 0,
    ]);
    $itemId = (int) $pdo->lastInsertId();
    if ($kind['media_type'] === 'stl') {
        try {
            library_write_stl_png_thumbnail([
                'id' => $itemId,
                'filename' => $stored,
                'media_type' => 'stl',
                'file_ext' => 'stl',
            ]);
        } catch (Throwable $e) {
            app_log($pdo, 'warning', 'admin', 'library_thumbnail_generation_failed', 'Preview PNG STL non generee', ['item_id' => $itemId, 'error' => $e->getMessage()], null, 422);
        }
    }
    return $itemId;
}

function library_admin_upload_many(PDO $pdo, array $files, string $title, string $description, int $cost, bool $active): array
{
    $uploaded = [];
    $failed = [];
    foreach (library_normalize_upload_files($files) as $file) {
        try {
            $uploaded[] = library_admin_upload($pdo, $file, $title, $description, $cost, $active);
        } catch (Throwable $e) {
            $failed[] = [
                'name' => (string) ($file['name'] ?? ''),
                'error' => $e->getMessage(),
            ];
        }
    }
    return ['uploaded' => $uploaded, 'failed' => $failed];
}

function library_admin_update(PDO $pdo, int $itemId, string $title, string $description, int $cost, bool $active): void
{
    $item = library_find_item($pdo, $itemId, false);
    if ($item === null) {
        throw new RuntimeException('library_item_not_found');
    }
    if (library_item_is_deleted($item)) {
        throw new RuntimeException('library_item_archived');
    }
    $stmt = $pdo->prepare('UPDATE library_items SET title = ?, description = ?, cost = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $stmt->execute([library_clean_title($title, (string) $item['original_filename']), substr(trim($description), 0, 1000), max(1, $cost), $active ? 1 : 0, $itemId]);
}

function library_admin_archive(PDO $pdo, int $itemId): array
{
    $item = library_find_item($pdo, $itemId, false);
    if ($item === null) {
        throw new RuntimeException('library_item_not_found');
    }
    $path = library_item_path($item);
    $thumbnailPath = library_thumbnail_path($item);
    $alreadyDeleted = library_item_is_deleted($item);
    $pdo->beginTransaction();
    try {
        if (!$alreadyDeleted) {
            $pdo->prepare("UPDATE library_download_authorizations SET status = 'revoked' WHERE library_item_id = ? AND status = 'authorized'")
                ->execute([$itemId]);
            $pdo->prepare('UPDATE library_items SET is_active = 0, deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$itemId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $deletedFile = !is_file($path) || @unlink($path);
    if (is_file($thumbnailPath)) {
        @unlink($thumbnailPath);
    }
    library_delete_stl_thumbnail_variants($item);
    library_delete_app_image_assets($item);
    return ['item' => $item, 'deleted_file' => $deletedFile, 'already_deleted' => $alreadyDeleted];
}

function library_create_authorization(PDO $pdo, array $user, array $item): array
{
    $cost = max(1, (int) $item['cost']);
    credit_begin_write_transaction($pdo);
    try {
        $freshUser = credit_lock_user($pdo, (int) $user['id']);
        if (!is_array($freshUser) || (string) ($freshUser['status'] ?? 'active') !== 'active') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'account_suspended', 'status' => 403];
        }
        $walletBefore = credit_wallet_summary($pdo, (int) $user['id'], $freshUser);
        if ((int) $walletBefore['available'] < $cost) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'insufficient_credits', 'cost' => $cost, 'status' => 402]
                + credit_wallet_response_fields($walletBefore);
        }
        $authToken = random_token();
        $expires = sql_utc_datetime('+10 minutes');
        $stmt = $pdo->prepare(
            'INSERT INTO library_download_authorizations (user_id, library_item_id, credit_cost, auth_token_hash, expires_at, ip_hash, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $user['id'],
            (int) $item['id'],
            $cost,
            token_hash($authToken),
            $expires,
            function_exists('log_client_ip_hash') ? (log_client_ip_hash() ?? '') : '',
            substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
        $walletAfter = credit_wallet_summary($pdo, (int) $user['id'], $freshUser);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return [
        'ok' => true,
        'authorization' => $authToken,
        'item_id' => (int) $item['id'],
        'cost' => $cost,
        'expires_at' => $expires,
        'user' => public_user($freshUser, $pdo),
    ] + credit_wallet_response_fields($walletAfter);
}

function library_create_admin_authorization(array $item): array
{
    app_secure_session_start();
    $authToken = random_token();
    $expires = sql_utc_datetime('+10 minutes');
    if (!isset($_SESSION['nichoir_admin_library_authorizations']) || !is_array($_SESSION['nichoir_admin_library_authorizations'])) {
        $_SESSION['nichoir_admin_library_authorizations'] = [];
    }
    $_SESSION['nichoir_admin_library_authorizations'][token_hash($authToken)] = [
        'item_id' => (int) $item['id'],
        'expires_at' => $expires,
    ];
    return [
        'ok' => true,
        'admin' => true,
        'authorization' => $authToken,
        'item_id' => (int) $item['id'],
        'cost' => 0,
        'expires_at' => $expires,
    ];
}

function library_authorization_download_url(array $authorization): string
{
    return '/api/library/download?item_id=' . (int) $authorization['item_id']
        . '&authorization=' . rawurlencode((string) $authorization['authorization']);
}

function library_download_request_reference(int $itemId): string
{
    return '/api/library/download?item_id=' . $itemId;
}

function library_user_downloads(PDO $pdo, int $userId, int $limit = 50): array
{
    $limit = max(1, min(200, $limit));
    $stmt = $pdo->prepare(
        'SELECT library_downloads.id,
                library_downloads.downloaded_at,
                library_downloads.library_item_id,
                library_download_authorizations.id AS authorization_id,
                library_download_authorizations.credit_cost,
                library_items.title,
                library_items.original_filename,
                library_items.media_type,
                library_items.file_ext,
                library_items.file_size_bytes,
                library_items.deleted_at
         FROM library_downloads
         JOIN library_download_authorizations ON library_download_authorizations.id = library_downloads.library_download_authorization_id
         JOIN library_items ON library_items.id = library_downloads.library_item_id
         WHERE library_downloads.user_id = ?
         ORDER BY library_downloads.id DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function library_user_authorizations(PDO $pdo, int $userId, int $limit = 50): array
{
    $limit = max(1, min(200, $limit));
    $stmt = $pdo->prepare(
        'SELECT library_download_authorizations.id,
                library_download_authorizations.library_item_id,
                library_download_authorizations.credit_cost,
                library_download_authorizations.status,
                library_download_authorizations.created_at,
                library_download_authorizations.expires_at,
                library_download_authorizations.consumed_at,
                library_download_authorizations.downloaded_at,
                library_items.title,
                library_items.original_filename,
                library_items.deleted_at
         FROM library_download_authorizations
         LEFT JOIN library_items ON library_items.id = library_download_authorizations.library_item_id
         WHERE library_download_authorizations.user_id = ?
         ORDER BY library_download_authorizations.id DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function library_stl_vertices_from_binary(string $bytes, int $maxTriangles = LIBRARY_STL_PREVIEW_MAX_TRIANGLES): array
{
    if (strlen($bytes) < 84) {
        throw new RuntimeException('invalid_stl_preview');
    }
    $triCount = unpack('V', substr($bytes, 80, 4))[1] ?? 0;
    $expected = 84 + ((int) $triCount * 50);
    if ($triCount <= 0 || $expected > strlen($bytes)) {
        throw new RuntimeException('invalid_stl_preview');
    }
    $step = max(1, (int) ceil($triCount / max(1, $maxTriangles)));
    $triangles = [];
    for ($i = 0; $i < $triCount; $i += $step) {
        $offset = 84 + ($i * 50) + 12;
        $tri = [];
        for ($v = 0; $v < 3; $v++) {
            $coords = unpack('gx/gy/gz', substr($bytes, $offset + ($v * 12), 12));
            $tri[] = [
                (float) ($coords['x'] ?? 0.0),
                (float) ($coords['y'] ?? 0.0),
                (float) ($coords['z'] ?? 0.0),
            ];
        }
        $triangles[] = $tri;
    }
    return $triangles;
}

function library_stl_vertices_from_ascii(string $bytes, int $maxTriangles = LIBRARY_STL_PREVIEW_MAX_TRIANGLES): array
{
    preg_match_all('/vertex\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)\s+([-+0-9.eE]+)/', $bytes, $matches, PREG_SET_ORDER);
    if (count($matches) < 3) {
        throw new RuntimeException('invalid_stl_preview');
    }
    $triCount = intdiv(count($matches), 3);
    $step = max(1, (int) ceil($triCount / max(1, $maxTriangles)));
    $triangles = [];
    for ($i = 0; $i < $triCount; $i += $step) {
        $tri = [];
        for ($v = 0; $v < 3; $v++) {
            $row = $matches[($i * 3) + $v] ?? null;
            if ($row === null) {
                continue 2;
            }
            $tri[] = [(float) $row[1], (float) $row[2], (float) $row[3]];
        }
        $triangles[] = $tri;
    }
    return $triangles;
}

function library_project_stl_preview(array $triangles): array
{
    $min = [INF, INF, INF];
    $max = [-INF, -INF, -INF];
    foreach ($triangles as $tri) {
        foreach ($tri as $p) {
            for ($i = 0; $i < 3; $i++) {
                $min[$i] = min($min[$i], (float) $p[$i]);
                $max[$i] = max($max[$i], (float) $p[$i]);
            }
        }
    }
    $center = [
        ($min[0] + $max[0]) / 2.0,
        ($min[1] + $max[1]) / 2.0,
        ($min[2] + $max[2]) / 2.0,
    ];
    $scale = max($max[0] - $min[0], $max[1] - $min[1], $max[2] - $min[2], 1.0);
    $projected = [];
    foreach ($triangles as $tri) {
        $out = [];
        foreach ($tri as $p) {
            $x = ((float) $p[0] - $center[0]) / $scale;
            $y = ((float) $p[1] - $center[1]) / $scale;
            $z = ((float) $p[2] - $center[2]) / $scale;
            $out[] = [
                round(($x - $y) * 0.72, 5),
                round((($x + $y) * 0.36) - ($z * 0.78), 5),
            ];
        }
        $projected[] = $out;
    }
    return [
        'bbox' => [
            'min' => [round($min[0], 5), round($min[1], 5), round($min[2], 5)],
            'max' => [round($max[0], 5), round($max[1], 5), round($max[2], 5)],
        ],
        'triangles' => $projected,
    ];
}

function library_stl_preview_payload(array $item, int $maxTriangles = LIBRARY_STL_PREVIEW_MAX_TRIANGLES): array
{
    if (!library_is_stl_item($item)) {
        throw new RuntimeException('not_stl_preview');
    }
    $path = library_item_path($item);
    $bytes = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($bytes) || $bytes === '') {
        throw new RuntimeException('library_file_missing');
    }
    $looksAscii = str_starts_with(ltrim(substr($bytes, 0, 256)), 'solid') && preg_match('/\bvertex\b/', substr($bytes, 0, 4096));
    $maxTriangles = max(1, min(LIBRARY_STL_PREVIEW_HIGH_MAX_TRIANGLES, $maxTriangles));
    $triangles = $looksAscii
        ? library_stl_vertices_from_ascii($bytes, $maxTriangles)
        : library_stl_vertices_from_binary($bytes, $maxTriangles);
    $preview = library_project_stl_preview($triangles);
    return [
        'ok' => true,
        'item' => library_public_item($item),
        'sampled_triangles' => count($preview['triangles']),
        'bbox' => $preview['bbox'],
        'mesh_triangles' => $triangles,
        'triangles' => $preview['triangles'],
    ];
}

function library_create_preview_canvas(int $size): GdImage
{
    if (!extension_loaded('gd')) {
        throw new RuntimeException('gd_unavailable');
    }
    $size = max(128, min(1024, $size));
    $image = imagecreatetruecolor($size, $size);
    imageantialias($image, true);
    $background = imagecolorallocate($image, 255, 253, 248);
    imagefilledrectangle($image, 0, 0, $size, $size, $background);
    return $image;
}

function library_image_to_png_thumbnail(array $item, int $size = 512): string
{
    $path = library_item_path($item);
    $bytes = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($bytes) || $bytes === '') {
        throw new RuntimeException('library_file_missing');
    }
    $source = @imagecreatefromstring($bytes);
    if (!$source instanceof GdImage) {
        throw new RuntimeException('invalid_library_image_preview');
    }
    $thumb = library_create_preview_canvas($size);
    $size = imagesx($thumb);
    $sourceW = imagesx($source);
    $sourceH = imagesy($source);
    if ($sourceW <= 0 || $sourceH <= 0) {
        imagedestroy($source);
        imagedestroy($thumb);
        throw new RuntimeException('invalid_library_image_preview');
    }
    $scale = min(($size - 32) / $sourceW, ($size - 32) / $sourceH);
    $targetW = max(1, (int) round($sourceW * $scale));
    $targetH = max(1, (int) round($sourceH * $scale));
    $targetX = (int) floor(($size - $targetW) / 2);
    $targetY = (int) floor(($size - $targetH) / 2);
    imagecopyresampled($thumb, $source, $targetX, $targetY, 0, 0, $targetW, $targetH, $sourceW, $sourceH);
    imagedestroy($source);
    ob_start();
    imagepng($thumb);
    $png = ob_get_clean();
    imagedestroy($thumb);
    if (!is_string($png) || $png === '') {
        throw new RuntimeException('thumbnail_render_failed');
    }
    return $png;
}

function library_stl_to_png_thumbnail(array $item, int $size = 512, string $view = 'iso'): string
{
    $path = library_item_path($item);
    $bytes = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($bytes) || $bytes === '') {
        throw new RuntimeException('library_file_missing');
    }
    $looksAscii = str_starts_with(ltrim(substr($bytes, 0, 256)), 'solid') && preg_match('/\bvertex\b/', substr($bytes, 0, 4096));
    $triangles = $looksAscii
        ? library_stl_vertices_from_ascii($bytes, LIBRARY_STL_THUMBNAIL_MAX_TRIANGLES)
        : library_stl_vertices_from_binary($bytes, LIBRARY_STL_THUMBNAIL_MAX_TRIANGLES);
    return library_render_stl_view_png($triangles, $size, $view);
}

function library_stl_vec_cross(array $a, array $b): array
{
    return [
        ($a[1] * $b[2]) - ($a[2] * $b[1]),
        ($a[2] * $b[0]) - ($a[0] * $b[2]),
        ($a[0] * $b[1]) - ($a[1] * $b[0]),
    ];
}

function library_stl_vec_normalize(array $vector): array
{
    $length = sqrt(($vector[0] ** 2) + ($vector[1] ** 2) + ($vector[2] ** 2));
    if (!is_finite($length) || $length < 0.0000001) {
        return [0.0, 0.0, 1.0];
    }
    return [$vector[0] / $length, $vector[1] / $length, $vector[2] / $length];
}

function library_stl_vec_dot(array $a, array $b): float
{
    return ($a[0] * $b[0]) + ($a[1] * $b[1]) + ($a[2] * $b[2]);
}

function library_stl_view_frame(string $view): array
{
    $view = library_stl_preview_view($view);
    $direction = match ($view) {
        'front' => [0.0, 0.0, 1.0],
        'top' => [0.0, 1.0, 0.0],
        'side' => [1.0, 0.0, 0.0],
        default => [0.82, 0.68, 1.18],
    };
    $upReference = $view === 'top' ? [0.0, 0.0, -1.0] : [0.0, 1.0, 0.0];
    $direction = library_stl_vec_normalize($direction);
    $right = library_stl_vec_normalize(library_stl_vec_cross($upReference, $direction));
    $up = library_stl_vec_normalize(library_stl_vec_cross($direction, $right));
    return [
        'direction' => $direction,
        'right' => $right,
        'up' => $up,
        'light' => library_stl_vec_normalize([-0.42, 0.88, 1.25]),
    ];
}

function library_render_stl_view_png(array $triangles, int $size = 512, string $view = 'iso'): string
{
    if ($triangles === []) {
        throw new RuntimeException('invalid_stl_preview');
    }
    $frame = library_stl_view_frame($view);
    $projected = [];
    $minU = INF;
    $maxU = -INF;
    $minV = INF;
    $maxV = -INF;
    foreach ($triangles as $triangle) {
        if (!is_array($triangle) || count($triangle) < 3) {
            continue;
        }
        $points = [];
        foreach (array_slice($triangle, 0, 3) as $point) {
            if (!is_array($point) || count($point) < 3) {
                continue 2;
            }
            $point = [(float) $point[0], (float) $point[1], (float) $point[2]];
            $u = library_stl_vec_dot($point, $frame['right']);
            $v = library_stl_vec_dot($point, $frame['up']);
            $depth = library_stl_vec_dot($point, $frame['direction']);
            $points[] = [$u, $v, $depth];
            $minU = min($minU, $u);
            $maxU = max($maxU, $u);
            $minV = min($minV, $v);
            $maxV = max($maxV, $v);
        }
        $ab = [
            (float) $triangle[1][0] - (float) $triangle[0][0],
            (float) $triangle[1][1] - (float) $triangle[0][1],
            (float) $triangle[1][2] - (float) $triangle[0][2],
        ];
        $ac = [
            (float) $triangle[2][0] - (float) $triangle[0][0],
            (float) $triangle[2][1] - (float) $triangle[0][1],
            (float) $triangle[2][2] - (float) $triangle[0][2],
        ];
        $normal = library_stl_vec_normalize(library_stl_vec_cross($ab, $ac));
        $diffuse = abs(library_stl_vec_dot($normal, $frame['light']));
        $facing = abs(library_stl_vec_dot($normal, $frame['direction']));
        $projected[] = [
            'points' => $points,
            'depth' => ($points[0][2] + $points[1][2] + $points[2][2]) / 3.0,
            'light' => min(1.0, 0.3 + ($diffuse * 0.62) + ($facing * 0.08)),
        ];
    }
    if ($projected === [] || !is_finite($minU) || !is_finite($minV)) {
        throw new RuntimeException('invalid_stl_preview');
    }

    usort($projected, static fn(array $a, array $b): int => $a['depth'] <=> $b['depth']);
    $image = library_create_preview_canvas($size);
    $size = imagesx($image);
    $border = max(24, (int) round($size * 0.09));
    $spanU = max($maxU - $minU, 0.001);
    $spanV = max($maxV - $minV, 0.001);
    $scale = min(($size - ($border * 2)) / $spanU, ($size - ($border * 2)) / $spanV);
    $usedW = $spanU * $scale;
    $usedH = $spanV * $scale;
    $offsetX = ($size - $usedW) / 2.0;
    $offsetY = ($size - $usedH) / 2.0;

    $gridColor = imagecolorallocate($image, 238, 239, 237);
    $gridStep = max(28, (int) round($size / 12));
    for ($grid = $gridStep; $grid < $size; $grid += $gridStep) {
        imageline($image, $grid, 0, $grid, $size, $gridColor);
        imageline($image, 0, $grid, $size, $grid, $gridColor);
    }
    $shadow = imagecolorallocatealpha($image, 44, 52, 61, 104);
    imagefilledellipse(
        $image,
        (int) round($size / 2),
        (int) round($offsetY + $usedH + ($border * 0.18)),
        (int) round(min($usedW * 0.72, $size * 0.62)),
        max(8, (int) round($size * 0.055)),
        $shadow
    );

    $fills = [];
    imagesetthickness($image, 2);
    foreach ($projected as $triangle) {
        $poly = [];
        foreach ($triangle['points'] as $point) {
            $poly[] = (int) round($offsetX + (($point[0] - $minU) * $scale));
            $poly[] = (int) round($size - $offsetY - (($point[1] - $minV) * $scale));
        }
        $shadeKey = max(0, min(48, (int) round($triangle['light'] * 48)));
        if (!isset($fills[$shadeKey])) {
            $brightness = 0.48 + (($shadeKey / 48) * 0.62);
            $fills[$shadeKey] = imagecolorallocate(
                $image,
                max(52, min(232, (int) round(202 * $brightness))),
                max(44, min(166, (int) round(116 * $brightness))),
                max(25, min(92, (int) round(38 * $brightness)))
            );
        }
        imagefilledpolygon($image, $poly, 3, $fills[$shadeKey]);
        imagepolygon($image, $poly, 3, $fills[$shadeKey]);
    }
    imagesetthickness($image, 1);

    ob_start();
    imagepng($image, null, 7);
    $png = ob_get_clean();
    imagedestroy($image);
    if (!is_string($png) || $png === '') {
        throw new RuntimeException('thumbnail_render_failed');
    }
    return $png;
}

function library_render_stl_top_png(array $triangles, int $size = 512): string
{
    return library_render_stl_view_png($triangles, $size, 'iso');
}

function library_write_stl_png_thumbnail(array $item, int $size = 512): void
{
    if (!library_is_stl_item($item)) {
        return;
    }
    $png = library_stl_to_png_thumbnail($item, $size);
    $thumbnailPath = library_thumbnail_path($item);
    if (file_put_contents($thumbnailPath, $png, LOCK_EX) === false) {
        throw new RuntimeException('thumbnail_write_failed');
    }
    @chmod($thumbnailPath, 0664);
    library_delete_stl_thumbnail_variants($item);
    library_mirror_thumbnail_to_app_images($item);
}

function library_save_custom_png_thumbnail(array $item, string $pngBytes, int $size = 512): void
{
    if (!library_is_stl_item($item)) {
        throw new RuntimeException('not_stl_thumbnail');
    }
    if ($pngBytes === '' || strlen($pngBytes) > 2097152) {
        throw new RuntimeException('invalid_thumbnail_png');
    }
    $source = @imagecreatefromstring($pngBytes);
    if (!$source instanceof GdImage) {
        throw new RuntimeException('invalid_thumbnail_png');
    }
    $thumb = library_create_preview_canvas($size);
    $srcW = imagesx($source);
    $srcH = imagesy($source);
    $scale = min($size / max($srcW, 1), $size / max($srcH, 1));
    $dstW = max(1, (int) round($srcW * $scale));
    $dstH = max(1, (int) round($srcH * $scale));
    $dstX = (int) round(($size - $dstW) / 2);
    $dstY = (int) round(($size - $dstH) / 2);
    imagecopyresampled($thumb, $source, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);
    imagedestroy($source);

    ob_start();
    imagepng($thumb);
    $cleanPng = ob_get_clean();
    imagedestroy($thumb);
    if (!is_string($cleanPng) || $cleanPng === '') {
        throw new RuntimeException('thumbnail_render_failed');
    }
    $thumbnailPath = library_thumbnail_path($item);
    if (file_put_contents($thumbnailPath, $cleanPng, LOCK_EX) === false) {
        throw new RuntimeException('thumbnail_write_failed');
    }
    @chmod($thumbnailPath, 0664);
    library_mirror_thumbnail_to_app_images($item);
}

function library_touch_item_thumbnail(PDO $pdo, int $itemId): void
{
    $pdo->prepare('UPDATE library_items SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$itemId]);
}

function library_stl_thumbnail_variant_png(array $item, string $view, int $size = 512): string
{
    $view = library_stl_preview_view($view);
    $thumbnailPath = library_stl_thumbnail_variant_path($item, $view);
    if (!is_file($thumbnailPath)) {
        $png = library_stl_to_png_thumbnail($item, $size, $view);
        if (file_put_contents($thumbnailPath, $png, LOCK_EX) === false) {
            throw new RuntimeException('thumbnail_write_failed');
        }
        @chmod($thumbnailPath, 0664);
    }
    $png = file_get_contents($thumbnailPath);
    if (!is_string($png) || $png === '') {
        throw new RuntimeException('thumbnail_read_failed');
    }
    return $png;
}

function library_thumbnail_png(array $item, int $size = 512, string $view = ''): string
{
    if (library_is_stl_item($item)) {
        if (trim($view) !== '') {
            return library_stl_thumbnail_variant_png($item, $view, $size);
        }
        $thumbnailPath = library_thumbnail_path($item);
        if (!is_file($thumbnailPath)) {
            library_write_stl_png_thumbnail($item, $size);
        }
        $png = file_get_contents($thumbnailPath);
        if (!is_string($png) || $png === '') {
            throw new RuntimeException('thumbnail_read_failed');
        }
        return $png;
    }
    if (library_is_image_item($item)) {
        return library_image_to_png_thumbnail($item, $size);
    }
    throw new RuntimeException('unsupported_library_thumbnail');
}
