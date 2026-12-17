<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Support;

/**
 * Authoritative regional domain and brand registry for Remitova digital services.
 */
class RemitovaBrandCatalog
{
    public const PRIMARY_DOMAIN = 'remitova.co.ke';

    public const PRIMARY_BRAND_NAME = 'Remitova';

    public const LEGAL_COMPANY_NAME = 'Remitova Technologies Limited';

    public const LEGAL_COMPANY_SHORT = 'Remitova Technologies Ltd';

    public const DEFAULT_TAGLINE = 'Digital services for growing organizations.';

    public const PRIMARY_FAVICON_PATH = '/images/logos/remitova-favicon.svg';

    /**
     * Authoritative commercial ccTLD + alias domains + flag palette metadata per ISO-2 country code.
     *
     * @return array<string, array{
     *     code: string,
     *     country: string,
     *     slug: string,
     *     tld: string,
     *     domain: string,
     *     aliases: list<string>,
     *     primary: string,
     *     accent: string,
     *     secondary: string,
     *     stripes: list<string>,
     *     sms_sender: string,
     *     tld_note: string
     * }>
     */
    public static function markets(): array
    {
        return [
            'KE' => ['code'=>'KE','country'=>'Kenya','slug'=>'kenya','tld'=>'.co.ke','domain'=>'remitova.co.ke','aliases'=>['www.remitova.co.ke','localhost','127.0.0.1'],'primary'=>'#0b1325','accent'=>'#dc2626','secondary'=>'#15803d','stripes'=>['#000000','#ffffff','#dc2626','#ffffff','#15803d'],'sms_sender'=>'REMITOVA','tld_note'=>'Kenya regional workspace'],
            'GB' => ['code'=>'GB','country'=>'United Kingdom','slug'=>'uk','tld'=>'.co.uk','domain'=>'remitova.co.uk','aliases'=>['www.remitova.co.uk'],'primary'=>'#0b1325','accent'=>'#dc2626','secondary'=>'#15803d','stripes'=>['#1b3f8b','#ffffff','#c8102e'],'sms_sender'=>'REMITOVA','tld_note'=>'United Kingdom regional workspace'],
            'US' => ['code'=>'US','country'=>'Global','slug'=>'global','tld'=>'.com','domain'=>'remitova.com','aliases'=>['www.remitova.com'],'primary'=>'#0b1325','accent'=>'#dc2626','secondary'=>'#15803d','stripes'=>['#3c3b6e','#ffffff','#b22234'],'sms_sender'=>'REMITOVA','tld_note'=>'Global fallback workspace'],
            'AU' => ['code'=>'AU','country'=>'Australia','slug'=>'australia','tld'=>'.com.au','domain'=>'remitova.com.au','aliases'=>['www.remitova.com.au'],'primary'=>'#0b1325','accent'=>'#dc2626','secondary'=>'#15803d','stripes'=>['#012169','#ffffff','#c8102e'],'sms_sender'=>'REMITOVA','tld_note'=>'Australia regional workspace'],
            'AE' => ['code'=>'AE','country'=>'United Arab Emirates','slug'=>'uae','tld'=>'.ae','domain'=>'remitova.ae','aliases'=>['www.remitova.ae'],'primary'=>'#0b1325','accent'=>'#dc2626','secondary'=>'#15803d','stripes'=>['#00732f','#ffffff','#ff0000','#000000'],'sms_sender'=>'REMITOVA','tld_note'=>'UAE regional workspace'],
            'ZA' => ['code'=>'ZA','country'=>'South Africa','slug'=>'south-africa','tld'=>'.co.za','domain'=>'remitova.co.za','aliases'=>['www.remitova.co.za'],'primary'=>'#0b1325','accent'=>'#dc2626','secondary'=>'#15803d','stripes'=>['#007749','#ffb81c','#de3831','#002395'],'sms_sender'=>'REMITOVA','tld_note'=>'South Africa regional workspace'],
        ];
    }

    public static function forCountry(?string $codeOrSlug): ?array
    {
        if (! is_string($codeOrSlug) || trim($codeOrSlug) === '') {
            return null;
        }
        $key = strtoupper(trim($codeOrSlug));
        $all = self::markets();
        if (isset($all[$key])) {
            return $all[$key];
        }
        $slug = strtolower(trim($codeOrSlug));
        foreach ($all as $m) {
            if ($m['slug'] === $slug || strtolower($m['country']) === $slug) {
                return $m;
            }
        }

        return null;
    }

