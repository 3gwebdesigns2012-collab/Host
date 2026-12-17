<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentProfile;
use App\Support\BrandingConfig;

/**
 * Generates self-contained, real-photo, brand-locked SVG marketing banners
 * personalized per Sales Agent account with:
 *   - Technology-service backdrop (embedded as data URI for offline/PNG export)
 *   - Website logo badge, website name, and full trackable referral URL
 *   - Clear headline, subheadline, service trust pills and referral CTA
 *   - Prominent per-account Agent Code (`agent_code`) + Promo/Referral Code (`coupon`/`referral_code`)
 *
 * Uses exact pixel baselines (never percentage `dy`) so Chromium, Firefox, Safari,
 * Android WebView, resvg, and HTML5 canvas PNG export all render identically.
 */
class AgentBannerSvgRenderer
{
    /** @var array<string, string> */
    protected static array $dataUriCache = [];

    /**
     * @param  array<string, mixed>  $custom
     */
    public function render(SalesAgentBannerTemplate $template, SalesAgentProfile $agent, array $custom = []): string
    {
        $w = max(160, (int) $template->width);
        $h = max(90, (int) $template->height);

        $site = BrandingConfig::site();
        $brandName = trim((string) ($site['trade_name'] ?? $site['site_name'] ?? config('app.name', 'Remitova')));
        if ($brandName === '') {
            $brandName = 'Remitova';
        }

        $referralUrl = trim($agent->referralUrl());
        $parsedHost = (string) (parse_url($referralUrl, PHP_URL_HOST) ?: parse_url((string) config('app.url', 'https://remitova.co.ke'), PHP_URL_HOST) ?: 'remitova.co.ke');
        $parsedHost = preg_replace('/^www\./i', '', strtolower($parsedHost)) ?: 'remitova.co.ke';
        $siteOrigin = 'https://'.$parsedHost;
        $shortLink = preg_replace('#^https?://#i', '', $referralUrl) ?: ($parsedHost.'/?ref='.$agent->referral_code);

        $agentCode = strtoupper(trim((string) $agent->agent_code));
        $promoCode = strtoupper(trim((string) ($agent->coupon?->code ?: $agent->referral_code)));
        $refCode = strtoupper(trim((string) $agent->referral_code));
        $agentPhone = trim((string) ($agent->mpesa_number ?: $agent->user?->phone ?: ''));
        if ($agentPhone === '') {
            $agentPhone = trim((string) ($site['phone_primary'] ?? ''));
        }

        $theme = strtolower(trim((string) ($template->theme ?: 'general')));
        $rawHeadline = trim((string) ($custom['headline'] ?? $template->headline));
        $rawSub = trim((string) ($custom['subheadline'] ?? $template->subheadline ?? ''));
        $rawCta = trim((string) ($custom['cta_text'] ?? $template->cta_text));

        // Normalize any legacy seeded brand label to the active website trade name
        $rebrand = static function (string $text) use ($brandName): string {
            $text = (string) str_ireplace('Kenya Auto Deals', $brandName, $text);
            if (preg_match('/automotive|\\bcars?\\b|vehicles?|dealers?|dealership|mechanics?|garage|motors?|spare parts|towing|auctions?|NTSA|drive your dreams|\\b\\d+%\\s*off\\b|discount/i', $text)) {
                return '';
            }
            return $text;
        };

        $headline = $rebrand($rawHeadline) ?: 'Digital Services for Your Next Step';
        $sub = $rebrand($rawSub) ?: "Explore software, hosting, cloud and digital support from {$brandName}.";
        $cta = strtr($rebrand($rawCta), [
            '{coupon}' => $promoCode,
            '{code}' => $agentCode,
            '{ref}' => $refCode,
            '{brand}' => $brandName,
            '{link}' => $shortLink,
            '{url}' => $siteOrigin,
        ]);
        if ($cta === '') {
            $cta = 'Explore services and start a project brief';
        }

        $bg1 = $this->safeHex((string) $template->bg_primary, '#0b1325');
        $bg2 = $this->safeHex((string) $template->bg_secondary, '#172554');
        $accent = $this->safeHex((string) $template->accent_color, '#dc2626');

        $photoUri = $this->backdropDataUri($theme);
        $logoUri = $this->logoDataUri($site, $parsedHost);
        $trustChips = $this->trustChipsForTheme($theme);

        $ctx = [
            'w' => $w,
            'h' => $h,
            'brand' => $brandName,
            'domain' => $parsedHost,
            'siteOrigin' => $siteOrigin,
            'referralUrl' => $referralUrl,
            'shortLink' => $shortLink,
            'agentCode' => $agentCode,
            'promoCode' => $promoCode,
            'refCode' => $refCode,
            'agentPhone' => $agentPhone,
            'headline' => $headline,
            'sub' => $sub,
            'cta' => $cta,
            'theme' => $theme,
            'bg1' => $bg1,
            'bg2' => $bg2,
            'accent' => $accent,
            'photoUri' => $photoUri,
            'logoUri' => $logoUri,
            'chips' => $trustChips,
            'platformLabel' => strtoupper(trim((string) ($template->platform ?: 'PARTNER'))),
            'isSameCode' => ($promoCode === $agentCode),
        ];

        $ratio = $w / max(1, $h);
        if ($ratio >= 2.55) {
            return $this->renderWideStrip($ctx);
        }
        if ($h / max(1, $w) >= 2.2) {
            return $this->renderTallStrip($ctx);
        }
        if ($ratio >= 1.25) {
            return $this->renderLandscape($ctx);
        }
        if ($ratio >= 0.85) {
            return $this->renderSquare($ctx);
        }

        return $this->renderPortraitStory($ctx);
    }

