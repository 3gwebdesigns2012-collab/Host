<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Generic Remitova technology and digital-services scripts for the referral studio. */
class VideoScriptTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('video_script_templates')) return;
        $now = now();
        $items = [
            ['digital-services-en-30', 'technology-intro', 'en', 30, 'professional', 'Digital Services 30s (EN)', 'Looking to move a digital project forward? {Tenant Name} helps organizations explore technology and digital services. Share your goals, discuss the scope and agree the next step. Visit {tenant_domain} to learn more.'],
            ['digital-services-sw-30', 'technology-intro', 'sw', 30, 'friendly', 'Huduma za Kidijitali 30s (SW)', 'Una wazo la mradi wa kidijitali? {Tenant Name} husaidia mashirika kuchunguza teknolojia na huduma za kidijitali. Eleza malengo yako, jadili upeo wa kazi na mpango unaofuata. Tembelea {tenant_domain}.'],
            ['digital-work-en-30', 'digital-work', 'en', 30, 'authoritative', 'Plan Your Digital Work 30s (EN)', 'Good technology work starts with a clear problem and a useful outcome. Talk with {Tenant Name} about your digital goals, constraints and priorities. Scope, timing and pricing are confirmed before work begins. Visit {tenant_domain}.'],
            ['digital-work-sw-30', 'digital-work', 'sw', 30, 'authoritative', 'Panga Mradi Wako 30s (SW)', 'Mradi mzuri wa teknolojia huanza na tatizo lililo wazi na matokeo yanayohitajika. Jadili malengo na vipaumbele vyako na {Tenant Name}. Upeo, muda na bei huthibitishwa kabla ya kazi kuanza. Tembelea {tenant_domain}.'],
            ['business-technology-en-30', 'business-technology', 'en', 30, 'professional', 'Business Technology 30s (EN)', 'Every organization has different digital needs. Tell {Tenant Name} what your team is trying to improve, what systems are involved and what success means to you. Start a project conversation at {tenant_domain}.'],
            ['referral-partner-en-30', 'referral-invite', 'en', 30, 'friendly', 'Remitova Referral 30s (EN)', 'Know a team planning a digital project? Share the {Tenant Name} service catalogue and your referral link. Program eligibility, rewards and terms depend on the active referral configuration. Visit {tenant_domain}.'],
            ['project-planning-en-30', 'safe-project-planning', 'en', 30, 'professional', 'Project Planning 30s (EN)', 'Before committing to a technology project, agree the scope, deliverables, timeline, responsibilities and payment terms in writing. {Tenant Name} reviews project briefs and confirms any proposal with you. Learn more at {tenant_domain}.'],
            ['hosting-infrastructure-en-30', 'hosting-and-infrastructure', 'en', 30, 'informative', 'Infrastructure Planning 30s (EN)', 'Planning a hosting or infrastructure change? Start with your requirements, current setup, security needs and recovery expectations. {Tenant Name} can review the brief and confirm available options at {tenant_domain}.'],
            ['digital-services-fr-30', 'technology-intro', 'fr', 30, 'professional', 'Services numériques 30s (FR)', 'Vous préparez un projet numérique ? {Tenant Name} aide les organisations à clarifier leurs besoins technologiques et leurs priorités. Le périmètre, les délais et le prix sont confirmés avant le démarrage. En savoir plus : {tenant_domain}.'],
            ['digital-services-ar-30', 'technology-intro', 'ar', 30, 'professional', 'خدمات رقمية 30 ثانية (AR)', 'هل تخطط لمشروع رقمي؟ تساعد {Tenant Name} المؤسسات على توضيح احتياجاتها التقنية وأولوياتها. يتم تأكيد نطاق العمل والجدول الزمني والتكلفة قبل البدء. تعرّف على المزيد عبر {tenant_domain}.'],
        ];

        $legacySlugs = [
            'breaking-en-30' => 'digital-services-en-30',
            'breaking-sw-30' => 'digital-services-sw-30',
            'best-africa-en-30' => 'digital-work-en-30',
            'best-country-sw-30' => 'digital-work-sw-30',
            'dealer-en-30' => 'business-technology-en-30',
            'agent-en-30' => 'referral-partner-en-30',
            'escrow-en-30' => 'project-planning-en-30',
            'import-en-30' => 'hosting-infrastructure-en-30',
            'breaking-fr-30' => 'digital-services-fr-30',
            'best-ar-30' => 'digital-services-ar-30',
        ];
        foreach ($legacySlugs as $oldSlug => $newSlug) {
            $old = DB::table('video_script_templates')->where('slug', $oldSlug)->first(['id']);
            if (! $old) {
                continue;
            }
            $target = DB::table('video_script_templates')->where('slug', $newSlug)->first(['id']);
            if ($target) {
                if (Schema::hasTable('agent_video_scripts') && Schema::hasColumn('agent_video_scripts', 'template_id')) {
                    DB::table('agent_video_scripts')->where('template_id', $old->id)->update(['template_id' => $target->id]);
                }
                DB::table('video_script_templates')->where('id', $old->id)->delete();
            } else {
                DB::table('video_script_templates')->where('id', $old->id)->update(['slug' => $newSlug, 'updated_at' => $now]);
            }
        }

        foreach ($items as $script) {
            DB::table('video_script_templates')->updateOrInsert(
                ['slug' => $script[0]],
                [
                    'category_slug' => $script[1], 'language_code' => $script[2], 'duration_sec' => $script[3],
                    'tone' => $script[4], 'title' => $script[5], 'body_template' => $script[6],
                    'hashtags' => '#Remitova #DigitalServices #Technology', 'updated_at' => $now, 'created_at' => $now,
                ]
            );
        }

        $legacyPattern = '/automotive|motor sale|\\bcars?\\b|vehicles?|dealers?|dealerships?|mechanics?|garages?|spare parts|auctions?|car imports?|vehicle imports?|NTSA|KRA/i';
        $legacyRows = DB::table('video_script_templates')->select('id','title','body_template','hashtags','language_code')->orderBy('id')->get();
        foreach ($legacyRows as $row) {
            $copy = implode(' ', [(string) $row->title, (string) $row->body_template, (string) $row->hashtags]);
            if (! preg_match($legacyPattern, $copy)) {
                continue;
            }
            [$title, $body] = match (strtolower((string) $row->language_code)) {
                'sw' => ['Panga Mradi Wako wa Kidijitali', 'Una wazo la mradi wa kidijitali? Eleza malengo, mahitaji na vipaumbele vya timu yako. Upeo wa kazi, muda na bei huthibitishwa kabla ya kazi kuanza. Tembelea {tenant_domain}.'],
                'fr' => ['Planifiez votre projet numérique', 'Vous préparez un projet numérique ? Présentez vos objectifs, besoins et priorités. Le périmètre, les délais et le prix sont confirmés avant le démarrage. En savoir plus : {tenant_domain}.'],
                'ar' => ['خطط لمشروعك الرقمي', 'هل تخطط لمشروع رقمي؟ شارك أهدافك واحتياجاتك وأولوياتك. يتم تأكيد نطاق العمل والجدول الزمني والتكلفة قبل البدء. تعرّف على المزيد عبر {tenant_domain}.'],
                default => ['Plan Your Digital Project', 'Planning a digital project? Share your goals, requirements and priorities. Scope, timing and pricing are confirmed before work begins. Learn more at {tenant_domain}.'],
            };
            DB::table('video_script_templates')->where('id', $row->id)->update([
                'category_slug' => 'digital-work', 'title' => $title, 'body_template' => $body,
                'hashtags' => '#Remitova #DigitalServices #Technology', 'updated_at' => $now,
            ]);
        }
    }
}
