<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/HtmlSanitizer.php';
require_once __DIR__ . '/../src/ImageValidator.php';
require_once __DIR__ . '/../src/StoryRepository.php';

$remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$configuredToken = (string) (getenv('STORY_EDITOR_DIAGNOSTICS_TOKEN') ?: '');
$requestedToken = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';
$isLoopback = filter_var($remoteAddress, FILTER_VALIDATE_IP) !== false
    && (str_starts_with($remoteAddress, '127.') || $remoteAddress === '::1');
if (!$isLoopback && ($configuredToken === '' || !hash_equals($configuredToken, $requestedToken))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Diagnostics are restricted to loopback clients unless STORY_EDITOR_DIAGNOSTICS_TOKEN is supplied.';
    exit;
}

$checks = [];
$failures = 0;
$check = static function (string $name, callable $run) use (&$checks, &$failures): void {
    try {
        $checks[] = ['name' => $name, 'ok' => true, 'detail' => (string) $run()];
    } catch (Throwable $exception) {
        $failures++;
        $checks[] = [
            'name' => $name,
            'ok' => false,
            'detail' => $exception::class . ': ' . $exception->getMessage(),
        ];
    }
};
$describePath = static function (string $path): string {
    $parent = dirname($path);
    $stat = @stat($path);
    return sprintf(
        '%s | exists=%s, directory=%s, readable=%s, writable=%s, parent-writable=%s, uid=%s, mode=%s',
        $path,
        file_exists($path) ? 'yes' : 'no',
        is_dir($path) ? 'yes' : 'no',
        is_readable($path) ? 'yes' : 'no',
        is_writable($path) ? 'yes' : 'no',
        is_writable($parent) ? 'yes' : 'no',
        $stat === false ? 'unknown' : (string) ($stat['uid'] ?? 'unknown'),
        $stat === false ? 'unknown' : substr(sprintf('%o', $stat['mode']), -4)
    );
};

$config = null;
$check('Load application configuration', static function () use (&$config): string {
    $config = require __DIR__ . '/../config/app.php';
    return sprintf('Loaded with base path "%s".', $config['base_path']);
});

$check('Required PHP extensions', static function (): string {
    $required = ['curl', 'dom', 'fileinfo', 'mbstring'];
    $missing = array_values(array_filter(
        $required,
        static fn (string $extension): bool => !extension_loaded($extension)
    ));
    if ($missing !== []) {
        throw new RuntimeException('Missing: ' . implode(', ', $missing));
    }
    return 'Loaded: ' . implode(', ', $required);
});

$check('PHP upload configuration', static function (): string {
    $temporaryDirectory = ini_get('upload_tmp_dir');
    $temporaryDirectory = is_string($temporaryDirectory) && $temporaryDirectory !== ''
        ? $temporaryDirectory
        : sys_get_temp_dir();
    if (!is_dir($temporaryDirectory) || !is_writable($temporaryDirectory)) {
        throw new RuntimeException(sprintf(
            'Temporary directory "%s" is missing or not writable by %s.',
            $temporaryDirectory,
            function_exists('posix_geteuid') ? 'uid ' . posix_geteuid() : 'the PHP process'
        ));
    }
    return sprintf(
        'file_uploads=%s, upload_max_filesize=%s, post_max_size=%s, temp=%s',
        ini_get('file_uploads') ? 'On' : 'Off',
        (string) ini_get('upload_max_filesize'),
        (string) ini_get('post_max_size'),
        $temporaryDirectory
    );
});

