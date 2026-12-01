<?php

declare(strict_types=1);

$config = require __DIR__ . '/config/app.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '/';
$basePath = $config['base_path'];
if ($basePath !== '' && $path !== $basePath && !str_starts_with($path, $basePath . '/')) {
    http_response_code(404);
    exit;
}
if ($basePath !== '') {
    $path = substr($path, strlen($basePath)) ?: '/';
}

$publicRoot = rtrim($config['public_dir'], DIRECTORY_SEPARATOR);
$file = realpath($publicRoot . $path);
if ($path !== '/' && $file !== false && str_starts_with($file, $publicRoot . DIRECTORY_SEPARATOR) && is_file($file)) {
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
    if ($extension === 'php') {
        require $file;
        return true;
    }
    if (isset($types[$extension])) {
        header('Content-Type: ' . $types[$extension]);
    }
    readfile($file);
    return true;
}
if (str_starts_with($path, '/api/')) {
    $apiRoot = rtrim($config['api_dir'], DIRECTORY_SEPARATOR);
    $apiFile = realpath($apiRoot . substr($path, 4));
    if ($apiFile !== false && str_starts_with($apiFile, $apiRoot . DIRECTORY_SEPARATOR) && is_file($apiFile)) {
        require $apiFile;
        return true;
    }
    http_response_code(404);
    exit;
}

if ($path !== '/' && $path !== '/index.php') {
    http_response_code(404);
    exit;
}

require $publicRoot . '/index.php';
