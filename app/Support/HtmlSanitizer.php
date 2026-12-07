<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * @var array<int, string>
     */
    protected const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sup', 'sub',
        'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'img', 'div', 'span', 'blockquote', 'pre', 'code',
    ];

    /**
     * @var array<string, array<int, string>>
     */
    protected const ALLOWED_ATTRIBUTES = [
        'img' => ['src', 'alt', 'width', 'height', 'class'],
        'td' => ['colspan', 'rowspan', 'class'],
        'th' => ['colspan', 'rowspan', 'class'],
        'table' => ['class'],
        'div' => ['class'],
        'span' => ['class'],
        'p' => ['class'],
    ];

    public static function clean(?string $input): string
    {
        $raw = trim((string) $input);
        if ($raw === '') {
            return '';
        }

        // Convert plain-text input (without recognized HTML tags) into clean <br> HTML
        if (! preg_match('/<\/?(p|br|strong|b|em|i|u|s|sup|sub|ul|ol|li|table|thead|tbody|tr|th|td|img|div|span|blockquote|pre|code)\b[^>]*>/i', $raw)) {
            $raw = nl2br(e($raw), false);
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="__root">'.$raw.'</div></body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__root');
        if (! $root instanceof DOMElement) {
            return e(strip_tags($raw));
        }

        self::sanitizeNode($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    protected static function sanitizeNode(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button', 'svg'], true)) {
                $node->removeChild($child);

                continue;
            }

            self::sanitizeNode($child);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            $allowedAttrs = self::ALLOWED_ATTRIBUTES[$tag] ?? [];
            $attrNames = [];
            foreach ($child->attributes as $attr) {
                $attrNames[] = $attr->name;
            }

            foreach ($attrNames as $attrName) {
                $lowerAttr = strtolower($attrName);
                if (! in_array($lowerAttr, $allowedAttrs, true)) {
                    $child->removeAttribute($attrName);

                    continue;
                }

                if ($lowerAttr === 'src') {
                    $src = trim($child->getAttribute($attrName));
                    $isSafeSrc = str_starts_with($src, '/storage/')
                        || str_starts_with($src, 'http://')
                        || str_starts_with($src, 'https://');

                    if (! $isSafeSrc) {
                        $child->removeAttribute($attrName);
                    }
                }
            }
        }
    }
}
