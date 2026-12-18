<?php

namespace App\Support;

/**
 * Small SimHash-based duplicate guard for generated blog content. A 64-bit SimHash over
 * three-word shingles is compared by Hamming similarity; the eight indexed 8-bit bands
 * guarantee candidate retrieval whenever the configured 0.90 threshold is met (at most
 * six bits may differ, so at least one band must be identical).
 */
final class BlogContentSimilarity
{
    private const BITS = 64;
    private const BAND_COUNT = 8;
    private const BAND_HEX_LENGTH = 2;

    /** @var array<int,array<string,array<string,true>>> */
    private array $bands = [[], [], [], [], [], [], [], []];

    /** @param array{title?:mixed,summary?:mixed,content?:mixed}|string $article */
    public static function fingerprint(array|string $article): string
    {
        if (is_array($article)) {
            $text = implode(' ', [
                (string)($article['title'] ?? ''),
                (string)($article['summary'] ?? ''),
                strip_tags((string)($article['content'] ?? '')),
            ]);
        } else {
            $text = strip_tags($article);
        }

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $features = [];
        if (count($words) >= 3) {
            for ($index = 0, $last = count($words) - 2; $index < $last; $index++) {
                $features[$words[$index].' '.$words[$index + 1].' '.$words[$index + 2]] = true;
            }
        } else {
            foreach ($words as $word) { $features[$word] = true; }
        }

        $votes = array_fill(0, self::BITS, 0);
        foreach (array_keys($features) as $feature) {
            // SHA-256 is used only to project each feature into 64 SimHash bits; it is
            // not stored or treated as a content/security hash. Read one 32-bit word at
            // a time so bit operations remain safe on signed 64-bit PHP builds.
            $projection = hash('sha256', $feature);
            $words = [hexdec(substr($projection, 0, 8)), hexdec(substr($projection, 8, 8))];
            for ($bit = 0; $bit < self::BITS; $bit++) {
                $word = $words[intdiv($bit, 32)];
                if ((($word >> ($bit % 32)) & 1) === 1) { $votes[$bit]++; }
                else { $votes[$bit]--; }
            }
        }

        $signature = '';
        for ($nibble = 0; $nibble < self::BITS / 4; $nibble++) {
            $value = 0;
            for ($bit = 0; $bit < 4; $bit++) {
                if ($votes[$nibble * 4 + $bit] > 0) { $value |= 1 << $bit; }
            }
            $signature .= dechex($value);
        }
        return $signature;
    }

    /** Similarity is the fraction of identical SimHash bits, from 0.0 to 1.0. */
    public static function score(string $left, string $right): float
    {
        if (preg_match('/^[a-f0-9]{16}$/i', $left) !== 1 || preg_match('/^[a-f0-9]{16}$/i', $right) !== 1) { return 0.0; }
        $difference = 0;
        for ($index = 0; $index < self::BITS / 4; $index++) {
            $difference += self::POPULATION_COUNT[hexdec($left[$index]) ^ hexdec($right[$index])];
        }
        return (self::BITS - $difference) / self::BITS;
    }

    /** Add a signature to the in-memory locality-sensitive lookup. */
    public function add(string $signature): void
    {
        if (preg_match('/^[a-f0-9]{16}$/i', $signature) !== 1) { return; }
        $signature = strtolower($signature);
        for ($band = 0; $band < self::BAND_COUNT; $band++) {
            $key = substr($signature, $band * self::BAND_HEX_LENGTH, self::BAND_HEX_LENGTH);
            $this->bands[$band][$key][$signature] = true;
        }
    }

    /** True if any indexed article meets the 0.90 similarity threshold. */
    public function hasNearDuplicate(string $signature): bool
    {
        if (preg_match('/^[a-f0-9]{16}$/i', $signature) !== 1) { return false; }
        $signature = strtolower($signature);
        $candidates = [];
        for ($band = 0; $band < self::BAND_COUNT; $band++) {
            $key = substr($signature, $band * self::BAND_HEX_LENGTH, self::BAND_HEX_LENGTH);
            foreach ($this->bands[$band][$key] ?? [] as $candidate => $_) { $candidates[$candidate] = true; }
        }

        foreach (array_keys($candidates) as $candidate) {
            if (self::score($signature, $candidate) >= PublicPageCatalog::BLOG_SIMILARITY_THRESHOLD) { return true; }
        }
        return false;
    }

    /** Hamming distance lookup table indexed by a four-bit value. */
    private const POPULATION_COUNT = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];
}
