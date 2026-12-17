<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Starter video creatives for Remitova's technology and digital-services content. */
class VideoTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('video_templates') || ! Schema::hasTable('video_template_categories')) return;
        $categoryId = DB::table('video_template_categories')->where('slug', 'digital-services')->value('id');
        if (! $categoryId) return;

        $now = now();
        $templates = [
            ['remitova-digital-intro', 'Digital Services Introduction', 'REMITOVA', 'Digital Services for Growing Teams', 'Clear scope • Human-reviewed proposals', 'luxury_gold', '16:9', 30, 'right', true],
            ['remitova-project-brief', 'Start a Project Brief', 'PROJECT PLANNING', 'Turn Your Idea Into a Clear Brief', 'Share goals, users and requirements', 'breaking_news', '9:16', 30, 'left', true],
            ['remitova-technology-planning', 'Technology Planning', 'PLAN WITH CLARITY', 'Start With the Problem to Solve', 'Agree scope and next steps before work begins', 'breaking_news', '1:1', 30, 'right', false],
            ['remitova-digital-workflow', 'Digital Operations', 'DIGITAL OPERATIONS', 'Make Everyday Work Simpler', 'Discuss processes, tools and user needs', 'breaking_news', '4:5', 30, 'left', false],
            ['remitova-hosting-questions', 'Hosting and Infrastructure', 'INFRASTRUCTURE', 'Plan Your Hosting Requirements', 'Review needs, security and recovery expectations', 'breaking_news', '16:9', 30, 'right', false],
            ['remitova-website-planning', 'Website Project Planning', 'WEB PROJECT', 'Build Around Your Users', 'Define content, functionality and acceptance criteria', 'breaking_news', '9:16', 15, 'left', false],
            ['remitova-security-basics', 'Security Planning', 'SECURITY FIRST', 'Make Security Part of the Plan', 'Review access, updates and recovery needs', 'breaking_news', '1:1', 30, 'right', false],
            ['remitova-referral-services', 'Share Remitova Services', 'REMITOVA SERVICES', 'Know a Team Planning a Digital Project?', 'Share the service catalogue and referral link', 'luxury_gold', '16:9', 30, 'left', false],
        ];

        foreach ($templates as [$slug,$title,$tag,$headline,$subheadline,$style,$ratio,$duration,$position,$featured]) {
            DB::table('video_templates')->updateOrInsert(
                ['slug' => $slug],
                [
                    'category_id' => $categoryId, 'tenant_id' => null, 'title' => $title, 'banner_tag' => $tag,
                    'headline_template' => $headline, 'subheadline_template' => $subheadline,
                    'cta_template' => 'Start a project brief at {tenant_domain}', 'style_preset' => $style,
                    'backdrop_image' => '/images/remitova/service-default.svg', 'default_tone' => 'professional',
                    'default_duration_sec' => $duration, 'default_aspect_ratio' => $ratio,
                    'referral_badge_position' => $position, 'show_live_ticker' => false,
                    'show_flag_ribbon' => false, 'show_qr_code' => true, 'allow_text_edit' => true,
                    'is_featured' => $featured, 'is_active' => true,
                    'tags_json' => json_encode(['remitova','digital-services','technology']),
                    'updated_at' => $now, 'created_at' => $now,
                ]
            );
        }

        // Keep the reusable campaign workflow, but expose only the curated IT creatives.
        // The copied gallery included vehicle imagery even where template text was generic.
        $currentSlugs = array_column($templates, 0);
        $legacyPattern = '/automotive|motor sale|\\bcars?\\b|vehicles?|dealers?|dealerships?|mechanics?|garages?|spare parts|auctions?|car imports?|vehicle imports?|motor imports?|import a car|NTSA|KRA/i';
        // Leave tenant-owned/custom creatives untouched; only curate the shared global gallery.
        $columns = ['id','tenant_id','slug','title','headline_template','subheadline_template','banner_tag','cta_template','tags_json'];
        DB::table('video_templates')->whereNull('tenant_id')->select($columns)->orderBy('id')->chunkById(200, function ($rows) use ($legacyPattern, $currentSlugs, $now): void {
            foreach ($rows as $row) {
                $copy = implode(' ', array_map(static fn ($column) => (string) ($row->{$column} ?? ''), ['title','headline_template','subheadline_template','banner_tag','cta_template','tags_json']));
                $legacyContent = ! in_array((string) $row->slug, $currentSlugs, true) || preg_match($legacyPattern, $copy) === 1;
                $updates = [];
                if ($legacyContent) {
                    $updates += [
                        'title' => 'Archived Digital Services Creative',
                        'headline_template' => 'Plan Your Next Digital Project',
                        'subheadline_template' => 'Share your goals and agree a clear scope before work begins.',
                        'banner_tag' => 'DIGITAL SERVICES',
                        'cta_template' => 'Start a project brief at {tenant_domain}',
                        'tags_json' => json_encode(['remitova','digital-services','technology']),
                        'backdrop_image' => '/images/remitova/service-default.svg',
                        'is_active' => false,
                    ];
                } elseif (preg_match('/\\b\\d+%\\s*off\\b/i', (string) $row->cta_template)) {
                    $updates['cta_template'] = 'Start a project brief at {tenant_domain}';
                }
                if ($updates !== []) {
                    $updates['updated_at'] = $now;
                    DB::table('video_templates')->where('id', $row->id)->update($updates);
                }
            }
        }, 'id', 'id');
    }
}
