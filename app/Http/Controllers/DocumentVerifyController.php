<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Models\Setting;
use App\Models\User;
use App\Models\VerifiedDocument;
use App\Services\DocumentVerificationService;
use App\Support\BarcodeSvgGenerator;
use App\Support\QrSvgGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Public Company Document QR & Barcode Authenticity Portal,
 * Email Unsubscribe Handler, and Dynamic Hardened robots.txt.
 */
class DocumentVerifyController extends Controller
{
    public function __construct(
        protected DocumentVerificationService $verificationService,
    ) {}

    public function index(Request $request): View
    {
        $query = trim((string) $request->query('code', ''));
        $doc = null;
        $searched = false;

        if ($query !== '') {
            $searched = true;
            $doc = $this->verificationService->lookupAndRecordScan($query);
        }

        return view('documents.verify', [
            'query' => $query,
            'doc' => $doc,
            'searched' => $searched,
            'qrUri' => $doc ? QrSvgGenerator::dataUri($doc->verificationUrl(), 120) : null,
            'barcodeUri' => $doc ? BarcodeSvgGenerator::dataUri($doc->barcode_value, 44, true) : null,
            'recentCount' => VerifiedDocument::query()->where('status', 'valid')->count(),
        ]);
    }

    public function show(string $code): View
    {
        $doc = $this->verificationService->lookupAndRecordScan($code);

        return view('documents.verify', [
            'query' => $code,
            'doc' => $doc,
            'searched' => true,
            'qrUri' => $doc ? QrSvgGenerator::dataUri($doc->verificationUrl(), 120) : null,
            'barcodeUri' => $doc ? BarcodeSvgGenerator::dataUri($doc->barcode_value, 44, true) : null,
            'recentCount' => VerifiedDocument::query()->where('status', 'valid')->count(),
        ]);
    }

    public function unsubscribe(string $token): View
    {
        $clean = trim($token);
        $email = null;

        if ($clean !== '' && $clean !== 'preview') {
            $user = User::query()->where('unsubscribe_token', $clean)->first();
            if ($user) {
                $user->forceFill(['email_unsubscribed_at' => now()])->save();
                $email = $user->email;
            }

            if (class_exists(NewsletterSubscriber::class)) {
                $decoded = base64_decode(strtr($clean, '-_', '+/'), true);
                if (is_string($decoded) && filter_var($decoded, FILTER_VALIDATE_EMAIL)) {
                    NewsletterSubscriber::query()
                        ->where('email', strtolower($decoded))
                        ->update(['is_active' => false, 'unsubscribed_at' => now()]);
                    $email = $email ?: $decoded;
                }
            }
        }

        return view('emails.unsubscribed', [
            'email' => $email,
            'isPreview' => $clean === 'preview',
        ]);
    }

    private function sanitizeRobotsRules(string $content): string
    {
        $lines = preg_split('/\r?\n/', trim($content)) ?: [];
        $cleanLines = array_values(array_filter(
            $lines,
            static fn (string $line): bool => ! preg_match('/^\s*Disallow:\s*\/(?:dealer|buyer)(?:\/.*)?\s*$/i', $line)
        ));
        if (count($cleanLines) !== count($lines)) {
            $hasPortalRule = collect($cleanLines)->contains(static fn (string $line): bool => preg_match('/^\s*Disallow:\s*\/portal(?:\/.*)?\s*$/i', $line) === 1);
            if (! $hasPortalRule) {
                array_splice($cleanLines, min(2, count($cleanLines)), 0, ['Disallow: /portal/']);
            }
        }

        return rtrim(implode("\n", $cleanLines));
    }

    public function robots(): Response
    {
        $activeTenant = function_exists('tenant') ? tenant() : null;
        $tid = $activeTenant instanceof \App\Models\Tenant ? (int) $activeTenant->id : 1;

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_seo_files')) {
                $dbFile = \App\Models\TenantSeoFile::query()
                    ->where('tenant_id', $tid)
                    ->where('file_type', 'robots')
                    ->where('is_custom', true)
                    ->first();
                if ($dbFile && trim((string) $dbFile->content) !== '') {
                    return response($this->sanitizeRobotsRules((string) $dbFile->content)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
                }
            }
        } catch (\Throwable) {
        }

