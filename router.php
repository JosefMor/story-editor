<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/public' . $path;
if ($path !== '/' && is_file($file)) {
    $types = [
        'css' => 'text/css',
        'js' => 'text/javascript',
        'html' => 'text/html',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
    ];
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (isset($types[$extension])) {
        header('Content-Type: ' . $types[$extension]);
    }
    readfile($file);
    return true;
}
if (str_starts_with($path, '/api/')) {
    $apiFile = __DIR__ . $path;
    if (is_file($apiFile)) {
        require $apiFile;
        return true;
    }
}

require __DIR__ . '/public/index.php';