    /**
     * Public asset paths for a country tenant's pre-rendered light, dark & favicon SVGs.
     *
     * @return array{light:string,dark:string,favicon:string}
     */
    public static function logoPaths(string $countryCode): array
    {
        $cc = strtolower(preg_replace('/[^A-Za-z]/', '', $countryCode) ?: 'ke');
        $markets = self::markets();
        if (! isset($markets[strtoupper($cc)])) {
            $cc = 'ke';
        }

        return [
            'light' => '/images/logos/remitova-logo.png',
            'dark' => '/images/logos/remitova-logo-dark.png',
            'favicon' => '/images/logos/remitova-favicon.svg',
        ];
    }

    /**
     * True when a path is one of the built-in Remitova brand assets.
     */
    public static function isBuiltInLogo(?string $path): bool
    {
        $p = trim((string) $path);

        return $p !== '' && (bool) preg_match('#^/images/logos/remitova-(?:logo(?:-dark)?\.png|favicon\.svg)$#i', $p);
    }

    /**
     * Split a domain-style brand name like `remitova.co.ke` into `['remitova', '.co.ke']`.
     *
     * @return array{root:string,suffix:string,is_domain:bool}
     */
    public static function splitBrandWordmark(string $tradeName): array
    {
        $clean = trim($tradeName);
        if (preg_match('/^([A-Za-z0-9\-]+)(\.[A-Za-z]{2,}(?:\.[A-Za-z]{2,})?)$/', $clean, $m)) {
            return ['root' => $m[1], 'suffix' => $m[2], 'is_domain' => true];
        }
        $parts = preg_split('/\s+/', $clean, 2) ?: [$clean];

        return [
            'root' => $parts[0] ?? 'Remitova',
            'suffix' => isset($parts[1]) ? ' '.$parts[1] : '',
            'is_domain' => false,
        ];
    }

    public const SHIELD_PATH = 'M6 12 C6 6.5, 18 3.5, 32 3.5 C46 3.5, 58 6.5, 58 12 L58 38 C58 51.5, 47 59.5, 32 61 C17 59.5, 6 51.5, 6 38 Z';

    /**
     * Render stacked horizontal national flag bands inside the lower shield curve (y=49..61.2).
     *
     * @param  list<string>  $stripes
     */
    public static function renderShieldFlagBars(array $stripes): string
    {
        $clean = array_values(array_filter($stripes, static fn ($s) => is_string($s) && trim($s) !== ''));
        if ($clean === []) {
            $clean = ['#000000', '#ffffff', '#dc2626', '#ffffff', '#15803d'];
        }
        $weights = array_map(
            static fn (string $c): float => (strtolower($c) === '#ffffff' && count($clean) > 3) ? 0.38 : 1.0,
            $clean
        );
        $sum = array_sum($weights) ?: 1.0;
        $y = 49.0;
        $totalH = 12.2;
        $out = '';
        foreach ($clean as $idx => $hex) {
            $h = ($weights[$idx] / $sum) * $totalH;
            $ys = number_format($y, 2, '.', '');
            $hs = number_format($h + 0.18, 2, '.', '');
            $hexEsc = htmlspecialchars($hex, ENT_QUOTES, 'UTF-8');
            $out .= "<rect x=\"4\" y=\"{$ys}\" width=\"56\" height=\"{$hs}\" fill=\"{$hexEsc}\"/>";
            $y += $h;
        }

        return $out;
    }

