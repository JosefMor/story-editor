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
$assertSame($root . '/stories-repo', $config['stories_dir'], 'Default story directory');
$assertSame($root . '/public/uploads', $config['uploads_dir'], 'Default upload directory');
$assertSame('/uploads/', $config['uploads_url'], 'Default upload URL');

putenv('STORY_EDITOR_BASE_PATH=/editor');
putenv('STORY_EDITOR_STORIES_DIR=var/stories');
putenv('STORY_EDITOR_UPLOADS_DIR=var/uploads');
putenv('STORY_EDITOR_TEMPLATES_DIR=var/templates');
$config = require $root . '/config/app.php';
$assertSame('/editor', $config['base_path'], 'Configured base path');
$assertSame('/editor/uploads/', $config['uploads_url'], 'Base-path-aware upload URL');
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
    '<p>ok</p><img src="/editor/uploads/example.png" onerror="alert(1)" alt="Example">'
    . '<img src="/uploads/other.png" alt="Rejected">',
    $config['uploads_url']
);
$assertSame(
    '<p>ok</p><img src="/editor/uploads/example.png" alt="Example" class="article-image">',
    $clean,
    'Configured upload URL sanitization'
);

putenv('STORY_EDITOR_BASE_PATH=https://invalid.example');
$threw = false;
try {
    require $root . '/config/app.php';
} catch (InvalidArgumentException) {
    $threw = true;
}
$assertSame(true, $threw, 'Invalid base path rejection');

echo "Configuration checks passed.\n";
