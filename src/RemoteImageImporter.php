<?php

declare(strict_types=1);

require_once __DIR__ . '/ImageValidator.php';

final class RemoteImageImporter
{
    /**
     * @param array{excluded_domains: array<int, string>, max_file_bytes: int, max_images: int, timeout_seconds: int} $config
     */
    public static function import(
        string $html,
        array $config,
        string $uploadDirectory,
        string $uploadReference = 'uploads/'
    ): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8" ?><div id="image-import-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $images = iterator_to_array($document->getElementsByTagName('img'));
        if (count($images) > $config['max_images']) {
            throw new InvalidArgumentException("Only {$config['max_images']} images can be imported at once.");
        }
        $excludedDomains = array_map(
            static fn (string $domain): string => strtolower(trim($domain, '.')),
            $config['excluded_domains']
        );

        foreach ($images as $image) {
            $url = trim($image->getAttribute('src'));
            if (str_starts_with(strtolower($url), 'data:image/')) {
                $localUrl = self::importDataUrl(
                    $url,
                    $uploadDirectory,
                    $uploadReference,
                    $config['max_file_bytes']
                );
                $image->setAttribute('src', $localUrl);
                continue;
            }
            if (!self::isRemoteUrl($url) || self::isExcludedDomain($url, $excludedDomains)) {
                continue;
            }
            $localUrl = self::download(
                $url,
                $uploadDirectory,
                $uploadReference,
                $config['max_file_bytes'],
                $config['timeout_seconds']
            );
            $image->setAttribute('src', $localUrl);
        }

