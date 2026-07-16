<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/server-php/src/helpers.php';
require_once dirname(__DIR__) . '/server-php/src/db.php';

$path = tempnam(sys_get_temp_dir(), 'nichoir-schema-release-');
if ($path === false) {
    throw new RuntimeException('Unable to create schema test database.');
}
register_shutdown_function(static function () use ($path): void {
    @unlink($path);
});

$pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$failedBeforeMigration = false;
try {
    schema_require_current($pdo);
} catch (RuntimeException) {
    $failedBeforeMigration = true;
}
if (!$failedBeforeMigration) {
    throw new RuntimeException('Unmigrated schema did not fail closed.');
}

run_migrations_for_pdo($pdo);
schema_require_current($pdo);

$pdo->prepare('DELETE FROM schema_migrations WHERE migration = ?')->execute([NICHOIR_SCHEMA_RELEASE]);
$failedAfterMarkerRemoval = false;
try {
    schema_require_current($pdo);
} catch (RuntimeException) {
    $failedAfterMarkerRemoval = true;
}
if (!$failedAfterMarkerRemoval) {
    throw new RuntimeException('Schema without current release marker did not fail closed.');
}

echo "Schema release gate: PASS\n";
echo "- production assertion fails before migration\n";
echo "- explicit migration records and verifies the release marker\n";
echo "- removed marker fails closed\n";
