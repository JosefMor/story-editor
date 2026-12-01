<?php

declare(strict_types=1);

$environment = static function (string $name, string $default): string {
    $value = getenv($name);
    return $value === false || trim($value) === '' ? $default : trim($value);
};

$positiveInteger = static function (string $name, int $default, int $maximum): int {
    $raw = getenv($name);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }
    $value = filter_var(trim($raw), FILTER_VALIDATE_INT);
    if ($value === false || $value < 1 || $value > $maximum) {
        throw new InvalidArgumentException("{$name} must be an integer between 1 and {$maximum}.");
    }
    return $value;
};

$domains = array_values(array_filter(
    array_map('trim', explode(',', $environment(
        'STORY_EDITOR_IMAGE_EXCLUDED_DOMAINS',
        'localhost,127.0.0.1,example.com'
    ))),
    static fn (string $domain): bool => $domain !== ''
));

return [
    'excluded_domains' => $domains,
    'max_file_bytes' => $positiveInteger('STORY_EDITOR_MAX_IMAGE_BYTES', 5 * 1024 * 1024, 50 * 1024 * 1024),
    'max_images' => $positiveInteger('STORY_EDITOR_MAX_IMAGES', 20, 1000),
    'timeout_seconds' => $positiveInteger('STORY_EDITOR_IMAGE_TIMEOUT_SECONDS', 10, 120),
];
