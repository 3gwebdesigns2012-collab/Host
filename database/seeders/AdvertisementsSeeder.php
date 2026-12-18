<?php

namespace Database\Seeders;

use App\Models\Advertisement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Seeds Remitova IT service promotions and retires automotive house ads on rerun. */
class AdvertisementsSeeder extends Seeder
{
    public function run(): void
    {
        $ads = [
            ['slug' => 'remitova-software-development', 'name' => 'Custom Software Development', 'slot' => 'home_hero_below', 'ad_type' => 'house', 'headline' => 'Turn your business requirements into reliable software.', 'cta_text' => 'Discuss a project', 'target_url' => '/projects', 'priority' => 20],
            ['slug' => 'remitova-managed-hosting', 'name' => 'Managed Hosting and Cloud', 'slot' => 'services_top', 'ad_type' => 'house', 'headline' => 'Hosting, cloud infrastructure and support designed around your workload.', 'cta_text' => 'Explore hosting', 'target_url' => '/services/hosting', 'priority' => 15],
            ['slug' => 'remitova-security-services', 'name' => 'Cybersecurity Services', 'slot' => 'service_sidebar', 'ad_type' => 'house', 'headline' => 'Improve visibility into security risks before they become incidents.', 'cta_text' => 'Explore security', 'target_url' => '/services/security', 'priority' => 15],
            ['slug' => 'remitova-digital-services', 'name' => 'Remitova Digital Services', 'slot' => 'footer_above', 'ad_type' => 'house', 'headline' => 'Software, cloud, design and managed IT for growing organizations.', 'cta_text' => 'Browse services', 'target_url' => '/services', 'priority' => 10],
        ];

        $now = now();
        if (Schema::hasTable('advertisements') && Schema::hasColumn('advertisements', 'is_active')) {
            $legacyAds = DB::table('advertisements')->where(function ($query): void {
                foreach (['%automotive%', '%vehicle%', '%car %', '%cars%', '%dealership%', '%showroom%', '%auction%', '%mechanic%', '%import%', '%spare part%', '%listing%'] as $term) {
                    foreach (['name', 'slug', 'headline', 'cta_text', 'target_url', 'code_snippet'] as $column) {
                        if (Schema::hasColumn('advertisements', $column)) $query->orWhere($column, 'like', $term);
                    }
                }
            });
            $updates = ['is_active' => false, 'updated_at' => $now];
            foreach ([
                'name' => 'Archived legacy advertisement',
                'headline' => 'This legacy advertisement has been retired.',
                'cta_text' => 'Explore Remitova services',
                'target_url' => '/services',
                'code_snippet' => '',
                'image_path' => '/images/remitova/service-default.svg',
            ] as $column => $value) {
                if (Schema::hasColumn('advertisements', $column)) $updates[$column] = $value;
            }
            $legacyAds->update($updates);
        }

        foreach ($ads as $row) {
            Advertisement::query()->updateOrCreate(
                ['slug' => $row['slug']],
                array_merge(['open_in_new_tab' => false, 'device_scope' => 'all', 'page_scope' => 'all', 'is_active' => true], $row)
            );
        }
    }
}