    /**
     * Wide horizontal strips: e.g. 728x90, 1584x396, 1500x500, 600x200, 820x312.
     *
     * @param  array<string, mixed>  $c
     */
    protected function renderWideStrip(array $c): string
    {
        $w = $c['w'];
        $h = $c['h'];
        $e = fn (string $s): string => $this->esc($s);
        $isMicro = $h <= 120; // 728x90 leaderboard

        $photoTag = $c['photoUri'] !== ''
            ? '<image href="'.$c['photoUri'].'" x="'.round($w * 0.34).'" y="0" width="'.round($w * 0.68).'" height="'.$h.'" preserveAspectRatio="xMidYMid slice"/>'
            : '';

        if ($isMicro) {
            $logoBoxW = min(132, (int) round($w * 0.19));
            $logoBoxH = $h - 24;
            $logoX = 14;
            $logoY = 12;
            $textX = $logoX + $logoBoxW + 16;
            $cardW = min(208, (int) round($w * 0.30));
            $cardX = $w - $cardW - 14;
            $cardH = $h - 20;
            $cardY = 10;
            $hl = $this->truncate($c['headline'], 32);
            $logoMarkup = $this->brandPillMarkup($c, $logoX, $logoY, $logoBoxW, $logoBoxH, 8);
            $flagH = 4;

            return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="{$c['bg1']}"/>
      <stop offset="48%" stop-color="#0b1325" stop-opacity="0.96"/>
      <stop offset="76%" stop-color="#0b1325" stop-opacity="0.72"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="0.88"/>
    </linearGradient>
    <clipPath id="clip"><rect width="{$w}" height="{$h}" rx="0"/></clipPath>
  </defs>
  <g clip-path="url(#clip)">
    <rect width="{$w}" height="{$h}" fill="{$c['bg1']}"/>
    {$photoTag}
    <rect width="{$w}" height="{$h}" fill="url(#bg)"/>
    {$this->flagRibbon($w, $flagH)}
    {$logoMarkup}
    <text x="{$textX}" y="34" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="13.5" font-weight="800">{$e($hl)}</text>
    <text x="{$textX}" y="53" fill="#e2e8f0" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="10.5" font-weight="600">{$e($c['brand'])} · {$e($c['siteOrigin'])}</text>
    <text x="{$textX}" y="70" fill="#86efac" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="9.5" font-weight="700">{$e($this->truncate($c['shortLink'], 40))}</text>
    <rect x="{$cardX}" y="{$cardY}" width="{$cardW}" height="{$cardH}" rx="10" ry="10" fill="#0b1325" fill-opacity="0.93" stroke="#f59e0b" stroke-width="1.8"/>
    <rect x="{$this->i($cardX + 3)}" y="{$this->i($cardY + 3)}" width="{$this->i($cardW - 6)}" height="19" rx="7" ry="7" fill="{$c['accent']}"/>
    <text x="{$this->mid($cardX, $cardW)}" y="{$this->i($cardY + 15.5)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="8.5" font-weight="800" letter-spacing="0.5">AGENT: {$e($c['agentCode'])} · REFERRAL PARTNER</text>
    <text x="{$this->mid($cardX, $cardW)}" y="{$this->i($cardY + 44)}" text-anchor="middle" fill="#fbbf24" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="16.5" font-weight="900" letter-spacing="0.9">{$e($c['promoCode'])}</text>
    <text x="{$this->mid($cardX, $cardW)}" y="{$this->i($cardY + 60)}" text-anchor="middle" fill="#cbd5e1" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="8" font-weight="700">REFERRAL CODE · {$e($c['domain'])}</text>
  </g>
</svg>
SVG;
        }

        // Medium/large wide headers: 600x200, 820x312, 1500x500, 1584x396
        $pad = max(18, (int) round($h * 0.085));
        $flagH = max(5, (int) round($h * 0.022));
        $logoH = max(32, min(68, (int) round($h * 0.19)));
        $logoW = (int) round($logoH * 3.35);
        $logoY = $flagH + (int) round($pad * 0.75);

        $titleSize = max(18, min(52, (int) round($h * 0.135)));
        $subSize = max(11, min(22, (int) round($h * 0.056)));
        $contentMaxW = (int) round($w * 0.56);
        $wrapChars = max(18, (int) round($contentMaxW / max(8, $titleSize * 0.58)));
        $titleLines = $this->wrapLines($c['headline'], $wrapChars, 2);
        $subLine = $this->truncate($c['sub'], max(34, (int) round($contentMaxW / max(6, $subSize * 0.52))));

        $ty = $logoY + $logoH + (int) round($titleSize * 1.18);
        $titleSvg = '';
        foreach ($titleLines as $line) {
            $titleSvg .= '<text x="'.$pad.'" y="'.$ty.'" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$titleSize.'" font-weight="900">'.$e($line).'</text>';
            $ty += (int) round($titleSize * 1.12);
        }

        $subY = $ty + (int) round($subSize * 0.35);
        $urlY = $h - (int) round($pad * 0.85);
        $urlSize = max(10, min(18, (int) round($h * 0.046)));

        // Right-anchored partner & code ticket
        $ticketW = max(175, min(370, (int) round($w * 0.27)));
        $ticketH = max(106, min(220, (int) round($h * 0.60)));
        $ticketX = $w - $ticketW - $pad;
        $ticketY = (int) round(($h - $ticketH) / 2) + (int) round($flagH / 2);
        $tSmall = max(8, min(13, (int) round($ticketH * 0.085)));
        $tCode = max(15, min(32, (int) round($ticketH * 0.21)));
        $tAgent = max(10, min(17, (int) round($ticketH * 0.115)));

        $partnerX = $pad + $logoW + 12;
        $partnerH = (int) round($logoH * 0.64);
        $partnerR = (int) round($partnerH / 2);
        $partnerW = max(130, (int) round($logoH * 2.9));
        $partnerPill = ($w >= 780)
            ? '<rect x="'.$partnerX.'" y="'.($logoY + (int) round($logoH * 0.18)).'" width="'.$partnerW.'" height="'.$partnerH.'" rx="'.$partnerR.'" ry="'.$partnerR.'" fill="'.$c['accent'].'"/>'
              .'<text x="'.($partnerX + (int) round($partnerW / 2)).'" y="'.($logoY + (int) round($logoH * 0.59)).'" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.max(8, (int) round($logoH * 0.25)).'" font-weight="800" letter-spacing="0.8">OFFICIAL PARTNER</text>'
            : '';
        $wideImg = $c['photoUri'] !== ''
            ? '<image href="'.$c['photoUri'].'" x="0" y="0" width="'.$w.'" height="'.$h.'" preserveAspectRatio="xMaxYMid slice"/>'
            : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="scrim" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="#0b1325" stop-opacity="0.98"/>
      <stop offset="46%" stop-color="#0b1325" stop-opacity="0.90"/>
      <stop offset="72%" stop-color="#0b1325" stop-opacity="0.42"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="0.72"/>
    </linearGradient>
    <clipPath id="clip"><rect width="{$w}" height="{$h}"/></clipPath>
  </defs>
  <g clip-path="url(#clip)">
    <rect width="{$w}" height="{$h}" fill="{$c['bg1']}"/>
    {$wideImg}
    <rect width="{$w}" height="{$h}" fill="url(#scrim)"/>
    {$this->flagRibbon($w, $flagH)}
    {$this->brandPillMarkup($c, $pad, $logoY, $logoW, $logoH, 10)}
    {$partnerPill}
    {$titleSvg}
    <text x="{$pad}" y="{$subY}" fill="#cbd5e1" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$subSize}" font-weight="500">{$e($subLine)}</text>
    <text x="{$pad}" y="{$urlY}" fill="#86efac" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$urlSize}" font-weight="800">{$e($c['brand'])}  •  {$e($c['shortLink'])}</text>

    <rect x="{$ticketX}" y="{$ticketY}" width="{$ticketW}" height="{$ticketH}" rx="16" fill="#0b1325" fill-opacity="0.92" stroke="#f59e0b" stroke-width="2.5"/>
    <rect x="{$this->i($ticketX + 12)}" y="{$this->i($ticketY + 12)}" width="{$this->i($ticketW - 24)}" height="{$this->i($ticketH * 0.22)}" rx="8" fill="{$c['accent']}"/>
    <text x="{$this->mid($ticketX, $ticketW)}" y="{$this->i($ticketY + 12 + $ticketH * 0.15)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$tSmall}" font-weight="900" letter-spacing="0.8">USE REFERRAL CODE</text>
    <text x="{$this->mid($ticketX, $ticketW)}" y="{$this->i($ticketY + $ticketH * 0.56)}" text-anchor="middle" fill="#fbbf24" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$tCode}" font-weight="900" letter-spacing="1.2">{$e($c['promoCode'])}</text>
    <line x1="{$this->i($ticketX + 18)}" y1="{$this->i($ticketY + $ticketH * 0.67)}" x2="{$this->i($ticketX + $ticketW - 18)}" y2="{$this->i($ticketY + $ticketH * 0.67)}" stroke="#334155" stroke-width="1" stroke-dasharray="4 3"/>
    <text x="{$this->mid($ticketX, $ticketW)}" y="{$this->i($ticketY + $ticketH * 0.80)}" text-anchor="middle" fill="#f8fafc" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$tAgent}" font-weight="800">AGENT ID: {$e($c['agentCode'])}</text>
    <text x="{$this->mid($ticketX, $ticketW)}" y="{$this->i($ticketY + $ticketH * 0.93)}" text-anchor="middle" fill="#94a3b8" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(max(8, $tSmall - 1))}" font-weight="700">{$e($c['siteOrigin'])}</text>
  </g>
