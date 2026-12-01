<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/StoryRepository.php';

$appConfig = require __DIR__ . '/../config/app.php';
$url = static fn (string $path): string => $appConfig['base_path'] . '/' . ltrim($path, '/');
$stories = StoryRepository::names();

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Story repository</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($url('/bootstrap.min.css?v=5'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<main class="container py-4">
    <h1>Story repository</h1>
    <p>
        <a class="btn btn-primary" href="<?= htmlspecialchars($url('/pure-editor.php'), ENT_QUOTES, 'UTF-8') ?>">New document</a>
    </p>
    <h2 class="h4">Existing stories</h2>
    <?php if ($stories === []): ?>
        <p class="text-body-secondary">No saved stories yet.</p>
    <?php else: ?>
        <ul class="list-group">
            <?php foreach ($stories as $story): ?>
                <li class="list-group-item">
                    <a href="<?= htmlspecialchars($url('/pure-editor.php?file-name=' . rawurlencode($story)), ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($story, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>
</body>
</html>
