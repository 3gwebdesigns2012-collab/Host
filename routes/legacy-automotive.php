<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Legacy marketplace workflows are retired. Keep old URLs useful for bookmarks
 * and search engines by sending safe reads to the live Remitova service catalogue; never let
 * an old form submission create or change a retired marketplace record.
 */
$retireLegacyAutomotive = static function (Request $request, string $destination = '/services') {
    if (in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) {
        return redirect($destination, 302);
    }

    abort(410, 'This legacy marketplace workflow has been retired. Explore Remitova digital services instead.');
};

$legacyDestinations = [
    '/cars/{legacyPath?}' => '/services',
    '/dealers/{legacyPath?}' => '/services',
    '/dealer/{legacyPath?}' => '/portal',
    '/buyer/{legacyPath?}' => '/portal',
    '/wishlist/{legacyPath?}' => '/portal/services',
    '/saved-searches/{legacyPath?}' => '/portal/projects',
    '/sell-your-car/{legacyPath?}' => '/services',
    '/sell' => '/services',
    '/finance/{legacyPath?}' => '/services',
    '/financing/{legacyPath?}' => '/services',
    '/insurance/{legacyPath?}' => '/professionals/type/cybersecurity',
    '/trade-in/{legacyPath?}' => '/services',
    '/import/{legacyPath?}' => '/services',
    '/auctions/{legacyPath?}' => '/services',
    '/live-auctions/{legacyPath?}' => '/services',
    '/rentals/{legacyPath?}' => '/services',
    '/multi-lender-financing/{legacyPath?}' => '/services',
    '/spare-parts/{legacyPath?}' => '/services',
    '/parts/{legacyPath?}' => '/services',
    '/escrow/{legacyPath?}' => '/services',
    '/account/escrow/{legacyPath?}' => '/projects',
    '/calculator/import-duty' => '/services',
    '/vehicle-logbook' => '/services',
    '/mechanics/{legacyPath?}' => '/professionals/type/managed-it-support',
    '/inspection/{legacyPath?}' => '/professionals/type/quality-assurance',
    '/inspections/{legacyPath?}' => '/professionals/type/quality-assurance',
    '/world-first/{legacyPath?}' => '/services',
    '/request/{legacyPath?}' => '/services',
    '/booking/{legacyPath?}' => '/services',
    '/salvages/{legacyPath?}' => '/services',
    '/salvage/{legacyPath?}' => '/services',
    '/store/{legacyPath?}' => '/services',
];

foreach ($legacyDestinations as $legacyPath => $destination) {
    $route = Route::any($legacyPath, static fn (Request $request) => $retireLegacyAutomotive($request, $destination));
    if (str_contains($legacyPath, '{legacyPath?}')) {
        $route->where('legacyPath', '.*');
    }
}

foreach (['/faq/buying', '/faq/selling', '/faq/financing'] as $legacyFaq) {
    Route::any($legacyFaq, static fn (Request $request) => $retireLegacyAutomotive($request, '/knowledgebase'));
}

// Retire vehicle/dealer listing feeds while keeping the service catalogue sitemap live.
Route::get('/sitemap-cars.xml', static fn () => redirect('/sitemap-services.xml', 302));
Route::get('/sitemap-cars-{page}.xml', static fn () => redirect('/sitemap-services.xml', 302))->whereNumber('page');
Route::get('/sitemap-listings.xml', static fn () => redirect('/sitemap-services.xml', 302));
Route::get('/sitemap-listings-{page}.xml', static fn () => redirect('/sitemap-services.xml', 302))->whereNumber('page');
Route::get('/sitemap-dealers.xml', static fn () => redirect('/sitemap-services.xml', 302));
Route::get('/sitemap-dealers-{page}.xml', static fn () => redirect('/sitemap-services.xml', 302))->whereNumber('page');
Route::get('/feed.xml', static fn () => redirect('/blog/feed.xml', 302));

