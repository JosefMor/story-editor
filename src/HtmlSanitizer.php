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

    public static function clean(string $html, string $uploadsUrl = '/uploads/'): string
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
        self::cleanNode($root, $uploadsUrl);
        $output = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $output .= $document->saveHTML($child);
        }
        return trim($output);
    }

    private static function cleanNode(DOMNode $node, string $uploadsUrl): void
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

            self::cleanNode($child, $uploadsUrl);
            if (in_array($tag, self::ALLOWED_ELEMENTS, true)) {
                self::cleanAttributes($child, $tag, $uploadsUrl);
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

    private static function cleanAttributes(DOMElement $element, string $tag, string $uploadsUrl): void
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
            if (self::isAllowedImageSource($source, $uploadsUrl)) {
                $allowed['src'] = $source;
                $allowed['alt'] = mb_substr(trim($element->getAttribute('alt')), 0, 500);
                $allowed['class'] = str_contains($element->getAttribute('class'), 'article-image-full')
                    ? 'article-image article-image-full'
                    : 'article-image';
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

    private static function isAllowedImageSource(string $url, string $uploadsUrl): bool
    {
        if (str_starts_with($url, $uploadsUrl)) {
            $filename = substr($url, strlen($uploadsUrl));
            return preg_match('/\A[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp|gif|svg)\z/iD', $filename) === 1;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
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
