<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Country;
use App\Models\Tenant;
use App\Models\TenantAiBrandSuggestion;
use App\Models\TenantBranding;
use Illuminate\Support\Str;

/**
 * Part 54: AI-Powered Branding & Asset Kit Generator per Tenant.
 * Works immediately in pure PHP (zero external keys required) with distinct SVG logo concepts,
 * country-flag color palettes, typography pairings, 20 brand names, 10 taglines,
 * launch copy, brand similarity warnings, guidelines HTML, and downloadable brand-assets.zip.
 */
class TenantAiBrandingService
{
    /**
     * Generate 20 country-appropriate brand name ideas.
     *
     * @return list<string>
     */
    public function suggestBrandNames(string $countryName, ?string $domain = null): array
    {
        $country = trim($countryName);
        $short = Str::before($country, ' ');
        return [
            "{$short} Digital Studio", "{$short} Technology Group", "Nexa Digital {$short}",
            "CloudBridge {$short}", "PixelForge {$short}", "BrightStack {$short}",
            "Northstar Software", "OpenPath Technologies", "BlueOrbit Digital",
            "FutureFrame Systems", "SignalWorks {$short}", "Cobalt Cloud Studio",
            "Launchpad Technology", "Prism Business Systems", "Forward Labs {$short}",
            "CoreCraft Digital", "Summit Software Group", "NextWave IT Services",
            "Catalyst Digital Partners", "ClearPath Technology",
        ];
    }

    /**
     * Generate 10 taglines for a tenant brand.
     *
     * @return list<string>
     */
    public function suggestTaglines(string $countryName, string $brandName): array
    {
        return [
            'Innovate. Develop. Dominate.',
            "Practical technology for {$countryName} businesses",
            'Build better. Work smarter.',
            'From digital idea to dependable delivery.',
            'Technology that moves your business forward.',
            'One partner for software, cloud and support.',
            'Digital foundations built to scale.',
            'Make your next move a digital one.',
            'Clear solutions. Expert delivery.',
            'Your team for what comes next.',
        ];
    }

    /**
     * Derive harmonious UI color palettes inspired by the country's flag + tone.
     *
     * @return list<array{name:string,primary:string,secondary:string,accent:string,tone:string}>
     */
    public function suggestPalettes(?Country $country): array
    {
        $flag = array_values(array_filter((array) ($country?->flag_colors_json ?? ['#0b1325', '#dc2626', '#15803d'])));
        $c1 = $flag[0] ?? '#0b1325';
        $c2 = $flag[1] ?? '#dc2626';
        $c3 = $flag[2] ?? '#15803d';

        // Keep primary dark/readable for obsidian header navigation
        $darkPrimary = $this->isLightColor($c1) ? '#0b1325' : ($c1 === '#000000' ? '#0b1325' : $c1);
        $accent = $this->isLightColor($c2) ? ($this->isLightColor($c3) ? '#dc2626' : $c3) : $c2;
        $secondary = $this->isLightColor($c3) ? '#15803d' : $c3;

        return [
            [
                'name' => ($country?->name ?? 'National').' Flag Executive',
                'primary' => $darkPrimary,
                'secondary' => $secondary,
                'accent' => $accent,
                'tone' => 'Bold & Patriotic',
            ],
            [
                'name' => 'Obsidian & National Accent',
                'primary' => '#0b1325',
                'secondary' => $secondary,
                'accent' => $accent,
                'tone' => 'Modern Enterprise (Recommended)',
            ],
            [
                'name' => 'Luxury Slate & Gold',
                'primary' => '#0f172a',
                'secondary' => '#1e293b',
                'accent' => '#d97706',
                'tone' => 'Premium digital services',
            ],
            [
                'name' => 'Emerald Systems',
                'primary' => '#064e3b',
                'secondary' => '#0f172a',
                'accent' => '#059669',
                'tone' => 'Eco & Verified Trust',
            ],
            [
                'name' => 'Royal Navy Crimson',
                'primary' => '#0b1325',
                'secondary' => '#1e3a8a',
                'accent' => '#dc2626',
                'tone' => 'Modern technology',
            ],
        ];
    }

