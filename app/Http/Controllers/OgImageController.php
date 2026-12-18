<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\SeoSetting;
use App\Support\BrandingConfig;
use App\Support\EditorialBlogMatrix;
use App\Support\SeoMetaResolver;
use App\Support\SiteUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Generates unique, branded 1200x630 OpenGraph JPEG images on demand using pure PHP GD
 * (zero disk inode bloat — scales cleanly to 1,000,000+ blog posts and multi-country tenants).
 *
 * Each card composites:
 * - A clean, technology-services editorial image selected for the article
 * - Active tenant's brand colors and configured company identity
 * - Remitova brand mark, article category, title, reading time and canonical URL
 */
class OgImageController extends Controller
{
    public function blog(Request $request, string $slug): Response
    {
        $post = BlogPost::query()
            ->published()
            ->remitovaVisible()
            ->where('slug', $slug)
            ->first(['id', 'title', 'slug', 'category', 'featured_image', 'reading_time_minutes', 'tags', 'updated_at']);

        if (! $post) {
            abort(404);
        }

        $brand = BrandingConfig::site();
        $tradeName = SeoMetaResolver::safeBrandName($brand);
        $countryName = trim((string) ($brand['country_name'] ?? 'Kenya')) ?: 'Kenya';
        $baseUrl = rtrim(SiteUrl::baseUrl(), '/');
        $displayUrl = preg_replace('#^https?://#i', '', $baseUrl) ?: 'remitova.co.ke';
        $fullDisplayUrl = $baseUrl.'/blog/'.$post->slug;

        $photoRel = EditorialBlogMatrix::matchPhotoForTopic($post->title, $post->category, $post->featured_image);
        $tags = is_array($post->tags) ? array_slice($post->tags, 0, 3) : [];
        $subtitle = ($post->reading_time ?: 3).' min read'.($tags !== [] ? '  •  '.implode('  •  ', $tags) : "  •  {$countryName} Digital Services");

        $etag = '"og-blog-'.md5($post->id.'|'.$post->title.'|'.$post->category.'|'.$photoRel.'|'.$tradeName.'|'.$displayUrl.'|'.($brand['tagline'] ?? '').'|'.($brand['primary_color'] ?? '').'|'.($brand['accent_color'] ?? '')).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'public, max-age=604800, stale-while-revalidate=86400');
        }

        $jpeg = $this->renderCard(
            photoAbsPath: public_path(ltrim($photoRel, '/')),
            badge: strtoupper($post->category ?: 'EDITORIAL GUIDE'),
            title: $post->title,
            subtitle: $subtitle,
            tradeName: $tradeName,
            tagline: strtoupper($countryName).'  •  '.strtoupper((string) ($brand['tagline'] ?? \App\Support\RemitovaBrandCatalog::DEFAULT_TAGLINE)),
            urlLine: Str::limit($fullDisplayUrl, 62, '…'),
            cornerBadge: Str::limit($displayUrl, 26, ''),
            primaryHex: (string) ($brand['primary_color'] ?? '#0b1325'),
            accentHex: (string) ($brand['accent_color'] ?? '#dc2626'),
            secondaryHex: (string) ($brand['secondary_color'] ?? '#15803d'),
            seedSalt: $post->slug,
        );

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($jpeg),
            'Cache-Control' => 'public, max-age=604800, stale-while-revalidate=86400',
            'ETag' => $etag,
            'X-Robots-Tag' => 'index, follow',
        ]);
    }

    public function page(Request $request, string $key): Response
    {
        $seo = SeoSetting::query()->where('key', $key)->first();
        $cmsPage = null;
        if ($seo === null && \App\Models\CmsPage::query()->where(function ($q) use ($key) {
            $q->where('slug', $key)->orWhere('page_key', $key);
        })->where(function ($q) {
            $q->whereNull('deleted_at');
        })->where('is_published', true)->exists()) {
            $cmsPage = \App\Models\CmsPage::query()
                ->where(function ($q) use ($key) {
                    $q->where('slug', $key)->orWhere('page_key', $key);
                })
                ->whereNull('deleted_at')
                ->where('is_published', true)
                ->first(['id', 'title', 'subtitle', 'slug', 'og_image', 'hero_image', 'template']);
        }
        $brand = BrandingConfig::site();
        $tradeName = SeoMetaResolver::safeBrandName($brand);
        $countryName = trim((string) ($brand['country_name'] ?? 'Kenya')) ?: 'Kenya';
        $baseUrl = rtrim(SiteUrl::baseUrl(), '/');
        $displayUrl = preg_replace('#^https?://#i', '', $baseUrl) ?: 'remitova.co.ke';

        $title = $seo?->og_title ?: $seo?->meta_title ?: ($cmsPage?->title ?: "{$tradeName} — Digital Services in {$countryName}");
        $subtitle = $seo?->og_description ?: $seo?->meta_description ?: ($cmsPage?->subtitle ?: "Software, hosting, cloud and managed IT services across {$countryName}.");
        $legacyMeta = '/automotive|vehicles?|\\bcars?\\b|dealerships?|showrooms?|auctions?|vehicle imports?|NTSA|KRA import|drive your dreams|voitures|kenya auto deals/i';
        if (preg_match($legacyMeta, $title.' '.$subtitle)) {
            $title = "{$tradeName} — Digital Services in {$countryName}";
            $subtitle = "Software, hosting, cloud and managed IT services across {$countryName}.";
        }
        $subtitle = Str::limit($subtitle, 74, '…');
        $badge = strtoupper($seo?->label ?: ($cmsPage?->title !== null ? Str::limit($cmsPage->title, 30, '') : str_replace(['.', '-', '_'], ' ', $key)));
        $photoRel = EditorialBlogMatrix::matchPhotoForTopic($title, $key, ($cmsPage?->hero_image ?? null) !== null && str_starts_with((string) $cmsPage->hero_image, '/') ? $cmsPage->hero_image : null);

        $etag = '"og-page-'.md5($key.'|'.$title.'|'.$subtitle.'|'.$tradeName.'|'.$displayUrl.'|'.($brand['tagline'] ?? '').'|'.($cmsPage?->id ?? '')).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'public, max-age=604800');
        }

        $jpeg = $this->renderCard(
            photoAbsPath: public_path(ltrim($photoRel, '/')),
            badge: Str::limit($badge, 32, ''),
            title: $title,
            subtitle: $subtitle,
            tradeName: $tradeName,
            tagline: strtoupper($countryName).'  •  '.strtoupper((string) ($brand['tagline'] ?? \App\Support\RemitovaBrandCatalog::DEFAULT_TAGLINE)),
            urlLine: $baseUrl,
            cornerBadge: Str::limit($displayUrl, 26, ''),
            primaryHex: (string) ($brand['primary_color'] ?? '#0b1325'),
            accentHex: (string) ($brand['accent_color'] ?? '#dc2626'),
            secondaryHex: (string) ($brand['secondary_color'] ?? '#15803d'),
            seedSalt: $key,
        );

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($jpeg),
            'Cache-Control' => 'public, max-age=604800',
            'ETag' => $etag,
        ]);
    }

    private function renderCard(
        string $photoAbsPath,
        string $badge,
        string $title,
        string $subtitle,
        string $tradeName,
        string $tagline,
        string $urlLine,
        string $cornerBadge,
        string $primaryHex,
        string $accentHex,
        string $secondaryHex,
        string $seedSalt = '',
    ): string {
        $photoExtension = strtolower(pathinfo($photoAbsPath, PATHINFO_EXTENSION));
        $fallbackFile = in_array($photoExtension, ['jpg', 'jpeg', 'png', 'webp'], true) && is_file($photoAbsPath)
            ? $photoAbsPath
            : public_path('images/remitova-og.jpg');
        if (! extension_loaded('gd') || ! function_exists('imagecreatetruecolor')) {
            return is_file($fallbackFile) ? (string) file_get_contents($fallbackFile) : '';
        }

        $w = 1200;
        $h = 630;
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, false);

        [$pr, $pg, $pb] = self::hexToRgb($primaryHex, [11, 19, 37]);
        [$ar, $ag, $ab] = self::hexToRgb($accentHex, [220, 38, 38]);
        [$sr, $sg, $sb] = self::hexToRgb($secondaryHex, [21, 128, 61]);

        // Alternate subtle brand accent emphasis per article so neighbouring cards feel visually distinct
        $useGreenPill = (abs(crc32($seedSalt)) % 3) === 0;
        [$br, $bg, $bb] = $useGreenPill ? [$sr, $sg, $sb] : [$ar, $ag, $ab];

        $bgCol = imagecolorallocate($canvas, $pr, $pg, $pb);
        $accentCol = imagecolorallocate($canvas, $ar, $ag, $ab);
        $secondaryCol = imagecolorallocate($canvas, $sr, $sg, $sb);
        $pillCol = imagecolorallocate($canvas, $br, $bg, $bb);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        $slateLight = imagecolorallocate($canvas, 203, 213, 225);
        $slateMuted = imagecolorallocate($canvas, 148, 163, 184);
        $greenDot = imagecolorallocate($canvas, 34, 197, 94);
        $softBorder = imagecolorallocatealpha($canvas, 255, 255, 255, 92);
        $urlBg = imagecolorallocatealpha($canvas, max(0, $pr - 3), max(0, $pg + 6), min(255, $pb + 16), 24);
        $cornerBg = imagecolorallocatealpha($canvas, $pr, $pg, $pb, 26);

        imagefilledrectangle($canvas, 0, 0, $w, $h, $bgCol);

        // Composite topic-matched technology editorial image onto the right 78% with crisp aspect-fill
        $srcImg = self::loadImageResource($photoAbsPath);
        if ($srcImg !== null) {
            $sw = imagesx($srcImg);
            $sh = imagesy($srcImg);
            $targetW = 940;
            $targetH = $h;
            $scale = max($targetW / max(1, $sw), $targetH / max(1, $sh));
            $cropW = (int) round($targetW / $scale);
            $cropH = (int) round($targetH / $scale);
            $cropX = max(0, (int) round(($sw - $cropW) / 2));
            $cropY = max(0, (int) round(($sh - $cropH) / 2));
            imagecopyresampled($canvas, $srcImg, $w - $targetW, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);
            imagedestroy($srcImg);
        }

        // Smooth horizontal brand gradient overlay (left opaque navy → right crisp photo reveal)
        for ($x = 0; $x < $w; $x += 2) {
            $ratio = $x / $w;
            if ($ratio <= 0.48) {
                $alpha = 2; // nearly solid
            } elseif ($ratio <= 0.72) {
                $t = ($ratio - 0.48) / 0.24;
                $alpha = (int) round(2 + ($t * $t * 98));
            } else {
                $t = ($ratio - 0.72) / 0.28;
                $alpha = (int) round(100 + ($t * 18));
            }
            $col = imagecolorallocatealpha($canvas, $pr, $pg, $pb, min(127, max(0, $alpha)));
            imagefilledrectangle($canvas, $x, 0, min($w - 1, $x + 1), $h, $col);
        }

        // Top tri-color brand rail & bottom accent rail
        imagefilledrectangle($canvas, 0, 0, 420, 7, $accentCol);
        imagefilledrectangle($canvas, 421, 0, 780, 7, $white);
        imagefilledrectangle($canvas, 781, 0, $w, 7, $secondaryCol);

        imagefilledrectangle($canvas, 0, $h - 12, 460, $h, $accentCol);
        imagefilledrectangle($canvas, 461, $h - 12, 700, $h, $secondaryCol);
        imagefilledrectangle($canvas, 701, $h - 12, $w, $h, $bgCol);

        // Diagonal top-left corner flash
        $poly = [0, 0, 26, 0, 0, 145];
        if (PHP_VERSION_ID >= 80100) {
            imagefilledpolygon($canvas, $poly, $accentCol);
        } else {
            imagefilledpolygon($canvas, $poly, 3, $accentCol);
        }

        // Composite official V-shield logo mark
        $shieldPath = public_path('images/og/brand-shield.png');
        $textStartX = 62;
        if (is_file($shieldPath) && function_exists('imagecreatefrompng')) {
            $shield = @imagecreatefrompng($shieldPath);
            if ($shield !== false) {
                imagealphablending($shield, true);
                imagecopyresampled($canvas, $shield, 58, 48, 0, 0, 68, 68, imagesx($shield), imagesy($shield));
                imagedestroy($shield);
                $textStartX = 140;
            }
        }

        $boldFont = self::resolveFont(true);
        $regFont = self::resolveFont(false);

        if ($boldFont !== null && function_exists('imagettftext')) {
            $cleanTrade = Str::limit($tradeName, 26, '');
            imagettftext($canvas, 27, 0, $textStartX, 86, $white, $boldFont, $cleanTrade);
            imagettftext($canvas, 10, 0, $textStartX + 2, 108, $slateMuted, $boldFont, Str::limit($tagline, 42, ''));

            // Category pill
            $cleanBadge = Str::limit($badge, 32, '');
            $bbox = imagettfbbox(11.5, 0, $boldFont, $cleanBadge);
            $bw = $bbox ? abs($bbox[2] - $bbox[0]) : strlen($cleanBadge) * 10;
            self::filledRoundedRect($canvas, 62, 166, 62 + $bw + 44, 204, 18, $pillCol);
            imagettftext($canvas, 11.5, 0, 84, 190, $white, $boldFont, $cleanBadge);

            // Auto-sized wrapped article headline (max 4 lines inside 685px width)
            $cleanTitle = html_entity_decode(trim($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $fontSize = mb_strlen($cleanTitle) > 68 ? 27 : (mb_strlen($cleanTitle) > 48 ? 31 : 36);
            $lines = self::wrapTtfText($cleanTitle, $boldFont, $fontSize, 690, 4);
            $lineHeight = (int) round($fontSize * 1.42);
            $y = count($lines) <= 2 ? 278 : (count($lines) === 3 ? 260 : 246);
            foreach ($lines as $line) {
                imagettftext($canvas, $fontSize, 0, 62, $y, $white, $boldFont, $line);
                $y += $lineHeight;
            }

            // Dual brand underline
            $ruleY = min(444, $y - (int) round($lineHeight * 0.35));
            self::filledRoundedRect($canvas, 62, $ruleY, 174, $ruleY + 6, 3, $accentCol);
            self::filledRoundedRect($canvas, 184, $ruleY, 232, $ruleY + 6, 3, $secondaryCol);

            // Subtitle (reading time + tags)
            $cleanSub = Str::limit(html_entity_decode($subtitle, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 66, '…');
            imagettftext($canvas, 14.5, 0, 62, $ruleY + 42, $slateLight, $regFont ?? $boldFont, $cleanSub);

            // Live URL footer pill
            $urlBox = imagettfbbox(12.5, 0, $boldFont, $urlLine);
            $uw = $urlBox ? abs($urlBox[2] - $urlBox[0]) : strlen($urlLine) * 10;
            $pillRight = min(890, max(390, 116 + $uw + 28));
            self::filledRoundedRect($canvas, 62, 536, $pillRight, 582, 10, $urlBg);
            imagerectangle($canvas, 62, 536, $pillRight, 582, $softBorder);
            imagefilledellipse($canvas, 86, 559, 12, 12, $greenDot);
            imagettftext($canvas, 12.5, 0, 104, 565, $white, $boldFont, $urlLine);

            // Bottom-right discreet brand badge
            $cbBox = imagettfbbox(11, 0, $boldFont, $cornerBadge);
            $cw = $cbBox ? abs($cbBox[2] - $cbBox[0]) : strlen($cornerBadge) * 9;
            $cx1 = max(920, $w - $cw - 76);
            self::filledRoundedRect($canvas, $cx1, 544, $w - 36, 580, 17, $cornerBg);
            imagettftext($canvas, 11, 0, $cx1 + 20, 567, $white, $boldFont, $cornerBadge);
        } else {
            // Zero-TTF graceful fallback using built-in GD fonts
            imagestring($canvas, 5, $textStartX, 66, strtoupper($tradeName), $white);
            imagefilledrectangle($canvas, 62, 170, 320, 200, $pillCol);
            imagestring($canvas, 4, 76, 177, Str::limit($badge, 26, ''), $white);
            $wrapped = explode("\n", wordwrap($title, 44, "\n", true));
            $y = 240;
            foreach (array_slice($wrapped, 0, 4) as $ln) {
                imagestring($canvas, 5, 62, $y, $ln, $white);
                $y += 30;
            }
            imagestring($canvas, 4, 62, 550, $urlLine, $slateLight);
        }

        ob_start();
        imageinterlace($canvas, true);
        imagejpeg($canvas, null, 82);
        $binary = (string) ob_get_clean();
        imagedestroy($canvas);

        return $binary;
    }

    /**
     * @return \GdImage|resource|null
     */
    private static function loadImageResource(string $path)
    {
        if (! is_file($path)) {
            return null;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $img = match ($ext) {
            'png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
        };

        return $img !== false ? $img : null;
    }

    private static function resolveFont(bool $bold): ?string
    {
        $candidates = $bold ? [
            base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
        ] : [
            base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
            '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
        ];

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private static function wrapTtfText(string $text, string $font, float $size, int $maxWidth, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $trial = $current === '' ? $word : "{$current} {$word}";
            $box = imagettfbbox($size, 0, $font, $trial);
            $tw = $box ? abs($box[2] - $box[0]) : mb_strlen($trial) * ($size * 0.6);

            if ($tw <= $maxWidth || $current === '') {
                $current = $trial;
            } else {
                $lines[] = $current;
                $current = $word;
                if (count($lines) >= $maxLines - 1) {
                    break;
                }
            }
        }

        if ($current !== '') {
            $consumed = count(preg_split('/\s+/u', trim(implode(' ', $lines).' '.$current)) ?: []);
            if ($consumed < count($words)) {
                $current = rtrim($current, ' ,;:-–—').'…';
            }
            $lines[] = $current;
        }

        return array_slice($lines, 0, $maxLines);
    }

    /**
     * @param  \GdImage|resource  $img
     */
    private static function filledRoundedRect($img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        $r = min($r, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2));
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
        imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
    }

    /**
     * @param  array{0:int, 1:int, 2:int}  $fallback
     * @return array{0:int, 1:int, 2:int}
     */
    private static function hexToRgb(string $hex, array $fallback): array
    {
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) === 3) {
            $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
        }
        if (strlen($clean) !== 6 || ! ctype_xdigit($clean)) {
            return $fallback;
        }

        return [
            hexdec(substr($clean, 0, 2)),
            hexdec(substr($clean, 2, 2)),
            hexdec(substr($clean, 4, 2)),
        ];
    }
}
