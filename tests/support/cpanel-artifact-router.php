<?php

declare(strict_types=1);

$documentRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
$candidate = $documentRoot . '/' . ltrim($requestPath, '/');

if ($requestPath !== '/' && (is_file($candidate) || is_dir($candidate))) {
    return false;
}

require $documentRoot . '/index.php';