    /**
     * Typography pairings.
     *
     * @return list<array{heading:string,body:string,label:string}>
     */
    public function suggestTypography(): array
    {
        return [
            ['heading' => 'Plus Jakarta Sans', 'body' => 'Plus Jakarta Sans', 'label' => 'Plus Jakarta Sans — Clean Modern SaaS'],
            ['heading' => 'Outfit', 'body' => 'Inter', 'label' => 'Outfit + Inter — Modern product design'],
            ['heading' => 'Montserrat', 'body' => 'Open Sans', 'label' => 'Montserrat + Open Sans — Clear business identity'],
            ['heading' => 'Space Grotesk', 'body' => 'DM Sans', 'label' => 'Space Grotesk + DM Sans — Digital product design'],
            ['heading' => 'Playfair Display', 'body' => 'Lato', 'label' => 'Playfair Display + Lato — Luxury Prestige'],
            ['heading' => 'Cairo', 'body' => 'Cairo', 'label' => 'Cairo — Crisp Arabic RTL + Latin'],
        ];
    }

    /**
     * Generate 10 distinct scalable SVG logo concepts for a tenant.
     *
     * @return list<array{index:int,style:string,title:string,svg:string,svg_dark:string,svg_mono:string,svg_icon:string}>
     */
    public function generateLogoConcepts(
        string $brandName,
        string $tagline,
        string $primary = '#0b1325',
        string $accent = '#dc2626',
        string $secondary = '#15803d',
        string $stylePref = 'modern',
    ): array {
        $parts = preg_split('/\s+/', trim($brandName)) ?: [$brandName];
        $first = e($parts[0] ?? 'Digital');
        $rest = e(implode(' ', array_slice($parts, 1)) ?: 'Services');
        $tag = e(Str::limit($tagline ?: 'Innovate. Develop. Dominate.', 44));
        $initials = e(strtoupper(substr($parts[0] ?? 'A', 0, 1).substr($parts[1] ?? ($parts[0] ?? 'D'), 0, 1)));

        $templates = [
            ['style' => 'digital-stack', 'title' => '1. Digital Product Stack'],
            ['style' => 'shield-emblem', 'title' => '2. Verified Trust Shield'],
            ['style' => 'speed-ribbon', 'title' => '3. Connected Signal'],
            ['style' => 'monogram-hex', 'title' => '4. Geometric Hex Monogram'],
            ['style' => 'network-nodes', 'title' => '5. Connected Network'],
            ['style' => 'crest-luxury', 'title' => '6. Enterprise Crest'],
            ['style' => 'minimal-pill', 'title' => '7. Minimalist Pill Wordmark'],
            ['style' => 'digital-path', 'title' => '8. Digital Pathways'],
            ['style' => 'cloud-platform', 'title' => '9. Cloud Platform'],
            ['style' => 'stacked-flag', 'title' => '10. Stacked National Bar Lockup'],
        ];

        $out = [];
        foreach ($templates as $i => $tpl) {
                $icon = $this->renderLogoIconSvg($tpl['style'], $initials, $primary, $accent, $secondary);
                $light = $this->renderFullLockupSvg($tpl['style'], $first, $rest, $tag, $initials, $primary, $accent, $secondary, false);
                $dark = $this->renderFullLockupSvg($tpl['style'], $first, $rest, $tag, $initials, '#ffffff', $accent, $secondary, true);
                $mono = $this->renderFullLockupSvg($tpl['style'], $first, $rest, $tag, $initials, '#111827', '#111827', '#4b5563', false);
            $out[] = [
                'index' => $i + 1,
                'style' => $tpl['style'],
                'title' => $tpl['title'],
                'svg' => $light,
                'svg_dark' => $dark,
                'svg_mono' => $mono,
                'svg_icon' => $icon,
            ];
        }

        return $out;
    }

