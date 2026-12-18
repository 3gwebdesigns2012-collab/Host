<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BlogPost extends Model
{
    use BelongsToTenant;

    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'author_id',
        'title',
        'slug',
        'excerpt',
        'content',
        'content_hash',
        'intro_hash',
        'content_simhash',
        'duplicate_of_id',
        'featured_image',
        'category',
        'category_slug',
        'tags',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'canonical_url',
        'og_image',
        'is_published',
        'is_featured',
        'published_at',
        'views_count',
        'reading_time_minutes',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'is_featured' => 'boolean',
        'published_at' => 'datetime',
        'views_count' => 'integer',
        'reading_time_minutes' => 'integer',
        'duplicate_of_id' => 'integer',
        'tags' => 'array',
    ];

    /**
     * Populated during save() when the duplicate-content guard refuses publishing
     * and downgrades the article to draft automatically.
     *
     * @var array{id: int, title: string, slug: string, reason: string, similarity: float}|null
     */
    public ?array $duplicateMatch = null;

    protected static function booted(): void
    {
        static::saving(static function (self $post): void {
            $post->duplicateMatch = null;
            $content = (string) ($post->content ?? '');

            $hasContentHash = \App\Support\BlogDuplicateDetector::hasColumn('content_hash');
            $hasIntroHash = \App\Support\BlogDuplicateDetector::hasColumn('intro_hash');
            $hasSimhash = \App\Support\BlogDuplicateDetector::hasColumn('content_simhash');
            $hasDupCol = \App\Support\BlogDuplicateDetector::hasColumn('duplicate_of_id');

            if ($content !== '' && ($hasContentHash || $hasIntroHash || $hasSimhash)) {
                $fp = \App\Support\BlogDuplicateDetector::fingerprints($content);
                if ($hasContentHash) {
                    $post->content_hash = $fp['content_hash'];
                }
                if ($hasIntroHash) {
                    $post->intro_hash = $fp['intro_hash'];
                }
                if ($hasSimhash) {
                    $post->content_simhash = $fp['content_simhash'];
                }
            }

            if ($post->is_published && trim($content) !== '') {
                $tid = $post->tenant_id !== null
                    ? (int) $post->tenant_id
                    : (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : null);

                $match = \App\Support\BlogDuplicateDetector::findDuplicate(
                    html: $content,
                    title: (string) ($post->title ?? ''),
                    ignoreId: $post->exists ? (int) $post->id : null,
                    tenantId: $tid,
                    publishedOnly: true,
                );

                if ($match !== null) {
                    $post->duplicateMatch = $match;
                    $post->is_published = false;
                    $post->published_at = null;
                    if ($hasDupCol) {
                        $post->duplicate_of_id = $match['id'];
                    }
                } elseif ($hasDupCol) {
                    $post->duplicate_of_id = null;
                }
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)
            ->where(static function (Builder $q): void {
                $q->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    /** Hide legacy automotive editorial from Remitova's public technology newsroom. */
    public function scopeRemitovaVisible(Builder $query): Builder
    {
        $legacyCategories = [
            'Buying Guides', 'Import Guides', 'Comparisons', 'Safety & NTSA', 'Inspection', 'EV & Hybrid',
            'Financing', 'Insurance', 'Maintenance', 'Neighborhood Guides', 'Selling Guides', 'Kenya Culture',
            'Dealer Guides', 'Import Tax & KRA', 'Car Fraud & Safety', 'Gearbox & Repairs', 'NTSA & Laws',
        ];
        $legacyTerms = [
            'vehicle', 'vehicles', 'car ', 'cars', 'dealer', 'showroom', 'motor', 'auction', 'ntsa', 'kra',
            'suv', 'odometer', 'ecitizen', 'trade-in', 'logbook', 'import duty', 'mechanic', 'gearbox',
            'hybrid', 'spare part', 'toyota', 'nissan', 'mazda', 'honda', 'subaru', 'mercedes', 'bmw', 'epra',
            'voitures', 'kenya auto deals', 'votara',
        ];

        return $query->whereNotIn('category', $legacyCategories)
            ->where(static function (Builder $q) use ($legacyTerms): void {
                foreach ($legacyTerms as $term) {
                    $q->where('title', 'not like', '%'.$term.'%');
                }
            });
    }

    public function getReadingTimeAttribute(): int
    {
        if ($this->reading_time_minutes) {
            return $this->reading_time_minutes;
        }
        $words = str_word_count(strip_tags((string) $this->content));

        return max(1, (int) ceil($words / 190));
    }

    public function getWordCountAttribute(): int
    {
        return str_word_count(strip_tags((string) $this->content));
    }

    /** Resolve the editorial image or use Remitova's neutral technology-services placeholder. */
    public function resolvedFeaturedImage(): string
    {
        $raw = trim((string) ($this->featured_image ?? ''));
        if ($raw !== '' && (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://') || str_starts_with($raw, '/uploads/') || str_starts_with($raw, '/storage/'))) {
            return $raw;
        }
        if ($raw !== '' && is_file(public_path(ltrim($raw, '/')))) {
            return '/'.ltrim($raw, '/');
        }

        return '/images/remitova/service-default.svg';
    }

    /**
     * Resolve this article's OpenGraph image (admin override if uploaded/set, otherwise unique branded /og/blog/{slug}.jpg).
     */
    public function resolvedOgImagePath(): string
    {
        $raw = trim((string) ($this->og_image ?? ''));
        $retiredStockImage = preg_match('#^/?images/(?:og/og-|cars/|hero-banner\.jpg$|og-homepage-header\.jpg$)#i', $raw) === 1;
        $unsupportedOgImage = strtolower(pathinfo($raw, PATHINFO_EXTENSION)) === 'svg';
        if ($raw !== '' && ! $retiredStockImage && ! $unsupportedOgImage) {
            return str_starts_with($raw, 'http') ? $raw : '/'.ltrim($raw, '/');
        }

        return '/og/blog/'.rawurlencode((string) $this->slug).'.jpg';
    }

    public function resolvedOgImageUrl(): string
    {
        $path = $this->resolvedOgImagePath();
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return function_exists('tenant_url') ? tenant_url($path) : url($path);
    }

    public function imageAlt(?string $context = null): string
    {
        return \App\Support\BrandingConfig::imageAlt(
            (string) $this->title,
            $context ?: ($this->category ? "{$this->category} editorial guide" : 'Digital services guide')
        );
    }

    /**
     * Google SERP-safe title (<= 60 chars when auto-derived; preserves explicit admin meta_title).
     */
    public function resolvedMetaTitle(): string
    {
        $brand = \App\Support\SeoMetaResolver::safeBrandName();
        $raw = trim((string) ($this->meta_title ?? ''));
        if ($raw !== '') {
            return \App\Support\SeoMetaResolver::sanitizeText($raw, $brand);
        }

        return \App\Support\EditorialBlogMatrix::fitMetaTitle((string) $this->title, $brand);
    }

    /**
     * Google SERP-safe meta description (135–158 chars when auto-derived; preserves explicit admin meta_description).
     */
    public function resolvedMetaDescription(): string
    {
        $brand = \App\Support\SeoMetaResolver::safeBrandName();
        $raw = trim((string) ($this->meta_description ?? ''));
        if ($raw !== '') {
            return \App\Support\SeoMetaResolver::sanitizeText($raw, $brand);
        }

        $source = trim((string) ($this->excerpt ?: strip_tags((string) $this->content)));

        return \App\Support\EditorialBlogMatrix::fitMetaDescription($source);
    }

    /**
     * Split sanitized article HTML after paragraph 2 (or paragraph 1 if concise) so the article's
     * unique branded OG image can float left cleanly inside the magazine body without breaking tags.
     *
     * @return array{before: string, after: string}
     */
    public function splitContentForInlineOg(): array
    {
        $clean = \App\Support\HtmlSanitizer::clean((string) $this->content);
        if (preg_match_all('/<\/p>/i', $clean, $matches, PREG_OFFSET_CAPTURE) && ! empty($matches[0])) {
            $pick = isset($matches[0][1]) ? $matches[0][1] : $matches[0][0];
            $cut = (int) $pick[1] + strlen($pick[0]);

            return [
                'before' => trim(substr($clean, 0, $cut)),
                'after' => trim(substr($clean, $cut)),
            ];
        }

        return ['before' => '', 'after' => $clean];
    }

    /**
     * Structured NewsArticle / BlogPosting JSON-LD payload for Google rich results.
     *
     * @return array<string, mixed>
     */
    public function toSchemaOrg(string $canonicalUrl): array
    {
        $brand = \App\Support\BrandingConfig::site();
        $trade = \App\Support\SeoMetaResolver::safeBrandName($brand);
        $baseUrl = rtrim(\App\Support\SiteUrl::baseUrl(), '/');
        $ogUrl = $this->resolvedOgImageUrl();
        $feat = $this->resolvedFeaturedImage();
        $featUrl = str_starts_with($feat, 'http') ? $feat : $baseUrl.$feat;

        return [
            '@context' => 'https://schema.org',
            '@type' => 'NewsArticle',
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonicalUrl,
            ],
            'headline' => \Illuminate\Support\Str::limit($this->title, 110, ''),
            'description' => $this->resolvedMetaDescription(),
            'image' => [
                [
                    '@type' => 'ImageObject',
                    'url' => $ogUrl,
                    'width' => 1200,
                    'height' => 630,
                ],
                $featUrl,
            ],
            'articleSection' => $this->category ?: 'Digital Services Guides',
            'keywords' => $this->meta_keywords ?: (is_array($this->tags) ? implode(', ', $this->tags) : ''),
            'wordCount' => $this->word_count,
            'datePublished' => optional($this->published_at ?? $this->created_at)->toIso8601String(),
            'dateModified' => optional($this->updated_at ?? $this->published_at ?? $this->created_at)->toIso8601String(),
            'author' => [
                '@type' => 'Person',
                'name' => $this->author?->name ?: "{$trade} Editorial Desk",
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => $trade,
                'url' => $baseUrl,
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $baseUrl.'/images/logo.png',
                ],
            ],
        ];
    }
}
