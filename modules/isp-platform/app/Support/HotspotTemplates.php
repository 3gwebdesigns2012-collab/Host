<?php
namespace App\Support;

/**
 * Hotspot captive-portal template library.
 *
 * 55 templates = 11 structural "layouts" x 5 colour/typography "skins". Each template is
 * fully data-driven: the reseller supplies a brand (business name, tagline, phone, email,
 * logo, colours, socials, advert) and the selected template renders it. No HTML knowledge needed.
 */
final class HotspotTemplates
{
    public const LAYOUTS = [
        'classic' => 'Classic portal',
        'split' => 'Split image',
        'cards' => 'Bundle cards',
        'store' => 'Bundle store',
        'minimal' => 'Minimal',
        'night' => 'Nightlife',
        'corporate' => 'Corporate',
        'playful' => 'Playful',
        'advert' => 'Advert first',
        'voucher' => 'Voucher first',
        'hotel' => 'Hospitality',
    ];

    public const SKINS = [
        'blue' => ['name' => 'RemitOva blue', 'primary' => '#0754e8', 'accent' => '#ffd315', 'bg' => '#f4f7ff', 'dark' => '#071b57', 'ink' => '#0d1b3a', 'muted' => '#5c6b88', 'card' => '#ffffff', 'line' => '#e2e8f4', 'glow' => '#9db9ff', 'soft' => '#eaf0ff'],
        'emerald' => ['name' => 'Emerald', 'primary' => '#0f8a4f', 'accent' => '#ffe27a', 'bg' => '#f2fbf5', 'dark' => '#063d22', 'ink' => '#07301c', 'muted' => '#4f6b5c', 'card' => '#ffffff', 'line' => '#dcefe3', 'glow' => '#8ce6b4', 'soft' => '#e6f7ed'],
        'sunset' => ['name' => 'Sunset', 'primary' => '#d9480f', 'accent' => '#ffd166', 'bg' => '#fff6ef', 'dark' => '#4a1a05', 'ink' => '#3d1504', 'muted' => '#7d5a48', 'card' => '#fffdfa', 'line' => '#f6e0d2', 'glow' => '#ffb37a', 'soft' => '#ffe9db'],
        'violet' => ['name' => 'Violet', 'primary' => '#5f3dc4', 'accent' => '#ff922b', 'bg' => '#f7f4ff', 'dark' => '#2b1a5e', 'ink' => '#241650', 'muted' => '#665a86', 'card' => '#ffffff', 'line' => '#e6e0f7', 'glow' => '#c0aaff', 'soft' => '#efe9ff'],
        'mono' => ['name' => 'Mono dark', 'primary' => '#1f2937', 'accent' => '#22d3ee', 'bg' => '#f3f4f6', 'dark' => '#0b1220', 'ink' => '#111827', 'muted' => '#5b6472', 'card' => '#ffffff', 'line' => '#e2e6ec', 'glow' => '#8fd8e8', 'soft' => '#e9edf2'],
    ];

    /** Preview image shown for a template in the reseller console theme gallery (generated, see scripts/generate_hotspot_theme_previews.py). */
    public static function previewImage(string $templateId): string
    {
        return '/assets/hotspot-themes/'.preg_replace('/[^a-z0-9-]/', '', $templateId).'.svg';
    }

    /** @return array<int, array{id:string,name:string,layout:string,skin:string,category:string,description:string,primary:string,accent:string,preview:string}> */
    public static function all(): array
    {
        static $cache = null;
        if ($cache !== null) { return $cache; }
        $descriptions = [
            'classic' => 'Traditional hotspot page: logo, bundle list, M-Pesa button and voucher link.',
            'split' => 'Image or colour panel on one side, bundles on the other.',
            'cards' => 'Each bundle as a card with price, speed and validity.',
            'store' => 'Price-first bundle cards with category tabs, badges and promo notes — the shop-window look.',
            'minimal' => 'One column, large tap targets, fastest on low-end phones.',
            'night' => 'Dark background with bright accents for bars and venues.',
            'corporate' => 'Clean tables and cards for estates and offices.',
            'playful' => 'Rounded shapes and soft colours for salons and cafés.',
            'advert' => 'Large advert slot above the bundle list.',
            'voucher' => 'Voucher code box first, bundles second — for counter sales.',
            'hotel' => 'Room-number style sign-in with concierge details.',
        ];
        $categories = [
            'classic' => 'General', 'split' => 'General', 'cards' => 'General', 'store' => 'Retail', 'minimal' => 'General', 'night' => 'Venues',
            'corporate' => 'Business', 'playful' => 'Venues', 'advert' => 'Marketing', 'voucher' => 'Retail', 'hotel' => 'Hospitality',
        ];
        $out = []; $i = 0;
        foreach (self::LAYOUTS as $layout => $layoutName) {
            foreach (self::SKINS as $skin => $skinMeta) {
                $i++;
                $out[] = [
                    'id' => $layout . '-' . $skin,
                    'name' => $layoutName . ' · ' . $skinMeta['name'],
                    'layout' => $layout,
                    'skin' => $skin,
                    'category' => $categories[$layout],
                    'description' => $descriptions[$layout],
                    'primary' => $skinMeta['primary'],
                    'accent' => $skinMeta['accent'],
                    'preview' => '/hotspot/preview/' . $layout . '-' . $skin,
                    'image' => self::previewImage($layout . '-' . $skin),
                ];
            }
        }
        return $cache = $out;
    }

