<?php

declare(strict_types=1);

putenv('NICHOIR_ENV=development');
putenv('NICHOIR_DB_DRIVER=sqlite');
putenv('NICHOIR_SQLITE_PATH=' . sys_get_temp_dir() . '/nichoir-security-controls-test.sqlite');

require_once dirname(__DIR__) . '/server-php/src/helpers.php';
require_once dirname(__DIR__) . '/server-php/src/db.php';
require_once dirname(__DIR__) . '/server-php/src/library.php';

function security_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$path = sys_get_temp_dir() . '/nichoir-triangle-limit-' . bin2hex(random_bytes(5)) . '.stl';
$declaredTriangles = LIBRARY_DEFAULT_MAX_STL_TRIANGLES + 1;
$header = str_repeat("\0", 80) . pack('V', $declaredTriangles);
file_put_contents($path, $header, LOCK_EX);
try {
    $limited = false;
    try {
        library_stl_triangle_count($path, 84 + ($declaredTriangles * 50), LIBRARY_DEFAULT_MAX_STL_TRIANGLES);
    } catch (RuntimeException $e) {
        $limited = $e->getMessage() === 'library_stl_triangle_limit';
    }
    security_test_assert($limited, 'Declared STL triangle ceiling was not enforced.');
} finally {
    unlink($path);
}

security_test_assert(LIBRARY_MAX_STL_MB === 100, 'Unexpected STL hard size ceiling.');
security_test_assert(LIBRARY_MAX_IMAGE_MB === 20, 'Unexpected image hard size ceiling.');
security_test_assert(LIBRARY_MAX_STL_TRIANGLES === 2000000, 'Unexpected STL hard triangle ceiling.');
$appJs = file_get_contents(dirname(__DIR__) . '/app/app.js');
$stlWorker = file_get_contents(dirname(__DIR__) . '/app/stl-preview-worker.js');
security_test_assert(is_string($appJs) && str_contains($appJs, 'MAX_EXPORT_ZIP_BYTES = 50 * 1024 * 1024'), 'ZIP output ceiling is missing.');
security_test_assert(str_contains($appJs, 'MAX_DECO_STL_FILE_BYTES = 100 * 1024 * 1024'), 'Browser STL byte ceiling is missing.');
security_test_assert(str_contains($appJs, 'MAX_DECO_STL_TRIANGLES = 1000000'), 'Browser STL triangle ceiling is missing.');
security_test_assert(str_contains($appJs, 'MAX_DECO_STL_SCENE_PREVIEW_TRIANGLES = 60000'), 'Browser STL scene LOD ceiling is missing.');
security_test_assert(str_contains($appJs, 'MAX_DECO_STL_INTERACTION_PREVIEW_TRIANGLES = 12000'), 'Interactive STL LOD ceiling is missing.');
security_test_assert(str_contains($appJs, 'stl-preview-worker.js'), 'Heavy STL parsing must be delegated to the local worker.');
security_test_assert(is_string($stlWorker) && str_contains($stlWorker, 'positionsBuffer'), 'STL worker must transfer a bounded geometry buffer.');
security_test_assert(str_contains($stlWorker, 'simplifySurface'), 'STL worker must preserve surfaces when creating a LOD.');
security_test_assert(!str_contains($stlWorker, 'sampledTriangleIndices'), 'STL LOD must not create holes by selecting isolated triangles.');
security_test_assert(str_contains($appJs, 'paramsJsonWithFullStlSources'), 'Full STL geometry must remain available to local exports.');

echo "Static security controls: PASS\n";
