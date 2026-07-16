<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);

require_once $root . '/server-php/src/helpers.php';
require_once $root . '/server-php/src/db.php';

$databasePath = trim((string) getenv('NICHOIR_SQLITE_PATH'));
$storagePath = trim((string) getenv('NICHOIR_LIBRARY_DIR'));
$mirrorPath = trim((string) getenv('NICHOIR_LIBRARY_APP_IMAGE_DIR'));

if ($databasePath === '' || $storagePath === '' || $mirrorPath === '') {
    fwrite(STDERR, "Test database and library paths are required.\n");
    exit(1);
}

foreach ([$databasePath, $storagePath, $mirrorPath] as $path) {
    if (!str_contains($path, '/tmp/') || !str_contains($path, 'test')) {
        fwrite(STDERR, "Refusing unsafe test path: {$path}\n");
        exit(1);
    }
}

if (!is_dir($storagePath) && !mkdir($storagePath, 0775, true) && !is_dir($storagePath)) {
    throw new RuntimeException('Unable to create test library storage.');
}
if (!is_dir($mirrorPath) && !mkdir($mirrorPath, 0775, true) && !is_dir($mirrorPath)) {
    throw new RuntimeException('Unable to create test mirror storage.');
}

run_migrations();

$storedFilename = 'library_security_fixture.stl';
$originalFilename = 'paid-preview-fixture.stl';
$stl = <<<'STL'
solid paid_preview_fixture
  facet normal 0 0 -1
    outer loop
      vertex 0 0 0
      vertex 0 20 0
      vertex 20 0 0
    endloop
  endfacet
  facet normal 0 -1 1
    outer loop
      vertex 0 0 0
      vertex 20 0 0
      vertex 8 8 18
    endloop
  endfacet
  facet normal 1 1 1
    outer loop
      vertex 20 0 0
      vertex 0 20 0
      vertex 8 8 18
    endloop
  endfacet
  facet normal -1 0 1
    outer loop
      vertex 0 20 0
      vertex 0 0 0
      vertex 8 8 18
    endloop
  endfacet
endsolid paid_preview_fixture
STL;

$thumbnail = base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
    true
);
if (!is_string($thumbnail)) {
    throw new RuntimeException('Unable to decode test thumbnail.');
}

file_put_contents($storagePath . '/' . $storedFilename, $stl);
file_put_contents($storagePath . '/library_security_fixture.preview.png', $thumbnail);

// Simulate the legacy development mirror so the API regression test proves
// that no public app_original_url is emitted even when that file exists.
file_put_contents($mirrorPath . '/' . $storedFilename, $stl);

$pdo = db();
$pdo->prepare(
    'INSERT INTO users (email, password_hash, display_name, credits, status, email_verified_at)
     VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)'
)->execute([
    'preview-security@example.com',
    password_hash('PreviewSecurity-2026!', PASSWORD_DEFAULT),
    'Preview Security Test',
    10,
    'active',
]);

$pdo->prepare(
    'INSERT INTO library_items
        (filename, original_filename, title, description, media_type, mime_type, file_ext, file_size_bytes, cost, is_active)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
)->execute([
    $storedFilename,
    $originalFilename,
    'Paid preview fixture',
    'Security regression fixture',
    'stl',
    'model/stl',
    'stl',
    strlen($stl),
    3,
    1,
]);

echo json_encode([
    'item_id' => (int) $pdo->lastInsertId(),
    'stored_path' => $storagePath . '/' . $storedFilename,
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