</svg>
SVG;
    }

    /**
     * Landscape banners: 1200x630, 1200x627, 1600x900, 1280x720.
     *
     * @param  array<string, mixed>  $c
     */
    protected function renderLandscape(array $c): string
    {
        $w = $c['w'];
        $h = $c['h'];
        $e = fn (string $s): string => $this->esc($s);

        $flagH = max(8, (int) round($h * 0.014));
        $pad = (int) round($w * 0.042);
        $logoH = max(48, (int) round($h * 0.112));
        $logoW = (int) round($logoH * 3.4);
        $logoY = $flagH + (int) round($h * 0.052);

        // Partner pill top-right
        $prW = max(176, (int) round($w * 0.17));
        $prH = max(32, (int) round($h * 0.056));
        $prX = $w - $pad - $prW;
        $prY = $logoY + (int) round(($logoH - $prH) / 2);

        // Angled left dark editorial zone keeps the technology background visible while protecting text contrast
        $leftColW = (int) round($w * 0.52);
        $titleSize = (int) round($h * 0.088);
        $subSize = (int) round($h * 0.035);
        $wrapChars = max(15, (int) round($leftColW / max(12, $titleSize * 0.56)));
        $titleLines = $this->wrapLines($c['headline'], $wrapChars, 3);
        $subLines = $this->wrapLines($c['sub'], max(28, (int) round($leftColW / max(8, $subSize * 0.52))), 2);

        $ty = $logoY + $logoH + (int) round($h * 0.105);
        $titleSvg = '';
        foreach ($titleLines as $line) {
            $titleSvg .= '<text x="'.$pad.'" y="'.$ty.'" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$titleSize.'" font-weight="900">'.$e($line).'</text>';
            $ty += (int) round($titleSize * 1.14);
        }

        // Accent bar beneath title
        $barY = $ty - (int) round($titleSize * 0.72);
        $subY = $barY + (int) round($h * 0.058);
        $subSvg = '';
        foreach ($subLines as $line) {
            $subSvg .= '<text x="'.$pad.'" y="'.$subY.'" fill="#e2e8f0" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$subSize.'" font-weight="500">'.$e($line).'</text>';
            $subY += (int) round($subSize * 1.38);
        }

        // Feature trust pills
        $chipY = $subY + (int) round($h * 0.018);
        $chipH = (int) round($h * 0.048);
        $chipFont = (int) round($h * 0.021);
        $chipsSvg = $this->renderChipRow($c['chips'], $pad, $chipY, $chipH, $chipFont, $leftColW + (int) round($w * 0.08), $c['accent']);

        // Sleek bottom full-width branded footer bar with Agent Code + Promo Code + Website Name & URL
        $footH = (int) round($h * 0.215);
        $footY = $h - $footH;
        $ticketH = (int) round($footH * 0.72);
        $ticketY = $footY + (int) round(($footH - $ticketH) / 2);

        $promoW = (int) round($w * 0.235);
        $agentW = (int) round($w * 0.185);
        $gap = (int) round($w * 0.014);
        $promoX = $w - $pad - $promoW;
        $agentX = $promoX - $gap - $agentW;

        $ctaLabelY = $ticketY + (int) round($ticketH * 0.34);
        $siteLineY = $ticketY + (int) round($ticketH * 0.67);
        $urlLineY = $ticketY + (int) round($ticketH * 0.94);

        $ctaFont = max(14, (int) round($h * 0.032));
        $siteFont = max(14, (int) round($h * 0.030));
        $urlFont = max(11, (int) round($h * 0.022));
        $lblFont = max(9, (int) round($h * 0.0165));
        $codeFont = max(18, (int) round($h * 0.044));
        $agentFont = max(15, (int) round($h * 0.036));
        $phoneText = $c['agentPhone'] !== '' ? '  •  '.$c['agentPhone'] : '';
        $prR = (int) round($prH / 2);
        $landImg = $c['photoUri'] !== ''
            ? '<image href="'.$c['photoUri'].'" x="0" y="0" width="'.$w.'" height="'.$h.'" preserveAspectRatio="xMaxYMid slice"/>'
            : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="leftScrim" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="#0b1325" stop-opacity="0.97"/>
      <stop offset="44%" stop-color="#0b1325" stop-opacity="0.88"/>
      <stop offset="64%" stop-color="#0b1325" stop-opacity="0.32"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="0.06"/>
    </linearGradient>
    <linearGradient id="topVig" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#0b1325" stop-opacity="0.62"/>
      <stop offset="30%" stop-color="#0b1325" stop-opacity="0"/>
      <stop offset="76%" stop-color="#0b1325" stop-opacity="0.18"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="0.96"/>
    </linearGradient>
    <linearGradient id="accentGrad" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="{$c['accent']}"/>
      <stop offset="100%" stop-color="#f59e0b"/>
    </linearGradient>
    <clipPath id="clip"><rect width="{$w}" height="{$h}"/></clipPath>
  </defs>
  <g clip-path="url(#clip)">
    <rect width="{$w}" height="{$h}" fill="{$c['bg1']}"/>
    {$landImg}
    <rect width="{$w}" height="{$h}" fill="url(#leftScrim)"/>
    <rect width="{$w}" height="{$h}" fill="url(#topVig)"/>
    {$this->flagRibbon($w, $flagH)}

    <!-- Top Brand Logo Pill -->
    {$this->brandPillMarkup($c, $pad, $logoY, $logoW, $logoH, 12)}

    <!-- Top-Right Official Partner Badge -->
    <rect x="{$prX}" y="{$prY}" width="{$prW}" height="{$prH}" rx="{$prR}" ry="{$prR}" fill="#0b1325" fill-opacity="0.84" stroke="#f59e0b" stroke-width="1.8"/>
    <circle cx="{$this->i($prX + 18)}" cy="{$this->i($prY + $prH / 2)}" r="5" fill="#22c55e"/>
    <text x="{$this->i($prX + $prW / 2 + 6)}" y="{$this->i($prY + $prH * 0.64)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(max(10, round($prH * 0.34)))}" font-weight="800" letter-spacing="0.9">VERIFIED PARTNER</text>

    <!-- Main Headline & Copy -->
    {$titleSvg}
    <rect x="{$pad}" y="{$barY}" width="{$this->i(round($w * 0.08))}" height="5" rx="3" fill="url(#accentGrad)"/>
    {$subSvg}
    {$chipsSvg}

    <!-- Branded Footer Bar: Website Name + URL + Agent Code + Promo Code -->
    <rect x="0" y="{$footY}" width="{$w}" height="{$footH}" fill="#0b1325" fill-opacity="0.95"/>
    <rect x="0" y="{$footY}" width="{$w}" height="4" fill="url(#accentGrad)"/>

    <rect x="{$pad}" y="{$ticketY}" width="6" height="{$ticketH}" rx="3" fill="{$c['accent']}"/>
    <text x="{$this->i($pad + 18)}" y="{$ctaLabelY}" fill="#fbbf24" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$ctaFont}" font-weight="900">{$e($this->truncate($c['cta'], 38))}</text>
    <text x="{$this->i($pad + 18)}" y="{$siteLineY}" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$siteFont}" font-weight="800">{$e($c['brand'])}  ·  {$e($c['siteOrigin'])}</text>
    <text x="{$this->i($pad + 18)}" y="{$urlLineY}" fill="#86efac" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$urlFont}" font-weight="700">{$e($this->truncate($c['shortLink'].$phoneText, 56))}</text>

    <!-- Per-Account Agent Code Box -->
    <rect x="{$agentX}" y="{$ticketY}" width="{$agentW}" height="{$ticketH}" rx="12" fill="#13203b" stroke="#475569" stroke-width="1.6"/>
    <text x="{$this->mid($agentX, $agentW)}" y="{$this->i($ticketY + $ticketH * 0.33)}" text-anchor="middle" fill="#94a3b8" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$lblFont}" font-weight="800" letter-spacing="1.2">AGENT CODE</text>
    <text x="{$this->mid($agentX, $agentW)}" y="{$this->i($ticketY + $ticketH * 0.76)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$agentFont}" font-weight="900" letter-spacing="1">{$e($c['agentCode'])}</text>

    <!-- Highlighted Promo / Referral Code Ticket -->
    <rect x="{$promoX}" y="{$ticketY}" width="{$promoW}" height="{$ticketH}" rx="12" fill="{$c['accent']}" stroke="#fbbf24" stroke-width="2.2"/>
    <text x="{$this->mid($promoX, $promoW)}" y="{$this->i($ticketY + $ticketH * 0.32)}" text-anchor="middle" fill="#fef3c7" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$lblFont}" font-weight="900" letter-spacing="1.1">REFERRAL CODE</text>
    <text x="{$this->mid($promoX, $promoW)}" y="{$this->i($ticketY + $ticketH * 0.77)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$codeFont}" font-weight="900" letter-spacing="1.4">{$e($c['promoCode'])}</text>
  </g>
