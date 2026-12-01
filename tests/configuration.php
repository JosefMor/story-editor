<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/HtmlSanitizer.php';
require_once dirname(__DIR__) . '/src/StoryRepository.php';

$variables = [
    'STORY_EDITOR_BASE_PATH',
    'STORY_EDITOR_PUBLIC_DIR',
    'STORY_EDITOR_API_DIR',
    'STORY_EDITOR_STORIES_DIR',
    'STORY_EDITOR_UPLOADS_DIR',
    'STORY_EDITOR_TEMPLATES_DIR',
    'STORY_EDITOR_UPLOADS_URL',
    'STORY_EDITOR_LEGACY_UPLOADS_URLS',
    'STORY_EDITOR_IMAGE_EXCLUDED_DOMAINS',
    'STORY_EDITOR_MAX_IMAGE_BYTES',
    'STORY_EDITOR_MAX_IMAGES',
    'STORY_EDITOR_IMAGE_TIMEOUT_SECONDS',
];

foreach ($variables as $name) {
    putenv($name);
}

$assertSame = static function (mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
};

$root = dirname(__DIR__);
$config = require $root . '/config/app.php';
$assertSame('', $config['base_path'], 'Root deployment base path');
$assertSame($root . '/stories-repo', $config['stories_dir'], 'Default story directory');
$assertSame($root . '/public/uploads', $config['uploads_dir'], 'Default upload directory');
$assertSame('/uploads/', $config['uploads_url'], 'Default public upload URL');
$assertSame('uploads/', $config['uploads_reference'], 'Portable stored upload reference');
$assertSame(['/uploads/'], $config['legacy_uploads_urls'], 'Root legacy upload URLs');

putenv('STORY_EDITOR_BASE_PATH=/story-editor/');
putenv('STORY_EDITOR_STORIES_DIR=var/stories');
putenv('STORY_EDITOR_UPLOADS_DIR=var/uploads');
putenv('STORY_EDITOR_TEMPLATES_DIR=var/templates');
putenv('STORY_EDITOR_LEGACY_UPLOADS_URLS=/uploads/,/old-editor/uploads/');
$config = require $root . '/config/app.php';
$assertSame('/story-editor', $config['base_path'], 'Trailing-slash base path normalization');
$assertSame('/story-editor/uploads/', $config['uploads_url'], 'Subdirectory upload URL');
$assertSame(
    ['/story-editor/uploads/', '/uploads/', '/old-editor/uploads/'],
    $config['legacy_uploads_urls'],
    'Current and legacy upload URLs'
);
$assertSame($root . '/var/stories', $config['stories_dir'], 'Relative story directory');
$assertSame($root . '/var/uploads', $config['uploads_dir'], 'Relative upload directory');
$assertSame($root . '/var/templates', $config['templates_dir'], 'Relative template directory');
$assertSame($config['stories_dir'], StoryRepository::directory(), 'Story repository configuration');

putenv('STORY_EDITOR_IMAGE_EXCLUDED_DOMAINS=assets.example.test,cdn.example.test');
putenv('STORY_EDITOR_MAX_IMAGE_BYTES=1024');
putenv('STORY_EDITOR_MAX_IMAGES=3');
putenv('STORY_EDITOR_IMAGE_TIMEOUT_SECONDS=4');
$imageConfig = require $root . '/config/image-import.php';
$assertSame(['assets.example.test', 'cdn.example.test'], $imageConfig['excluded_domains'], 'Excluded domains');
$assertSame(1024, $imageConfig['max_file_bytes'], 'Image byte limit');
$assertSame(3, $imageConfig['max_images'], 'Image count limit');
$assertSame(4, $imageConfig['timeout_seconds'], 'Image timeout');

$clean = HtmlSanitizer::clean(
    '<p>ok</p>'
    . '<img src="/story-editor/uploads/current.png" onerror="alert(1)" alt="Current">'
    . '<img src="/uploads/legacy.jpg" alt="Legacy">'
    . '<img src="/old-editor/uploads/older.webp" alt="Older">'
    . '<img src="uploads/portable.gif" alt="Portable">'
    . '<img src="/uploads/not-safe.png/../../secret.png" alt="Rejected">',
    $config['legacy_uploads_urls']
);
$assertSame(
    '<p>ok</p>'
    . '<img src="uploads/current.png" alt="Current" class="article-image">'
    . '<img src="uploads/legacy.jpg" alt="Legacy" class="article-image">'
    . '<img src="uploads/older.webp" alt="Older" class="article-image">'
    . '<img src="uploads/portable.gif" alt="Portable" class="article-image">',
    $clean,
    'Portable image reference sanitization'
);

foreach (['https://invalid.example', '/story-editor/../other', '/story editor', '//double'] as $invalid) {
    putenv('STORY_EDITOR_BASE_PATH=' . $invalid);
    $threw = false;
    try {
        require $root . '/config/app.php';
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    $assertSame(true, $threw, "Invalid base path rejection: {$invalid}");
}

putenv('STORY_EDITOR_BASE_PATH=/story-editor');
putenv('STORY_EDITOR_UPLOADS_URL=/different/uploads/');
$threw = false;
try {
    require $root . '/config/app.php';
} catch (InvalidArgumentException) {
    $threw = true;
}
$assertSame(true, $threw, 'Upload URL must follow application base path');

echo "Configuration checks passed for root and subdirectory deployments.\n";
