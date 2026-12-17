<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 127 — Part 12: Per-Tenant Authentic Flag Stripes & Video Studio Brand Palettes across all 22 countries.
 */
class TenantVideoBrandingSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('tenant_video_brandings') || ! Schema::hasTable('tenants')) {
            return;
        }
        $flags = [
            'KE' => [['#000000', '#dc2626', '#ffffff', '#15803d'], '#dc2626', '#0b1325', '#15803d', 'en'],
            'UG' => [['#000000', '#facc15', '#dc2626'], '#dc2626', '#0b1325', '#facc15', 'en'],
            'TZ' => [['#16a34a', '#facc15', '#000000', '#0284c7'], '#0284c7', '#0b1325', '#16a34a', 'sw'],
            'RW' => [['#0284c7', '#facc15', '#16a34a'], '#0284c7', '#0b1325', '#facc15', 'en'],
            'NG' => [['#15803d', '#ffffff', '#15803d'], '#15803d', '#0b1325', '#f59e0b', 'en'],
            'GH' => [['#dc2626', '#facc15', '#15803d'], '#dc2626', '#0b1325', '#facc15', 'en'],
            'ZA' => [['#15803d', '#facc15', '#000000', '#dc2626', '#1d4ed8'], '#15803d', '#0b1325', '#facc15', 'en'],
            'ET' => [['#16a34a', '#facc15', '#dc2626'], '#16a34a', '#0b1325', '#facc15', 'en'],
            'EG' => [['#dc2626', '#ffffff', '#000000'], '#dc2626', '#0b1325', '#d97706', 'ar'],
            'MA' => [['#c1272d', '#006233'], '#c1272d', '#0b1325', '#006233', 'fr'],
            'SN' => [['#16a34a', '#facc15', '#dc2626'], '#16a34a', '#0b1325', '#facc15', 'fr'],
            'CI' => [['#f97316', '#ffffff', '#16a34a'], '#f97316', '#0b1325', '#16a34a', 'fr'],
            'CM' => [['#16a34a', '#dc2626', '#facc15'], '#16a34a', '#0b1325', '#dc2626', 'fr'],
            'CD' => [['#0284c7', '#facc15', '#dc2626'], '#0284c7', '#0b1325', '#dc2626', 'fr'],
            'ZM' => [['#15803d', '#dc2626', '#000000', '#f97316'], '#15803d', '#0b1325', '#f97316', 'en'],
            'ZW' => [['#16a34a', '#facc15', '#dc2626', '#000000'], '#16a34a', '#0b1325', '#facc15', 'en'],
            'BW' => [['#38bdf8', '#ffffff', '#000000'], '#0284c7', '#0b1325', '#38bdf8', 'en'],
            'NA' => [['#1d4ed8', '#dc2626', '#16a34a'], '#1d4ed8', '#0b1325', '#dc2626', 'en'],
            'MW' => [['#000000', '#dc2626', '#15803d'], '#dc2626', '#0b1325', '#15803d', 'en'],
            'MZ' => [['#0d9488', '#000000', '#facc15', '#dc2626'], '#0d9488', '#0b1325', '#facc15', 'pt'],
            'AO' => [['#dc2626', '#000000', '#facc15'], '#dc2626', '#0b1325', '#facc15', 'pt'],
            'MU' => [['#dc2626', '#1d4ed8', '#facc15', '#16a34a'], '#1d4ed8', '#0b1325', '#facc15', 'en'],
        ];
        $now = now();
        $rows = [];
        foreach (DB::table('tenants')->select('id', 'name', 'country_code', 'country_name')->get() as $t) {
            $cc = strtoupper((string) ($t->country_code ?: 'KE'));
            [$stripes, $pri, $sec, $acc, $lang] = $flags[$cc] ?? [['#dc2626', '#0b1325', '#16a34a'], '#dc2626', '#0b1325', '#f59e0b', 'en'];
            $rows[] = [
                'tenant_id' => $t->id,
                'studio_enabled' => true,
                'primary_color' => $pri,
                'secondary_color' => $sec,
                'accent_color' => $acc,
                'flag_stripe_colors_json' => json_encode($stripes),
                'default_banner_badge' => 'DIGITAL SERVICES',
                'default_language' => $lang,
                'monthly_video_quota' => 50,
                'max_duration_sec' => 120,
                'watermark_enabled' => true,
                'allow_ai_voiceover' => true,
                'allow_bg_removal' => true,
                'legal_disclaimer' => "Promotional video for {$t->name}. Service scope, availability and pricing are confirmed before work begins.",
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('tenant_video_brandings')->insertOrIgnore($chunk);
        }
        if (Schema::hasColumn('tenant_video_brandings', 'default_banner_badge')) {
            DB::table('tenant_video_brandings')->where(function ($query): void {
                $query->where('default_banner_badge', 'like', '%NO. 1 IN%')
                    ->orWhere('default_banner_badge', 'like', '%CARS%')
                    ->orWhere('default_banner_badge', 'like', '%VEHICLE%');
            })->update(['default_banner_badge' => 'DIGITAL SERVICES', 'updated_at' => $now]);
        }
        if (Schema::hasColumn('tenant_video_brandings', 'legal_disclaimer')) {
            DB::table('tenant_video_brandings')->where(function ($query): void {
                foreach (['%automotive%', '%vehicle%', '%cars%', '%dealership%', '%motor sale%', '%NTSA%'] as $legacyText) {
                    $query->orWhere('legal_disclaimer', 'like', $legacyText);
                }
            })->update([
                'legal_disclaimer' => 'Promotional content. Service scope, availability and pricing are confirmed before work begins.',
                'updated_at' => $now,
            ]);
        }
    }
}
