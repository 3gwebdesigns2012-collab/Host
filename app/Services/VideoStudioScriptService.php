<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AgentVideoScript;
use App\Models\SalesAgentProfile;
use App\Models\TenantVideoBranding;
use App\Models\VideoTemplate;
use App\Support\BrandingConfig;

/**
 * Part 77 (Pillar EN): AI-Powered Multi-Language Video Script Writer for Sales Agents.
 */
class VideoStudioScriptService
{
    public function __construct(protected AiAssistantService $ai) {}

    /**
     * Generate 1–3 script variations calibrated to duration (15s≈40w, 30s≈80w, 60s≈160w).
     *
     * @return array{variations:list<string>,caption:string,hashtags:string,word_count:int,used_ai:bool,saved_id:?int}
     */
    public function generate(
        SalesAgentProfile $agent,
        ?VideoTemplate $template,
        string $topic,
        string $language = 'en',
        string $tone = 'professional',
        int $durationSec = 30,
        int $count = 3
    ): array {
        $site = BrandingConfig::site();
        $tenantId = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        $vBrand = TenantVideoBranding::forTenant($tenantId);

        $wordTarget = match (true) {
            $durationSec <= 15 => 40,
            $durationSec <= 30 => 80,
            default => 155,
        };

        $agentName = $agent->user?->name ?: 'Verified Agent';
        $couponCode = $agent->referral_code ?: $agent->agent_code;
        $tenantName = $site['trade_name'] ?? 'Remitova';
        $tenantDomain = $site['tenant_domain'] ?? parse_url(url('/'), PHP_URL_HOST) ?? 'remitova.co.ke';
        $country = $site['country_name'] ?? 'Kenya';
        $city = $site['city'] ?? ($agent->user?->county ?: 'Nairobi');
        $cur = $site['currency_code'] ?? 'KES';
        $phone = $site['phone_primary'] ?? '';

        $langName = match ($language) {
            'sw' => 'Kiswahili ONLY (zero English mixing)',
            'fr' => 'French ONLY',
            'ar' => 'Arabic ONLY',
            'lg' => 'Luganda ONLY',
            'pt' => 'Portuguese ONLY',
            default => 'English ONLY (zero Swahili mixing)',
        };

        $storedPrompt = trim((string) ($vBrand->script_system_prompt ?? ''));
        if ($storedPrompt !== '' && preg_match('/automotive|motor sale|\\bcars?\\b|vehicles?|dealers?|dealership|mechanics?|garages?|spare parts|towing|auctions?|NTSA|KRA import|voitures|kenya auto deals/i', $storedPrompt)) {
            $storedPrompt = '';
        }
        $promptTemplate = $storedPrompt ?: (
            "You are a professional marketing copywriter for {tenant_name}, an IT and digital-services company serving {country}. "
            ."Write a {duration}-second spoken video script for referral partner {agent_name} about: {topic}. "
            ."Requirements:\n- Start with a useful, attention-grabbing hook.\n"
            ."- Describe software, websites, cloud, cybersecurity or digital operations only when relevant to the topic.\n"
            ."- Mention website {tenant_domain} and invite viewers to explore services or submit a project brief.\n"
            ."- Referral code {coupon_code} may be mentioned for attribution; do not promise a discount or offer unless provided in the approved topic.\n"
            ."- End with a clear call to action.\n"
            ."- Language: {language}.\n- Tone: {tone}.\n- Target length: ~{word_count} words.\n"
            ."- Do NOT invent prices, guarantees, availability or customer outcomes.\n- Output plain spoken words only, no stage directions or headings."
        );

        $sys = strtr($promptTemplate, [
            '{tenant_name}' => $tenantName,
            '{country}' => $country,
            '{duration}' => (string) $durationSec,
            '{agent_name}' => $agentName,
            '{topic}' => $topic,
            '{coupon_code}' => $couponCode,
            '{tenant_domain}' => $tenantDomain,
            '{language}' => $langName,
            '{tone}' => $tone,
            '{word_count}' => (string) $wordTarget,
        ]);

        $variations = [];
        $usedAi = false;

        $aiRes = $this->ai->complete("Write spoken script for: {$topic}", $sys, 380, 'video_script');
        if ($aiRes['ok'] && trim($aiRes['text']) !== '') {
            $usedAi = true;
            $variations[] = trim($aiRes['text']);
        }

        // Fill remaining requested variations with crisp, localized, zero-mixing spoken scripts
        $fallbacks = $this->localizedFallbackScripts($language, [
            'tenant_name' => $tenantName,
            'tenant_domain' => $tenantDomain,
            'country' => $country,
            'city' => $city,
            'currency' => $cur,
            'agent_name' => $agentName,
            'coupon_code' => $couponCode,
            'topic' => $topic,
            'phone' => $phone,
            'duration' => $durationSec,
        ]);

        foreach ($fallbacks as $fb) {
            if (count($variations) >= max(1, min(3, $count))) {
                break;
            }
            $variations[] = $fb;
        }

        $primary = $variations[0];
        $wordCount = str_word_count(strip_tags($primary));
        $hashtags = $this->buildHashtags($tenantName, $country, $city, $template?->category?->slug ?? 'digital-services');
        $caption = $language === 'sw'
            ? "{$topic} — Tembelea {$tenantDomain} kuchunguza huduma. Taja msimbo wa rufaa {$couponCode} kwa utambulisho; ofa zozote zitathibitishwa kando. {$hashtags}"
            : "{$topic} — Explore services at {$tenantDomain}. Mention referral code {$couponCode} for attribution; any offer must be confirmed separately. {$hashtags}";

        $saved = AgentVideoScript::query()->create([
            'agent_id' => $agent->id,
            'template_id' => $template?->id,
            'language_code' => $language,
            'tone' => $tone,
            'duration_sec' => $durationSec,
            'script_text' => $primary,
            'caption_text' => mb_substr($caption, 0, 390),
            'hashtags' => mb_substr($hashtags, 0, 230),
            'word_count' => $wordCount,
            'used_ai_provider' => $usedAi,
        ]);

        return [
            'variations' => $variations,
            'caption' => $caption,
            'hashtags' => $hashtags,
            'word_count' => $wordCount,
            'used_ai' => $usedAi,
            'saved_id' => $saved->id,
        ];
    }

