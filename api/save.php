<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/HtmlSanitizer.php';
require_once __DIR__ . '/../src/RemoteImageImporter.php';
require_once __DIR__ . '/../src/StoryRepository.php';
require_once __DIR__ . '/../src/ApiResponse.php';

ApiResponse::run(static function (): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ApiResponse::send(405, ['error' => 'Only POST is supported.']);
        return;
    }

    $appConfig = require __DIR__ . '/../config/app.php';
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input) || !isset($input['html']) || !is_string($input['html'])) {
        ApiResponse::send(422, ['error' => 'A string "html" field is required.']);
        return;
    }
    if (strlen($input['html']) > 1_000_000) {
        ApiResponse::send(413, ['error' => 'HTML exceeds 1 MB.']);
        return;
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
        ApiResponse::send(422, ['error' => $exception->getMessage()]);
        return;
    }

    $savedTo = null;
    $fileName = trim((string) ($input['fileName'] ?? ''));
    if ($fileName !== '') {
        try {
            StoryRepository::save($fileName, $html);
            $savedTo = $fileName . '.html';
        } catch (InvalidArgumentException | RuntimeException $exception) {
            ApiResponse::send(422, ['error' => $exception->getMessage()]);
            return;
        }
    }

    ApiResponse::send(200, [
        'html' => $html,
        'savedBytes' => strlen($html),
        'savedTo' => $savedTo,
    ]);
});