    /**
     * Generate a technology-services horizontal SVG lockup for any tenant domain.
     *
     * @param  list<string>  $stripes
     */
    public static function renderLockupSvg(
        string $domainOrBrand,
        string $countryLabel,
        string $variant = 'light',
        string $accent = '#dc2626',
        string $secondary = '#15803d',
        array $stripes = ['#000000', '#ffffff', '#dc2626', '#ffffff', '#15803d'],
        string $tagline = self::DEFAULT_TAGLINE
    ): string {
        $isDark = $variant === 'dark';
        $split = self::splitBrandWordmark($domainOrBrand);
        $root = htmlspecialchars($split['root'], ENT_QUOTES, 'UTF-8');
        $suffix = htmlspecialchars($split['suffix'], ENT_QUOTES, 'UTF-8');
        $sub = htmlspecialchars(strtoupper(trim($countryLabel !== '' ? $countryLabel : 'AFRICA')).'  •  '.strtoupper(trim($tagline !== '' ? $tagline : self::DEFAULT_TAGLINE)), ENT_QUOTES, 'UTF-8');
        $accentEsc = htmlspecialchars($accent, ENT_QUOTES, 'UTF-8');
        $secondaryEsc = htmlspecialchars($secondary, ENT_QUOTES, 'UTF-8');

        $rootFill = $isDark ? '#ffffff' : '#0b1325';
        $subFill = $isDark ? '#94a3b8' : '#64748b';
        $pillFill = $isDark ? '#ffffff' : '#cbd5e1';
        $pillFillOp = $isDark ? '0.13' : '0.68';
        $pillStroke = $isDark ? '#ffffff' : '#cbd5e1';
        $pillStrokeOp = $isDark ? '0.24' : '0.9';
        $crestBgTop = $isDark ? '#1a2744' : '#101b33';
        $crestBgBot = $isDark ? '#0b1325' : '#060c1a';
        $crestStroke = $isDark ? '#ffffff' : '#0b1325';
        $crestStrokeOp = $isDark ? '0.26' : '0.18';
        $suffixColor = $isDark ? self::lightenForDark($accent) : $accentEsc;

        $rootLen = strlen($split['root']);
        $pillX = $rootLen === 8 && strtolower($split['root']) === 'remitova'
            ? 178
            : (60 + (int) round(max(64, $rootLen * 14.8)) + 8);
        $suffixChars = strlen(trim($split['suffix']));
        $pillW = $suffixChars === 0 ? 0 : ($suffixChars <= 3 ? 46 : ($suffixChars <= 6 ? 68 : 80));
        $subMinW = (int) round(strlen(html_entity_decode($sub, ENT_QUOTES, 'UTF-8')) * 4.75);
        $totalW = max(256, $pillX + $pillW + 8, 94 + $subMinW + 8);
        $shieldPath = self::SHIELD_PATH;
        $flagBars = self::renderShieldFlagBars($stripes);

        $suffixMarkup = '';
        if ($split['is_domain'] && $suffix !== '') {
            $textX = $pillX + (int) round($pillW / 2);
            $suffixMarkup = <<<SVG
  <rect x="{$pillX}" y="12.5" width="{$pillW}" height="23" rx="11.5" fill="{$pillFill}" fill-opacity="{$pillFillOp}" stroke="{$pillStroke}" stroke-opacity="{$pillStrokeOp}" stroke-width="1"/>
  <text x="{$textX}" y="28.3" text-anchor="middle" font-family="'Plus Jakarta Sans','Inter','Segoe UI','Helvetica Neue',Arial,sans-serif" font-size="13.8" font-weight="800" letter-spacing="-0.2" fill="{$suffixColor}">{$suffix}</text>
SVG;
        } elseif ($suffix !== '') {
            $tx = $pillX - 4;
            $suffixMarkup = "  <text x=\"{$tx}\" y=\"32.5\" font-family=\"'Plus Jakarta Sans','Inter','Segoe UI','Helvetica Neue',Arial,sans-serif\" font-size=\"26\" font-weight=\"800\" letter-spacing=\"-0.8\" fill=\"{$suffixColor}\">{$suffix}</text>";
        }

        $uid = substr(md5($domainOrBrand.$variant.$accent), 0, 8);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {$totalW} 56" width="{$totalW}" height="56" role="img" aria-label="{$root}{$suffix}">
  <defs>
    <linearGradient id="vbg-{$uid}" x1="0" y1="0" x2="0.8" y2="1">
      <stop offset="0%" stop-color="{$crestBgTop}"/>
      <stop offset="100%" stop-color="{$crestBgBot}"/>
    </linearGradient>
    <linearGradient id="vacc-{$uid}" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="{$accentEsc}"/>
      <stop offset="100%" stop-color="{$secondaryEsc}"/>
    </linearGradient>
    <clipPath id="vclip-{$uid}">
      <path d="{$shieldPath}"/>
    </clipPath>
  </defs>
  <g transform="translate(1 1) scale(0.84)">
    <g clip-path="url(#vclip-{$uid})">
      <path d="{$shieldPath}" fill="url(#vbg-{$uid})"/>
      <path d="M17 23 L27 18 L39 23 L47 32 L39 41 L27 46 L17 41 L12 32 Z" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linejoin="round"/>
      <path d="M17 23 L27 32 L39 23 M27 32 L39 41 M27 32 L17 41 M27 18 L27 32 L27 46" fill="none" stroke="{$accentEsc}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
      <circle cx="17" cy="23" r="2.8" fill="#ffffff"/><circle cx="27" cy="18" r="2.8" fill="{$accentEsc}"/><circle cx="39" cy="23" r="2.8" fill="#ffffff"/>
      <circle cx="47" cy="32" r="2.8" fill="{$accentEsc}"/><circle cx="39" cy="41" r="2.8" fill="#ffffff"/><circle cx="27" cy="46" r="2.8" fill="{$accentEsc}"/>
      <circle cx="17" cy="41" r="2.8" fill="#ffffff"/><circle cx="27" cy="32" r="3.4" fill="{$accentEsc}"/>
      {$flagBars}
    </g>
    <path d="{$shieldPath}" fill="none" stroke="{$crestStroke}" stroke-opacity="{$crestStrokeOp}" stroke-width="1.4"/>
  </g>
  <text x="60" y="32.5" font-family="'Plus Jakarta Sans','Inter','Segoe UI','Helvetica Neue',Arial,sans-serif" font-size="27.5" font-weight="800" letter-spacing="-0.85" fill="{$rootFill}">{$root}</text>
{$suffixMarkup}
  <line x1="61" y1="41.2" x2="88" y2="41.2" stroke="url(#vacc-{$uid})" stroke-width="2.4" stroke-linecap="round"/>
  <text x="93" y="43.6" font-family="'Plus Jakarta Sans','Inter','Segoe UI','Helvetica Neue',Arial,sans-serif" font-size="6.8" font-weight="700" letter-spacing="1.05" fill="{$subFill}">{$sub}</text>
</svg>
SVG;
    }

