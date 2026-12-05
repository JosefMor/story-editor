<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/RemoteImageImporter.php';
require_once __DIR__ . '/../src/ApiResponse.php';

ApiResponse::run(static function (): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ApiResponse::send(405, ['error' => 'Only POST is supported.']);
        return;
    }

    $appConfig = require __DIR__ . '/../config/app.php';
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input) || !isset($input['url']) || !is_string($input['url'])) {
        ApiResponse::send(422, ['error' => 'A string "url" field is required.']);
        return;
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
        ApiResponse::send(422, ['error' => $exception->getMessage()]);
        return;
    }

    ApiResponse::send(200, ['url' => $url]);
});
