<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Retire legacy marketplace paths while allowing adapted Remitova service routes to run normally. */
class RemitovaLegacyRouteRedirectMiddleware
{
    private const PUBLIC_PREFIXES = [
        'cars','car','vehicles','vehicle','sell','dealers','dealer','import','imports','auctions','auction',
        'rentals','rental','parts','mechanics','insurance','finance','financing','escrow','salvages','salvage',
        'wishlist','wishlists','saved-searches','compare','compare-history','listings','marketplace','motorcycles','tuktuks',
        'trade-in','trade-in-calculator','sell-your-car','vehicle-imports','vehicle-history','embed','inspection','inspections','safety-tips','ntsa','ntsa-transfer-guide',
        'diaspora-buyers','duty-exemption','import-duty-calculator','shipping-calculator','calculator','partner-agreements','store',
        'faq','world-first','valuation',
        'ntsa-roadmap','vehicle-logbook','listing-engine','partner-api','request','my-bookings','booking','bookings','bids','contract','accompaniment','buyers',
        'supplier-agreement','clearing-agreement','insurance-partner-agreement','financing-partner-agreement',
        'messages','inquiries','inventory','categories','customs','delivery','shipping','sourcing','sources','stages',
        'live-auctions','multi-lender-financing','insurance-quotes','feeds','alerts','offers','exit-discount','compare','qr','discover',
    ];

