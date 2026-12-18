<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

class HtmlSanitizer
{
    private const ALLOWED_TAGS = '<p><br><strong><b><em><i><u><code><ul><ol><li><h2><h3><h4><blockquote><a><table><thead><tbody><tr><th><td><hr><img><figure><figcaption>';

    /**
     * Common abbreviations whose trailing period must NOT trigger a paragraph/sentence split.
     */
    private const ABBREVIATIONS = [
        'ksh', 'kes', 'sh', 'no', 'nos', 'reg', 'approx', 'mr', 'mrs', 'ms', 'dr', 'prof',
        'eng', 'hon', 'st', 'rd', 'ave', 'ltd', 'co', 'inc', 'corp', 'plc', 'e.g', 'i.e',
        'etc', 'vs', 'km', 'cc', 'yr', 'yrs', 'mo', 'mos', 'tel', 'ext', 'ref', 'vol',
        'jan', 'feb', 'mar', 'apr', 'jun', 'jul', 'aug', 'sep', 'sept', 'oct', 'nov', 'dec',
    ];

    /**
     * Common section labels inside unformatted project or service descriptions.
     */
    private const INLINE_SECTION_LABELS = 'Project Overview|Project Highlights|Key Features|Features Include|Features|Scope|Deliverables|Requirements|Technical Requirements|Specifications|Specs|Architecture|Integrations|Security|Hosting|Migration|Support|Timeline|Milestones|Budget|Payment Options|Location|Contact Details|Contact|Price|Note|Disclaimer';

    /**
     * Sanitize rich text HTML input to prevent XSS attacks.
     */
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Remove script, style, iframe, object, embed, form tags and their contents
        $clean = preg_replace('#<(script|style|iframe|object|embed|form)[^>]*>.*?</\1>#is', '', $html) ?? '';

        // Strip disallowed HTML tags
        $clean = strip_tags($clean, self::ALLOWED_TAGS);

        // Strip inline event handlers (onclick, onerror, onload, etc.)
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;

        // Disallow javascript:, vbscript:, data: URIs in href attributes
        $clean = preg_replace('/href\s*=\s*(["\'])\s*(?:javascript|vbscript|data):[^"\']*\1/i', 'href="#"', $clean) ?? $clean;

        // Inline content images (TinyMCE "image" plugin, hand-authored HTML): keep only safe
        // http(s)/root-relative sources, normalise plain relative paths to root-relative so they
        // resolve on nested pages (e.g. /blog/{slug}), and drop images with no src or a
        // javascript:/data:/file: style scheme entirely (never a blank box).
        $clean = preg_replace_callback(
            '#<img\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>#i',
            static function (array $m): string {
                $tag = $m[0];
                if (preg_match('/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $sm) !== 1) {
                    return '';
                }
                $raw = $sm[1] ?? ($sm[2] ?? ($sm[3] ?? ''));
                $src = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($src === '') {
                    return '';
                }
                // Absolute (http/https/protocol-relative) or already root-relative → keep as-is.
                if (preg_match('#^(?:https?:)?//#i', $src) === 1 || str_starts_with($src, '/')) {
                    return $tag;
                }
                // Any explicit scheme we did not allow above (javascript:, data:, file:, …) → drop.
                if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $src) === 1) {
                    return '';
                }
                // Plain relative path (images/x.jpg) → root-relative (/images/x.jpg).
                $root = '/'.ltrim(str_replace('../', '', $src), '/');
                $safe = htmlspecialchars($root, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $rebuilt = preg_replace('/\bsrc\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', 'src="'.$safe.'"', $tag, 1);

                return $rebuilt ?? '';
            },
            $clean
        ) ?? $clean;