    /**
     * Render a single full horizontal logo lockup SVG.
     */
    public function renderFullLockupSvg(
        string $style,
        string $first,
        string $rest,
        string $tag,
        string $initials,
        string $textPrimary,
        string $accent,
        string $secondary,
        bool $darkBg,
    ): string {
        $bgRect = $darkBg ? '<rect width="320" height="84" rx="12" fill="#0b1325"/>' : '<rect width="320" height="84" rx="12" fill="transparent"/>';
        $subFill = $darkBg ? '#cbd5e1' : '#64748b';
        $pSafe = e($textPrimary);
        $aSafe = e($accent);
        $sSafe = e($secondary);

        $mark = match ($style) {
            'digital-stack' => "<g transform='translate(14,14)'><rect x='5' y='7' width='46' height='13' rx='3' fill='{$aSafe}'/><rect x='5' y='25' width='46' height='13' rx='3' fill='{$sSafe}'/><rect x='5' y='43' width='46' height='13' rx='3' fill='{$aSafe}' opacity='0.75'/></g>",
            'shield-emblem' => "<g transform='translate(14,14)'><path d='M28 2 L52 12 V28 C52 42 40 52 28 56 C16 52 4 42 4 28 V12 Z' fill='{$aSafe}'/><path d='M28 9 L45 16 V28 C45 38 36 45 28 49 C20 45 11 38 11 28 V16 Z' fill='".($darkBg ? '#0b1325' : '#0b1325')."'/><text x='28' y='35' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='18' fill='#ffffff'>{$initials}</text></g>",
            'speed-ribbon' => "<g transform='translate(14,18)'><path d='M2 38 L22 10 H54 L34 38 Z' fill='{$aSafe}'/><path d='M16 44 L30 24 H56 L42 44 Z' fill='{$sSafe}' opacity='0.92'/><text x='28' y='30' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='15' fill='#fff'>{$initials}</text></g>",
            'monogram-hex' => "<g transform='translate(14,14)'><polygon points='28,2 52,16 52,42 28,56 4,42 4,16' fill='".($darkBg ? '#1e293b' : '#0b1325')."' stroke='{$aSafe}' stroke-width='3'/><text x='28' y='36' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='19' fill='#ffffff'>{$initials}</text></g>",
            'network-nodes' => "<g transform='translate(14,14)'><path d='M12 18 L28 8 L44 18 L44 38 L28 48 L12 38 Z' fill='none' stroke='{$aSafe}' stroke-width='4'/><circle cx='12' cy='18' r='6' fill='{$sSafe}'/><circle cx='28' cy='8' r='6' fill='{$aSafe}'/><circle cx='44' cy='18' r='6' fill='{$sSafe}'/><circle cx='44' cy='38' r='6' fill='{$aSafe}'/><circle cx='28' cy='48' r='6' fill='{$sSafe}'/><circle cx='12' cy='38' r='6' fill='{$aSafe}'/></g>",
            'crest-luxury' => "<g transform='translate(10,16)'><path d='M2 20 H20 L30 34 L40 20 H58 L48 30 H40 L30 44 L20 30 H12 Z' fill='{$aSafe}'/><circle cx='30' cy='16' r='10' fill='{$sSafe}'/><text x='30' y='20' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='11' fill='#fff'>{$initials}</text></g>",
            'minimal-pill' => "<g transform='translate(14,18)'><rect width='52' height='46' rx='14' fill='{$aSafe}'/><text x='26' y='30' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='20' fill='#ffffff'>{$initials}</text></g>",
            'digital-path' => "<g transform='translate(14,15)'><path d='M18 8 L4 28 L18 48' fill='none' stroke='{$aSafe}' stroke-width='7' stroke-linecap='round' stroke-linejoin='round'/><path d='M38 8 L52 28 L38 48' fill='none' stroke='{$sSafe}' stroke-width='7' stroke-linecap='round' stroke-linejoin='round'/><path d='M33 13 L23 43' fill='none' stroke='{$pSafe}' stroke-width='5' stroke-linecap='round'/></g>",
            'cloud-platform' => "<g transform='translate(13,16)'><path d='M15 39 H46 C55 39 58 33 58 27 C58 20 52 15 45 15 C42 5 33 2 25 7 C21 9 18 13 17 18 C8 18 3 23 3 30 C3 36 8 39 15 39 Z' fill='none' stroke='{$aSafe}' stroke-width='5'/><circle cx='19' cy='49' r='4' fill='{$sSafe}'/><circle cx='31' cy='49' r='4' fill='{$pSafe}'/><circle cx='43' cy='49' r='4' fill='{$sSafe}'/></g>",
            'stacked-flag' => "<g transform='translate(14,18)'><rect y='0' width='52' height='14' rx='3' fill='".($darkBg ? '#ffffff' : '#0b1325')."'/><rect y='17' width='52' height='14' rx='3' fill='{$aSafe}'/><rect y='34' width='52' height='14' rx='3' fill='{$sSafe}'/></g>",
            default => "<g transform='translate(14,14)'><polygon points='28,2 52,16 52,42 28,56 4,42 4,16' fill='none' stroke='{$aSafe}' stroke-width='4'/><path d='M18 23 L27 32 L18 41 M38 23 L29 32 L38 41' fill='none' stroke='{$sSafe}' stroke-width='4' stroke-linecap='round' stroke-linejoin='round'/></g>",
        };

        return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 320 84' width='320' height='84'>{$bgRect}{$mark}<text x='78' y='41' font-family='Plus Jakarta Sans,Inter,Arial,sans-serif' font-weight='900' font-size='22' letter-spacing='-0.5'><tspan fill='{$pSafe}'>{$first}</tspan><tspan fill='{$aSafe}'> {$rest}</tspan></text><rect x='78' y='49' width='44' height='3' rx='1.5' fill='{$sSafe}'/><text x='78' y='65' font-family='Plus Jakarta Sans,Inter,Arial,sans-serif' font-weight='700' font-style='italic' font-size='10.5' fill='{$subFill}'>{$tag}</text></svg>";
    }

