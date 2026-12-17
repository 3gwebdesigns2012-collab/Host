<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$retireLegacyRequest = static function (Request $request, string $destination) {
    if (in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) {
        return redirect($destination, 302);
    }

    abort(410, 'This retired marketplace workflow is no longer available. Use the Remitova services workspace instead.');
};

/*
|--------------------------------------------------------------------------
| Retired marketplace routes
|--------------------------------------------------------------------------
|
| Register this file after the application routes so former marketplace URLs
| cannot reopen old controllers. Keep historical admin data intact while
| directing public and customer traffic to the Remitova services workspace.
*/
$legacyPublicDestinations = [
    'cars' => '/services',
    'car' => '/services',
    'dealers' => '/services',
    'dealer' => '/portal',
    'sell' => '/services',
    'sell-your-car' => '/services',
    'trade-in' => '/services',
    'valuation' => '/services',
    'financing' => '/services',
    'finance' => '/services',
    'insurance' => '/services',
    'escrow' => '/services',
    'live-auctions' => '/services',
    'rentals' => '/services',
    'import' => '/services',
    'parts' => '/services',
    'mechanics' => '/professionals',
    'vehicle-history' => '/services',
    'ntsa' => '/services',
    'shipping' => '/services',
    'customs' => '/services',
    'salvage' => '/services',
    'faq' => '/knowledgebase',
    'safety-tips' => '/knowledgebase',
    'advertise' => '/services',
    'pricing' => '/packages',
    'about-us' => '/about',
    'calculator' => '/services',
    'world-first' => '/services',
    'import-duty-calculator' => '/services',
    'shipping-calculator' => '/services',
    'insurance-quotes' => '/services',
    'insurance-partner-agreement' => '/services',
    'store' => '/services',
    'professional' => '/portal',
    'multi-lender-financing' => '/services',
    'spare-parts' => '/services',
    'auctions' => '/services',
    'salvages' => '/services',
    'request' => '/projects',
    'booking' => '/projects',
];

foreach ($legacyPublicDestinations as $legacyPrefix => $destination) {
    Route::any('/'.$legacyPrefix.'/{legacyPath?}', static fn (Request $request) => $retireLegacyRequest($request, $destination))
        ->where('legacyPath', '.*');
}

// Preserve account security/profile/privacy routes, but retire marketplace-only pages.
$legacyAccountDestinations = [
    'dashboard' => '/portal',
    'wishlist' => '/services',
    'saved-searches' => '/services',
    'inquiries' => '/portal/support',
    'reviews' => '/services',
    'compare-history' => '/services',
    'viewing-history' => '/services',
    'messages' => '/portal/support',
    'orders' => '/portal/orders',
    'subscription' => '/portal/packages',
    'invoices' => '/portal/invoices',
    'budget' => '/portal/billing',
    'escrow' => '/portal/projects',
    'get-an-agent' => '/portal/projects',
];

foreach ($legacyAccountDestinations as $legacyPath => $destination) {
    Route::any('/account/'.$legacyPath.'/{resource?}', static fn (Request $request) => $retireLegacyRequest($request, $destination))
        ->where('resource', '.*');
}

Route::any('/buyer/dashboard', static fn (Request $request) => $retireLegacyRequest($request, '/portal'));
Route::any('/wishlist/{legacyPath?}', static fn (Request $request) => $retireLegacyRequest($request, '/portal/services'))->where('legacyPath', '.*');
Route::any('/saved-searches/{legacyPath?}', static fn (Request $request) => $retireLegacyRequest($request, '/portal/projects'))->where('legacyPath', '.*');

// Do not let a legacy escrow action fall through to an unrelated method-specific admin route.
Route::any('/admin/escrow/{legacyPath?}', static function () {
    abort(410, 'Legacy marketplace escrow is retired. Use the Remitova project and billing workspace.');
})->where('legacyPath', '.*');