        return trim($clean);
    }

    /**
     * Sanitize AND automatically organize project and service descriptions into clean, readable
     * HTML paragraphs, bullet lists, and subheadings whenever the input is unformatted
     * plain text, newline-separated WhatsApp/paste copy, or a single giant wall-of-text `<p>`.
     * Preserves already well-formatted rich HTML (headings, lists, links, bold/italic).
     */
    public static function formatDescription(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Strip dangerous tags + contents BEFORE normalizing structural containers
        $pre = preg_replace('#<(script|style|iframe|object|embed|form)[^>]*>.*?</\1>#is', '', $html) ?? '';

        // Preserve paragraph breaks from pasted <div>, <section>, <article>, <h1>/<h2>/<h5>/<h6>
        $pre = preg_replace('#<h[1256][^>]*>(.*?)</h[1256]>#is', "\n<h4>$1</h4>\n", $pre) ?? $pre;
        $pre = preg_replace('#</?(?:div|section|article|header|footer)[^>]*>#i', "\n", $pre) ?? $pre;

        $clean = self::clean($pre);
        if ($clean === '') {
            return '';
        }

        $clean = str_replace(["\r\n", "\r"], "\n", $clean);

        $hasBlocks = preg_match('/<(?:p|ul|ol|li|h3|h4|blockquote)\b/i', $clean) === 1;

        if (! $hasBlocks) {
            // Replace <br> variants with newlines and organize into paragraphs/lists/headings
            $text = preg_replace('/<br\s*\/?>/i', "\n", $clean) ?? $clean;
            $formatted = self::formatLinesToBlocks($text);

            return self::clean($formatted);
        }

        // Rich HTML path: normalize double <br><br> inside paragraphs into separate <p> elements
        $clean = preg_replace('/(?:<br\s*\/?>[ \t]*\n?[ \t]*){2,}/i', "</p>\n<p>", $clean) ?? $clean;

        // Re-format any individual <p> that is empty, contains newline/bullet text, or is a long wall of text
        $clean = preg_replace_callback('#<p\b[^>]*>(.*?)</p>#is', static function (array $m): string {
            $inner = trim($m[1]);
            $plainCheck = trim(html_entity_decode(strip_tags(str_replace(['&nbsp;', '&#160;'], ' ', $inner)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($plainCheck === '') {
                return '';
            }

            $hasInlineTags = preg_match('/<(?!br\s*\/?>)[a-z][^>]*>/i', $inner) === 1;

            if (! $hasInlineTags) {
                $asLines = preg_replace('/<br\s*\/?>/i', "\n", $inner) ?? $inner;
                $hasMultipleLines = str_contains(trim($asLines), "\n");
                $hasInlineBullets = self::hasInlineBulletDelimiters($plainCheck);

                if ($hasMultipleLines || $hasInlineBullets || mb_strlen($plainCheck) >= 240) {
                    return self::formatLinesToBlocks($asLines);
                }

                return '<p>'.trim(preg_replace('/[ \t]+/', ' ', $inner) ?? $inner).'</p>';
            }

            // Even with inline formatting (<strong>, <em>, <a>), split huge unformatted single paragraphs at safe top-level sentence boundaries
            if (mb_strlen($plainCheck) >= 380) {
                return self::splitLongInlineHtmlParagraph($inner);
            }

            return '<p>'.$inner.'</p>';
        }, $clean) ?? $clean;

        // Remove any dangling empty <p></p> tags created by normalization
        $clean = preg_replace('~<p\b[^>]*>(?:\s|&nbsp;|&#160;|<br\s*/?>)*</p>~i', '', $clean) ?? $clean;

        // Ensure readable newline separation between sibling block tags (also helps strip_tags() keep word spacing)
        $clean = preg_replace('#(</(?:p|ul|ol|h3|h4|blockquote)>)\s*(<(?:p|ul|ol|h3|h4|blockquote)\b)#i', "$1\n$2", $clean) ?? $clean;

        return self::clean(trim($clean));
    }

    /**
     * Convert newline-separated text (preserving safe inline tags already vetted by clean())
     * into structured HTML blocks (`<p>`, `<ul>`, `<ol>`, `<h4>`).
     */
    private static function formatLinesToBlocks(string $text): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $blocks = [];
        $listType = null; // 'ul' | 'ol' | null
        $listItems = [];

        $flushList = static function () use (&$blocks, &$listType, &$listItems): void {
            if ($listType !== null && $listItems !== []) {
                $itemsHtml = implode('', array_map(static fn (string $li): string => '<li>'.$li.'</li>', $listItems));
                $blocks[] = "<{$listType}>{$itemsHtml}</{$listType}>";
            }
            $listType = null;
            $listItems = [];
        };

        foreach ($lines as $rawLine) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $rawLine) ?? $rawLine);
            $plainLine = trim(html_entity_decode(strip_tags(str_replace(['&nbsp;', '&#160;'], ' ', $line)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if ($plainLine === '') {
                $flushList();

                continue;
            }

            // Unordered bullet line (- , * , • , ✓ , ✅ , -> , ▪ , ▸ , etc.)
            if (preg_match('/^(?:[-*•●◦▪▫▸►✓✔✅☑🔹🔸⭐★➢➤➔→➡]+|->)\s+(.+)$/u', $line, $bm)) {
                if ($listType !== 'ul') {
                    $flushList();
                    $listType = 'ul';
                }
                $listItems[] = trim($bm[1]);

                continue;
            }

            // Numbered list line (1. , 2) ) — avoid mistaking "2018. Clean car" years for numbered lists
            if (preg_match('/^([1-9]\d?)[\.\)]\s+(.+)$/u', $line, $om)) {
                if ($listType !== 'ol') {
                    $flushList();
                    $listType = 'ol';
                }
                $listItems[] = trim($om[2]);

                continue;
            }

            $flushList();

            // Short section subheading ending in ":" (e.g. "Key Features:", "Location & Viewing:")
            if (mb_strlen($plainLine) <= 65 && str_ends_with($plainLine, ':') && ! preg_match('/[.!?]./', $plainLine)) {
                $blocks[] = '<h4>'.rtrim($line, " \t").'</h4>';

                continue;
            }

            // Short ALL-CAPS heading with at least 2 words and 6..55 chars (e.g. "PROJECT HIGHLIGHTS", "TECHNICAL REQUIREMENTS")
            if (
                mb_strlen($plainLine) >= 6
                && mb_strlen($plainLine) <= 55
                && str_contains($plainLine, ' ')
                && preg_match('/^[A-Z0-9\s&\/\-]+$/', $plainLine) === 1
                && preg_match('/[A-Z]{2,}/', $plainLine) === 1
                && ! preg_match('/\b(KES|KSH|USD|KM|CC|WD|4WD|AWD)\s*\d/i', $plainLine)
            ) {
                $blocks[] = '<h4>'.mb_convert_case(mb_strtolower($plainLine, 'UTF-8'), MB_CASE_TITLE, 'UTF-8').'</h4>';

                continue;
            }

            // Inline bullet-separated feature strip (e.g. "Features: Sunroof • Leather seats • Reverse camera • Alloy rims")
            if (self::hasInlineBulletDelimiters($plainLine)) {
                foreach (self::expandInlineBulletLine($line) as $b) {
                    $blocks[] = $b;
                }

                continue;
            }

            // Split long unformatted walls of text into crisp 2-3 sentence paragraphs
            if (mb_strlen($plainLine) >= 240) {
                foreach (self::splitLongTextIntoBlocks($line) as $chunkBlock) {
                    $blocks[] = $chunkBlock;
                }

                continue;
            }

            $blocks[] = '<p>'.$line.'</p>';
        }

        $flushList();

        return implode("\n", $blocks);
    }

    private static function hasInlineBulletDelimiters(string $plain): bool
    {
        return (preg_match_all('/(?:\s+[•●▪▸►|]\s+|\s*[✓✔✅]\s+)/u', $plain) ?: 0) >= 2;
    }

    /**
     * @return array<int,string>
     */
    private static function expandInlineBulletLine(string $line): array
    {
        $out = [];
        $working = $line;

        // Extract optional short label prefix before the inline list (e.g. "Key Features: ...")
        if (preg_match('/^([^:•●|✓✔✅]{3,45}:)\s*(.+)$/u', $working, $pm)) {
            $out[] = '<h4>'.trim($pm[1]).'</h4>';
            $working = trim($pm[2]);
        }

        $parts = preg_split('/(?:\s+[•●▪▸►|]\s+|\s*[✓✔✅]\s+)/u', $working) ?: [];
        $items = array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));

        if (count($items) >= 3) {
            $li = implode('', array_map(static fn (string $item): string => '<li>'.$item.'</li>', $items));
            $out[] = "<ul>{$li}</ul>";

            return $out;
        }

        return ['<p>'.$line.'</p>'];
    }

    /**
     * Split a long single-line wall of text into well-balanced paragraphs (and headings where
     * explicit inline labels like `Key Features:` or `Location:` appear after a sentence).
     *
     * @return array<int,string>
     */
    private static function splitLongTextIntoBlocks(string $text): array
    {
        // Break before known section labels appearing after sentence-ending punctuation
        $segmented = preg_replace(
            '/(?<=[.!?])\s+(?=(?:'.self::INLINE_SECTION_LABELS.')\s*:)/i',
            "\n",
            $text
        ) ?? $text;

        $segments = array_values(array_filter(array_map('trim', explode("\n", $segmented)), static fn (string $s): bool => $s !== ''));
        $blocks = [];

        foreach ($segments as $seg) {
            // Pull out leading inline section label if the segment starts with e.g. "Key Features: ..."
            if (preg_match('/^((?:'.self::INLINE_SECTION_LABELS.')\s*:)\s+(.+)$/i', $seg, $lm)) {
                $label = trim($lm[1]);
                $rest = trim($lm[2]);
                if (mb_strlen($rest) >= 40) {
                    $blocks[] = '<h4>'.$label.'</h4>';
                    if (self::hasInlineBulletDelimiters(strip_tags($rest))) {
                        foreach (self::expandInlineBulletLine($rest) as $b) {
                            $blocks[] = $b;
                        }

                        continue;
                    }
                    $seg = $rest;
                }
            }

            foreach (self::groupSentencesIntoParagraphs($seg) as $para) {
                $blocks[] = '<p>'.$para.'</p>';
            }
        }

        return $blocks;
    }

    /**
     * Group a long run of sentences into balanced, easy-to-scan paragraphs (2-3 sentences each).
     *
     * @return array<int,string>
     */
    private static function groupSentencesIntoParagraphs(string $text): array
    {
        $sentences = self::splitSentences($text);

        // Fallback for giant run-on text without periods that uses semicolons
        if (count($sentences) <= 1 && mb_strlen(strip_tags($text)) >= 280 && substr_count($text, ';') >= 2) {
            $clauses = array_values(array_filter(array_map('trim', explode(';', $text)), static fn (string $c): bool => $c !== ''));
            if (count($clauses) >= 3) {
                $grouped = [];
                foreach (array_chunk($clauses, 2) as $chunk) {
                    $joined = implode('; ', $chunk);
                    if (! preg_match('/[.!?]$/', $joined)) {
                        $joined .= '.';
                    }
                    $grouped[] = $joined;
                }

                return $grouped;
            }
        }

        if (count($sentences) <= 2) {
            return [$text];
        }

        $paragraphs = [];
        $current = [];
        $currentLen = 0;
        $total = count($sentences);

        foreach ($sentences as $idx => $sentence) {
            $sLen = mb_strlen(strip_tags($sentence));
            $current[] = $sentence;
            $currentLen += $sLen + 1;

            $remaining = $total - ($idx + 1);
            $count = count($current);

            $shouldBreak = ($count >= 3)
                || ($count >= 2 && $currentLen >= 180)
                || ($count === 1 && $currentLen >= 260);

            // Avoid leaving a tiny single-sentence orphan at the end when the current group is modest
            if ($shouldBreak && $remaining === 1 && $count <= 2 && $currentLen < 210) {
                $shouldBreak = false;
            }

            if ($shouldBreak && $remaining > 0) {
                $paragraphs[] = implode(' ', $current);
                $current = [];
                $currentLen = 0;
            }
        }

        if ($current !== []) {
            $paragraphs[] = implode(' ', $current);
        }

        return $paragraphs;
    }

    /**
     * Split text into sentences without breaking abbreviations (`Ksh.`, `Approx.`, `Mr.`, `e.g.`)
     * or decimal numbers (`2.8L`, `1.5`).
     *
     * @return array<int,string>
     */
    private static function splitSentences(string $text): array
    {
        $placeholder = "\x1F";
        $abbrPattern = implode('|', array_map(static fn (string $a): string => preg_quote($a, '/'), self::ABBREVIATIONS));

        // Protect known abbreviations
        $masked = preg_replace('/\b('.$abbrPattern.')\./iu', '$1'.$placeholder, $text) ?? $text;
        // Protect decimal numbers (e.g. 2.8, 3.5M)
        $masked = preg_replace('/(\d)\.(\d)/', '$1'.$placeholder.'$2', $masked) ?? $masked;
        // Protect single-letter initials (e.g. J. K. Motors)
        $masked = preg_replace('/\b([A-Z])\.(?=\s+[A-Z]\b)/', '$1'.$placeholder, $masked) ?? $masked;

        // Use capturing group instead of variable-length lookbehind for full PCRE/PCRE2 compatibility
        $delim = "\x1D";
        $splitReady = preg_replace('/([.!?]["\'”’)]?)\s+(?=(?:["\'“‘(])?[A-Z0-9\p{Lu}])/u', '$1'.$delim, trim($masked)) ?? trim($masked);
        $parts = explode($delim, $splitReady);

        return array_values(array_filter(
            array_map(static fn (string $s): string => trim(str_replace($placeholder, '.', $s)), $parts),
            static fn (string $s): bool => $s !== ''
        ));
    }

    /**
     * Safely split a single giant `<p>` containing inline HTML (`<strong>`, `<em>`, `<a>`)
     * only at sentence boundaries where inline tag depth is 0 so markup stays strictly valid.
     */
    private static function splitLongInlineHtmlParagraph(string $innerHtml): string
    {
        $tokens = preg_split('/(<[^>]+>)/', $innerHtml, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (! is_array($tokens)) {
            return '<p>'.$innerHtml.'</p>';
        }

        $depth = 0;
        $marker = "\x1E";
        $marked = '';
        $abbrPattern = implode('|', array_map(static fn (string $a): string => preg_quote($a, '/'), self::ABBREVIATIONS));

        foreach ($tokens as $tok) {
            if (str_starts_with($tok, '<')) {
                if (preg_match('/^<\/[a-z]/i', $tok)) {
                    $depth = max(0, $depth - 1);
                } elseif (! preg_match('/^<(?:br|hr|img)\b|\/>$/i', $tok)) {
                    $depth++;
                }
                $marked .= $tok;

                continue;
            }

            if ($depth === 0) {
                $safe = preg_replace('/\b('.$abbrPattern.')\./iu', "$1\x1F", $tok) ?? $tok;
                $safe = preg_replace('/(\d)\.(\d)/', "$1\x1F$2", $safe) ?? $safe;
                $safe = preg_replace('/([.!?]["\'”’)]?)\s+(?=(?:["\'“‘(])?[A-Z0-9\p{Lu}])/u', '$1'.$marker, $safe) ?? $safe;
                $marked .= str_replace("\x1F", '.', $safe);
            } else {
                $marked .= $tok;
            }
        }

        $pieces = array_values(array_filter(array_map('trim', explode($marker, $marked)), static fn (string $s): bool => $s !== ''));
        if (count($pieces) <= 2) {
            return '<p>'.$innerHtml.'</p>';
        }

        $paragraphs = [];
        $cur = [];
        $curLen = 0;
        $total = count($pieces);
        foreach ($pieces as $i => $piece) {
            $cur[] = $piece;
            $curLen += mb_strlen(strip_tags($piece)) + 1;
            $rem = $total - ($i + 1);
            $cnt = count($cur);
            if ($rem > 0 && (($cnt >= 3) || ($cnt >= 2 && $curLen >= 190))) {
                $paragraphs[] = '<p>'.implode(' ', $cur).'</p>';
                $cur = [];
                $curLen = 0;
            }
        }
        if ($cur !== []) {
            $paragraphs[] = '<p>'.implode(' ', $cur).'</p>';
        }

        return implode("\n", $paragraphs);
    }

    /**
     * Sanitize plain text user inputs.
     */
    public static function plain(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        return trim(strip_tags($text));
    }
}