    public function renderLogoIconSvg(string $style, string $initials, string $primary, string $accent, string $secondary): string
    {
        $p = e($primary === '#ffffff' ? '#0b1325' : $primary);
        $a = e($accent);
        $s = e($secondary);

        return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 128 128' width='128' height='128'><rect width='128' height='128' rx='28' fill='{$p}'/><rect x='0' y='114' width='128' height='14' fill='{$s}'/><rect x='25' y='30' width='78' height='12' rx='6' fill='{$a}'/><rect x='25' y='50' width='58' height='12' rx='6' fill='{$s}'/><text x='64' y='92' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='48' fill='#ffffff'>{$initials}</text></svg>";
    }

    /**
     * Render a 1200x630 OpenGraph social sharing SVG card for a tenant.
     */
    public function renderOgCardSvg(Tenant $tenant, ?TenantBranding $branding = null): string
    {
        $b = $branding ?? $tenant->branding;
        $name = e($b?->brand_name ?: $tenant->name);
        $tag = e($b?->tagline ?: 'Innovate. Develop. Dominate.');
        $domain = e($tenant->primary_domain);
        $country = e($tenant->country_name);
        $primary = e($b?->primary_color ?: '#0b1325');
        $accent = e($b?->accent_color ?: '#dc2626');
        $secondary = e($b?->secondary_color ?: '#15803d');

        return "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1200 630' width='1200' height='630'>"
            ."<rect width='1200' height='630' fill='{$primary}'/>"
            ."<rect y='0' width='1200' height='18' fill='{$accent}'/>"
            ."<rect y='612' width='1200' height='18' fill='{$secondary}'/>"
            ."<circle cx='1040' cy='180' r='260' fill='{$accent}' opacity='0.14'/>"
            ."<circle cx='980' cy='500' r='210' fill='{$secondary}' opacity='0.14'/>"
            ."<path d='M80 185 C230 120, 310 70, 465 70 C560 70, 610 112, 650 150 H604 C562 118, 520 94, 445 94 C330 94, 240 140, 80 185 Z' fill='{$accent}'/>"
            ."<text x='80' y='295' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='78' fill='#ffffff'>{$name}</text>"
            ."<text x='80' y='365' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='700' font-size='34' fill='#cbd5e1'>{$tag}</text>"
            ."<rect x='80' y='425' width='420' height='66' rx='18' fill='{$accent}'/>"
            ."<text x='290' y='468' text-anchor='middle' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='900' font-size='26' fill='#ffffff'>{$domain}</text>"
            ."<text x='80' y='552' font-family='Plus Jakarta Sans,Arial,sans-serif' font-weight='600' font-size='24' fill='#94a3b8'>Software • Cloud • Digital Operations • {$country}</text>"
            .'</svg>';
    }