</svg>
SVG;
    }

    /**
     * Square / near-square banners: 1080x1080, 800x800, 300x250.
     *
     * @param  array<string, mixed>  $c
     */
    protected function renderSquare(array $c): string
    {
        $w = $c['w'];
        $h = $c['h'];
        $e = fn (string $s): string => $this->esc($s);
        $isSmall = $w <= 360; // 300x250 medium rectangle

        $flagH = max(5, (int) round($h * 0.011));
        $pad = max(14, (int) round($w * 0.052));
        $photoH = (int) round($h * ($isSmall ? 0.46 : 0.49));

        $logoH = max(24, (int) round($h * ($isSmall ? 0.115 : 0.072)));
        $logoW = (int) round($logoH * 3.35);
        $logoY = $flagH + max(8, (int) round($pad * 0.55));

        $tagW = max(72, (int) round($w * ($isSmall ? 0.28 : 0.25)));
        $tagH = max(18, (int) round($logoH * 0.56));
        $tagX = $w - $pad - $tagW;
        $tagY = $logoY + (int) round(($logoH - $tagH) / 2);

        $contentW = $w - ($pad * 2);
        $titleSize = max(17, (int) round($w * ($isSmall ? 0.068 : 0.064)));
        $subSize = max(10, (int) round($w * ($isSmall ? 0.036 : 0.028)));
        $titleLines = $this->wrapLines($c['headline'], max(14, (int) round($contentW / max(8, $titleSize * 0.56))), 2);
        $subLines = $this->wrapLines($c['sub'], max(26, (int) round($contentW / max(6, $subSize * 0.51))), $isSmall ? 1 : 2);

        $ty = $photoH + (int) round($titleSize * 0.92);
        $titleSvg = '';
        foreach ($titleLines as $line) {
            $titleSvg .= '<text x="'.$pad.'" y="'.$ty.'" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$titleSize.'" font-weight="900">'.$e($line).'</text>';
            $ty += (int) round($titleSize * 1.14);
        }

        $barY = $ty - (int) round($titleSize * 0.72);
        $subY = $barY + max(14, (int) round($h * 0.036));
        $subSvg = '';
        foreach ($subLines as $line) {
            $subSvg .= '<text x="'.$pad.'" y="'.$subY.'" fill="#cbd5e1" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$subSize.'" font-weight="500">'.$e($line).'</text>';
            $subY += (int) round($subSize * 1.36);
        }

        $chipsSvg = $isSmall
            ? ''
            : $this->renderChipRow($c['chips'], $pad, $subY + (int) round($h * 0.012), (int) round($h * 0.034), (int) round($w * 0.019), $contentW, $c['accent']);

        // Dual Ticket Box (Agent Code + Promo Code) + URL Strip
        $urlBarH = max(24, (int) round($h * ($isSmall ? 0.115 : 0.072)));
        $urlBarY = $h - $urlBarH;
        $boxH = max(44, (int) round($h * ($isSmall ? 0.19 : 0.132)));
        $boxY = $urlBarY - $boxH - max(8, (int) round($pad * 0.45));
        $gap = max(8, (int) round($w * 0.022));
        $agentW = (int) round(($contentW - $gap) * 0.42);
        $promoW = $contentW - $gap - $agentW;
        $promoX = $pad + $agentW + $gap;

        $lblFont = max(7, (int) round($boxH * 0.165));
        $agentFont = max(12, (int) round($boxH * 0.34));
        $promoFont = max(14, (int) round($boxH * 0.38));
        $urlFont = max(8.5, (int) round($urlBarH * ($isSmall ? 0.36 : 0.34)));

        $ctaRibH = (int) round($h * 0.046);
        $ctaRibR = (int) round($ctaRibH / 2);
        $ctaRibW = min($contentW, max(260, (int) round(mb_strlen($c['cta']) * $w * 0.0175 + 64)));
        $ctaRibbon = $isSmall
            ? ''
            : '<rect x="'.$pad.'" y="'.($photoH - (int) round($h * 0.062)).'" width="'.$ctaRibW.'" height="'.$ctaRibH.'" rx="'.$ctaRibR.'" ry="'.$ctaRibR.'" fill="'.$c['accent'].'"/>'
              .'<text x="'.($pad + 24).'" y="'.($photoH - (int) round($h * 0.031)).'" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.(int) round($w * 0.022).'" font-weight="900">★ '.$e($this->truncate($c['cta'], 34)).'</text>';
        $tagR = (int) round($tagH / 2);
        $sqImg = $c['photoUri'] !== ''
            ? '<image href="'.$c['photoUri'].'" x="0" y="0" width="'.$w.'" height="'.$this->i($photoH + 20).'" preserveAspectRatio="xMidYMid slice"/>'
            : '';

        $footerText = $isSmall
            ? $c['brand'].' • '.$c['shortLink']
            : $c['brand'].'   •   '.$c['siteOrigin'].'   •   '.$c['shortLink'];

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="photoFade" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#0b1325" stop-opacity="0.52"/>
      <stop offset="28%" stop-color="#0b1325" stop-opacity="0.05"/>
      <stop offset="68%" stop-color="#0b1325" stop-opacity="0.18"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="1"/>
    </linearGradient>
    <linearGradient id="accentGrad" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="{$c['accent']}"/>
      <stop offset="100%" stop-color="#f59e0b"/>
    </linearGradient>
    <clipPath id="clip"><rect width="{$w}" height="{$h}"/></clipPath>
  </defs>
  <g clip-path="url(#clip)">
    <rect width="{$w}" height="{$h}" fill="#0b1325"/>
    {$sqImg}
    <rect x="0" y="0" width="{$w}" height="{$this->i($photoH + 22)}" fill="url(#photoFade)"/>
    {$this->flagRibbon($w, $flagH)}

    {$this->brandPillMarkup($c, $pad, $logoY, $logoW, $logoH, $isSmall ? 6 : 12)}

    <rect x="{$tagX}" y="{$tagY}" width="{$tagW}" height="{$tagH}" rx="{$tagR}" ry="{$tagR}" fill="#0b1325" fill-opacity="0.86" stroke="#f59e0b" stroke-width="1.6"/>
    <text x="{$this->mid($tagX, $tagW)}" y="{$this->i($tagY + $tagH * 0.65)}" text-anchor="middle" fill="#fbbf24" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(max(7, round($tagH * 0.36)))}" font-weight="900" letter-spacing="0.7">REFERRAL PARTNER</text>

    {$ctaRibbon}
    {$titleSvg}
    <rect x="{$pad}" y="{$barY}" width="{$this->i(round($w * 0.11))}" height="{$this->i($isSmall ? 3 : 5)}" rx="3" fill="url(#accentGrad)"/>
    {$subSvg}
    {$chipsSvg}

    <!-- Per-Account Agent Code + Promo Code Cards -->
    <rect x="{$pad}" y="{$boxY}" width="{$agentW}" height="{$boxH}" rx="{$this->i($isSmall ? 8 : 16)}" fill="#13203b" stroke="#475569" stroke-width="1.8"/>
    <text x="{$this->mid($pad, $agentW)}" y="{$this->i($boxY + $boxH * 0.34)}" text-anchor="middle" fill="#94a3b8" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$lblFont}" font-weight="800" letter-spacing="1.1">AGENT CODE</text>
    <text x="{$this->mid($pad, $agentW)}" y="{$this->i($boxY + $boxH * 0.76)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$agentFont}" font-weight="900" letter-spacing="0.8">{$e($c['agentCode'])}</text>

    <rect x="{$promoX}" y="{$boxY}" width="{$promoW}" height="{$boxH}" rx="{$this->i($isSmall ? 8 : 16)}" fill="{$c['accent']}" stroke="#fbbf24" stroke-width="2.2"/>
    <text x="{$this->mid($promoX, $promoW)}" y="{$this->i($boxY + $boxH * 0.34)}" text-anchor="middle" fill="#fef3c7" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$lblFont}" font-weight="900" letter-spacing="1.1">REFERRAL CODE</text>
    <text x="{$this->mid($promoX, $promoW)}" y="{$this->i($boxY + $boxH * 0.77)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$promoFont}" font-weight="900" letter-spacing="1.2">{$e($c['promoCode'])}</text>

    <!-- Website Name & URL Footer Bar -->
    <rect x="0" y="{$urlBarY}" width="{$w}" height="{$urlBarH}" fill="#070d1a"/>
    <rect x="0" y="{$urlBarY}" width="{$w}" height="3" fill="url(#accentGrad)"/>
    <text x="{$this->i($w / 2)}" y="{$this->i($urlBarY + $urlBarH * 0.63)}" text-anchor="middle" fill="#86efac" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$urlFont}" font-weight="800">{$e($this->truncate($footerText, $isSmall ? 38 : 66))}</text>
  </g>
