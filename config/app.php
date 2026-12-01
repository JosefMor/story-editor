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
    $value = rtrim($value, '/');
    if (preg_match('#\A/(?:[A-Za-z0-9._~-]+/)*[A-Za-z0-9._~-]+\z#', $value) !== 1) {
        throw new InvalidArgumentException(
            'STORY_EDITOR_BASE_PATH must be "/" or an absolute path containing URL-safe segments.'
        );
    }
    $segments = explode('/', trim($value, '/'));
    if (array_intersect($segments, ['.', '..']) !== []) {
        throw new InvalidArgumentException('STORY_EDITOR_BASE_PATH cannot contain dot segments.');
    }
    return $value;
};

$normalizeUrlPath = static function (string $value, string $name): string {
    if (preg_match('#\A/(?:[A-Za-z0-9._~-]+/)*\z#', rtrim($value, '/') . '/') !== 1) {
        throw new InvalidArgumentException("{$name} must be an absolute path containing URL-safe segments.");
    }
    $segments = explode('/', trim($value, '/'));
    if (array_intersect($segments, ['.', '..']) !== []) {
        throw new InvalidArgumentException("{$name} cannot contain dot segments.");
    }
    return rtrim($value, '/') . '/';
};

$basePath = $normalizeBasePath($environment('STORY_EDITOR_BASE_PATH', ''));
$expectedUploadsUrl = rtrim($basePath, '/') . '/uploads/';
$uploadsUrl = $normalizeUrlPath(
    $environment('STORY_EDITOR_UPLOADS_URL', $basePath . '/uploads'),
    'STORY_EDITOR_UPLOADS_URL'
);
if ($uploadsUrl !== $expectedUploadsUrl) {
    throw new InvalidArgumentException(
        'STORY_EDITOR_UPLOADS_URL must match STORY_EDITOR_BASE_PATH with "/uploads/" appended.'
    );
}
$legacyUploadsUrlValues = array_values(array_filter(
    array_map('trim', explode(',', $environment('STORY_EDITOR_LEGACY_UPLOADS_URLS', '/uploads'))),
    static fn (string $value): bool => $value !== ''
));
$legacyUploadsUrls = array_map(
    static fn (string $value): string => $normalizeUrlPath($value, 'STORY_EDITOR_LEGACY_UPLOADS_URLS'),
    $legacyUploadsUrlValues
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
    'uploads_reference' => 'uploads/',
    'legacy_uploads_urls' => array_values(array_unique(array_merge([$uploadsUrl], $legacyUploadsUrls))),
];