    private const ADMIN_PREFIXES = [
        'listings','dealers','dealer','cars','vehicles','auctions','auction','imports','import','parts',
        'mechanics','professionals','insurance','financing','finance','bi-finance','salvages','sellers','buyers','inspections',
        'accompaniment','escrow','shipping','customs','ntsa','rentals','rental','trade-in','marketplace-ops',
        'partner-api','partners','packages','listing-engine','bi-finance','makes','models','features',
        'counties','towns','payouts','ntsa-roadmap','calculator','qr','feeds','offers','exit-discount',
        'compare','alerts','sourcing','delivery','contracts','revenue','reviews','seo','fraud',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        $segments = explode('/', strtolower($path));
        if (($segments[0] ?? '') === 'api') {
            $apiVersion = $segments[1] ?? '';
            $apiResource = $segments[2] ?? '';
            $legacyApiResources = ['search','listings','vehicles','vehicle','makes','models','features','categories','counties','dealers','finance','insurance','insurance-quotes','offers','alerts','import','parts','mechanics','auctions','settings','wishlists','saved-searches','reviews','messages','track','dealer','blockchain','rentals','leads','ai'];
            $legacyPartnerApi = $apiVersion === 'partner';
            if (($apiVersion === 'v1' && in_array($apiResource, $legacyApiResources, true))
                || in_array($apiVersion, $legacyApiResources, true)
                || $legacyPartnerApi) {
                return response()->json(['message' => 'This legacy marketplace API has been retired. Use the Remitova service API.', 'api' => '/api/v1/remitova'], 410);
            }
            return $next($request);
        }
        if ($request->isMethod('POST') && in_array($path, ['ai/waitlist', 'ai/generate-description', 'ai/estimate-price'], true)) {
            return response()->json(['message' => 'This legacy marketplace feature is retired. Use the Remitova digital-services assistant at /ai or submit a project brief.'], 410);
        }
        if (preg_match('/^sitemap-(?:cars|listings|dealers)(?:-\\d+)?\\.xml$/', $path)) {
            return redirect('/sitemap.xml', 301);
        }
        if ($path === 'feed.xml') {
            return redirect('/blog/feed.xml', 301);
        }
        $first = $segments[0] ?? '';
        $second = $segments[1] ?? '';
        $legacy = in_array($first, self::PUBLIC_PREFIXES, true)
            || ($first === 'track' && $second !== 'welcome');
        $customerLegacyPortal = $first === 'buyer'
            || ($first === 'account' && in_array($second, ['dashboard','wishlist','saved-searches','messages','inquiries','reviews','compare-history','viewing-history','orders','subscription','invoices','budget','get-an-agent','escrow','referrals'], true))
            || ($first === 'dealer' && in_array($second, ['dashboard','profile','inventory','listings','leads','messages','reviews','team','subscription','invoices','payouts','reports','branding','settings','onboarding','verify','domain','etims'], true));
        $legacyLegalAgreement = $first === 'legal' && in_array($second, ['partner-agreements','supplier-agreement','clearing-agreement','insurance-partner-agreement','financing-partner-agreement'], true);
        $legacyDocumentVerification = $first === 'document-verification' || ($first === 'document' && $second === 'verification');
        $adminLanding = $first === 'admin' && in_array($second, ['', 'dashboard'], true);
        $adminSection = $segments[1] ?? '';
        // Preserve the current Remitova dashboard SEO quick editor while legacy GET /admin/seo redirects.
        if ($first === 'admin' && $adminSection === 'seo' && $path === 'admin/seo' && $request->isMethod('POST')) {
            return $next($request);
        }
        $adminLegacy = $first === 'admin' && (
            in_array($adminSection, self::ADMIN_PREFIXES, true)
            || ($adminSection === 'ultimate' && in_array($segments[2] ?? '', ['listing-engine', 'search-discovery', 'blockchain'], true))
            || ($adminSection === 'settings' && in_array($segments[2] ?? '', ['addons', 'fees', 'packages', 'subscriptions', 'auctions', 'escrow', 'import', 'listing-access', 'parts', 'verification'], true))
        );
        if (! $legacy && ! $adminLegacy && ! $adminLanding && ! $customerLegacyPortal && ! $legacyLegalAgreement && ! $legacyDocumentVerification) return $next($request);

        if (! in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) {
            abort(410, 'This legacy marketplace workflow has been retired and no longer accepts submissions.');
        }
        if ($adminLanding) return redirect('/admin/remitova');
        if ($adminLegacy) {
            if ($adminSection === 'fraud') {
                return redirect('/admin/fraud-ops')->with('info', 'Remitova service-safety reviews are managed in Fraud Operations.');
            }
            if ($adminSection === 'payouts') {
                return redirect('/admin/affiliates')->with('info', 'Referral partner commissions and payouts are managed in the partner operations workspace.');
            }
            if ($adminSection === 'seo') {
                return redirect('/admin/settings/seo')->with('info', 'SEO, sitemap and robots settings are managed in the Remitova platform settings.');
            }
            if ($adminSection === 'professionals' && in_array($segments[2] ?? '', ['packages', 'subscriptions'], true)) {
                return redirect('/admin/remitova/catalog')->with('info', 'Manage Remitova service packages in the catalog.');
            }
            if (in_array($adminSection, ['professionals', 'partners'], true)) {
                return redirect('/admin/remitova/operations')->with('info', 'Manage Remitova service delivery and project work in operations.');
            }
            if (($adminSection === 'ultimate' && ($segments[2] ?? '') === 'listing-engine') || $adminSection === 'packages' || ($adminSection === 'settings' && in_array($segments[2] ?? '', ['addons', 'packages'], true))) {
                return redirect('/admin/remitova/catalog')->with('info', 'Manage digital service packages and domain products in the Remitova catalog.');
            }
            if ($adminSection === 'settings' && in_array($segments[2] ?? '', ['verification', 'professionals'], true)) {
                return redirect('/admin/remitova/operations')->with('info', 'Legacy vendor verification settings are retired; manage Remitova delivery workflows in operations.');
            }
            return redirect('/admin/remitova/operations')->with('info', 'Legacy marketplace administration has been replaced by Remitova operations.');
        }
        if ($customerLegacyPortal) {
            $customerDestination = $first === 'account' ? match ($second) {
                'wishlist' => '/portal/services',
                'saved-searches' => '/portal/projects',
                'messages', 'inquiries' => '/portal/support',
                'orders' => '/portal/orders',
                'subscription', 'invoices' => '/portal/billing',
                default => '/portal',
            } : '/portal';

            return redirect($customerDestination)->with('info', 'Your client workspace is now available in the Remitova portal.');
        }
        $replacement = match (true) {
            $legacyLegalAgreement => '/legal/terms',
            $legacyDocumentVerification => '/profile',
            $first === 'faq' => '/knowledgebase',
            in_array($first, ['request','booking','bookings','my-bookings'], true) => '/projects',
            in_array($first, ['messages','inquiries','reviews','compare-history'], true) => '/support',
            in_array($first, ['how-it-works','why-choose-us','testimonials','press','partners'], true) => '/about',
            in_array($first, ['mechanics','mechanic'], true) => '/professionals/type/managed-it-support',
            in_array($first, ['inspection','inspections'], true) => '/professionals/type/quality-assurance',
            $first === 'insurance' => '/professionals/type/cybersecurity',
            $first === 'parts' => '/services',
            $first === 'safety-tips' => '/security',
            $first === 'pricing' => '/packages',
            default => '/services',
        };
        return redirect($replacement)->with('info', 'This marketplace page has been replaced by Remitova digital services.');
    }
}