</svg>
SVG;
    }

    /**
     * Vertical portraits / stories / printable flyers: 1080x1920, 1080x1350, 1240x1754.
     *
     * @param  array<string, mixed>  $c
     */
    protected function renderPortraitStory(array $c): string
    {
        $w = $c['w'];
        $h = $c['h'];
        $e = fn (string $s): string => $this->esc($s);

        $flagH = max(10, (int) round($h * 0.008));
        $pad = (int) round($w * 0.06);
        $contentW = $w - ($pad * 2);
        $photoH = (int) round($h * 0.49);

        $logoH = (int) round($w * 0.095);
        $logoW = (int) round($logoH * 3.4);
        $logoY = $flagH + (int) round($h * 0.036);

        $badgeW = (int) round($w * 0.34);
        $badgeH = (int) round($logoH * 0.56);
        $badgeX = $w - $pad - $badgeW;
        $badgeY = $logoY + (int) round(($logoH - $badgeH) / 2);

        $titleSize = (int) round($w * 0.078);
        $subSize = (int) round($w * 0.035);
        $titleLines = $this->wrapLines($c['headline'], 15, 3);
        $subLines = $this->wrapLines($c['sub'], 32, 3);

        $ty = $photoH + (int) round($h * 0.048);
        $titleSvg = '';
        foreach ($titleLines as $line) {
            $titleSvg .= '<text x="'.$pad.'" y="'.$ty.'" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$titleSize.'" font-weight="900">'.$e($line).'</text>';
            $ty += (int) round($titleSize * 1.15);
        }

        $barY = $ty - (int) round($titleSize * 0.70);
        $subY = $barY + (int) round($h * 0.035);
        $subSvg = '';
        foreach ($subLines as $line) {
            $subSvg .= '<text x="'.$pad.'" y="'.$subY.'" fill="#cbd5e1" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$subSize.'" font-weight="500">'.$e($line).'</text>';
            $subY += (int) round($subSize * 1.40);
        }

        $chipY = $subY + (int) round($h * 0.015);
        $chipsSvg = $this->renderChipRow($c['chips'], $pad, $chipY, (int) round($w * 0.046), (int) round($w * 0.023), $contentW, $c['accent']);

        // Prominent Bottom Partner Card
        $cardH = (int) round($h * 0.215);
        $cardY = $h - $cardH - (int) round($h * 0.04);
        $innerPad = (int) round($w * 0.04);
        $innerW = $contentW - ($innerPad * 2);
        $gap = (int) round($w * 0.024);
        $agentW = (int) round(($innerW - $gap) * 0.43);
        $promoW = $innerW - $gap - $agentW;
        $boxH = (int) round($cardH * 0.40);
        $boxY = $cardY + (int) round($cardH * 0.24);
        $promoX = $pad + $innerPad + $agentW + $gap;

        $ctaPillW = min($contentW, max(320, (int) round(mb_strlen($c['cta']) * $w * 0.020 + 76)));
        $ctaPillH = (int) round($w * 0.062);
        $ctaPillR = (int) round($ctaPillH / 2);
        $ctaPillY = $photoH - $ctaPillH - (int) round($h * 0.012);
        $badgeR = (int) round($badgeH / 2);
        $storyImg = $c['photoUri'] !== ''
            ? '<image href="'.$c['photoUri'].'" x="0" y="0" width="'.$w.'" height="'.$this->i($photoH + 26).'" preserveAspectRatio="xMidYMid slice"/>'
            : '';

        $phoneLine = $c['agentPhone'] !== '' ? '   •   TEL: '.$c['agentPhone'] : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="storyFade" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#0b1325" stop-opacity="0.58"/>
      <stop offset="24%" stop-color="#0b1325" stop-opacity="0.06"/>
      <stop offset="68%" stop-color="#0b1325" stop-opacity="0.22"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="1"/>
    </linearGradient>
    <linearGradient id="accentGrad" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0%" stop-color="{$c['accent']}"/>
      <stop offset="100%" stop-color="#f59e0b"/>
    </linearGradient>
    <clipPath id="clip"><rect width="{$w}" height="{$h}"/></clipPath>
  </defs>
  <g clip-path="url(#clip)">
    <rect width="{$w}" height="{$h}" fill="#0b1325"/>
    {$storyImg}
    <rect x="0" y="0" width="{$w}" height="{$this->i($photoH + 28)}" fill="url(#storyFade)"/>
    {$this->flagRibbon($w, $flagH)}

    {$this->brandPillMarkup($c, $pad, $logoY, $logoW, $logoH, 16)}

    <rect x="{$badgeX}" y="{$badgeY}" width="{$badgeW}" height="{$badgeH}" rx="{$badgeR}" ry="{$badgeR}" fill="#0b1325" fill-opacity="0.86" stroke="#f59e0b" stroke-width="2"/>
    <text x="{$this->mid($badgeX, $badgeW)}" y="{$this->i($badgeY + $badgeH * 0.65)}" text-anchor="middle" fill="#fbbf24" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($badgeH * 0.36))}" font-weight="900" letter-spacing="0.9">OFFICIAL PARTNER</text>

    <rect x="{$pad}" y="{$ctaPillY}" width="{$ctaPillW}" height="{$ctaPillH}" rx="{$ctaPillR}" ry="{$ctaPillR}" fill="{$c['accent']}"/>
    <text x="{$this->i($pad + 28)}" y="{$this->i($ctaPillY + $ctaPillH * 0.65)}" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($w * 0.028))}" font-weight="900">★ {$e($this->truncate($c['cta'], 34))}</text>

    {$titleSvg}
    <rect x="{$pad}" y="{$barY}" width="{$this->i(round($w * 0.14))}" height="7" rx="4" fill="url(#accentGrad)"/>
    {$subSvg}
    {$chipsSvg}

    <!-- Official Partner Agent Card -->
    <rect x="{$pad}" y="{$cardY}" width="{$contentW}" height="{$cardH}" rx="26" fill="#0f1b33" stroke="#f59e0b" stroke-width="2.6"/>
    <text x="{$this->i($w / 2)}" y="{$this->i($cardY + $cardH * 0.145)}" text-anchor="middle" fill="#fbbf24" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($w * 0.025))}" font-weight="900" letter-spacing="1.6">SCAN / VISIT LINK &amp; ENTER MY CODE</text>

    <rect x="{$this->i($pad + $innerPad)}" y="{$boxY}" width="{$agentW}" height="{$boxH}" rx="16" fill="#172546" stroke="#475569" stroke-width="2"/>
    <text x="{$this->mid($pad + $innerPad, $agentW)}" y="{$this->i($boxY + $boxH * 0.33)}" text-anchor="middle" fill="#94a3b8" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($w * 0.020))}" font-weight="800" letter-spacing="1.2">AGENT CODE</text>
    <text x="{$this->mid($pad + $innerPad, $agentW)}" y="{$this->i($boxY + $boxH * 0.77)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$this->i(round($w * 0.044))}" font-weight="900">{$e($c['agentCode'])}</text>

    <rect x="{$promoX}" y="{$boxY}" width="{$promoW}" height="{$boxH}" rx="16" fill="{$c['accent']}" stroke="#fbbf24" stroke-width="2.4"/>
    <text x="{$this->mid($promoX, $promoW)}" y="{$this->i($boxY + $boxH * 0.33)}" text-anchor="middle" fill="#fef3c7" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($w * 0.020))}" font-weight="900" letter-spacing="1.1">REFERRAL CODE</text>
    <text x="{$this->mid($promoX, $promoW)}" y="{$this->i($boxY + $boxH * 0.77)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="{$this->i(round($w * 0.049))}" font-weight="900" letter-spacing="1.3">{$e($c['promoCode'])}</text>

    <text x="{$this->i($w / 2)}" y="{$this->i($cardY + $cardH * 0.80)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($w * 0.032))}" font-weight="900">{$e($c['brand'])}  •  {$e($c['siteOrigin'])}</text>
    <text x="{$this->i($w / 2)}" y="{$this->i($cardY + $cardH * 0.925)}" text-anchor="middle" fill="#86efac" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="{$this->i(round($w * 0.023))}" font-weight="700">{$e($this->truncate($c['shortLink'].$phoneLine, 54))}</text>
  </g>
