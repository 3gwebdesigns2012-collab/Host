<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use Throwable;

/** Small allow-list sanitizer for HTML authored in the public-page editor. */
final class HtmlSanitizer
{
    private const TAGS = ['p', 'br', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr', 'a', 'img'];
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'option', 'video', 'audio', 'template', 'noscript'];

    public static function clean(string $html): string
    {
        if (!class_exists(DOMDocument::class)) {
            // Fail closed: without a parser, preserve the author's words as text rather than trusting HTML.
            return nl2br(e(strip_tags($html)), false);
        }

        try {
            $document = new DOMDocument('1.0', 'UTF-8');
            $previous = libxml_use_internal_errors(true);
            $loaded = $document->loadHTML('<!doctype html><html><body><div id="public-page-root">'.$html.'</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if (!$loaded) { return nl2br(e(strip_tags($html)), false); }

            $root = $document->getElementById('public-page-root');
            if (!$root) { return nl2br(e(strip_tags($html)), false); }
            self::cleanChildren($root);
            $clean = '';
            foreach ($root->childNodes as $child) { $clean .= $document->saveHTML($child) ?: ''; }
            return $clean;
        } catch (Throwable) {
            return nl2br(e(strip_tags($html)), false);
        }
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        for ($node = $parent->firstChild; $node !== null;) {
            $next = $node->nextSibling;
            if ($node instanceof DOMElement) {
                $tag = strtolower($node->tagName);
                if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                    $parent->removeChild($node);
                    $node = $next;
                    continue;
                }
                self::cleanChildren($node);
                if (!in_array($tag, self::TAGS, true)) {
                    while ($node->firstChild) { $parent->insertBefore($node->firstChild, $node); }
                    $parent->removeChild($node);
                    $node = $next;
                    continue;
                }
                self::cleanAttributes($node, $tag);
            } elseif ($node->nodeType !== XML_TEXT_NODE) {
                $parent->removeChild($node);
            }
            $node = $next;
        }
    }

    private static function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = match ($tag) {
            'a' => ['href', 'title'],
            'img' => ['src', 'alt', 'title', 'width', 'height'],
            default => [],
        };
        for ($i = $element->attributes->length - 1; $i >= 0; $i--) {
            $attribute = $element->attributes->item($i);
            if (!$attribute) { continue; }
            $name = strtolower($attribute->name);
            if (!in_array($name, $allowed, true)) { $element->removeAttributeNode($attribute); continue; }
            if (in_array($name, ['href', 'src'], true) && !self::safeUrl($attribute->value, $name === 'href')) {
                $element->removeAttribute($name);
            }
            if (in_array($name, ['width', 'height'], true)) {
                $value = (string)$attribute->value;
                if (!preg_match('/^\d{1,4}$/', $value)) { $element->removeAttribute($name); }
            }
        }
        if ($tag === 'img' && !$element->hasAttribute('alt')) {
            // Keep authored article images accessible even when the editor omitted alternative text.
            $element->setAttribute('alt', 'Article image');
        }
        if ($tag === 'a' && strtolower((string)$element->getAttribute('target')) === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function safeUrl(string $value, bool $allowMailto): bool
    {
        $value = trim($value);
        if ($value === '') { return false; }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//')) {
            if ($allowMailto) { return true; }
            return preg_match('#^/storage/content-media/[0-9a-f-]{36}\\.(?:jpg|jpeg|png|webp)$#i', $value) === 1
                || preg_match('#^/og/cms/[a-z0-9]+(?:-[a-z0-9]+)*\\.svg$#', $value) === 1;
        }
        if (!$allowMailto || !filter_var($value, FILTER_VALIDATE_URL)) { return false; }
        $scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }
}