    /**
     * @return list<string>
     */
    protected function localizedFallbackScripts(string $lang, array $v): array
    {
        if ($lang === 'sw') {
            return [
                "Unapanga mradi wa kidijitali? {$v['tenant_name']} husaidia biashara kupanga na kutekeleza huduma za programu, tovuti, cloud na usalama wa mtandao. Mimi ni {$v['agent_name']}; leo naangazia {$v['topic']}. Tembelea {$v['tenant_domain']} uone huduma zetu au uwasilishe brief ya mradi. Tumia msimbo wangu wa rufaa {$v['coupon_code']} unapotuma ombi, kisha timu itathibitisha masharti yoyote yanayotumika.",
                "Teknolojia inapaswa kutatua tatizo halisi. Ukiwa {$v['city']}, zungumza na {$v['tenant_name']} kuhusu tovuti, mifumo ya biashara, hosting au usaidizi wa IT. Nenda {$v['tenant_domain']}, eleza unachotaka kufanikisha na utaje rufaa {$v['coupon_code']} ili timu iweze kunihusisha.",
                "Habari kutoka {$v['tenant_name']}: {$v['topic']}. Mimi ni {$v['agent_name']}. Gundua huduma za kidijitali, cloud, usalama na ukuaji wa biashara kupitia {$v['tenant_domain']}. Tuma mahitaji yako ili upate mapendekezo ya hatua zinazofuata.",
            ];
        }

        if ($lang === 'fr') {
            return [
                "Vous préparez un projet numérique ? {$v['tenant_name']} accompagne les entreprises en développement logiciel, sites web, cloud et cybersécurité. Je suis {$v['agent_name']} et je vous présente {$v['topic']}. Découvrez les services sur {$v['tenant_domain']} et envoyez un brief. Mentionnez mon code de recommandation {$v['coupon_code']} ; l’équipe confirmera les conditions éventuelles.",
                "La technologie doit répondre à un besoin concret. À {$v['city']}, échangez avec {$v['tenant_name']} sur un site web, un système métier, l’hébergement ou le support informatique. Visitez {$v['tenant_domain']}, décrivez votre objectif et indiquez la recommandation {$v['coupon_code']}.",
                "À découvrir chez {$v['tenant_name']} : {$v['topic']}. Je suis {$v['agent_name']}. Explorez les services numériques, le cloud, la sécurité et les solutions de croissance sur {$v['tenant_domain']}, puis partagez vos besoins avec l’équipe.",
            ];
        }

        return [
            "Planning a digital project? {$v['tenant_name']} helps organizations scope software, websites, cloud and cybersecurity work. I’m {$v['agent_name']}, sharing {$v['topic']}. Explore services at {$v['tenant_domain']} and send a project brief. Include my referral code {$v['coupon_code']} so the team can attribute your enquiry; any offer will be confirmed with its terms.",
            "Technology should solve a real problem. If you’re in {$v['city']}, talk to {$v['tenant_name']} about a website, business system, hosting or ongoing IT support. Visit {$v['tenant_domain']}, describe the outcome you need and mention referral code {$v['coupon_code']}.",
            "A useful update from {$v['tenant_name']}: {$v['topic']}. I’m {$v['agent_name']}. Explore digital services, cloud, security and business growth support at {$v['tenant_domain']}, then share your requirements for a scoped conversation.",
        ];
    }

    protected function buildHashtags(string $brand, string $country, string $city, string $catSlug): string
    {
        $clean = static fn (string $s): string => '#'.preg_replace('/[^A-Za-z0-9]/', '', ucwords(strtolower($s)));

        return implode(' ', array_unique([
            $clean($brand),
            '#DigitalServices',
            '#SoftwareDevelopment',
            '#CloudComputing',
            '#Cybersecurity',
            $clean($country),
            $clean($city),
            $clean(str_replace(['_', '-'], ' ', $catSlug)),
        ]));
    }

    /**
     * Build downloadable SRT captions from plain spoken script text.
     */
    public function buildSrt(string $script, int $durationSec = 30): string
    {
        $words = preg_split('/\s+/', trim($script)) ?: [];
        if ($words === []) {
            return "1\n00:00:00,000 --> 00:00:05,000\n\n";
        }
        $chunks = array_chunk($words, 8);
        $slice = max(1.5, $durationSec / max(1, count($chunks)));
        $srt = '';
        $t = 0.0;
        foreach ($chunks as $i => $chunk) {
            $start = $this->fmtSrtTime($t);
            $end = $this->fmtSrtTime(min($durationSec, $t + $slice));
            $srt .= ($i + 1)."\n{$start} --> {$end}\n".implode(' ', $chunk)."\n\n";
            $t += $slice;
        }

        return $srt;
    }

    protected function fmtSrtTime(float $sec): string
    {
        $ms = (int) round(($sec - floor($sec)) * 1000);
        $total = (int) floor($sec);
        $h = intdiv($total, 3600);
        $m = intdiv($total % 3600, 60);
        $s = $total % 60;

        return sprintf('%02d:%02d:%02d,%03d', $h, $m, $s, min(999, $ms));
    }
}