</svg>
SVG;
    }

    /**
     * Narrow vertical skyscraper strip: e.g. 160x600.
     *
     * @param  array<string, mixed>  $c
     */
    protected function renderTallStrip(array $c): string
    {
        $w = $c['w'];
        $h = $c['h'];
        $e = fn (string $s): string => $this->esc($s);
        $pad = 12;
        $innerW = $w - ($pad * 2);
        $photoH = (int) round($h * 0.34);

        $titleLines = $this->wrapLines($c['headline'], 10, 4);
        $subLines = $this->wrapLines($c['sub'], 17, 3);

        $ty = $photoH + 34;
        $titleSvg = '';
        foreach ($titleLines as $line) {
            $titleSvg .= '<text x="'.$this->i($w / 2).'" y="'.$ty.'" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="19" font-weight="900">'.$e($line).'</text>';
            $ty += 23;
        }
        $subY = $ty + 12;
        $subSvg = '';
        foreach ($subLines as $line) {
            $subSvg .= '<text x="'.$this->i($w / 2).'" y="'.$subY.'" text-anchor="middle" fill="#cbd5e1" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="10.5">'.$e($line).'</text>';
            $subY += 15;
        }

        $tallImg = $c['photoUri'] !== ''
            ? '<image href="'.$c['photoUri'].'" x="0" y="0" width="'.$w.'" height="'.$photoH.'" preserveAspectRatio="xMidYMid slice"/>'
            : '';

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="tallFade" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="#0b1325" stop-opacity="0.35"/>
      <stop offset="70%" stop-color="#0b1325" stop-opacity="0.25"/>
      <stop offset="100%" stop-color="#0b1325" stop-opacity="1"/>
    </linearGradient>
    <clipPath id="clip"><rect width="{$w}" height="{$h}"/></clipPath>
  </defs>
  <g clip-path="url(#clip)">
    <rect width="{$w}" height="{$h}" fill="#0b1325"/>
    {$tallImg}
    <rect x="0" y="0" width="{$w}" height="{$photoH}" fill="url(#tallFade)"/>
    {$this->flagRibbon($w, 6)}
    {$this->brandPillMarkup($c, $pad, 16, $innerW, 40, 8)}
    {$titleSvg}
    <rect x="{$this->i($w / 2 - 22)}" y="{$this->i($ty - 6)}" width="44" height="3.5" rx="2" fill="{$c['accent']}"/>
    {$subSvg}

    <rect x="{$pad}" y="{$this->i($h - 196)}" width="{$innerW}" height="52" rx="10" fill="#13203b" stroke="#475569" stroke-width="1.4"/>
    <text x="{$this->i($w / 2)}" y="{$this->i($h - 177)}" text-anchor="middle" fill="#94a3b8" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="8" font-weight="800" letter-spacing="0.9">AGENT CODE</text>
    <text x="{$this->i($w / 2)}" y="{$this->i($h - 156)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="14" font-weight="900">{$e($c['agentCode'])}</text>

    <rect x="{$pad}" y="{$this->i($h - 134)}" width="{$innerW}" height="62" rx="10" fill="{$c['accent']}" stroke="#fbbf24" stroke-width="1.8"/>
    <text x="{$this->i($w / 2)}" y="{$this->i($h - 114)}" text-anchor="middle" fill="#fef3c7" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="8" font-weight="900" letter-spacing="0.8">USE REFERRAL CODE</text>
    <text x="{$this->i($w / 2)}" y="{$this->i($h - 89)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans Mono,Consolas,monospace" font-size="15.5" font-weight="900">{$e($c['promoCode'])}</text>

    <rect x="0" y="{$this->i($h - 56)}" width="{$w}" height="56" fill="#070d1a"/>
    <text x="{$this->i($w / 2)}" y="{$this->i($h - 33)}" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="10.5" font-weight="900">{$e($this->truncate($c['brand'], 18))}</text>
    <text x="{$this->i($w / 2)}" y="{$this->i($h - 16)}" text-anchor="middle" fill="#86efac" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="8.5" font-weight="700">{$e($this->truncate($c['siteOrigin'], 24))}</text>
  </g>
</svg>
SVG;
    }

    /**
     * Render the crisp white rounded brand logo badge (embeds actual raster logo or crisp text wordmark).
     *
     * @param  array<string, mixed>  $c
     */
    protected function brandPillMarkup(array $c, int $x, int $y, int $w, int $h, int $rx): string
    {
        $padX = max(6, (int) round($w * 0.06));
        $padY = max(4, (int) round($h * 0.12));
        $imgW = max(20, $w - $padX * 2);
        $imgH = max(12, $h - $padY * 2);

        if ($c['logoUri'] !== '') {
            return '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="'.$rx.'" ry="'.$rx.'" fill="#ffffff" stroke="#e2e8f0" stroke-width="1"/>'
                .'<image href="'.$c['logoUri'].'" x="'.($x + $padX).'" y="'.($y + $padY).'" width="'.$imgW.'" height="'.$imgH.'" preserveAspectRatio="xMidYMid meet"/>';
        }

        $fontSize = max(10, (int) round($h * 0.42));

        return '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" rx="'.$rx.'" ry="'.$rx.'" fill="#ffffff"/>'
            .'<text x="'.$this->mid($x, $w).'" y="'.$this->i($y + $h * 0.65).'" text-anchor="middle" fill="#0b1325" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$fontSize.'" font-weight="900">'.$this->esc($this->truncate($c['brand'], 20)).'</text>';
    }

    /**
     * Render Kenya-inspired accent stripe ribbon across top edge.
     */
    protected function flagRibbon(int $w, int $h): string
    {
        $seg = round($w / 3, 2);

        return '<rect x="0" y="0" width="'.$seg.'" height="'.$h.'" fill="#0b0f14"/>'
            .'<rect x="'.$seg.'" y="0" width="'.$seg.'" height="'.$h.'" fill="#dc2626"/>'
            .'<rect x="'.round($seg * 2, 2).'" y="0" width="'.round($w - $seg * 2 + 1, 2).'" height="'.$h.'" fill="#15803d"/>';
    }

    /**
     * @param  array<int, string>  $chips
     */
    protected function renderChipRow(array $chips, int $startX, int $y, int $chipH, int $fontSize, int $maxW, string $accent): string
    {
        $svg = '';
        $cx = $startX;
        $gap = max(8, (int) round($fontSize * 0.65));
        $r = (int) round($chipH / 2);

        foreach ($chips as $label) {
            $pillW = (int) round(mb_strlen($label) * ($fontSize * 0.66) + ($fontSize * 2.9));
            if (($cx - $startX) + $pillW > $maxW) {
                break;
            }
            $svg .= '<rect x="'.$cx.'" y="'.$y.'" width="'.$pillW.'" height="'.$chipH.'" rx="'.$r.'" ry="'.$r.'" fill="#0b1325" fill-opacity="0.82" stroke="#ffffff" stroke-opacity="0.32" stroke-width="1.2"/>';
            $svg .= '<text x="'.$this->mid($cx, $pillW).'" y="'.$this->i($y + $chipH * 0.66).'" text-anchor="middle" fill="#f1f5f9" font-family="DejaVu Sans,Inter,Arial,sans-serif" font-size="'.$fontSize.'" font-weight="700">✓ '.$this->esc($label).'</text>';
            $cx += $pillW + $gap;
        }

        return $svg;
    }

    /**
     * @return array<int, string>
     */
    protected function trustChipsForTheme(string $theme): array
    {
        return match ($theme) {
            'dealers', 'car_deals', 'mechanics', 'professionals' => ['Scoped IT Services', 'Direct Project Enquiries', 'Technology Partner Network'],
            default => ['Digital Services', 'Clear Project Scope', 'Expert Support'],
        };
    }

    protected function backdropDataUri(string $theme): string
    {
        // Legacy theme slugs remain valid for stored templates, but all render with IT imagery.
        $candidates = [
            public_path('images/banners/banner-general.jpg'),
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $this->cachedFileDataUri($path, 'image/jpeg');
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $site
     */
    protected function logoDataUri(array $site, string $parsedHost): string
    {
        $isPrimary = in_array($parsedHost, ['remitova.co.ke', 'localhost', '127.0.0.1'], true)
            || str_contains(strtolower((string) ($site['trade_name'] ?? '')), 'remitova');

        if ($isPrimary) {
            $logo = public_path('images/logos/remitova-logo.svg');
            if (is_file($logo) && is_readable($logo)) {
                return $this->cachedFileDataUri($logo, 'image/svg+xml');
            }
        }

        return '';
    }

    protected function cachedFileDataUri(string $path, string $mime): string
    {
        if (isset(self::$dataUriCache[$path])) {
            return self::$dataUriCache[$path];
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return '';
        }

        $uri = 'data:'.$mime.';base64,'.base64_encode($raw);
        self::$dataUriCache[$path] = $uri;

        return $uri;
    }

    /**
     * @return array<int, string>
     */
    protected function wrapLines(string $text, int $maxChars, int $maxLines): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($clean === '') {
            return [];
        }

        $wrapped = explode("\n", wordwrap($clean, max(8, $maxChars), "\n", true));
        if (count($wrapped) > $maxLines) {
            $slice = array_slice($wrapped, 0, $maxLines);
            $last = $maxLines - 1;
            $slice[$last] = $this->truncate($slice[$last], max(6, $maxChars - 1));

            return $slice;
        }

        return $wrapped;
    }

    protected function truncate(string $text, int $limit): string
    {
        $clean = trim($text);
        if (mb_strlen($clean) <= $limit) {
            return $clean;
        }

        return rtrim(mb_substr($clean, 0, max(1, $limit - 1))).'…';
    }

    protected function safeHex(string $value, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', trim($value)) === 1 ? trim($value) : $fallback;
    }

    protected function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function mid(int $x, int $w): int
    {
        return (int) round($x + ($w / 2));
    }

    protected function i(float|int $v): int
    {
        return (int) round($v);
    }
}
