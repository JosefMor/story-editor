<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/HtmlSanitizer.php';
require_once __DIR__ . '/../src/RemoteImageImporter.php';
require_once __DIR__ . '/../src/StoryRepository.php';

$appConfig = require __DIR__ . '/../config/app.php';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Only POST is supported.']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['html']) || !is_string($input['html'])) {
    http_response_code(422);
    echo json_encode(['error' => 'A string "html" field is required.']);
    exit;
}
if (strlen($input['html']) > 1_000_000) {
    http_response_code(413);
    echo json_encode(['error' => 'HTML exceeds 1 MB.']);
    exit;
}

try {
    $imageConfig = require __DIR__ . '/../config/image-import.php';
    $html = RemoteImageImporter::import(
        $input['html'],
        $imageConfig,
        $appConfig['uploads_dir'],
        $appConfig['uploads_reference']
    );
    $html = HtmlSanitizer::clean($html, $appConfig['legacy_uploads_urls']);
} catch (InvalidArgumentException | RuntimeException $exception) {
    http_response_code(422);
    echo json_encode(['error' => $exception->getMessage()]);
    exit;
}
$savedTo = null;
$fileName = trim((string) ($input['fileName'] ?? ''));
if ($fileName !== '') {
    try {
        StoryRepository::save($fileName, $html);
        $savedTo = $fileName . '.html';
    } catch (InvalidArgumentException | RuntimeException $exception) {
        http_response_code(422);
        echo json_encode(['error' => $exception->getMessage()]);
        exit;
    }
}

echo json_encode([
    'html' => $html,
    'savedBytes' => strlen($html),
    'savedTo' => $savedTo,
]);