    public static function find(string $id): ?array
    {
        foreach (self::all() as $template) { if ($template['id'] === $id) { return $template; } }
        return null;
    }

    public const DEFAULT_ID = 'classic-blue';

    public const BRAND_FIELDS = [
        'business_name' => ['label' => 'Business / Wi-Fi name', 'max' => 60, 'placeholder' => 'e.g. Kahawa WiFi'],
        'tagline' => ['label' => 'Tagline', 'max' => 120, 'placeholder' => 'Fast · Reliable · Affordable'],
        'headline' => ['label' => 'Portal headline', 'max' => 60, 'placeholder' => 'Get Online'],
        'phone' => ['label' => 'Phone / WhatsApp', 'max' => 32, 'placeholder' => '+254 700 123 456'],
        'email' => ['label' => 'Email', 'max' => 190, 'placeholder' => 'support@kahawawifi.co.ke'],
        'address' => ['label' => 'Address / area', 'max' => 160, 'placeholder' => 'Kahawa, Nairobi'],
        'logo_url' => ['label' => 'Logo URL', 'max' => 500, 'placeholder' => 'https://… or /uploads/… (optional)'],
        'banner_url' => ['label' => 'Header banner image URL (optional)', 'max' => 500, 'placeholder' => 'https://… or /branding/… — fills the header behind the logo'],
        'primary' => ['label' => 'Primary colour', 'max' => 9, 'placeholder' => '#0754e8'],
        'accent' => ['label' => 'Accent colour', 'max' => 9, 'placeholder' => '#ffd315'],
        'advert' => ['label' => 'Advert text (optional)', 'max' => 240, 'placeholder' => 'Special: 1 day bundle at KES 40 this week!'],
        'facebook' => ['label' => 'Facebook', 'max' => 120, 'placeholder' => 'https://facebook.com/…'],
        'instagram' => ['label' => 'Instagram', 'max' => 120, 'placeholder' => 'https://instagram.com/…'],
        'x' => ['label' => 'X (Twitter)', 'max' => 120, 'placeholder' => 'https://x.com/…'],
        'terms_url' => ['label' => 'Terms URL', 'max' => 300, 'placeholder' => 'https://…'],
    ];

    /** Normalises and sanitises reseller-supplied branding; unknown keys are dropped. */
    public static function sanitiseBranding(?array $branding): array
    {
        $clean = ['template' => self::DEFAULT_ID];
        $input = is_array($branding) ? $branding : [];
        $template = is_string($input['template'] ?? null) ? $input['template'] : self::DEFAULT_ID;
        $clean['template'] = self::find($template)['id'] ?? self::DEFAULT_ID;
        foreach (self::BRAND_FIELDS as $field => $meta) {
            $value = $input[$field] ?? null;
            if (!is_string($value) || trim($value) === '') { continue; }
            $value = trim(strip_tags($value));
            if (in_array($field, ['primary', 'accent'], true) && !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) { continue; }
            if ($field === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) { continue; }
            if ($field === 'phone' && !preg_match('/^[+0-9][0-9\s()-]{5,31}$/', $value)) { continue; }
            if (str_ends_with($field, '_url') || in_array($field, ['facebook', 'instagram', 'x'], true)) {
                if (!preg_match('~^(https?://|/)~i', $value)) { continue; }
            }
            $clean[$field] = mb_substr($value, 0, (int)$meta['max']);
        }
        return $clean;
    }

    /** Brand merged with skin defaults, ready for a template view. */
    public static function resolveBrand(array $branding): array
    {
        $branding = self::sanitiseBranding($branding);
        $template = self::find($branding['template']) ?? self::find(self::DEFAULT_ID);
        $skin = self::SKINS[$template['skin']];
        return [
            'template' => $template,
            'business_name' => $branding['business_name'] ?? 'Wi-Fi',
            'tagline' => $branding['tagline'] ?? 'Fast · Reliable · Affordable',
            'headline' => $branding['headline'] ?? 'Get Online',
            'phone' => $branding['phone'] ?? '',
            'email' => $branding['email'] ?? '',
            'address' => $branding['address'] ?? '',
            'logo_url' => $branding['logo_url'] ?? '',
            'banner_url' => $branding['banner_url'] ?? '',
            'primary' => $branding['primary'] ?? $skin['primary'],
            'accent' => $branding['accent'] ?? $skin['accent'],
            'advert' => $branding['advert'] ?? '',
            'facebook' => $branding['facebook'] ?? '',
            'instagram' => $branding['instagram'] ?? '',
            'x' => $branding['x'] ?? '',
            'terms_url' => $branding['terms_url'] ?? '/terms',
            'skin_bg' => $skin['bg'],
            'skin_dark' => $skin['dark'],
        ];
    }
}
