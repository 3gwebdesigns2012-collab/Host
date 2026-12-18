<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-layer duplicate & near-duplicate content detector for blog articles.
 *
 * Detects and blocks publishing when an article matches another published post via:
 *  1. Exact normalized title match
 *  2. Exact normalized body text match (SHA-256 `content_hash`)
 *  3. Identical opening lead hook (SHA-256 `intro_hash` of the first 12 normalized words)
 *  4. Near-duplicate body similarity (64-bit SimHash candidate filter + exact 5-word shingle Jaccard >= threshold)
 *
 * Also identifies repetitive legacy article templates so retired material can be replaced with an archive notice and unpublished without changing its URL slug.
 */
class BlogDuplicateDetector
{
    public const DEFAULT_SIMILARITY_THRESHOLD = 0.62;

    public const SIMHASH_MAX_HAMMING = 18;

    public const INTRO_WORD_COUNT = 16;

    /** @var array<string, bool> */
    private static array $columnCache = [];

    /**
     * Normalized plain text for stable hashing (lowercase, decoded entities, collapsed whitespace).
     */
    public static function normalize(string $html): string
    {
        $decoded = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lower = mb_strtolower($decoded, 'UTF-8');
        $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $lower) ?? $lower;

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }

    /**
     * Normalize an article title for case/punctuation-insensitive equality checks.
     */
    public static function normalizeTitle(string $title): string
    {
        return self::normalize($title);
    }

    /**
     * Extract normalized opening lead (first N words) to catch shared boilerplate openings.
     */
    public static function extractIntro(string $html, int $wordCount = self::INTRO_WORD_COUNT): string
    {
        $norm = self::normalize($html);
        if ($norm === '') {
            return '';
        }
        $words = preg_split('/\s+/u', $norm, $wordCount + 1) ?: [];
        $slice = array_slice($words, 0, $wordCount);

        return implode(' ', $slice);
    }

    /**
     * SHA-256 hash of normalized body content.
     */
    public static function contentHash(string $html): string
    {
        return hash('sha256', self::normalize($html));
    }

    /**
     * SHA-256 hash of normalized opening 12 words (catches repeated lead templates).
     */
    public static function introHash(string $html): string
    {
        $intro = self::extractIntro($html, self::INTRO_WORD_COUNT);
        if ($intro === '') {
            return hash('sha256', '');
        }

        return hash('sha256', $intro);
    }

    /**
     * Deterministic 64-bit SimHash encoded as 16 lowercase hex chars (safe on 64-bit PHP & MariaDB CHAR(16)).
     */
    public static function simHash(string $html): string
    {
        $tokens = self::shingles($html, 3);
        if ($tokens === []) {
            return str_repeat('0', 16);
        }

        $weights = array_fill(0, 64, 0);
        foreach ($tokens as $shingle => $freq) {
            $digest = md5($shingle, true);
            // Use first 8 bytes (64 bits)
            for ($byteIdx = 0; $byteIdx < 8; $byteIdx++) {
                $b = ord($digest[$byteIdx]);
                $base = $byteIdx * 8;
                for ($bit = 0; $bit < 8; $bit++) {
                    if (($b & (1 << $bit)) !== 0) {
                        $weights[$base + $bit] += $freq;
                    } else {
                        $weights[$base + $bit] -= $freq;
                    }
                }
            }
        }

        $bytes = '';
        for ($byteIdx = 0; $byteIdx < 8; $byteIdx++) {
            $b = 0;
            $base = $byteIdx * 8;
            for ($bit = 0; $bit < 8; $bit++) {
                if ($weights[$base + $bit] > 0) {
                    $b |= (1 << $bit);
                }
            }
            $bytes .= chr($b);
        }

        return bin2hex($bytes);
    }

    /**
     * Compute all 3 fingerprints in one call.
     *
     * @return array{content_hash: string, intro_hash: string, content_simhash: string}
     */
    public static function fingerprints(string $html): array
    {
        return [
            'content_hash' => self::contentHash($html),
            'intro_hash' => self::introHash($html),
            'content_simhash' => self::simHash($html),
        ];
    }

    /**
     * Hamming distance (0..64) between two 16-char hex SimHash strings.
     */
    public static function hammingDistance(string $hexA, string $hexB): int
    {
        if (strlen($hexA) !== 16 || strlen($hexB) !== 16) {
            return 64;
        }
        $binA = @hex2bin($hexA);
        $binB = @hex2bin($hexB);
        if ($binA === false || $binB === false) {
            return 64;
        }

        $dist = 0;
        for ($i = 0; $i < 8; $i++) {
            $x = ord($binA[$i]) ^ ord($binB[$i]);
            while ($x > 0) {
                $x &= ($x - 1);
                $dist++;
            }
        }

        return $dist;
    }

    /**
     * Build word N-gram shingle map (`shingle => count`).
     *
     * @return array<string, int>
     */
    public static function shingles(string $html, int $size = 5): array
    {
        $norm = self::normalize($html);
        if ($norm === '') {
            return [];
        }
        $words = preg_split('/\s+/u', $norm) ?: [];
        $count = count($words);
        if ($count === 0) {
            return [];
        }
        if ($count < $size) {
            return [$norm => 1];
        }

        $map = [];
        $limit = $count - $size;
        for ($i = 0; $i <= $limit; $i++) {
            $key = implode(' ', array_slice($words, $i, $size));
            $map[$key] = ($map[$key] ?? 0) + 1;
        }

        return $map;
    }

    /**
     * Exact Jaccard similarity (0.0 .. 1.0) over N-word shingles.
     */
    public static function jaccardSimilarity(string $htmlA, string $htmlB, int $shingleSize = 5): float
    {
        $a = self::shingles($htmlA, $shingleSize);
        $b = self::shingles($htmlB, $shingleSize);
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $intersection = count(array_intersect_key($a, $b));
        $union = count($a) + count($b) - $intersection;

        return $union > 0 ? round($intersection / $union, 4) : 0.0;
    }

    /**
     * Detect legacy repetitive boilerplate templates from older seeders so they can be rewritten cleanly.
     */
    public static function isLegacyBoilerplate(string $html): bool
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($plain === '') {
            return false;
        }

        $legacyLeads = [
            'Navigating the Kenyan automotive market requires clear, up-to-date facts',
            'Never rely purely on visual shine when evaluating a car. Prior to finalizing any transaction, schedule an independent 150-point',
            'Accurate customs tax budgeting prevents unpleasant surprises when your',
            'lose hundreds of millions of shillings every year to preventable schemes',
            'Dealer brochures and Japanese auction sheets throw around dozens of technical numbers',
            'Every modern vehicle develops predictable wear items as mileage climbs',
            'Completing official NTSA TIMS ownership transfer and verifying registration documentation is just as critical',
            'Preventive maintenance is the single cheapest way to protect the resale value',
            'Comparing the right vehicle for daily work starts with understanding real running costs',
            'Choosing the right vehicle for your profession directly affects your monthly cash flow',
        ];

        foreach ($legacyLeads as $needle) {
            if (stripos($plain, $needle) !== false) {
                return true;
            }
        }

        // CountryContentSeederService single-paragraph "Navigating the <Country> automotive market requires verified dealers"
        if (preg_match('/^Navigating the .{2,40} automotive market requires verified dealers/i', $plain) === 1) {
            return true;
        }

        // Old EditorialBlogMatrix repeated pillar intros
        if (preg_match('/^Importing a \d{4} .{3,45} directly from .{2,25} to .{2,30} gives discerning buyers cleaner auction grades/i', $plain) === 1) {
            return true;
        }
        if (preg_match('/^Shopping in .{2,30}, .{2,25} for a reliable \d{4} .{3,45} often puts buyers at a crossroads/i', $plain) === 1) {
            return true;
        }
        if (preg_match('/^Financing a \d{4} .{3,45} \(.{3,30}\) through a Kenyan bank or SACCO lets you preserve working capital/i', $plain) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Check whether an article duplicates or closely mimics an already-published post.
     *
     * @return array{id: int, title: string, slug: string, reason: string, similarity: float}|null
     */
    public static function findDuplicate(
        string $html,
        ?string $title = null,
        ?int $ignoreId = null,
        ?int $tenantId = null,
        bool $publishedOnly = true,
        float $threshold = self::DEFAULT_SIMILARITY_THRESHOLD,
        ?string $category = null
    ): ?array {
        if (! self::hasTable()) {
            return null;
        }

        $normBody = self::normalize($html);
        if ($normBody === '') {
            return null;
        }

        $fp = self::fingerprints($html);
        $hasHashCols = self::hasColumn('content_hash') && self::hasColumn('intro_hash') && self::hasColumn('content_simhash');
        $hasTenant = self::hasColumn('tenant_id');
        $hasSoftDelete = self::hasColumn('deleted_at');

        $baseQuery = static function () use ($ignoreId, $tenantId, $publishedOnly, $hasTenant, $hasSoftDelete) {
            $q = DB::table('blog_posts');
            if ($hasSoftDelete) {
                $q->whereNull('deleted_at');
            }
            if ($ignoreId !== null && $ignoreId > 0) {
                $q->where('id', '!=', $ignoreId);
            }
            if ($hasTenant && $tenantId !== null && $tenantId > 0) {
                $q->where('tenant_id', $tenantId);
            }
            if ($publishedOnly) {
                $q->where('is_published', true);
            }

            return $q;
        };

        // 1. Exact duplicate title (case- & punctuation-insensitive)
        $cleanTitle = $title !== null ? trim($title) : '';
        if ($cleanTitle !== '') {
            $titleMatch = $baseQuery()
                ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($cleanTitle, 'UTF-8')])
                ->first(['id', 'title', 'slug']);
            if ($titleMatch) {
                return [
                    'id' => (int) $titleMatch->id,
                    'title' => (string) $titleMatch->title,
                    'slug' => (string) $titleMatch->slug,
                    'reason' => 'duplicate_title',
                    'similarity' => 1.0,
                ];
            }

            $normTarget = self::normalizeTitle($cleanTitle);
            if ($normTarget !== '') {
                $tokens = array_values(array_filter(
                    explode(' ', $normTarget),
                    static fn (string $w): bool => mb_strlen($w, 'UTF-8') >= 3
                ));
                $candTitleQuery = $baseQuery();
                foreach (array_slice($tokens, 0, 2) as $tok) {
                    $like = '%'.addcslashes($tok, '%_').'%';
                    $candTitleQuery->where('title', 'like', $like);
                }
                foreach ($candTitleQuery->limit(150)->get(['id', 'title', 'slug']) as $cand) {
                    if (self::normalizeTitle((string) $cand->title) === $normTarget) {
                        return [
                            'id' => (int) $cand->id,
                            'title' => (string) $cand->title,
                            'slug' => (string) $cand->slug,
                            'reason' => 'duplicate_title',
                            'similarity' => 1.0,
                        ];
                    }
                }
            }
        }

        if ($hasHashCols) {
            // 2. Exact normalized body hash match
            $exactMatch = $baseQuery()
                ->where('content_hash', $fp['content_hash'])
                ->first(['id', 'title', 'slug']);
            if ($exactMatch) {
                return [
                    'id' => (int) $exactMatch->id,
                    'title' => (string) $exactMatch->title,
                    'slug' => (string) $exactMatch->slug,
                    'reason' => 'exact_content',
                    'similarity' => 1.0,
                ];
            }

            // 3. Identical opening lead (first 12 normalized words)
            $introWords = count(preg_split('/\s+/u', self::extractIntro($html)) ?: []);
            if ($introWords >= 8) {
                $introMatch = $baseQuery()
                    ->where('intro_hash', $fp['intro_hash'])
                    ->first(['id', 'title', 'slug', 'content']);
                if ($introMatch) {
                    $sim = self::jaccardSimilarity($html, (string) $introMatch->content, 5);

                    return [
                        'id' => (int) $introMatch->id,
                        'title' => (string) $introMatch->title,
                        'slug' => (string) $introMatch->slug,
                        'reason' => 'duplicate_opening',
                        'similarity' => max(0.5, $sim),
                    ];
                }
            }

            // 4. Near-duplicate SimHash scan (prefer same category + latest published posts)
            $candQuery = $baseQuery()
                ->whereNotNull('content_simhash')
                ->where('content_simhash', '!=', '');
            if ($category !== null && trim($category) !== '') {
                $candQuery->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [$category]);
            }
            $candidates = $candQuery
                ->orderByDesc('id')
                ->limit(400)
                ->get(['id', 'title', 'slug', 'content_simhash']);

            $closeIds = [];
            foreach ($candidates as $cand) {
                $dist = self::hammingDistance($fp['content_simhash'], (string) $cand->content_simhash);
                if ($dist <= self::SIMHASH_MAX_HAMMING) {
                    $closeIds[] = (int) $cand->id;
                }
            }

            if ($closeIds !== []) {
                $rows = DB::table('blog_posts')
                    ->whereIn('id', array_slice($closeIds, 0, 25))
                    ->get(['id', 'title', 'slug', 'content']);
                foreach ($rows as $row) {
                    $sim = self::jaccardSimilarity($html, (string) $row->content, 5);
                    if ($sim >= $threshold) {
                        return [
                            'id' => (int) $row->id,
                            'title' => (string) $row->title,
                            'slug' => (string) $row->slug,
                            'reason' => 'near_duplicate',
                            'similarity' => $sim,
                        ];
                    }
                }
            }

            return null;
        }

        // Pre-migration fallback (no hash columns yet): compare recent 120 posts directly
        $recent = $baseQuery()
            ->orderByDesc('id')
            ->limit(120)
            ->get(['id', 'title', 'slug', 'content']);

        $myIntro = self::extractIntro($html);
        foreach ($recent as $row) {
            $otherHtml = (string) $row->content;
            if (self::contentHash($otherHtml) === $fp['content_hash']) {
                return [
                    'id' => (int) $row->id,
                    'title' => (string) $row->title,
                    'slug' => (string) $row->slug,
                    'reason' => 'exact_content',
                    'similarity' => 1.0,
                ];
            }
            if ($myIntro !== '' && str_word_count($myIntro) >= 8 && self::extractIntro($otherHtml) === $myIntro) {
                return [
                    'id' => (int) $row->id,
                    'title' => (string) $row->title,
                    'slug' => (string) $row->slug,
                    'reason' => 'duplicate_opening',
                    'similarity' => max(0.5, self::jaccardSimilarity($html, $otherHtml, 5)),
                ];
            }
            $sim = self::jaccardSimilarity($html, $otherHtml, 5);
            if ($sim >= $threshold) {
                return [
                    'id' => (int) $row->id,
                    'title' => (string) $row->title,
                    'slug' => (string) $row->slug,
                    'reason' => 'near_duplicate',
                    'similarity' => $sim,
                ];
            }
        }

        return null;
    }

    /**
     * Human-readable summary explaining why a post was blocked from publishing.
     *
     * @param  array{id: int, title: string, slug: string, reason: string, similarity: float}  $match
     */
    public static function formatReason(array $match): string
    {
        $pct = (int) round($match['similarity'] * 100);
        $label = match ($match['reason']) {
            'duplicate_title' => 'exact same title as',
            'exact_content' => 'identical body content to',
            'duplicate_opening' => 'identical opening paragraph to',
            default => "{$pct}% content overlap with",
        };

        return "Duplicate content detected ({$label} #{$match['id']} \"{$match['title']}\"). Saved as Draft — edit with unique prose before publishing.";
    }

    /**
     * Scan existing `blog_posts`, optionally archive detected legacy boilerplate while preserving URL slugs,
     * backfill hashes, and unpublish any remaining exact/near-duplicate published posts.
     *
     * @return array{scanned: int, rewritten: int, unpublished: int, fingerprinted: int, details: array<int, string>}
     */
    public static function cleanDuplicates(
        ?int $tenantId = null,
        bool $rewriteLegacy = true,
        bool $dryRun = false,
        float $threshold = self::DEFAULT_SIMILARITY_THRESHOLD
    ): array {
        $stats = [
            'scanned' => 0,
            'rewritten' => 0,
            'unpublished' => 0,
            'fingerprinted' => 0,
            'details' => [],
        ];

        if (! self::hasTable()) {
            return $stats;
        }

        $hasHash = self::hasColumn('content_hash');
        $hasIntro = self::hasColumn('intro_hash');
        $hasSim = self::hasColumn('content_simhash');
        $hasDupOf = self::hasColumn('duplicate_of_id');
        $hasTenant = self::hasColumn('tenant_id');
        $hasSoftDelete = self::hasColumn('deleted_at');
        $hasOg = self::hasColumn('og_image');
        $hasTags = self::hasColumn('tags');

        // Track kept published posts per tenant:
        // [tenantId => ['titles' => [norm=>id], 'content' => [hash=>id], 'intro' => [hash=>id], 'sim' => [[id, title, simhash, html]]]]
        $kept = [];

        $query = DB::table('blog_posts')->orderBy('id');
        if ($hasSoftDelete) {
            $query->whereNull('deleted_at');
        }
        if ($hasTenant && $tenantId !== null && $tenantId > 0) {
            $query->where('tenant_id', $tenantId);
        }

        $query->chunkById(150, static function ($rows) use (
            &$stats,
            &$kept,
            $rewriteLegacy,
            $dryRun,
            $threshold,
            $hasHash,
            $hasIntro,
            $hasSim,
            $hasDupOf,
            $hasTenant,
            $hasOg,
            $hasTags
        ): void {
            foreach ($rows as $row) {
                $stats['scanned']++;
                $tid = $hasTenant ? (int) ($row->tenant_id ?: 1) : 1;
                $kept[$tid] ??= ['titles' => [], 'content' => [], 'intro' => [], 'sim' => []];

                $html = (string) ($row->content ?? '');
                $title = trim((string) ($row->title ?? ''));
                $category = trim((string) ($row->category ?? 'Technology')) ?: 'Technology';
                $updates = [];

                // Step A: Replace obsolete automotive editorial with a non-public archive notice.
                // Do not repurpose an old car article as IT guidance under its old title.
                $retiredLegacy = false;
                if ($rewriteLegacy && self::isLegacyBoilerplate($html)) {
                    $html = '<p>This legacy marketplace article has been archived and is no longer published by Remitova.</p>';
                    $updates['content'] = $html;
                    if (self::hasColumn('excerpt')) {
                        $updates['excerpt'] = 'This legacy marketplace article is archived and is not current Remitova service guidance.';
                    }
                    if (self::hasColumn('title')) {
                        $updates['title'] = 'Archived legacy article #'.(int) $row->id;
                    }
                    if (self::hasColumn('category')) {
                        $updates['category'] = 'Archived';
                    }
                    if (self::hasColumn('meta_title')) {
                        $updates['meta_title'] = 'Archived legacy article | Remitova';
                    }
                    if (self::hasColumn('meta_description')) {
                        $updates['meta_description'] = 'This legacy marketplace article is archived and is not current Remitova service guidance.';
                    }
                    if (self::hasColumn('featured_image')) {
                        $updates['featured_image'] = '/images/remitova/service-default.svg';
                    }
                    if ($hasOg) {
                        $updates['og_image'] = '/images/remitova-og.jpg';
                    }
                    if ($hasTags) {
                        $updates['tags'] = json_encode(['archived']);
                    }
                    $updates['is_published'] = false;
                    $updates['published_at'] = null;
                    $retiredLegacy = true;
                    $stats['rewritten']++;
                    $stats['unpublished']++;
                    if (count($stats['details']) < 50) {
                        $stats['details'][] = "Archived legacy editorial #{$row->id}; retained its URL slug for reference.";
                    }
                }

                // Step B: Compute fingerprints
                $fp = self::fingerprints($html);
                if ($hasHash && ($row->content_hash ?? null) !== $fp['content_hash']) {
                    $updates['content_hash'] = $fp['content_hash'];
                    $stats['fingerprinted']++;
                }
                if ($hasIntro && ($row->intro_hash ?? null) !== $fp['intro_hash']) {
                    $updates['intro_hash'] = $fp['intro_hash'];
                }
                if ($hasSim && ($row->content_simhash ?? null) !== $fp['content_simhash']) {
                    $updates['content_simhash'] = $fp['content_simhash'];
                }

                // Step C: Check for duplicate among published posts in the same tenant
                $isPublished = (bool) ($row->is_published ?? false) && ! $retiredLegacy;
                if ($isPublished) {
                    $normTitle = self::normalizeTitle($title);
                    $dupId = null;
                    $dupReason = null;

                    if ($normTitle !== '' && isset($kept[$tid]['titles'][$normTitle])) {
                        $dupId = $kept[$tid]['titles'][$normTitle];
                        $dupReason = 'duplicate_title';
                    } elseif (isset($kept[$tid]['content'][$fp['content_hash']])) {
                        $dupId = $kept[$tid]['content'][$fp['content_hash']];
                        $dupReason = 'exact_content';
                    } elseif (str_word_count(self::extractIntro($html)) >= 8 && isset($kept[$tid]['intro'][$fp['intro_hash']])) {
                        $dupId = $kept[$tid]['intro'][$fp['intro_hash']];
                        $dupReason = 'duplicate_opening';
                    } else {
                        // Bounded near-duplicate check against most recent 300 kept posts
                        $recentKept = array_slice($kept[$tid]['sim'], -300);
                        foreach ($recentKept as $prev) {
                            if (self::hammingDistance($fp['content_simhash'], $prev['simhash']) <= self::SIMHASH_MAX_HAMMING) {
                                $sim = self::jaccardSimilarity($html, $prev['html'], 5);
                                if ($sim >= $threshold) {
                                    $dupId = $prev['id'];
                                    $dupReason = 'near_duplicate ('.round($sim * 100).'%)';
                                    break;
                                }
                            }
                        }
                    }

                    if ($dupId !== null) {
                        $updates['is_published'] = false;
                        $updates['published_at'] = null;
                        if ($hasDupOf) {
                            $updates['duplicate_of_id'] = $dupId;
                        }
                        $stats['unpublished']++;
                        if (count($stats['details']) < 50) {
                            $stats['details'][] = "Unpublished duplicate #{$row->id} ({$dupReason} of #{$dupId}): {$title}";
                        }
                    } else {
                        if ($hasDupOf && ! empty($row->duplicate_of_id)) {
                            $updates['duplicate_of_id'] = null;
                        }
                        if ($normTitle !== '') {
                            $kept[$tid]['titles'][$normTitle] = (int) $row->id;
                        }
                        $kept[$tid]['content'][$fp['content_hash']] = (int) $row->id;
                        $kept[$tid]['intro'][$fp['intro_hash']] = (int) $row->id;
                        $kept[$tid]['sim'][] = [
                            'id' => (int) $row->id,
                            'simhash' => $fp['content_simhash'],
                            'html' => $html,
                        ];
                        // Cap in-memory HTML window to prevent RAM spikes on huge tables
                        if (count($kept[$tid]['sim']) > 350) {
                            $kept[$tid]['sim'] = array_slice($kept[$tid]['sim'], -300);
                        }
                    }
                }

                if ($updates !== [] && ! $dryRun) {
                    $updates['updated_at'] = now();
                    DB::table('blog_posts')->where('id', $row->id)->update($updates);
                }
            }
        });

        return $stats;
    }

    /**
     * Flush static schema cache (helpful inside migrations/tests).
     */
    public static function resetSchemaCache(): void
    {
        self::$columnCache = [];
    }

    public static function hasColumn(string $column): bool
    {
        $key = 'col:'.$column;
        if (! array_key_exists($key, self::$columnCache)) {
            self::$columnCache[$key] = self::hasTable() && Schema::hasColumn('blog_posts', $column);
        }

        return self::$columnCache[$key];
    }

    private static function hasTable(): bool
    {
        if (! array_key_exists('table', self::$columnCache)) {
            self::$columnCache['table'] = Schema::hasTable('blog_posts');
        }

        return self::$columnCache['table'];
    }

}