    /**
     * Generate country-specific launch copy, SEO keywords, and blog topics.
     *
     * @return array<string, mixed>
     */
    public function generateLaunchKit(Tenant $tenant, ?Country $country = null): array
    {
        $c = $country ?? $tenant->country;
        $countryName = $tenant->country_name;
        $brand = $tenant->branding?->brand_name ?: $tenant->name;
        $domain = $tenant->primary_domain;

        return [
            'hero_headline' => "Digital services built for {$countryName}",
            'hero_subtitle' => "Software, websites, cloud infrastructure and managed IT support for organisations in {$countryName}.",
            'brand_voice' => "Clear, expert-led and practical technology services tailored to {$countryName} businesses.",
            'seo_keywords' => [
                "software development {$countryName}",
                "web design and hosting {$countryName}",
                "managed IT support {$countryName}",
                "cloud migration services {$countryName}",
                "cybersecurity consulting {$countryName}",
                "SEO and digital marketing {$countryName}",
                "business automation {$countryName}",
                "mobile app development {$countryName}",
            ],
            'blog_topics' => [
                "How to plan a website project for a growing business",
                "A practical guide to cloud migration for {$countryName} organisations",
                "Cybersecurity basics every small business should implement",
                "Choosing between custom software and off-the-shelf tools",
                "Building a reliable digital support plan for your team",
            ],
            'launch_email' => "Subject: Discover digital services from {$brand}\n\nHello,\n\n{$brand} helps organisations plan and deliver software, websites, cloud infrastructure and ongoing IT support. Explore the service catalogue at https://{$domain} or share a project brief so the team can understand your requirements.\n\nWarm regards,\nThe {$brand} Team",
            'launch_sms' => "Explore software, cloud, hosting and IT support from {$brand} in {$countryName}. Visit https://{$domain}",
            'launch_whatsapp' => "💻 *Explore digital services from {$brand}*\nSoftware, hosting, cloud and business technology support for {$countryName}.\n👉 https://{$domain}",
        ];
    }

    /**
     * Persist a full AI branding suggestion kit for a tenant.
     *
     * @return array<string, mixed>
     */
    public function generateAndStoreForTenant(Tenant $tenant, ?int $userId = null, string $stylePref = 'modern'): array
    {
        $country = $tenant->country;
        $branding = $tenant->branding;
        $brandName = $branding?->brand_name ?: $tenant->name;
        $tagline = $branding?->tagline ?: 'Innovate. Develop. Dominate.';
        $palettes = $this->suggestPalettes($country);
        $primary = $branding?->primary_color ?: $palettes[0]['primary'];
        $accent = $branding?->accent_color ?: $palettes[0]['accent'];
        $secondary = $branding?->secondary_color ?: $palettes[0]['secondary'];

        $names = $this->suggestBrandNames($tenant->country_name, $tenant->primary_domain);
        $taglines = $this->suggestTaglines($tenant->country_name, $brandName);
        $logos = $this->generateLogoConcepts($brandName, $tagline, $primary, $accent, $secondary, $stylePref);
        $kit = $this->generateLaunchKit($tenant, $country);

        TenantAiBrandSuggestion::query()->where('tenant_id', $tenant->id)->delete();

        TenantAiBrandSuggestion::query()->create([
            'tenant_id' => $tenant->id,
            'country_code' => $tenant->country_code,
            'suggestion_type' => 'brand_name',
            'title' => '20 AI Brand Name Ideas',
            'payload_json' => ['names' => $names],
            'created_by' => $userId,
        ]);

        TenantAiBrandSuggestion::query()->create([
            'tenant_id' => $tenant->id,
            'country_code' => $tenant->country_code,
            'suggestion_type' => 'tagline',
            'title' => '10 AI Taglines',
            'payload_json' => ['taglines' => $taglines],
            'created_by' => $userId,
        ]);

        TenantAiBrandSuggestion::query()->create([
            'tenant_id' => $tenant->id,
            'country_code' => $tenant->country_code,
            'suggestion_type' => 'palette',
            'title' => '5 Country-Flag Color Palettes & Typography',
            'payload_json' => ['palettes' => $palettes, 'typography' => $this->suggestTypography()],
            'created_by' => $userId,
        ]);

        TenantAiBrandSuggestion::query()->create([
            'tenant_id' => $tenant->id,
            'country_code' => $tenant->country_code,
            'suggestion_type' => 'launch_kit',
            'title' => 'Launch Copy, SEO Keywords & Blog Strategy',
            'payload_json' => $kit,
            'created_by' => $userId,
        ]);

        foreach ($logos as $logo) {
            TenantAiBrandSuggestion::query()->create([
                'tenant_id' => $tenant->id,
                'country_code' => $tenant->country_code,
                'suggestion_type' => 'logo_svg',
                'title' => $logo['title'],
                'payload_json' => ['style' => $logo['style'], 'index' => $logo['index']],
                'svg_preview' => $logo['svg'],
                'is_selected' => $logo['index'] === 1,
                'created_by' => $userId,
            ]);
        }

        return compact('names', 'taglines', 'palettes', 'logos', 'kit');
    }

