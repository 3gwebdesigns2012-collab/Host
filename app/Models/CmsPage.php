<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CmsPage extends Model
{
    use BelongsToTenant;

    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'page_key',
        'title',
        'slug',
        'route_path',
        'subtitle',
        'hero_image',
        'content',
        'sections',
        'template',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'og_title',
        'og_description',
        'og_image',
        'canonical_url',
        'robots',
        'schema_json',
        'is_published',
        'is_system',
        'show_in_header',
        'show_in_footer',
        'sort_order',
        'updated_by',
    ];

    protected $casts = [
        'sections' => 'array',
        'schema_json' => 'array',
        'is_published' => 'boolean',
        'is_system' => 'boolean',
        'show_in_header' => 'boolean',
        'show_in_footer' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function forKey(string $pageKey): ?self
    {
        try {
            $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;

            return Cache::remember("tenant:{$tid}:cms_page_{$pageKey}", 300, static function () use ($pageKey): ?self {
                return self::query()->where('page_key', $pageKey)->where('is_published', true)->first();
            });
        } catch (Throwable) {
            return null;
        }
    }

    public static function forgetKey(string $pageKey): void
    {
        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        Cache::forget("tenant:{$tid}:cms_page_{$pageKey}");
        Cache::forget("cms_page_{$pageKey}");
    }

    public function resolvedHeroImage(): string
    {
        $raw = trim((string) ($this->hero_image ?? ''));
        if ($raw === '' || preg_match('#^/?images/(?:og/og-|cars/|hero-banner\\.jpg$|og-homepage-header\\.jpg$)#i', $raw) === 1) {
            return '/images/remitova-og.jpg';
        }

        return $raw;
    }

    public function seoMeta(?string $fallbackTitle = null, ?string $fallbackDescription = null): array
    {
        $ogImage = trim((string) ($this->og_image ?? ''));
        if ($ogImage === '' || preg_match('#^/?images/(?:og/og-|cars/|hero-banner\\.jpg$|og-homepage-header\\.jpg$)#i', $ogImage) === 1) {
            $ogImage = $this->resolvedHeroImage();
        }

        return [
            'title' => $this->meta_title ?: ($this->title ?: $fallbackTitle),
            'description' => $this->meta_description ?: ($this->subtitle ?: $fallbackDescription),
            'keywords' => $this->meta_keywords,
            'og_title' => $this->og_title ?: $this->meta_title ?: $this->title,
            'og_description' => $this->og_description ?: $this->meta_description ?: $this->subtitle,
            'og_image' => $ogImage,
            'canonical' => $this->canonical_url,
            'robots' => $this->robots ?: 'index, follow',
        ];
    }
}
