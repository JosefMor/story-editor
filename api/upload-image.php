<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/ImageValidator.php';

$appConfig = require __DIR__ . '/../config/app.php';

header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Only POST is supported.']);
    exit;
}
if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(422);
    echo json_encode(['error' => 'Select one valid image.']);
    exit;
}

$file = $_FILES['image'];
if ($file['size'] > 5 * 1024 * 1024) {
    http_response_code(413);
    echo json_encode(['error' => 'Image exceeds 5 MB.']);
    exit;
}

try {
    $image = ImageValidator::validate($file['tmp_name']);
} catch (InvalidArgumentException $exception) {
    $originalName = is_string($file['name'] ?? null) ? $file['name'] : 'unknown';
    http_response_code(415);
    echo json_encode([
        'error' => $exception->getMessage(),
        'type' => (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream',
        'path' => $file['tmp_name'],
        'originalName' => $originalName,
    ]);
    exit;
}

$folder = $appConfig['uploads_dir'];
if (!is_dir($folder) && !mkdir($folder, 0777, true) && !is_dir($folder)) {
    throw new RuntimeException('Cannot create upload directory.');
}
$filename = bin2hex(random_bytes(16)) . '.' . $image['extension'];
if (!move_uploaded_file($file['tmp_name'], $folder . '/' . $filename)) {
    throw new RuntimeException('Cannot store uploaded image.');
}

echo json_encode(['url' => $appConfig['uploads_reference'] . $filename, 'mime' => $image['mime']]);
