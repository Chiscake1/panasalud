<?php
declare(strict_types=1);

header_remove('X-Powered-By');

const ASSET_TYPES = [
    'css' => 'text/css; charset=UTF-8',
    'js' => 'application/javascript; charset=UTF-8',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'webp' => 'image/webp',
    'woff2' => 'font/woff2',
];

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$assetRoot = realpath(__DIR__ . '/assets');
$requestedFile = realpath(__DIR__ . $path);

if ($assetRoot !== false
    && $requestedFile !== false
    && str_starts_with($requestedFile, $assetRoot . DIRECTORY_SEPARATOR)
    && is_file($requestedFile)
    && isset(ASSET_TYPES[pathinfo($requestedFile, PATHINFO_EXTENSION)])) {
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ASSET_TYPES[pathinfo($requestedFile, PATHINFO_EXTENSION)]);
    readfile($requestedFile);
    return true;
}

require __DIR__ . '/index.php';