<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$environment = static function (string $name, string $default): string {
    $value = getenv($name);
    return $value === false || trim($value) === '' ? $default : trim($value);
};

$resolvePath = static function (string $value) use ($root): string {
    $isAbsolute = str_starts_with($value, DIRECTORY_SEPARATOR)
        || preg_match('/^[A-Za-z]:[\\\\\/]/', $value) === 1;
    return $isAbsolute ? $value : $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $value);
};

$normalizeBasePath = static function (string $value): string {
    $value = trim($value);
    if ($value === '' || $value === '/') {
        return '';
    }
    if (!str_starts_with($value, '/') || str_contains($value, '?') || str_contains($value, '#')
        || str_contains($value, '//')) {
        throw new InvalidArgumentException('STORY_EDITOR_BASE_PATH must be an absolute path without a query or fragment.');
    }
    return rtrim($value, '/');
};

$normalizeUrlPath = static function (string $value, string $name): string {
    if (!str_starts_with($value, '/') || str_contains($value, '?') || str_contains($value, '#')
        || str_contains($value, '//')) {
        throw new InvalidArgumentException("{$name} must be an absolute URL path without a query or fragment.");
    }
    return rtrim($value, '/') . '/';
};

$basePath = $normalizeBasePath($environment('STORY_EDITOR_BASE_PATH', ''));
$uploadsUrl = $normalizeUrlPath(
    $environment('STORY_EDITOR_UPLOADS_URL', $basePath . '/uploads'),
    'STORY_EDITOR_UPLOADS_URL'
);

return [
    'root' => $root,
    'base_path' => $basePath,
    'public_dir' => $resolvePath($environment('STORY_EDITOR_PUBLIC_DIR', 'public')),
    'api_dir' => $resolvePath($environment('STORY_EDITOR_API_DIR', 'api')),
    'stories_dir' => $resolvePath($environment('STORY_EDITOR_STORIES_DIR', 'stories-repo')),
    'uploads_dir' => $resolvePath($environment('STORY_EDITOR_UPLOADS_DIR', 'public/uploads')),
    'templates_dir' => $resolvePath($environment('STORY_EDITOR_TEMPLATES_DIR', 'paragraph-templates')),
    'uploads_url' => $uploadsUrl,
];
