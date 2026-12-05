<?php

declare(strict_types=1);

final class HtmlSanitizer
{
    private const ALLOWED_ELEMENTS = [
        'p', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'strong', 'em', 'br', 'a', 'img', 'table', 'thead', 'tbody',
        'tr', 'th', 'td', 'div', 'figure', 'figcaption',
    ];
    private const REMOVED_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
        'template', 'noscript',
    ];

    /**
     * @param array<int, string> $localUploadUrls
     */
    public static function clean(string $html, array $localUploadUrls = ['/uploads/']): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->encoding = 'UTF-8';
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8" ?><div id="content-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('content-root');
        if (!$root instanceof DOMElement) {
            throw new RuntimeException('Invalid HTML container.');
        }
        self::cleanNode($root, $localUploadUrls);
        $output = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $output .= $document->saveHTML($child);
        }
        return trim($output);
    }

    /**
     * @param array<int, string> $localUploadUrls
     */
    private static function cleanNode(DOMNode $node, array $localUploadUrls): void
    {
        $children = iterator_to_array($node->childNodes);
        foreach ($children as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::REMOVED_WITH_CONTENT, true)) {
                $child->parentNode?->removeChild($child);
                continue;
            }
            if ($tag === 'b') {
                $child = self::renameElement($child, 'strong');
                $tag = 'strong';
            } elseif ($tag === 'i') {
                $child = self::renameElement($child, 'em');
                $tag = 'em';
            } elseif ($tag === 'h1') {
                $child = self::renameElement($child, 'h2');
                $tag = 'h2';
            } elseif (in_array($tag, ['h4', 'h5', 'h6'], true)) {
                $child = self::renameElement($child, 'h3');
                $tag = 'h3';
            }

            self::cleanNode($child, $localUploadUrls);
            if (in_array($tag, self::ALLOWED_ELEMENTS, true)) {
                self::cleanAttributes($child, $tag, $localUploadUrls);
                if ($tag === 'p' && trim($child->textContent) === '' && $child->getElementsByTagName('img')->length === 0) {
                    $child->parentNode?->removeChild($child);
                }
                continue;
            }

            while ($child->firstChild !== null) {
                $child->parentNode?->insertBefore($child->firstChild, $child);
            }
            $child->parentNode?->removeChild($child);
        }
    }

    /**
     * @param array<int, string> $localUploadUrls
     */
    private static function cleanAttributes(DOMElement $element, string $tag, array $localUploadUrls): void
    {
        $allowed = [];
        if ($tag === 'a') {
            $href = trim($element->getAttribute('href'));
            if (self::isAllowedUrl($href)) {
                $allowed['href'] = $href;
                $allowed['rel'] = 'noopener noreferrer nofollow';
            }
        } elseif ($tag === 'img') {
            $source = trim($element->getAttribute('src'));
            $normalizedSource = self::normalizeLocalImageSource($source, $localUploadUrls);
            if ($normalizedSource !== null) {
                $allowed['src'] = $normalizedSource;
                $allowed['alt'] = mb_substr(trim($element->getAttribute('alt')), 0, 500);
                $allowed['class'] = str_contains($element->getAttribute('class'), 'article-image-full')
                    ? 'article-image article-image-full'
                    : 'article-image';
            }
        } elseif ($tag === 'table') {
            $width = $element->getAttribute('data-width') === 'auto' ? 'auto' : 'full';
            $borders = $element->getAttribute('data-borders') !== 'false';
            $allowed['data-width'] = $width;
            $allowed['data-borders'] = $borders ? 'true' : 'false';
            $allowed['border'] = $borders ? '1' : '0';
            $allowed['class'] = implode(' ', array_filter([
                'story-table',
                'story-table-' . $width,
                $borders ? '' : 'story-table-borderless',
            ]));
            if ($width === 'full') {
                $allowed['width'] = '100%';
            }
        } elseif (in_array($tag, ['th', 'td'], true)) {
            $alignment = strtolower($element->getAttribute('data-align'));
            if ($alignment === '' && preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right)\s*(?:;|$)/i', $element->getAttribute('style'), $matches) === 1) {
                $alignment = strtolower($matches[1]);
            }
            if (in_array($alignment, ['left', 'center', 'right'], true)) {
                $allowed['data-align'] = $alignment;
                $allowed['style'] = 'text-align:' . $alignment;
            }
        } elseif ($tag === 'figure') {
            if ($element->hasAttribute('data-image-figure')) {
                $allowed['data-image-figure'] = '';
                $allowed['class'] = 'article-image-figure';
            }
        } elseif ($tag === 'div') {
            $columns = (int) $element->getAttribute('data-columns');
            if ($element->hasAttribute('data-image-gallery') && in_array($columns, [2, 3], true)) {
                $allowed['data-image-gallery'] = '';
                $allowed['data-columns'] = (string) $columns;
                $allowed['class'] = "image-gallery image-gallery-{$columns}";
            }
        }

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $element->removeAttributeNode($attribute);
        }
        foreach ($allowed as $name => $value) {
            $element->setAttribute($name, $value);
        }
        if ($tag === 'img' && !isset($allowed['src'])) {
            $element->parentNode?->removeChild($element);
        }
        if ($tag === 'div' && !isset($allowed['data-image-gallery'])) {
            while ($element->firstChild !== null) {
                $element->parentNode?->insertBefore($element->firstChild, $element);
            }
            $element->parentNode?->removeChild($element);
        }
        if ($tag === 'figure' && !isset($allowed['data-image-figure'])) {
            while ($element->firstChild !== null) {
                $element->parentNode?->insertBefore($element->firstChild, $element);
            }
            $element->parentNode?->removeChild($element);
        }
        if ($tag === 'a' && !isset($allowed['href'])) {
            while ($element->firstChild !== null) {
                $element->parentNode?->insertBefore($element->firstChild, $element);
            }
            $element->parentNode?->removeChild($element);
        }
    }

    private static function isAllowedUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return $scheme === '' || in_array($scheme, ['http', 'https', 'mailto'], true);
    }

    /**
     * @param array<int, string> $localUploadUrls
     */
    private static function normalizeLocalImageSource(string $url, array $localUploadUrls): ?string
    {
        $prefixes = array_unique(array_merge(['uploads/'], $localUploadUrls));
        foreach ($prefixes as $prefix) {
            if (!str_starts_with($url, $prefix)) {
                continue;
            }
            $filename = substr($url, strlen($prefix));
            if (preg_match('/\A[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp|gif|svg)\z/iD', $filename) === 1) {
                return 'uploads/' . $filename;
            }
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $url : null;
    }

    private static function renameElement(DOMElement $element, string $name): DOMElement
    {
        $replacement = $element->ownerDocument->createElement($name);
        while ($element->firstChild !== null) {
            $replacement->appendChild($element->firstChild);
        }
        $element->parentNode?->replaceChild($replacement, $element);
        return $replacement;
    }
}
