<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$privateRoot = getenv('NICHOIR_PRIVATE_ROOT');
if (!is_string($privateRoot) || $privateRoot === '') {
    $privateRoot = dirname(__DIR__, 2);
}
$configFile = getenv('NICHOIR_CONFIG_FILE');
if ((!is_string($configFile) || $configFile === '') && is_file($privateRoot . '/config/production.php')) {
    putenv('NICHOIR_CONFIG_FILE=' . $privateRoot . '/config/production.php');
}

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/db.php';

app_validate_runtime_config();
$pdo = db();
run_migrations_for_pdo($pdo);
schema_require_current($pdo);

echo json_encode([
    'ok' => true,
    'schema_release' => NICHOIR_SCHEMA_RELEASE,
    'driver' => db_driver_name($pdo),
    'completed_at' => gmdate('c'),
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
