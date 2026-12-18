<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OG_IMAGE_PATH = '/images/og-homepage-header.jpg';

    public function up(): void
    {
        // 1. Seed / upgrade global default OG share image (preserving any custom uploaded /uploads/... image)
        if (Schema::hasTable('settings')) {
            $current = trim((string) (DB::table('settings')->where('key', 'seo.default_og_image')->value('value') ?? ''));
            if ($current === '' || $current === '/images/hero-banner.jpg') {
                Setting::setValue('seo.default_og_image', self::OG_IMAGE_PATH, 'seo', 'string');
            }
        }

        // 2. Seed / upgrade per-page seo_settings.og_image rows where unset or still legacy hero-banner.jpg
        if (Schema::hasTable('seo_settings') && Schema::hasColumn('seo_settings', 'og_image')) {
            DB::table('seo_settings')
                ->where(static function ($q): void {
                    $q->whereNull('og_image')
                        ->orWhere('og_image', '')
                        ->orWhere('og_image', '/images/hero-banner.jpg');
                })
                ->update([
                    'og_image' => self::OG_IMAGE_PATH,
                    'updated_at' => now(),
                ]);
        }

        // 3. Seed primary Kenya tenant branding og_image_path (non-primary tenants stay isolated with /tenant-og.svg)
        if (Schema::hasTable('tenants') && Schema::hasTable('tenant_branding') && Schema::hasColumn('tenant_branding', 'og_image_path')) {
            $primaryIds = DB::table('tenants')->where('is_primary', true)->pluck('id');
            if ($primaryIds->isNotEmpty()) {
                DB::table('tenant_branding')
                    ->whereIn('tenant_id', $primaryIds)
                    ->where(static function ($q): void {
                        $q->whereNull('og_image_path')
                            ->orWhere('og_image_path', '')
                            ->orWhere('og_image_path', '/images/hero-banner.jpg');
                    })
                    ->update([
                        'og_image_path' => self::OG_IMAGE_PATH,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Non-destructive seed migration
    }
};