if (is_array($config)) {
    $pathNames = [
        'public directory' => $config['public_dir'],
        'API directory' => $config['api_dir'],
        'story directory' => $config['stories_dir'],
        'upload directory' => $config['uploads_dir'],
        'template directory' => $config['templates_dir'],
    ];
    foreach ($pathNames as $name => $path) {
        $check('Resolve ' . $name, static function () use ($path, $describePath): string {
            if (!is_dir($path)) {
                throw new RuntimeException($describePath($path));
            }
            return $describePath($path);
        });
    }

    $check('Create and save sanitized HTML', static function () use ($config): string {
        $name = 'diagnostic-' . bin2hex(random_bytes(6));
        $path = $config['stories_dir'] . '/' . $name . '.html';
        try {
            $html = HtmlSanitizer::clean(
                '<p>Diagnostic</p><script>alert(1)</script>',
                $config['legacy_uploads_urls']
            );
            StoryRepository::save($name, $html);
            $stored = file_get_contents($path);
            if ($stored !== '<p>Diagnostic</p>') {
                throw new RuntimeException('Saved HTML did not match the sanitized result.');
            }
            return sprintf('Saved and verified %d bytes in the story directory.', strlen($stored));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    });

    $check('Validate and move a generated image', static function () use ($config): string {
        $temporary = tempnam($config['uploads_dir'], '.story-image-');
        if ($temporary === false) {
            throw new RuntimeException('Could not create a temporary image.');
        }
        $destination = '';
        try {
            $png = base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
                true
            );
            if ($png === false || file_put_contents($temporary, $png) === false) {
                throw new RuntimeException('Could not write the generated PNG.');
            }
            $image = ImageValidator::validate($temporary);
            if ($image['mime'] !== 'image/png') {
                throw new RuntimeException('Generated PNG was not identified as PNG.');
            }
            $name = 'diagnostic-' . bin2hex(random_bytes(6)) . '.' . $image['extension'];
            $destination = rtrim($config['uploads_dir'], DIRECTORY_SEPARATOR) . '/' . $name;
            if (!@rename($temporary, $destination)) {
                $error = error_get_last();
                throw new RuntimeException(sprintf(
                    'rename() could not move "%s" to "%s": %s',
                    $temporary,
                    $destination,
                    $error['message'] ?? 'unknown filesystem error'
                ));
            }
            $temporary = '';
            return sprintf('Validated and moved a PNG (%d bytes) to the upload directory.', filesize($destination));
        } finally {
            if ($temporary !== '' && is_file($temporary)) {
                unlink($temporary);
            }
            if ($destination !== '' && is_file($destination)) {
                unlink($destination);
            }
        }
    });

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $check('Move a real browser upload', static function () use ($config): string {
            if (
                !isset($_FILES['image'])
                || $_FILES['image']['error'] !== UPLOAD_ERR_OK
                || !is_uploaded_file($_FILES['image']['tmp_name'])
            ) {
                $code = isset($_FILES['image']) ? (int) $_FILES['image']['error'] : UPLOAD_ERR_NO_FILE;
                throw new RuntimeException('PHP did not provide a valid uploaded file. Upload error code: ' . $code);
            }
            $image = ImageValidator::validate($_FILES['image']['tmp_name']);
            $name = 'diagnostic-upload-' . bin2hex(random_bytes(6)) . '.' . $image['extension'];
            $destination = rtrim($config['uploads_dir'], DIRECTORY_SEPARATOR) . '/' . $name;
            try {
                if (!move_uploaded_file($_FILES['image']['tmp_name'], $destination)) {
                    throw new RuntimeException(sprintf(
                        'move_uploaded_file() failed from "%s" to "%s". Check destination ownership/permissions, '
                        . 'open_basedir, SELinux/AppArmor, and disk space.',
                        $_FILES['image']['tmp_name'],
                        $destination
                    ));
                }
                return sprintf('Moved a real PHP upload (%d bytes) successfully.', filesize($destination));
            } finally {
                if (is_file($destination)) {
                    unlink($destination);
                }
            }
        });
    }
}

http_response_code($failures === 0 ? 200 : 500);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Story editor diagnostics</title>
    <link rel="stylesheet" href="bootstrap.min.css?v=5">
</head>
<body>
<main class="container py-4">
    <h1>Story editor diagnostics</h1>
    <p class="alert <?= $failures === 0 ? 'alert-success' : 'alert-danger' ?>" role="status">
        <?= $failures === 0 ? 'All checks passed.' : htmlspecialchars((string) $failures . ' check(s) failed.') ?>
    </p>
    <table class="table table-bordered align-middle">
        <thead><tr><th scope="col">Status</th><th scope="col">Check</th><th scope="col">Details</th></tr></thead>
        <tbody>
        <?php foreach ($checks as $result): ?>
            <tr class="<?= $result['ok'] ? '' : 'table-danger' ?>">
                <td><?= $result['ok'] ? 'OK' : 'FAILED' ?></td>
                <th scope="row"><?= htmlspecialchars($result['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></th>
                <td><code><?= htmlspecialchars($result['detail'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <form method="post" enctype="multipart/form-data" action="<?= htmlspecialchars(
        strtok((string) $_SERVER['REQUEST_URI'], '?') . ($configuredToken !== '' ? '?token=' . rawurlencode($requestedToken) : ''),
        ENT_QUOTES,
        'UTF-8'
    ) ?>">
        <label class="form-label" for="image">Test the exact browser-to-PHP upload move</label>
        <input class="form-control mb-3" id="image" name="image" type="file" accept="image/*" required>
        <button class="btn btn-primary" type="submit">Run real upload test</button>
    </form>
</main>
</body>
</html>
