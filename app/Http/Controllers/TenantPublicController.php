<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Tenant;
use App\Models\TenantLegalPage;
use App\Models\TenantPaymentGateway;
use App\Services\TenantAiBrandingService;
use App\Services\TenantManager;
use App\Support\BrandingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tenant-Isolated Public Endpoints: PWA manifest.json, brand-assets.zip,
 * OG SVG card, per-country legal pages, currency/language switchers & tenant webhooks.
 */
class TenantPublicController extends Controller
{
    public function manifest(): JsonResponse
    {
        $brand = BrandingConfig::site();
        $t = tenant();
        $shortName = mb_substr((string) $brand['trade_name'], 0, 16);

        $iconSrc = ! empty($brand['favicon_path']) ? (string) $brand['favicon_path'] : '/images/logo.png';
        $iconExt = strtolower(pathinfo((string) parse_url($iconSrc, PHP_URL_PATH), PATHINFO_EXTENSION));
        $iconMime = match ($iconExt) {
            'svg' => 'image/svg+xml',
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'ico' => 'image/x-icon',
            default => 'image/png',
        };
        $icons = $iconExt === 'svg'
            ? [
                ['src' => $iconSrc, 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                ['src' => '/images/logo.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ]
            : [
                ['src' => $iconSrc, 'sizes' => '192x192', 'type' => $iconMime],
                ['src' => $iconSrc, 'sizes' => '512x512', 'type' => $iconMime],
            ];

        $seoMeta = \App\Support\SeoMetaResolver::resolveHomeMeta(null, $t, null, $brand);

        return response()->json([
            'name' => $brand['trade_name'],
            'short_name' => $shortName,
            'description' => $seoMeta['description'] ?: ($brand['tagline'].' — Digital services and technology solutions in '.$brand['country_name']),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => $brand['primary_color'] ?: '#0b1325',
            'theme_color' => $brand['primary_color'] ?: '#0b1325',
            'lang' => $t?->default_locale ?: app()->getLocale(),
            'icons' => $icons,
        ])->header('Content-Type', 'application/manifest+json; charset=UTF-8');
    }

    public function ogImageSvg(TenantAiBrandingService $ai): Response
    {
        $t = tenant() ?? app(TenantManager::class)->primary();
        abort_if(! $t, 404);

        return response($ai->renderOgCardSvg($t), 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function brandAssetsZip(TenantAiBrandingService $ai): BinaryFileResponse
    {
        $t = tenant() ?? app(TenantManager::class)->primary();
        abort_if(! $t, 404);
        $path = $ai->buildBrandAssetsZip($t);

        return response()->download($path, $t->slug.'-brand-assets.zip');
    }

    public function legalPage(string $slug): View
    {
        $t = tenant() ?? app(TenantManager::class)->primary();
        abort_if(! $t, 404);
        $page = TenantLegalPage::query()
            ->where('tenant_id', $t->id)
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        return view('tenants.legal-page', [
            'tenant' => $t,
            'page' => $page,
            'brand' => BrandingConfig::site(),
        ]);
    }

    public function switchCurrency(Request $request, string $code): RedirectResponse
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z]/', '', $code) ?? '');
        $t = tenant();
        if ($t && $clean !== '') {
            $exists = $t->cachedCurrencies()->firstWhere('currency_code', $clean);
            $globalCurrencyExists = Currency::query()->where('code', $clean)->where('is_active', true)->exists();
            if ($exists || $globalCurrencyExists || $clean === 'USD' || $clean === strtoupper((string) $t->default_currency)) {
                $request->session()->put('remitova_currency', $clean);
                $request->session()->put('currency', $clean);
                // Keep legacy aliases during the transition for cached pages and older integrations.
                $request->session()->put('kad_currency', $clean);
            }
        }

        return back()
            ->withCookie(cookie('remitova_currency', $clean ?: 'USD', 60 * 24 * 30))
            ->withCookie(cookie('kad_currency', $clean ?: 'USD', 60 * 24 * 30));
    }

    public function switchLanguage(Request $request, string $code): RedirectResponse
    {
        $clean = strtolower(preg_replace('/[^a-zA-Z_-]/', '', $code) ?? '');
        $t = tenant();
        if ($t && $clean !== '') {
            $exists = $t->cachedLanguages()->firstWhere('language_code', $clean);
            if ($exists || in_array($clean, ['en', 'sw'], true)) {
                $request->session()->put('kad_locale', $clean);
                app()->setLocale($clean);
            }
        }

        return back()->withCookie(cookie('kad_locale', $clean ?: 'en', 60 * 24 * 30));
    }

    /**
     * Per-tenant isolated payment gateway webhook receiver:
     * POST /api/v1/tenants/{slug}/gateways/{gateway}/webhook
     */
    public function gatewayWebhook(Request $request, string $slug, string $gateway): JsonResponse
    {
        $tenant = Tenant::query()->where('slug', strtolower($slug))->first();
        if (! $tenant) {
            return response()->json(['ok' => false, 'message' => 'Unknown tenant.'], 404);
        }

        $gw = TenantPaymentGateway::query()
            ->where('tenant_id', $tenant->id)
            ->where('gateway_slug', strtolower($gateway))
            ->first();

        if (! $gw) {
            return response()->json(['ok' => false, 'message' => 'Gateway not configured for tenant.'], 404);
        }

        // Verify HMAC-SHA256 signature when a tenant webhook secret is configured
        $secret = trim((string) ($gw->webhook_secret ?? ''));
        if ($secret !== '') {
            $sig = trim((string) (
                $request->header('X-Webhook-Signature')
                ?? $request->header('X-Paystack-Signature')
                ?? $request->header('X-IntaSend-Signature')
                ?? $request->header('X-Signature')
                ?? ''
            ));
            $rawBody = (string) $request->getContent();
            $expected256 = hash_hmac('sha256', $rawBody, $secret);
            $expected512 = hash_hmac('sha512', $rawBody, $secret);
            $normalizedSig = preg_replace('/^sha(256|512)=/i', '', $sig) ?? $sig;
            $valid = $normalizedSig !== '' && (
                hash_equals($expected256, strtolower($normalizedSig))
                || hash_equals($expected512, strtolower($normalizedSig))
                || hash_equals($secret, $sig)
            );
            if (! $valid) {
                Log::warning('Rejected tenant webhook with invalid signature', [
                    'tenant' => $tenant->slug,
                    'gateway' => $gw->gateway_slug,
                    'ip' => $request->ip(),
                ]);

                return response()->json(['ok' => false, 'message' => 'Invalid webhook signature.'], 401);
            }
        }

        Log::info('Tenant payment webhook received', [
            'tenant' => $tenant->slug,
            'gateway' => $gw->gateway_slug,
            'ip' => $request->ip(),
        ]);

        app(TenantManager::class)->audit($tenant->id, 'gateway.webhook_received', 'payments', 'TenantPaymentGateway', $gw->gateway_slug, null, [
            'event' => (string) ($request->input('event') ?? $request->input('type') ?? 'callback'),
        ]);

        return response()->json([
            'ok' => true,
            'tenant' => $tenant->slug,
            'gateway' => $gw->gateway_slug,
            'received_at' => now()->toIso8601String(),
        ]);
    }
}