    /**
     * Generate a square 64×64 SVG favicon with the Remitova shield mark and regional flag strip.
     *
     * @param  list<string>  $stripes
     */
    public static function renderFaviconSvg(
        string $code,
        string $accent = '#dc2626',
        array $stripes = ['#000000', '#ffffff', '#dc2626', '#ffffff', '#15803d']
    ): string {
        $accentEsc = htmlspecialchars($accent, ENT_QUOTES, 'UTF-8');
        $codeEsc = htmlspecialchars(strtoupper($code), ENT_QUOTES, 'UTF-8');
        $uid = htmlspecialchars(strtolower(preg_replace('/[^A-Za-z]/', '', $code) ?: 'ke'), ENT_QUOTES, 'UTF-8');
        $shieldPath = self::SHIELD_PATH;
        $flagBars = self::renderShieldFlagBars($stripes);

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64" role="img" aria-label="Remitova {$codeEsc}">
  <defs>
    <linearGradient id="fv-bg-{$uid}" x1="0" y1="0" x2="0.8" y2="1">
      <stop offset="0%" stop-color="#13203b"/>
      <stop offset="100%" stop-color="#060c1a"/>
    </linearGradient>
    <clipPath id="fv-clip-{$uid}">
      <path d="{$shieldPath}"/>
    </clipPath>
  </defs>
  <g clip-path="url(#fv-clip-{$uid})">
    <path d="{$shieldPath}" fill="url(#fv-bg-{$uid})"/>
    <path d="M17 23 L27 18 L39 23 L47 32 L39 41 L27 46 L17 41 L12 32 Z" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linejoin="round"/>
    <path d="M17 23 L27 32 L39 23 M27 32 L39 41 M27 32 L17 41 M27 18 L27 32 L27 46" fill="none" stroke="{$accentEsc}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
    <circle cx="17" cy="23" r="2.8" fill="#ffffff"/><circle cx="27" cy="18" r="2.8" fill="{$accentEsc}"/><circle cx="39" cy="23" r="2.8" fill="#ffffff"/>
    <circle cx="47" cy="32" r="2.8" fill="{$accentEsc}"/><circle cx="39" cy="41" r="2.8" fill="#ffffff"/><circle cx="27" cy="46" r="2.8" fill="{$accentEsc}"/>
    <circle cx="17" cy="41" r="2.8" fill="#ffffff"/><circle cx="27" cy="32" r="3.4" fill="{$accentEsc}"/>
    {$flagBars}
  </g>
  <path d="{$shieldPath}" fill="none" stroke="#ffffff" stroke-opacity="0.18" stroke-width="1.4"/>
</svg>
SVG;
    }

    /**
     * Brighten dark flag accents when placed on obsidian `#0b1325` backgrounds for crisp WCAG contrast.
     */
    public static function lightenForDark(string $hex): string
    {
        return match (strtolower(trim($hex))) {
            '#dc2626' => '#f87171',
            '#15803d' => '#4ade80',
            '#0284c7' => '#38bdf8',
            '#1d4ed8' => '#60a5fa',
            '#0d9488' => '#2dd4bf',
            '#d97706' => '#fbbf24',
            default => $hex,
        };
    }
}
