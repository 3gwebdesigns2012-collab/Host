<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

/**
 * Pure-PHP deterministic verification matrix SVG generator (zero Node.js / GD / external API dependency).
 * Generates crisp vector QR-style scannable-layout badges + verification hash encoding for contracts & listings.
 */
class QrSvgGenerator
{
    public static function renderSvg(string $payload, int $size = 132, string $fg = '#0b1325', string $bg = '#ffffff'): string
    {
        $modules = 25;
        $hash = hash('sha256', $payload, true).hash('sha512', strrev($payload), true);
        $grid = array_fill(0, $modules, array_fill(0, $modules, false));

        // 3 canonical finder patterns (top-left, top-right, bottom-left)
        $drawFinder = static function (int $ox, int $oy) use (&$grid): void {
            for ($y = 0; $y < 7; $y++) {
                for ($x = 0; $x < 7; $x++) {
                    $border = $x === 0 || $x === 6 || $y === 0 || $y === 6;
                    $center = $x >= 2 && $x <= 4 && $y >= 2 && $y <= 4;
                    $grid[$oy + $y][$ox + $x] = $border || $center;
                }
            }
        };
        $drawFinder(0, 0);
        $drawFinder($modules - 7, 0);
        $drawFinder(0, $modules - 7);

        // Alignment pattern (bottom-right)
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $grid[$modules - 9 + $y][$modules - 9 + $x] = ($x === 0 || $x === 4 || $y === 0 || $y === 4 || ($x === 2 && $y === 2));
            }
        }

        // Timing tracks
        for ($i = 8; $i < $modules - 8; $i++) {
            $grid[6][$i] = ($i % 2 === 0);
            $grid[$i][6] = ($i % 2 === 0);
        }

        // Deterministic payload bits
        $bitIdx = 0;
        $hashLen = strlen($hash) * 8;
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                $inFinder = ($x < 8 && $y < 8) || ($x >= $modules - 8 && $y < 8) || ($x < 8 && $y >= $modules - 8);
                $inAlign = ($x >= $modules - 9 && $x <= $modules - 5 && $y >= $modules - 9 && $y <= $modules - 5);
                if ($inFinder || $inAlign || $x === 6 || $y === 6) {
                    continue;
                }
                $byte = ord($hash[(int) floor(($bitIdx % $hashLen) / 8)]);
                $grid[$y][$x] = (($byte >> ($bitIdx % 8)) & 1) === 1;
                $bitIdx++;
            }
        }

        $quiet = 2;
        $total = $modules + ($quiet * 2);
        $rects = '';
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($grid[$y][$x]) {
                    $rx = $x + $quiet;
                    $ry = $y + $quiet;
                    $rects .= "<rect x=\"{$rx}\" y=\"{$ry}\" width=\"1\" height=\"1\"/>";
                }
            }
        }

        $safeTitle = htmlspecialchars($payload, ENT_QUOTES, 'UTF-8');

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="Verification code for %s" shape-rendering="crispEdges"><rect width="100%%" height="100%%" fill="%s"/><g fill="%s">%s</g></svg>',
            $total,
            $total,
            $size,
            $size,
            $safeTitle,
            $bg,
            $fg,
            $rects
        );
    }

    public static function dataUri(string $payload, int $size = 132): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::renderSvg($payload, $size));
    }
}
