<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

/**
 * Pure-PHP Code-39 SVG Barcode Generator (zero Node.js, zero GD/Imagick required).
 * Produces crisp vector barcodes usable directly in HTML pages and DomPDF documents.
 */
class BarcodeSvgGenerator
{
    /**
     * Standard ISO/IEC 16388 Code-39 character patterns (9 elements: bar/space alternating, n=narrow, w=wide).
     *
     * @var array<string, string>
     */
    private const PATTERNS = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];

    public static function sanitize(string $value): string
    {
        $upper = strtoupper(trim($value));
        $clean = preg_replace('/[^A-Z0-9\-\.\ \$\/\+%]/', '-', $upper) ?? '';

        return trim($clean) !== '' ? substr($clean, 0, 42) : 'RMT-DOC';
    }

    public static function renderSvg(
        string $value,
        int $height = 44,
        float $narrow = 1.6,
        string $fg = '#0b1325',
        string $bg = '#ffffff',
        bool $showText = true
    ): string {
        $code = self::sanitize($value);
        $encoded = '*'.$code.'*';
        $wide = $narrow * 2.5;
        $quiet = 8.0;
        $x = $quiet;
        $rects = '';

        $len = strlen($encoded);
        for ($i = 0; $i < $len; $i++) {
            $ch = $encoded[$i];
            $pattern = self::PATTERNS[$ch] ?? self::PATTERNS['-'];
            for ($j = 0; $j < 9; $j++) {
                $w = $pattern[$j] === 'w' ? $wide : $narrow;
                if ($j % 2 === 0) {
                    $rects .= sprintf('<rect x="%.2f" y="4" width="%.2f" height="%d" fill="%s"/>', $x, $w, $height, $fg);
                }
                $x += $w;
            }
            $x += $narrow; // inter-character gap
        }

        $totalW = (int) ceil($x + $quiet);
        $totalH = $height + ($showText ? 22 : 8);
        $escaped = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $textEl = $showText
            ? sprintf('<text x="%.1f" y="%d" font-family="DejaVu Sans Mono, monospace" font-size="9" font-weight="bold" fill="%s" text-anchor="middle" letter-spacing="1.4">%s</text>', $totalW / 2, $height + 17, $fg, $escaped)
            : '';

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="Barcode %s">'
            .'<rect width="100%%" height="100%%" fill="%s"/>%s%s</svg>',
            $totalW,
            $totalH,
            $totalW,
            $totalH,
            $escaped,
            $bg,
            $rects,
            $textEl
        );
    }

    public static function dataUri(string $value, int $height = 42, bool $showText = true): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::renderSvg($value, $height, 1.5, '#0b1325', '#ffffff', $showText));
    }
}
