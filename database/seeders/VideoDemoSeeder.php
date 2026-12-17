<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sample demo creative showing Remitova digital services rather than the retired vehicle marketplace. */
class VideoDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('agent_videos') || ! Schema::hasTable('sales_agent_profiles')) {
            return;
        }

        $now = now();
        $demoCopy = [
            'title' => 'Sample — Digital Services for Growing Teams',
            'headline_text' => 'Plan Your Next Digital Project',
            'subheadline_text' => 'Software • Cloud • Cybersecurity • Expert Support',
            'banner_tag' => 'DIGITAL SERVICES',
            'script_text' => 'Planning a digital project? Remitova helps organizations explore software, websites, cloud, cybersecurity and practical IT support. Share your goals and request a scoped conversation at {tenant_domain}.',
        ];

        $existingDemos = DB::table('agent_videos')->where('is_demo', true)->get(['id']);
        foreach ($existingDemos as $demo) {
            DB::table('agent_videos')->where('id', $demo->id)->update($demoCopy + ['updated_at' => $now]);
        }
        if ($existingDemos->isNotEmpty()) {
            return;
        }

        $agent = DB::table('sales_agent_profiles')->select('id', 'tenant_id', 'referral_code', 'agent_code')->first();
        $tpl = DB::table('video_templates')->where('slug', 'remitova-digital-intro')->value('id');
        if (! $tpl) {
            $tpl = DB::table('video_templates')->where('is_active', true)->value('id');
        }
        if (! $agent || ! $tpl) {
            return;
        }

        DB::table('agent_videos')->insertOrIgnore([
            $demoCopy + [
                'tenant_id' => $agent->tenant_id ?: 1,
                'agent_id' => $agent->id,
                'template_id' => $tpl,
                'share_token' => 'DEMO-DIGITAL-001',
                'aspect_ratio' => '16:9',
                'duration_sec' => 30,
                'language_code' => 'en',
                'bg_removal_mode' => 'ai_auto',
                'video_ai_enhanced' => true,
                'voice_ai_enhanced' => true,
                'referral_badge_side' => 'left',
                'referral_code_shown' => $agent->referral_code ?: $agent->agent_code,
                'export_format' => 'webm',
                'status' => 'ready',
                'is_demo' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }
}
