<?php

namespace App\Http\Controllers;

use App\Support\PublicPageCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Generates small, distinct, branded Open Graph cards without checking thousands of image files into Git. */
final class OgImageController extends Controller
{
    public function default(Request $request)
    {
        $title = trim((string) $request->query('title', 'Internet billing for Kenyan networks'));
        $label = trim((string) $request->query('label', 'INTERNET GUIDES · KENYA'));
        return $this->image($title, $label, $title);
    }

    public function cms(string $slug)
    {
        abort_unless(PublicPageCatalog::validSlug($slug), 404);
        $page = DB::table('site_pages')->where('slug', $slug)->where('published', true)->first();
        abort_unless($page, 404);
        $label = trim((string) ($page->category ?? ''));
        if ($label === '') { $label = (bool) $page->is_blog_post ? 'BLOG · KENYA' : 'INTERNET GUIDE · KENYA'; }
        $coverImage = '';
        foreach ([(string)($page->seo_image_url ?? ''), (string)($page->image_url ?? '')] as $candidate) {
            $path = (string)(parse_url(trim($candidate), PHP_URL_PATH) ?: $candidate);
            if (preg_match('#^/storage/content-media/[a-z0-9-]+\\.(?:jpg|jpeg|png|webp)$#i', $path) !== 1) { continue; }
            $storagePath = substr($path, strlen('/storage/'));
            if (Storage::disk('public')->exists($storagePath)) { $coverImage = url($path); break; }
        }
        return $this->image((string) $page->title, Str::upper($label), $slug.'|'.$page->title, $coverImage);
    }

