<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reuses legacy video categories as Remitova technology and digital-services campaigns. */
class VideoTemplateCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('video_template_categories')) {
            return;
        }

        $now = now();
        $categories = [
            'digital-announcements' => ['Digital Announcements', '💻', 'Product, service and company announcements for Remitova digital audiences.'],
            'service-referral-partners' => ['Services Referral Partner Recruitment', '🤝', 'Recruit and onboard qualified partners for software, hosting and IT services.'],
            'managed-it-professionals' => ['Managed IT Professionals', '🧰', 'Introduce managed support, cloud operations and technical delivery capabilities.'],
            'client-technology-education' => ['Client Technology Education', '📘', 'Practical guidance that helps organizations make informed technology decisions.'],
            'partner-recruitment' => ['Services Referral Partners', '📣', 'Explain the Remitova referral programme and its current terms clearly.'],
            'regional-technology-services' => ['Regional Technology Services', '🌍', 'Showcase locally relevant digital services without unsupported market-leading claims.'],
            'technology-feature-highlights' => ['Technology Feature Highlights', '✨', 'Explain product capabilities, service scope and implementation considerations.'],
            'technology-case-studies' => ['Technology Case Studies', '📈', 'Share approved, evidence-based project outcomes and lessons learned.'],
            'cloud-migration' => ['Cloud Migration & Global Delivery', '☁️', 'Explain cloud transitions, cross-region infrastructure and migration planning.'],
            'community-digital-skills' => ['Community Digital Skills', '🎓', 'Promote technology education, practical skills and responsible digital inclusion.'],
            'digital-education' => ['Digital Education', '🧠', 'Create useful explainers about software, security, hosting and cloud services.'],
            'seasonal-technology-campaigns' => ['Seasonal Technology Campaigns', '🗓️', 'Prepare timely, accurate campaigns for relevant regional dates and service needs.'],
        ];
        $legacySlugMap = [
            'breaking-news' => 'digital-announcements',
            'dealer-recruitment' => 'service-referral-partners',
            'mechanic-pro' => 'managed-it-professionals',
            'buyer-education' => 'client-technology-education',
            'agent-recruitment' => 'partner-recruitment',
            'best-in-africa' => 'regional-technology-services',
            'feature-highlights' => 'technology-feature-highlights',
            'success-stories' => 'technology-case-studies',
            'import-cross-border' => 'cloud-migration',
            'community-impact' => 'community-digital-skills',
            'education-tips' => 'digital-education',
            'holiday-seasonal' => 'seasonal-technology-campaigns',
        ];

        foreach ($legacySlugMap as $oldSlug => $newSlug) {
            $old = DB::table('video_template_categories')->where('slug', $oldSlug)->first(['id']);
            if (! $old) {
                continue;
            }

            $target = DB::table('video_template_categories')->where('slug', $newSlug)->first(['id']);
            if ($target && (int) $target->id !== (int) $old->id) {
                if (Schema::hasTable('video_templates')) {
                    DB::table('video_templates')->where('category_id', $old->id)->update(['category_id' => $target->id]);
                }
                DB::table('video_template_categories')->where('id', $old->id)->delete();
            } else {
                DB::table('video_template_categories')->where('id', $old->id)->update([
                    'slug' => $newSlug,
                    'updated_at' => $now,
                ]);
            }
        }

        foreach ($categories as $index => $category) {
            [$name, $icon, $description] = $category;
            DB::table('video_template_categories')->updateOrInsert(
                ['slug' => $index],
                [
                    'name' => $name,
                    'icon' => $icon,
                    'description' => $description,
                    'sort_order' => $index === 'digital-announcements' ? 0 : array_search($index, array_keys($categories), true) + 1,
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        DB::table('video_template_categories')->updateOrInsert(
            ['slug' => 'digital-services'],
            [
                'name' => 'Digital Services & Technology',
                'icon' => '💻',
                'description' => 'Templates for explaining digital projects, technology planning and Remitova services.',
                'sort_order' => 1,
                'is_active' => true,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }
}
