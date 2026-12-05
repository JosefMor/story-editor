<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/ImageValidator.php';
require_once __DIR__ . '/../src/ApiResponse.php';

ApiResponse::run(static function (): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ApiResponse::send(405, ['error' => 'Only POST is supported.']);
        return;
    }
    if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        ApiResponse::send(422, ['error' => 'Select one valid image.']);
        return;
    }

    $appConfig = require __DIR__ . '/../config/app.php';
    $file = $_FILES['image'];
    if ($file['size'] > 5 * 1024 * 1024) {
        ApiResponse::send(413, ['error' => 'Image exceeds 5 MB.']);
        return;
    }

    try {
        $image = ImageValidator::validate($file['tmp_name']);
    } catch (InvalidArgumentException $exception) {
        ApiResponse::send(415, [
            'error' => $exception->getMessage(),
            'type' => (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream',
        ]);
        return;
    }

    $folder = $appConfig['uploads_dir'];
    if (!is_dir($folder) && !mkdir($folder, 0777, true) && !is_dir($folder)) {
        throw new RuntimeException('Cannot create upload directory.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $image['extension'];
    $destination = $folder . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = error_get_last();
        throw new RuntimeException(sprintf(
            'Cannot move uploaded image from "%s" to "%s" (upload_dir=%s, writable=%s): %s',
            $file['tmp_name'],
            $destination,
            $folder,
            is_writable($folder) ? 'yes' : 'no',
            $error['message'] ?? 'unknown filesystem error'
        ));
    }

    ApiResponse::send(200, [
        'url' => $appConfig['uploads_reference'] . $filename,
        'mime' => $image['mime'],
    ]);
});
