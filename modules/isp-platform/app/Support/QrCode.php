<?php

namespace App\Support;

/**
 * Local QR code encoder (ISO/IEC 18004) rendering SVG - no external service, no dependency.
 * Byte mode, error-correction level M, versions 1-10 (up to ~200 bytes, enough for a portal URL or a voucher code),
 * mask chosen by the standard penalty rules. Used for portal posters, receipts and the reseller QR poster action.
 */
final class QrCode
{
    private const CAP = [0, 16, 28, 44, 64, 86, 108, 124, 154, 182, 216];           // data codewords, level M
    private const BLOCKS = [0, [[1, 26, 16]], [[1, 44, 28]], [[1, 70, 44]], [[2, 50, 32]], [[2, 67, 43]], [[4, 43, 27]], [[4, 49, 31]], [[2, 60, 38], [2, 61, 39]], [[3, 58, 36], [2, 59, 37]], [[4, 69, 43], [1, 70, 44]]];
    private const ALIGN = [0, [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

    /** SVG markup for $text; $size is the viewBox size in px. Returns '' when the text is too long for version 10. */
    public static function svg(string $text, int $size = 160, string $fg = '#071b57', string $bg = '#ffffff'): string
    {
        $matrix = self::matrix($text);
        if ($matrix === null) { return ''; }
        $n = count($matrix);
        $rects = '';
        for ($y = 0; $y < $n; $y++) { for ($x = 0; $x < $n; $x++) { if ($matrix[$y][$x]) { $rects .= '<rect x="'.$x.'" y="'.$y.'" width="1" height="1"/>'; } } }
        $quiet = 4; $dim = $n + 2 * $quiet;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$dim.' '.$dim.'" width="'.$size.'" height="'.$size.'" shape-rendering="crispEdges" role="img" aria-label="QR code">'
            .'<rect width="'.$dim.'" height="'.$dim.'" fill="'.$bg.'"/><g transform="translate('.$quiet.','.$quiet.')" fill="'.$fg.'">'.$rects.'</g></svg>';
    }

    /** @return int[][]|null rows of 0/1 modules */
    public static function matrix(string $text): ?array
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = 0;
        for ($v = 1; $v <= 10; $v++) { if (4 + ($v < 10 ? 8 : 16) + 8 * count($bytes) <= self::CAP[$v] * 8) { $version = $v; break; } }
        if ($version === 0) { return null; }
        $n = 17 + 4 * $version;
        // ---- bit stream: mode 0100, 8-bit count, data, terminator, pad
        $bits = [];
        $push = static function (int $value, int $len) use (&$bits): void { for ($i = $len - 1; $i >= 0; $i--) { $bits[] = ($value >> $i) & 1; } };
        $push(4, 4); $push(count($bytes), $version < 10 ? 8 : 16); // byte-mode count: 8 bits for versions 1-9, 16 from version 10
        foreach ($bytes as $b) { $push($b, 8); }
        $cap = self::CAP[$version] * 8;
        $terminator = min(4, $cap - count($bits)); $push(0, $terminator);
        while (count($bits) % 8 !== 0) { $bits[] = 0; }
        $codewords = []; for ($i = 0; $i < count($bits); $i += 8) { $v = 0; for ($j = 0; $j < 8; $j++) { $v = ($v << 1) | $bits[$i + $j]; } $codewords[] = $v; }
        $pads = [0xEC, 0x11]; $p = 0;
        while (count($codewords) < self::CAP[$version]) { $codewords[] = $pads[$p++ % 2]; }
        // ---- blocks, interleaving
        $blocks = self::BLOCKS[$version]; $dataBlocks = []; $ecBlocks = []; $idx = 0;
        foreach ($blocks as [$count, $total, $data]) { for ($b = 0; $b < $count; $b++) { $dataBlocks[] = array_slice($codewords, $idx, $data); $idx += $data; } }
        foreach ($dataBlocks as $i => $db) { $ecLen = 0; foreach ($blocks as [$c, $t, $d]) { if (count($db) === $d) { $ecLen = $t - $d; break; } } $ecBlocks[$i] = self::rs($db, $ecLen); }
        $final = []; $maxData = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxData; $i++) { foreach ($dataBlocks as $db) { if (isset($db[$i])) { $final[] = $db[$i]; } } }
        $maxEc = max(array_map('count', $ecBlocks));
        for ($i = 0; $i < $maxEc; $i++) { foreach ($ecBlocks as $eb) { if (isset($eb[$i])) { $final[] = $eb[$i]; } } }
        $rest = self::totalCodewords($version) - count($final);
        for ($i = 0; $i < $rest; $i++) { $final[] = 0; }
        $bitstream = []; foreach ($final as $c) { for ($i = 7; $i >= 0; $i--) { $bitstream[] = ($c >> $i) & 1; } }
        // ---- modules
        $m = array_fill(0, $n, array_fill(0, $n, 0)); $fn = array_fill(0, $n, array_fill(0, $n, false));
        self::finder($m, $fn, 0, 0); self::finder($m, $fn, $n - 7, 0); self::finder($m, $fn, 0, $n - 7);
        for ($i = 8; $i < $n - 8; $i++) { $m[6][$i] = $i % 2 === 0 ? 1 : 0; $fn[6][$i] = true; $m[$i][6] = $i % 2 === 0 ? 1 : 0; $fn[$i][6] = true; }
        $align = self::ALIGN[$version];
        foreach ($align as $cy) { foreach ($align as $cx) { if (($cy === 6 && $cx === 6) || ($cy === 6 && $cx === $n - 7) || ($cy === $n - 7 && $cx === 6)) { continue; } self::alignment($m, $fn, $cx, $cy); } }
        self::reserveFormat($m, $fn, $n);
        if ($version >= 7) { self::reserveVersion($m, $fn, $n); }
        // ---- place data (zigzag from bottom-right, skipping column 6)
        $bi = 0; $up = true;
        for ($col = $n - 1; $col > 0; $col -= 2) {
            if ($col === 6) { $col = 5; }
            for ($k = 0; $k < $n; $k++) {
                $y = $up ? $n - 1 - $k : $k;
                foreach ([$col, $col - 1] as $x) {
                    if ($fn[$y][$x]) { continue; }
                    $bit = $bitstream[$bi] ?? 0; $bi++;
                    $m[$y][$x] = $bit;
                }
            }
            $up = ! $up;
        }
        // ---- masks + penalty
        $best = null; $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $cand = $m;
            for ($y = 0; $y < $n; $y++) { for ($x = 0; $x < $n; $x++) { if (! $fn[$y][$x] && self::maskBit($mask, $x, $y)) { $cand[$y][$x] ^= 1; } } }
            self::writeFormat($cand, $n, $mask);
            if ($version >= 7) { self::writeVersion($cand, $n, $version); }
            $pen = self::penalty($cand, $n);
            if ($pen < $bestPenalty) { $bestPenalty = $pen; $best = $cand; }
        }
        return $best;
    }

    private static function totalCodewords(int $v): int { $t = 0; foreach (self::BLOCKS[$v] as [$c, $total]) { $t += $c * $total; } return $t; }

    private static function finder(array &$m, array &$fn, int $x, int $y): void
    {
        for ($dy = -1; $dy <= 7; $dy++) { for ($dx = -1; $dx <= 7; $dx++) {
            $yy = $y + $dy; $xx = $x + $dx; if ($yy < 0 || $xx < 0 || $yy >= count($m) || $xx >= count($m)) { continue; }
            $fn[$yy][$xx] = true;
            $in = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
            $m[$yy][$xx] = $in && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)) ? 1 : 0;
        } }
    }

    private static function alignment(array &$m, array &$fn, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) { for ($dx = -2; $dx <= 2; $dx++) { $fn[$cy + $dy][$cx + $dx] = true; $m[$cy + $dy][$cx + $dx] = (max(abs($dx), abs($dy)) !== 1) ? 1 : 0; } }
    }

    private static function reserveFormat(array &$m, array &$fn, int $n): void
    {
        for ($i = 0; $i <= 8; $i++) { if ($i === 6) { continue; } $fn[$i][8] = true; $m[$i][8] = 0; $fn[8][$i] = true; $m[8][$i] = 0; } // (6,8) and (8,6) stay timing modules
        for ($i = 0; $i < 8; $i++) { $fn[8][$n - 1 - $i] = true; $m[8][$n - 1 - $i] = 0; $fn[$n - 1 - $i][8] = true; $m[$n - 1 - $i][8] = 0; }
        $fn[8][$n - 8] = true; $m[8][$n - 8] = 1; // dark module
    }

    /** Level M + mask -> 15 BCH bits, placed twice (around the top-left finder and split across the other two). */
    private static function writeFormat(array &$m, int $n, int $mask): void
    {
        $data = (0 << 3) | $mask;
        $rem = $data; for ($i = 0; $i < 10; $i++) { $rem = ($rem << 1) ^ ((($rem >> 9) & 1) ? 0x537 : 0); }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        for ($i = 0; $i <= 5; $i++) { $m[$i][8] = ($bits >> $i) & 1; }
        $m[7][8] = ($bits >> 6) & 1; $m[8][8] = ($bits >> 7) & 1; $m[8][7] = ($bits >> 8) & 1;
        for ($i = 9; $i < 15; $i++) { $m[8][14 - $i] = ($bits >> $i) & 1; }
        for ($i = 0; $i < 8; $i++) { $m[8][$n - 1 - $i] = ($bits >> $i) & 1; }
        for ($i = 8; $i < 15; $i++) { $m[$n - 15 + $i][8] = ($bits >> $i) & 1; }
        $m[8][$n - 8] = 1;
    }

    private static function reserveVersion(array &$m, array &$fn, int $n): void
    {
        for ($i = 0; $i < 6; $i++) { for ($j = 0; $j < 3; $j++) { $fn[$i][$n - 11 + $j] = true; $m[$i][$n - 11 + $j] = 0; $fn[$n - 11 + $j][$i] = true; $m[$n - 11 + $j][$i] = 0; } }
    }

    private static function writeVersion(array &$m, int $n, int $version): void
    {
        $rem = $version; for ($i = 0; $i < 12; $i++) { $rem = ($rem << 1) ^ ((($rem >> 11) & 1) ? 0x1F25 : 0); }
        $bits = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $b = ($bits >> $i) & 1; $a = intdiv($i, 3); $c = $n - 11 + $i % 3;
            $m[$a][$c] = $b; $m[$c][$a] = $b;
        }
    }

    private static function maskBit(int $mask, int $x, int $y): int
    {
        return match ($mask) {
            0 => ($x + $y) % 2 === 0,
            1 => $y % 2 === 0,
            2 => $x % 3 === 0,
            3 => ($x + $y) % 3 === 0,
            4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
            5 => (($x * $y) % 2 + ($x * $y) % 3) === 0,
            6 => ((($x * $y) % 2 + ($x * $y) % 3) % 2) === 0,
            7 => ((($x + $y) % 2 + ($x * $y) % 3) % 2) === 0,
        } ? 1 : 0;
    }

    private static function penalty(array $m, int $n): int
    {
        $p = 0;
        for ($i = 0; $i < $n; $i++) {
            $run = 1; for ($j = 1; $j < $n; $j++) { if ($m[$i][$j] === $m[$i][$j - 1]) { $run++; if ($j === $n - 1 && $run >= 5) { $p += 3 + $run - 5; } } else { if ($run >= 5) { $p += 3 + $run - 5; } $run = 1; } }
            $run = 1; for ($j = 1; $j < $n; $j++) { if ($m[$j][$i] === $m[$j - 1][$i]) { $run++; if ($j === $n - 1 && $run >= 5) { $p += 3 + $run - 5; } } else { if ($run >= 5) { $p += 3 + $run - 5; } $run = 1; } }
        }
        for ($i = 0; $i < $n - 1; $i++) { for ($j = 0; $j < $n - 1; $j++) { if ($m[$i][$j] === $m[$i][$j + 1] && $m[$i][$j] === $m[$i + 1][$j] && $m[$i][$j] === $m[$i + 1][$j + 1]) { $p += 3; } } }
        $pat = [1,0,1,1,1,0,1,0,0,0,0]; $patR = array_reverse($pat);
        for ($i = 0; $i < $n; $i++) {
            $row = $m[$i]; $col = array_column($m, $i);
            $p += 40 * (self::countPattern($row, $pat) + self::countPattern($row, $patR));
            $p += 40 * (self::countPattern($col, $pat) + self::countPattern($col, $patR));
        }
        $dark = 0; foreach ($m as $r) { $dark += array_sum($r); }
        $p += (int) (abs($dark * 100 / ($n * $n) - 50) / 5) * 10;
        return $p;
    }

    private static function countPattern(array $row, array $pat): int
    {
        $c = 0; $L = count($pat);
        for ($i = 0; $i <= count($row) - $L; $i++) { $ok = true; for ($j = 0; $j < $L; $j++) { if ($row[$i + $j] !== $pat[$j]) { $ok = false; break; } } if ($ok) { $c++; } }
        return $c;
    }

    /** Reed-Solomon error-correction codewords (GF(256), primitive 0x11D). */
    private static function rs(array $data, int $ecLen): array
    {
        if ($ecLen <= 0) { return []; }
        $gen = [1];
        for ($i = 0; $i < $ecLen; $i++) { $gen = self::polyMul($gen, [1, self::exp($i)]); }
        $res = array_fill(0, $ecLen, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($res); $res[] = 0;
            if ($factor !== 0) { foreach ($gen as $i => $g) { if ($i === 0) { continue; } if (isset($res[$i - 1])) { $res[$i - 1] ^= self::mul($g, $factor); } } }
        }
        return $res;
    }

    private static function polyMul(array $a, array $b): array
    {
        $out = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $x) { foreach ($b as $j => $y) { $out[$i + $j] ^= self::mul($x, $y); } }
        return $out;
    }

    private static array $exp = []; private static array $log = [];

    private static function init(): void
    {
        if (self::$exp) { return; }
        $x = 1; for ($i = 0; $i < 255; $i++) { self::$exp[$i] = $x; self::$log[$x] = $i; $x <<= 1; if ($x & 0x100) { $x ^= 0x11D; } }
        for ($i = 255; $i < 512; $i++) { self::$exp[$i] = self::$exp[$i - 255]; }
    }

    private static function exp(int $i): int { self::init(); return self::$exp[$i % 255]; }
    private static function mul(int $a, int $b): int { self::init(); if ($a === 0 || $b === 0) { return 0; } return self::$exp[(self::$log[$a] + self::$log[$b]) % 255]; }
}