    /**
     * Warn if another tenant uses nearly identical primary + accent colors.
     *
     * @return list<array{tenant_name:string,slug:string,similarity_percent:int}>
     */
    public function checkColorSimilarity(Tenant $tenant, string $primary, string $accent): array
    {
        $warnings = [];
        $others = TenantBranding::query()
            ->with('tenant:id,name,slug')
            ->where('tenant_id', '!=', $tenant->id)
            ->get();

        foreach ($others as $other) {
            if (! $other->tenant) {
                continue;
            }
            $d1 = $this->hexDistance($primary, (string) $other->primary_color);
            $d2 = $this->hexDistance($accent, (string) $other->accent_color);
            $avgDist = ($d1 + $d2) / 2;
            $sim = (int) round(max(0, 100 - ($avgDist / 441.67 * 100)));
            if ($sim >= 90) {
                $warnings[] = [
                    'tenant_name' => $other->tenant->name,
                    'slug' => $other->tenant->slug,
                    'similarity_percent' => $sim,
                ];
            }
        }

        return $warnings;
    }

    /**
     * Build a downloadable brand-assets.zip containing light/dark/mono/icon SVGs, OG image SVG,
     * palette JSON, and HTML brand guidelines.
     */
    public function buildBrandAssetsZip(Tenant $tenant): string
    {
        $b = $tenant->branding;
        $brandName = $b?->brand_name ?: $tenant->name;
        $tagline = $b?->tagline ?: 'Innovate. Develop. Dominate.';
        $primary = $b?->primary_color ?: '#0b1325';
        $accent = $b?->accent_color ?: '#dc2626';
        $secondary = $b?->secondary_color ?: '#15803d';

        $concepts = $this->generateLogoConcepts($brandName, $tagline, $primary, $accent, $secondary);
        $first = $concepts[0];

        $tmpDir = storage_path('app/private/brand-zips');
        if (! is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }
        $zipPath = $tmpDir.'/'.$tenant->slug.'-brand-assets.zip';

        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                $zip->addFromString('logo-light.svg', $b?->logo_svg_custom ?: $first['svg']);
                $zip->addFromString('logo-dark.svg', $first['svg_dark']);
                $zip->addFromString('logo-monochrome.svg', $first['svg_mono']);
                $zip->addFromString('icon-favicon.svg', $first['svg_icon']);
                $zip->addFromString('og-image-1200x630.svg', $this->renderOgCardSvg($tenant, $b));
                $zip->addFromString('brand-tokens.json', json_encode([
                    'tenant' => $tenant->slug,
                    'country' => $tenant->country_name,
                    'domain' => $tenant->primary_domain,
                    'brand_name' => $brandName,
                    'tagline' => $tagline,
                    'colors' => [
                        'primary' => $primary,
                        'secondary' => $secondary,
                        'accent' => $accent,
                        'flag_gradient' => $b?->flag_gradient_css,
                    ],
                    'font_family' => $b?->font_family ?: 'Plus Jakarta Sans',
                    'sms_sender_id' => $b?->sms_sender_id,
                    'support_email' => $b?->support_email,
                    'whatsapp_number' => $b?->whatsapp_number,
                ], JSON_PRETTY_PRINT));
                $zip->addFromString('brand-guidelines.html', $this->renderGuidelinesHtml($tenant, $b));
                $zip->close();
            }
        }

        return $zipPath;
    }

    public function renderGuidelinesHtml(Tenant $tenant, ?TenantBranding $b = null): string
    {
        $b = $b ?? $tenant->branding;
        $name = e($b?->brand_name ?: $tenant->name);
        $tag = e($b?->tagline ?: 'Innovate. Develop. Dominate.');
        $primary = e($b?->primary_color ?: '#0b1325');
        $secondary = e($b?->secondary_color ?: '#15803d');
        $accent = e($b?->accent_color ?: '#dc2626');
        $font = e($b?->font_family ?: 'Plus Jakarta Sans');
        $domain = e($tenant->primary_domain);
        $concepts = $this->generateLogoConcepts($b?->brand_name ?: $tenant->name, $b?->tagline ?: 'Innovate. Develop. Dominate.', $primary, $accent, $secondary);
        $logoLight = $b?->logo_svg_custom ?: $concepts[0]['svg'];
        $logoDark = $concepts[0]['svg_dark'];

        return "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>{$name} — Brand Guidelines</title>"
            ."<style>body{font-family:system-ui,sans-serif;max-width:900px;margin:40px auto;padding:0 24px;color:#0f172a}"
            .".swatch{display:inline-block;width:160px;padding:18px;border-radius:14px;color:#fff;font-weight:800;margin-right:12px}"
            .".box{padding:24px;border-radius:16px;border:1px solid #e2e8f0;margin:16px 0}</style></head><body>"
            ."<h1>{$name} — Official Brand Guidelines</h1><p><em>{$tag}</em> · <strong>{$domain}</strong> ({$tenant->country_name})</p>"
            ."<h2>1. Primary Logo Lockups</h2><div class='box'>{$logoLight}</div><div class='box' style='background:#0b1325'>{$logoDark}</div>"
            ."<h2>2. Color System</h2><div><span class='swatch' style='background:{$primary}'>Primary<br>{$primary}</span>"
            ."<span class='swatch' style='background:{$accent}'>Accent<br>{$accent}</span>"
            ."<span class='swatch' style='background:{$secondary}'>Secondary<br>{$secondary}</span></div>"
            ."<h2>3. Typography</h2><p>Primary Typeface: <strong>{$font}</strong> (Weights 400, 600, 700, 800, 900).</p>"
            ."<h2>4. Usage Rules</h2><ul><li>Maintain clear space equal to the icon height around the logo.</li><li>Do not stretch, skew, or recolor outside the approved palette.</li><li>Use the light-on-dark lockup on dark obsidian backgrounds.</li></ul>"
            ."<p style='margin-top:32px;font-size:12px;color:#64748b'>Generated ".date('Y-m-d')." · Print / Save as PDF via Ctrl+P</p></body></html>";
    }

    protected function isLightColor(string $hex): bool
    {
        [$r, $g, $b] = $this->hexToRgb($hex);

        return (($r * 299) + ($g * 587) + ($b * 114)) / 1000 > 180;
    }

    protected function hexDistance(string $hex1, string $hex2): float
    {
        [$r1, $g1, $b1] = $this->hexToRgb($hex1);
        [$r2, $g2, $b2] = $this->hexToRgb($hex2);

        return sqrt(($r1 - $r2) ** 2 + ($g1 - $g2) ** 2 + ($b1 - $b2) ** 2);
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    protected function hexToRgb(string $hex): array
    {
        $h = ltrim(trim($hex), '#');
        if (strlen($h) === 3) {
            $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2];
        }
        if (strlen($h) !== 6) {
            return [11, 19, 37];
        }

        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }
}
