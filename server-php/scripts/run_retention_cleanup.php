<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/db.php';
require_once dirname(__DIR__) . '/src/retention.php';

app_validate_runtime_config();
$pdo = db();
schema_require_current($pdo);
$result = retention_cleanup($pdo);
echo json_encode(['ok' => true, 'completed_at' => sql_utc_datetime(), 'result' => $result], JSON_THROW_ON_ERROR) . "\n";
