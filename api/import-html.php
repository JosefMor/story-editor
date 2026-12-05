<?php

declare(strict_types=1);

require __DIR__ . '/../src/ApiResponse.php';

ApiResponse::run(static function (): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ApiResponse::send(405, ['error' => 'Only POST is supported.']);
        return;
    }
    $input = json_decode((string) file_get_contents('php://input'), true);
    $url = is_array($input) && is_string($input['url'] ?? null) ? trim($input['url']) : '';
    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (
        $host !== 'docs.google.com'
        || !preg_match('#\A/document/d/([A-Za-z0-9_-]+)(?:/|$)#', (string) ($parts['path'] ?? ''), $matches)
    ) {
        ApiResponse::send(422, ['error' => 'Enter a Google Docs document URL.']);
        return;
    }
    $exportUrl = 'https://docs.google.com/document/d/' . $matches[1] . '/export?format=html';
    $curl = curl_init($exportUrl);
    if ($curl === false) {
        throw new RuntimeException('Cannot initialize Google Docs request.');
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'StoryEditorGoogleDocsImporter/1.0',
    ]);
    $html = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (!is_string($html) || $status < 200 || $status >= 300) {
        ApiResponse::send(422, [
            'error' => 'The Google document is not publicly accessible. Publish it or download the HTML and use file import.',
        ]);
        return;
    }
    if (strlen($html) > 10_000_000) {
        ApiResponse::send(413, ['error' => 'Imported HTML exceeds 10 MB.']);
        return;
    }
    ApiResponse::send(200, ['html' => $html]);
});