    private function image(string $title, string $label, string $identity, string $coverImage = '')
    {
        $title = trim(preg_replace('/\s+/', ' ', strip_tags($title)) ?? 'Internet guides for Kenya');
        $title = Str::limit($title, 112, '…');
        $label = Str::upper(Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($label)) ?? 'INTERNET GUIDES · KENYA'), 42, ''));
        $palette = [
            ['#071b57', '#102b72', '#f1a33a'],
            ['#082b35', '#0c5362', '#63e6be'],
            ['#241447', '#3c2c82', '#ffca68'],
            ['#102a43', '#155e75', '#f28c6b'],
            ['#24243e', '#302b63', '#7ee8fa'],
            ['#12372a', '#176b54', '#f4d35e'],
        ];
        $colors = $palette[hexdec(substr(hash('sha256', $identity), 0, 2)) % count($palette)];
        $titleLines = $this->wrap($title, 27, 3);
        $titleMarkup = '';
        foreach ($titleLines as $index => $line) {
            $titleMarkup .= '<text x="92" y="'.(276 + $index * 66).'" fill="#ffffff" font-size="46" font-weight="750">'.htmlspecialchars($line, ENT_QUOTES | ENT_XML1, 'UTF-8').'</text>';
        }
        $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $safeBrand = htmlspecialchars('RemitOva.co.ke', ENT_QUOTES | ENT_XML1, 'UTF-8');
        $coverMarkup = '';
        if ($coverImage !== '') {
            $safeCover = htmlspecialchars($coverImage, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $coverMarkup = '<image href="'.$safeCover.'" x="74" y="68" width="1052" height="494" preserveAspectRatio="xMidYMid slice" clip-path="url(#cardClip)"/>';
        }
        $artworkMarkup = $coverImage === '' ? $this->illustration($label, $identity, $colors, $title) : '';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="630" viewBox="0 0 1200 630" role="img" aria-label="'.$safeBrand.' — '.htmlspecialchars($title, ENT_QUOTES | ENT_XML1, 'UTF-8').'">'
            .'<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$colors[0].'"/><stop offset="1" stop-color="'.$colors[1].'"/></linearGradient>'
            .'<linearGradient id="brand" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#4f46e5"/><stop offset=".55" stop-color="#2563eb"/><stop offset="1" stop-color="#0891b2"/></linearGradient>'
            .'<linearGradient id="brandDot" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#fbbf24"/><stop offset="1" stop-color="#f97316"/></linearGradient>'
            .'<pattern id="grid" width="42" height="42" patternUnits="userSpaceOnUse"><path d="M42 0H0V42" fill="none" stroke="#ffffff" stroke-opacity=".055" stroke-width="1"/></pattern>'
            .'<radialGradient id="glow"><stop stop-color="'.$colors[2].'" stop-opacity=".32"/><stop offset="1" stop-color="'.$colors[2].'" stop-opacity="0"/></radialGradient>'
            .'<clipPath id="cardClip"><rect x="74" y="68" width="1052" height="494" rx="28"/></clipPath></defs>'
            .'<rect width="1200" height="630" fill="url(#bg)"/><rect width="1200" height="630" fill="url(#grid)"/>'
            .'<circle cx="1040" cy="120" r="350" fill="url(#glow)"/><circle cx="1080" cy="548" r="170" fill="none" stroke="#ffffff" stroke-opacity=".12" stroke-width="2"/>'.$coverMarkup
            .'<rect x="74" y="68" width="1052" height="494" rx="28" fill="#061746" fill-opacity=".46" stroke="#ffffff" stroke-opacity=".16"/>'.$artworkMarkup
            .'<g transform="translate(96 100) scale(.75)"><rect width="64" height="64" rx="17" fill="url(#brand)"/><path d="M19 47V17h9v30z" fill="#ffffff"/><path d="M28 21h9a9 9 0 0 1 0 18h-9" fill="none" stroke="#ffffff" stroke-width="8"/><path d="M33 39l11 8" fill="none" stroke="#ffffff" stroke-width="8" stroke-linecap="round"/><path d="M47 12.5a5.5 5.5 0 0 1 5 5" fill="none" stroke="#ffffff" stroke-opacity=".9" stroke-width="2.4" stroke-linecap="round"/><path d="M46.5 7a11 11 0 0 1 11 11" fill="none" stroke="#ffffff" stroke-opacity=".45" stroke-width="2.4" stroke-linecap="round"/><circle cx="45" cy="17" r="2.6" fill="url(#brandDot)"/></g>'
            .'<text x="162" y="133" fill="#ffffff" font-family="Arial,Helvetica,sans-serif" font-size="31" font-weight="750">'.$safeBrand.'</text>'
            .'<text x="98" y="202" fill="'.$colors[2].'" font-family="Arial,Helvetica,sans-serif" font-size="18" font-weight="700" letter-spacing="3">'.$safeLabel.'</text>'
            .'<g font-family="Arial,Helvetica,sans-serif">'.$titleMarkup.'</g>'
            .'<path d="M96 493h72" stroke="'.$colors[2].'" stroke-width="6" stroke-linecap="round"/>'
            .'<text x="96" y="530" fill="#dce8ff" font-family="Arial,Helvetica,sans-serif" font-size="17" letter-spacing="1.2">PRACTICAL NETWORKING · ROUTER &amp; INTERNET SUPPORT</text>'
            .'<text x="1096" y="530" text-anchor="end" fill="#ffffff" fill-opacity=".82" font-family="Arial,Helvetica,sans-serif" font-size="15">RemitOva.co.ke</text>'
            .'</svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=86400, stale-while-revalidate=604800',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** A topic-specific vector motif with slug-seeded geometry, so generated OG art stays distinct without image files. */
    private function illustration(string $label, string $identity, array $colors, string $title): string
    {
        $topicText = Str::lower($label.' '.$title.' '.$identity);
        $kind = match (true) {
            str_contains($topicText, 'm-pesa'), str_contains($topicText, 'mpesa'), str_contains($topicText, 'payment'), str_contains($topicText, 'billing') => 'payments',
            str_contains($topicText, 'wi-fi'), str_contains($topicText, 'wifi'), str_contains($topicText, 'wireless') => 'wifi',
            str_contains($topicText, 'fibre'), str_contains($topicText, 'fiber'), str_contains($topicText, 'optical') => 'fiber',
            str_contains($topicText, 'mikrotik'), str_contains($topicText, 'router'), str_contains($topicText, 'hotspot'), str_contains($topicText, 'pppoe') => 'router',
            str_contains($topicText, 'troubleshoot'), str_contains($topicText, 'diagnos'), str_contains($topicText, 'outage'), str_contains($topicText, 'packet loss') => 'troubleshooting',
            str_contains($topicText, 'routing'), str_contains($topicText, 'route'), str_contains($topicText, 'vlan'), str_contains($topicText, 'network') => 'routing',
            str_contains($topicText, 'operations'), str_contains($topicText, 'uptime'), str_contains($topicText, 'monitoring'), str_contains($topicText, 'checklist') => 'operations',
            default => 'internet',
        };
        $hash = hash('sha256', $identity);
        $seedLabel = substr($hash, 0, 12);
        $accent = $colors[2];
        $points = [];
        for ($index = 0; $index < 6; $index++) {
            $x = 780 + (hexdec(substr($hash, $index * 4, 4)) % 300);
            $y = 250 + (hexdec(substr($hash, 28 + $index * 4, 4)) % 190);
            $points[] = [$x, $y];
        }

        $network = '';
        for ($index = 0; $index < count($points) - 1; $index++) {
            [$x1, $y1] = $points[$index];
            [$x2, $y2] = $points[$index + 1];
            $network .= '<path d="M'.$x1.' '.$y1.'L'.$x2.' '.$y2.'" fill="none" stroke="#ffffff" stroke-opacity=".3" stroke-width="2"/>';
        }
        foreach ($points as $index => [$x, $y]) {
            $fill = $index % 2 === 0 ? $accent : '#ffffff';
            $network .= '<circle cx="'.$x.'" cy="'.$y.'" r="'.(5 + ($index % 3)).'" fill="'.$fill.'" fill-opacity=".9"/>';
        }

        $motif = match ($kind) {
            'payments' => '<g><rect x="834" y="292" width="198" height="132" rx="22" fill="#ffffff" fill-opacity=".12" stroke="#ffffff" stroke-opacity=".85" stroke-width="4"/><path d="M834 330h198" stroke="'.$accent.'" stroke-width="9"/><rect x="861" y="354" width="76" height="42" rx="8" fill="none" stroke="#ffffff" stroke-width="4"/><path d="M958 368h43M958 383h28" stroke="'.$accent.'" stroke-width="5" stroke-linecap="round"/><circle cx="1002" cy="403" r="9" fill="'.$accent.'"/></g>',
            'fiber' => '<g fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M835 364c42-80 78 80 120 0s78 80 120 0" stroke="'.$accent.'" stroke-width="9"/><path d="M835 385c42-80 78 80 120 0s78 80 120 0" stroke="#ffffff" stroke-opacity=".75" stroke-width="3"/><rect x="812" y="335" width="28" height="78" rx="8" fill="#ffffff" fill-opacity=".2" stroke="#ffffff" stroke-width="4"/><rect x="1070" y="335" width="28" height="78" rx="8" fill="#ffffff" fill-opacity=".2" stroke="#ffffff" stroke-width="4"/></g>',
            'router' => '<g stroke="#ffffff" stroke-width="4" stroke-linecap="round"><path d="M836 324V281M1028 324V281"/><path d="M825 276q11-16 22 0M1017 276q11-16 22 0" fill="none" stroke="'.$accent.'" stroke-width="3"/><rect x="824" y="323" width="218" height="78" rx="20" fill="#ffffff" fill-opacity=".12" stroke="#ffffff" stroke-opacity=".85"/><circle cx="855" cy="363" r="6" fill="'.$accent.'" stroke="none"/><circle cx="879" cy="363" r="6" fill="#ffffff" stroke="none"/><circle cx="903" cy="363" r="6" fill="#ffffff" fill-opacity=".55" stroke="none"/><path d="M951 363h58" stroke="'.$accent.'" stroke-width="5"/></g>',
            'wifi' => '<g fill="none" stroke="'.$accent.'" stroke-width="7" stroke-linecap="round"><path d="M816 290q118-112 236 0"/><path d="M847 321q87-81 174 0"/><path d="M879 351q55-51 110 0"/><path d="M924 374v32"/></g><circle cx="924" cy="418" r="9" fill="'.$accent.'"/>',
            'routing' => '<g fill="none" stroke="'.$accent.'" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"><path d="M818 390h52v-84h77v82h63"/><path d="M994 371l18 17-18 17"/></g><circle cx="818" cy="390" r="10" fill="'.$accent.'"/><circle cx="870" cy="306" r="10" fill="#ffffff"/><circle cx="947" cy="388" r="10" fill="#ffffff"/><circle cx="1010" cy="388" r="10" fill="'.$accent.'"/>',
            'troubleshooting' => '<g fill="none" stroke="#ffffff" stroke-width="8" stroke-linecap="round"><circle cx="921" cy="337" r="63" stroke="'.$accent.'"/><path d="M968 384l48 48" stroke="'.$accent.'"/><path d="M921 301v42M921 363v3"/></g><circle cx="921" cy="337" r="7" fill="#ffffff"/>',
            'operations' => '<g><rect x="846" y="272" width="172" height="190" rx="18" fill="#ffffff" fill-opacity=".12" stroke="#ffffff" stroke-opacity=".75" stroke-width="3"/><rect x="891" y="258" width="82" height="30" rx="12" fill="'.$accent.'"/><path d="M875 324l8 8 15-17M912 328h80M875 369l8 8 15-17M912 373h80M875 414l8 8 15-17M912 418h55" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/></g>',
            default => '<g fill="none" stroke="'.$accent.'" stroke-width="6" stroke-linecap="round"><path d="M836 392l46-48 43 27 74-81"/><path d="M978 290h22v22"/></g>',
        };

        return '<g data-topic-art="'.$kind.'" data-art-seed="'.$seedLabel.'">'
            .'<rect x="756" y="212" width="348" height="270" rx="28" fill="#ffffff" fill-opacity=".055" stroke="#ffffff" stroke-opacity=".16"/>'
            .$network.$motif.'</g>';
    }

    /** @return list<string> */
    private function wrap(string $value, int $width, int $maxLines): array
    {
        $words = preg_split('/\s+/', trim($value)) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && mb_strlen($candidate) > $width) {
                $lines[] = $line;
                $line = $word;
                if (count($lines) >= $maxLines) { break; }
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '' && count($lines) < $maxLines) { $lines[] = $line; }
        if (count($words) > 0 && count($lines) === $maxLines) {
            $lines[$maxLines - 1] = Str::limit($lines[$maxLines - 1], $width - 1, '…');
        }
        return $lines ?: ['Internet guides for Kenya'];
    }
}
