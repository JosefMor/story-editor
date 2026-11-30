<?php

declare(strict_types=1);

final class ImageValidator
{
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
    ];

    /**
     * @return array{mime: string, extension: string}
     */
    public static function validate(string $path): array
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        $isSvg = self::looksLikeSvg($path);
        if ($isSvg) {
            self::sanitizeSvg($path);
            $mime = 'image/svg+xml';
        }

        if (!isset(self::TYPES[$mime])) {
            throw new InvalidArgumentException(
                "Unsupported image type '{$mime}' for file '{$path}'."
            );
        }
        if ($mime !== 'image/svg+xml' && @getimagesize($path) === false) {
            throw new InvalidArgumentException(
                "Invalid {$mime} image data for file '{$path}'."
            );
        }

        return ['mime' => $mime, 'extension' => self::TYPES[$mime]];
    }

    private static function looksLikeSvg(string $path): bool
    {
        $start = strtolower((string) file_get_contents($path, false, null, 0, 512));
        return str_contains($start, '<svg');
    }

    private static function sanitizeSvg(string $path): void
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->load($path, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || strtolower($document->documentElement?->localName ?? '') !== 'svg') {
            throw new InvalidArgumentException("Invalid SVG image data for file '{$path}'.");
        }

        $forbiddenElements = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'audio', 'video'];
        foreach ($forbiddenElements as $name) {
            foreach (iterator_to_array($document->getElementsByTagName($name)) as $element) {
                $element->parentNode?->removeChild($element);
            }
        }
        foreach (iterator_to_array($document->getElementsByTagName('*')) as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $attributeName = strtolower($attribute->nodeName);
                $attributeValue = trim($attribute->nodeValue ?? '');
                if (
                    str_starts_with($attributeName, 'on')
                    || strtolower($attributeName) === 'style'
                    || (str_contains($attributeName, 'href') && !str_starts_with($attributeValue, '#'))
                ) {
                    $element->removeAttributeNode($attribute);
                }
            }
        }
        if (str_contains(strtolower((string) $document->saveXML()), '<!doctype')) {
            throw new InvalidArgumentException("SVG with a doctype is not allowed for file '{$path}'.");
        }
        if ($document->save($path) === false) {
            throw new RuntimeException("Sanitized SVG could not be written for file '{$path}'.");
        }
    }
}
