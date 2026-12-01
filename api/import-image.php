<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/RemoteImageImporter.php';

$appConfig = require __DIR__ . '/../config/app.php';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Only POST is supported.']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['url']) || !is_string($input['url'])) {
    http_response_code(422);
    echo json_encode(['error' => 'A string "url" field is required.']);
    exit;
}

try {
    $config = require __DIR__ . '/../config/image-import.php';
    $url = RemoteImageImporter::importUrl(
        $input['url'],
        $config,
        $appConfig['uploads_dir'],
        $appConfig['uploads_reference']
    );
} catch (InvalidArgumentException | RuntimeException $exception) {
    http_response_code(422);
    echo json_encode(['error' => $exception->getMessage()]);
    exit;
}

echo json_encode(['url' => $url]);