        if ($activeTenant instanceof \App\Models\Tenant && ! $activeTenant->is_primary) {
            $baseUrl = rtrim($activeTenant->baseUrl(), '/');
            $customTenantRobots = trim((string) tenant_setting('seo', 'robots_txt', ''));
            if ($customTenantRobots !== '') {
                $expanded = \App\Support\SiteUrl::expandPlaceholders($customTenantRobots, $baseUrl, false);

                return response($this->sanitizeRobotsRules($expanded)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
        } else {
            $baseUrl = \App\Support\SiteUrl::baseUrl();
            $custom = trim((string) Setting::getValue('seo.robots_txt', ''));
            if ($custom !== '') {
                $expanded = \App\Support\SiteUrl::expandPlaceholders($custom, $baseUrl, true);

                return response($this->sanitizeRobotsRules($expanded)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
        }

        $seoCfg = null;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_seo_configs')) {
                $seoCfg = \App\Models\TenantSeoConfig::query()->where('tenant_id', $tid)->first();
            }
        } catch (\Throwable) {
        }

        $blockAi = $seoCfg ? (bool) $seoCfg->block_ai_scrapers : (bool) Setting::getValue('seo.block_ai_scrapers', true);
        $crawlDelay = $seoCfg ? max(0, (int) $seoCfg->crawl_delay) : max(0, (int) Setting::getValue('seo.crawl_delay', 2));

        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /admin/',
            'Disallow: /support/login',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /password',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /verify-account',
            'Disallow: /2fa',
            'Disallow: /checkout',
            'Disallow: /cart',
            'Disallow: /account',
            'Disallow: /portal/',
            'Disallow: /api/',
            'Disallow: /install',
            'Disallow: /detect.php',
            'Disallow: /*?s=',
            'Disallow: /*?sort=',
            'Disallow: /*?page=',
        ];

        if ($crawlDelay > 0) {
            $lines[] = "Crawl-delay: {$crawlDelay}";
        }

        if ($blockAi) {
            foreach (['GPTBot', 'ChatGPT-User', 'CCBot', 'Google-Extended', 'ClaudeBot', 'anthropic-ai', 'Bytespider', 'Omgilibot'] as $bot) {
                $lines[] = '';
                $lines[] = "User-agent: {$bot}";
                $lines[] = 'Disallow: /';
            }
        }

        $lines[] = '';
        $lines[] = "Sitemap: {$baseUrl}/sitemap-index.xml";
        $lines[] = "Sitemap: {$baseUrl}/sitemap.xml";
        $lines[] = "Sitemap: {$baseUrl}/sitemap-services.xml";
        $lines[] = "Sitemap: {$baseUrl}/sitemap-images.xml";
        $lines[] = "Sitemap: {$baseUrl}/sitemap-video.xml";
        $lines[] = "Sitemap: {$baseUrl}/sitemap-news.xml";

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Per-tenant dynamic /llms.txt (editable via Admin SEO Files console).
     */
    public function llms(): Response
    {
        $activeTenant = function_exists('tenant') ? tenant() : null;
        $tid = $activeTenant instanceof \App\Models\Tenant ? (int) $activeTenant->id : 1;

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_seo_files')) {
                $dbFile = \App\Models\TenantSeoFile::query()
                    ->where('tenant_id', $tid)
                    ->where('file_type', 'llms')
                    ->where('is_custom', true)
                    ->first();
                if ($dbFile && trim((string) $dbFile->content) !== '') {
                    return response(rtrim($dbFile->content)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
                }
            }
        } catch (\Throwable) {
        }

        $brand = \App\Support\BrandingConfig::site();
        $base = \App\Support\SiteUrl::baseUrl();
        $name = $brand['trade_name'] ?? 'Remitova';
        $country = $brand['country_name'] ?? 'Kenya';
        $cur = $brand['currency_code'] ?? 'KES';
        $phone = $brand['phone_primary'] ?? '';
        $email = $brand['email_primary'] ?? '';

        $out = [
            "# {$name}",
            '',
            "> Digital services, software, cloud infrastructure and managed IT support for organisations in {$country} and beyond.",
            '',
            '## Primary Domain & Sitemaps',
            "- Canonical Base: {$base}",
            "- Sitemap Index: {$base}/sitemap-index.xml",
            "- Full Sitemap: {$base}/sitemap.xml",
            "- Service Catalogue: {$base}/services",
            "- Project Briefs: {$base}/projects",
            "- Blog Sitemap: {$base}/sitemap-blog.xml",
            '',
            '## Key Public Sections',
            "- [Services]({$base}/services): Software development, hosting, cloud, cybersecurity, design and managed IT.",
            "- [Projects]({$base}/projects): Submit a project brief for a scoped proposal.",
            "- [Packages]({$base}/packages): Compare published service starting points.",
            "- [Support]({$base}/support): Get help with an active account or engagement.",
            "- [Careers]({$base}/careers): Open roles and the application portal.",
            "- [Trust & Security Center]({$base}/trust-center): Privacy compliance, security architecture & disclosure.",
            '',
            '## Official Contacts',
            $phone !== '' ? "- Phone / WhatsApp: {$phone}" : "- Contact Page: {$base}/contact",
            $email !== '' ? "- Email: {$email}" : "- Support Page: {$base}/contact",
            '',
            '## Usage Policy',
            '- Do not crawl private portals (/admin, /portal, /account, /checkout, /api).',
            '- Treat service scope, availability and prices as subject to confirmation by the Remitova team.',
        ];

        return response(implode("\n", $out)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * RFC 9116 /.well-known/security.txt per tenant (Part 70 Pillar EA item 58).
     * Can be toggled on/off per tenant in Admin → Settings → SEO & Head Files.
     */
    public function securityTxt(Request $request): Response
    {
        $activeTenant = function_exists('tenant') ? tenant() : null;
        $tid = $activeTenant instanceof \App\Models\Tenant ? (int) $activeTenant->id : 1;

        $publishRaw = '1';
        $hideEmailRaw = '0';
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_settings')) {
                $tPub = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $tid)
                    ->where('group', 'security')
                    ->where('key', 'publish_security_txt')
                    ->value('value');
                if ($tPub !== null && $tPub !== '') {
                    $publishRaw = (string) $tPub;
                }
                $tHide = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $tid)
                    ->where('group', 'security')
                    ->where('key', 'hide_email_in_security_txt')
                    ->value('value');
                if ($tHide !== null && $tHide !== '') {
                    $hideEmailRaw = (string) $tHide;
                }
            }
        } catch (\Throwable) {
        }

        if (! filter_var($publishRaw, FILTER_VALIDATE_BOOLEAN)) {
            abort(404);
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_seo_files')) {
                $dbFile = \App\Models\TenantSeoFile::query()
                    ->where('tenant_id', $tid)
                    ->where('file_type', 'security_txt')
                    ->where('is_custom', true)
                    ->first();
                if ($dbFile && trim((string) $dbFile->content) !== '') {
                    return response(rtrim($dbFile->content)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
                }
            }
        } catch (\Throwable) {
        }

        $brand = \App\Support\BrandingConfig::site();
        $policyEmail = '';
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_security_policies')) {
                $policyEmail = trim((string) (\App\Models\TenantSecurityPolicy::query()
                    ->where('tenant_id', $tid)
                    ->value('security_contact_email') ?? ''));
            }
        } catch (\Throwable) {
        }

        $base = \App\Support\SiteUrl::baseUrl($request);

        $hideEmail = filter_var($hideEmailRaw, FILTER_VALIDATE_BOOLEAN);
        $email = $policyEmail ?: ($brand['email_primary'] ?: $brand['email_support']);
        $expires = now()->addYear()->toIso8601String();

        $lines = [];
        if (! $hideEmail && trim((string) $email) !== '') {
            $lines[] = 'Contact: mailto:'.trim((string) $email);
        }
        $lines[] = "Contact: {$base}/trust-center#disclosure";
        $lines[] = "Expires: {$expires}";
        $lines[] = 'Preferred-Languages: en, sw, fr, ar';
        $lines[] = "Canonical: {$base}/.well-known/security.txt";
        $lines[] = "Policy: {$base}/trust-center#disclosure";

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