        $root = $document->getElementById('image-import-root');
        if (!$root instanceof DOMElement) {
            throw new RuntimeException('Invalid image import container.');
        }
        $output = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $output .= $document->saveHTML($child);
        }
        return trim($output);
    }

    private static function importDataUrl(
        string $url,
        string $uploadDirectory,
        string $uploadReference,
        int $maxBytes
    ): string {
        if (preg_match(
            '#\Adata:image/(?:jpeg|png|webp|gif|svg\+xml);base64,([A-Za-z0-9+/=]+)\z#i',
            $url,
            $matches
        ) !== 1) {
            throw new InvalidArgumentException('Invalid embedded image data.');
        }
        $data = base64_decode($matches[1], true);
        if ($data === false || strlen($data) > $maxBytes) {
            throw new InvalidArgumentException('Embedded image is invalid or exceeds the configured size limit.');
        }
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0777, true) && !is_dir($uploadDirectory)) {
            throw new RuntimeException('Cannot create upload directory.');
        }
        $temporaryFile = tempnam($uploadDirectory, '.story-image-');
        if ($temporaryFile === false || file_put_contents($temporaryFile, $data) === false) {
            throw new RuntimeException('Cannot create embedded image file.');
        }
        try {
            $image = ImageValidator::validate($temporaryFile);
            $filename = bin2hex(random_bytes(16)) . '.' . $image['extension'];
            if (!rename($temporaryFile, $uploadDirectory . '/' . $filename)) {
                throw new RuntimeException('Cannot finalize embedded image.');
            }
            return $uploadReference . $filename;
        } finally {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    /**
     * @param array{excluded_domains: array<int, string>, max_file_bytes: int, max_images: int, timeout_seconds: int} $config
     */
    public static function importUrl(
        string $url,
        array $config,
        string $uploadDirectory,
        string $uploadReference = 'uploads/'
    ): string
    {
        $url = trim($url);
        if (!self::isRemoteUrl($url)) {
            throw new InvalidArgumentException('Only remote HTTP(S) image URLs can be imported.');
        }
        $excludedDomains = array_map(
            static fn (string $domain): string => strtolower(trim($domain, '.')),
            $config['excluded_domains']
        );
        if (self::isExcludedDomain($url, $excludedDomains)) {
            return $url;
        }
        return self::download(
            $url,
            $uploadDirectory,
            $uploadReference,
            $config['max_file_bytes'],
            $config['timeout_seconds']
        );
    }

    private static function download(
        string $url,
        string $uploadDirectory,
        string $uploadReference,
        int $maxBytes,
        int $timeout
    ): string {
        self::assertSafeRemoteHost($url);
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0777, true) && !is_dir($uploadDirectory)) {
            throw new RuntimeException('Cannot create upload directory.');
        }

        // Keep validation and finalization on the destination filesystem.
        // rename() from the system temporary directory can be denied by filesystem
        // policy even when the PHP process can create files in the upload directory.
        $temporaryFile = tempnam($uploadDirectory, '.story-image-');
        if ($temporaryFile === false) {
            throw new RuntimeException(sprintf(
                'Cannot create temporary image file in upload directory "%s" (writable=%s).',
                $uploadDirectory,
                is_writable($uploadDirectory) ? 'yes' : 'no'
            ));
        }

        try {
            $stream = fopen($temporaryFile, 'wb');
            $curl = curl_init($url);
            if ($stream === false || $curl === false) {
                throw new RuntimeException('Cannot initialize image download.');
            }
            curl_setopt_array($curl, [
                CURLOPT_FILE => $stream,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_USERAGENT => 'StoryEditorImageImporter/1.0',
                CURLOPT_MAXFILESIZE => $maxBytes,
                CURLOPT_HTTPHEADER => ['Accept: image/jpeg,image/png,image/webp,image/gif,image/svg+xml'],
            ]);
            $success = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error = curl_error($curl);
            fclose($stream);

            if (!$success) {
                throw new RuntimeException("Cannot download remote image: {$error}");
            }
            if ($status < 200 || $status >= 300) {
                throw new RuntimeException("Remote image returned HTTP {$status}.");
            }
            if (filesize($temporaryFile) > $maxBytes) {
                throw new RuntimeException('Remote image exceeds the configured size limit.');
            }

            try {
                $image = ImageValidator::validate($temporaryFile);
            } catch (InvalidArgumentException $exception) {
                $type = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryFile) ?: 'application/octet-stream';
                throw new RuntimeException(
                    "{$exception->getMessage()} Remote type: '{$type}', URL: '{$url}', temporary path: '{$temporaryFile}'."
                );
            }

            $filename = bin2hex(random_bytes(16)) . '.' . $image['extension'];
            $destination = $uploadDirectory . '/' . $filename;
            if (!rename($temporaryFile, $destination)) {
                $error = error_get_last();
                throw new RuntimeException(sprintf(
                    'Cannot finalize imported image from "%s" to "%s" (directory writable=%s): %s',
                    $temporaryFile,
                    $destination,
                    is_writable($uploadDirectory) ? 'yes' : 'no',
                    $error['message'] ?? 'unknown filesystem error'
                ));
            }
            return $uploadReference . $filename;
        } finally {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
    }

    private static function isRemoteUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }

    /**
     * @param array<int, string> $excludedDomains
     */
    private static function isExcludedDomain(string $url, array $excludedDomains): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach ($excludedDomains as $domain) {
            if ($domain !== '' && ($host === $domain || str_ends_with($host, '.' . $domain))) {
                return true;
            }
        }
        return false;
    }

    private static function assertSafeRemoteHost(string $url): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (!is_string($host) || $host === '' || !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Remote image URL is invalid.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('Private or reserved remote image hosts are not allowed.');
            }
            return;
        }

        $addresses = array_merge(
            array_column(dns_get_record($host, DNS_A) ?: [], 'ip'),
            array_column(dns_get_record($host, DNS_AAAA) ?: [], 'ipv6')
        );
        if ($addresses === []) {
            throw new RuntimeException('Remote image host cannot be resolved.');
        }
        foreach ($addresses as $address) {
            if (filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) === false) {
                throw new RuntimeException('Private or reserved remote image hosts are not allowed.');
            }
        }
    }
}
