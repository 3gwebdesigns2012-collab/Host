<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

use App\Support\BrandingConfig;
use App\Support\SeoMetaResolver;
use Database\Seeders\SeoSettingsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent PR #48 upgrade:
 * 1. Applies company-branded alt text to existing stock media without changing catalog prices.
 * 2. Seeds / upgrades per-page Google SERP-compliant SEO titles, meta descriptions, rich keywords,
 *    and dedicated branded 1200x630 OG images while preserving custom admin-edited metadata and uploads.
 * 3. Leaves editorial content to reviewed IT-service seed data; legacy automotive articles are not published.
 * 4. Clears application, SEO, sitemap, blog category, and compiled view caches safely.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Upgrade stock SVG placeholders to Batch-2 real JPEGs without changing ANY posted price
        // Refresh existing stock media alt_text rows missing the brand trade name
        $brand = BrandingConfig::site();
        $trade = SeoMetaResolver::safeBrandName($brand);
        if (Schema::hasTable('media') && Schema::hasColumn('media', 'alt_text') && $trade !== '') {
            DB::table('media')
                ->where('type', 'image')
                ->where(static function ($q): void {
                    $q->where('file_path', 'like', '/images/%')
                        ->orWhere('file_path', 'like', 'images/%');
                })
                ->where(static function ($q) use ($trade): void {
                    $q->whereNull('alt_text')
                        ->orWhere('alt_text', '')
                        ->orWhere('alt_text', 'not like', '%'.$trade.'%');
                })
                ->orderBy('id')
                ->chunkById(250, static function ($rows) use ($trade): void {
                    foreach ($rows as $row) {
                        $newAlt = BrandingConfig::imageAlt($row->alt_text ?: 'IT service image', null, $trade);
                        DB::table('media')->where('id', $row->id)->update(['alt_text' => \Illuminate\Support\Str::limit($newAlt, 190, '')]);
                    }
                });
        }

        // 2. Seed / upgrade Google-length per-page SEO metadata & unique branded OG cards
        if (Schema::hasTable('seo_settings') && ! app()->runningUnitTests()) {
            (new SeoSettingsSeeder)->run();

            // Upgrade only unmodified factory-default meta titles/descriptions on existing rows
            $legacyTitles = [
                'Used & Foreign Used Cars for Sale in Kenya',
                'Import a Car to Kenya from Japan, UK, UAE & Singapore',
                'Live Japanese & International Auto Auctions',
                'Genuine OEM & Imported Auto Spare Parts in Kenya',
                'Certified Mechanics, Valuers, Inspectors & Insurance Agents',
                'Dealer Subscription Packages & Listing Boosts',
                'Car Loans & Asset Financing in Kenya',
                'KRA CRSP Car Import Duty Calculator (Kenya)',
                'Verify Official Company Documents (QR & Barcode)',
                'Kenya Car Buying Guides, Reviews & Import News',
                'Trusted Automotive Marketplace',
            ];
            foreach (SeoSettingsSeeder::pageDefinitions($trade) as [$key, $label, $title, $desc, $keywords, $schemaType, $ogImage]) {
                $row = DB::table('seo_settings')->where('key', $key)->first();
                if (! $row) {
                    continue;
                }
                $upd = [];
                $curTitle = trim((string) ($row->meta_title ?? ''));
                $curDesc = trim((string) ($row->meta_description ?? ''));
                $isLegacyTitle = $curTitle === '' || SeoMetaResolver::isFactoryDefaultTitle($curTitle);
                if (! $isLegacyTitle) {
                    foreach ($legacyTitles as $needle) {
                        if (str_contains($curTitle, $needle)) {
                            $isLegacyTitle = true;
                            break;
                        }
                    }
                }
                if ($isLegacyTitle) {
                    $upd['meta_title'] = $title;
                    $upd['og_title'] = $title;
                }
                if ($curDesc === '' || SeoMetaResolver::isFactoryDefaultDescription($curDesc) || mb_strlen($curDesc) > 165) {
                    if (SeoMetaResolver::isFactoryDefaultDescription($curDesc) || $curDesc === '') {
                        $upd['meta_description'] = $desc;
                        $upd['og_description'] = $desc;
                    }
                }
                if (trim((string) ($row->meta_keywords ?? '')) === '') {
                    $upd['meta_keywords'] = $keywords;
                }
                $curOg = trim((string) ($row->og_image ?? ''));
                if ($curOg === '' || $curOg === '/images/hero-banner.jpg' || ($key !== 'home' && $curOg === '/images/og-homepage-header.jpg')) {
                    $upd['og_image'] = $ogImage;
                }
                if ($upd !== []) {
                    $upd['updated_at'] = now();
                    DB::table('seo_settings')->where('id', $row->id)->update($upd);
                }
            }
        }

        // Automotive editorial generation has been retired. Reviewed Remitova IT-service
        // articles are seeded by BlogPostsSeeder after migrations; never publish legacy
        // vehicle matrix content from a schema migration.

        // 4. Clear application, SEO, blog & compiled view caches safely
        SeoMetaResolver::flushCache();
        try {
            Cache::forget('seo.sitemap.xml');
            for ($t = 1; $t <= 25; $t++) {
                Cache::forget("blog.categories.t{$t}");
            }
            if (! app()->runningUnitTests()) {
                Artisan::call('view:clear');
            }
        } catch (\Throwable) {
            // Non-fatal in restricted CLI environments
        }
    }

    public function down(): void
    {
        // Non-destructive media, SEO, OG image & editorial content migration
    }
};
