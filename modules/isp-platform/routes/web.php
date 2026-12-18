<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\PageController;

Route::redirect('/', '/portal/isp')->name('home');

// Admin access is delegated to the authenticated Remitova main-site session through a one-use SSO ticket.
Route::post('/sso/consume', [\App\Http\Controllers\MainAdminSsoController::class, 'consume'])->middleware('throttle:10,1,post_sso_consume')->name('main-admin.sso.consume');

// Guest storefront: customers do not need an account. The order and receipt pages use time-limited signed links.
Route::get('/shop', [\App\Http\Controllers\ShopController::class, 'index'])->name('shop.index');
Route::get('/shop/cart', [\App\Http\Controllers\ShopController::class, 'cart'])->name('shop.cart');
Route::get('/shop/checkout', [\App\Http\Controllers\ShopController::class, 'checkout'])->name('shop.checkout');
Route::get('/shop/products/{slug}', [\App\Http\Controllers\ShopController::class, 'product'])->name('shop.product')->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
Route::get('/shop/orders/{reference}', [\App\Http\Controllers\ShopController::class, 'order'])->middleware('signed')->name('shop.order.show')->where('reference', '[A-Za-z0-9-]+');
Route::get('/shop/orders/{reference}/receipt.pdf', [\App\Http\Controllers\ShopController::class, 'receipt'])->middleware('signed')->name('shop.order.receipt')->where('reference', '[A-Za-z0-9-]+');
Route::get('/shop/payment/{provider}/return', [\App\Http\Controllers\ShopController::class, 'paymentReturn'])->whereIn('provider', ['paystack', 'paypal'])->name('shop.payment.return');
// Guest checkout order status/retry use signed links issued in the order e-mail; no customer login is created.
// Every customer or payment callback remains separate from the hotspot-only customer portal.
// Every menu tab and service has its own page (same design as the home page).
Route::get('/services', [PageController::class, 'services'])->name('services');
// Billing services: one page per service (slugs from the SiteMenu catalogue).
Route::get('/services/{slug}', [PageController::class, 'service'])->name('services.show')->whereIn('slug', array_column(\App\Support\SiteMenu::SERVICES, 'slug'));
// Internet billing packages: the list and one page per package (rows of platform_plans the admin controls).
Route::get('/packages', [PageController::class, 'packages'])->name('packages');
// Former consumer-internet pages (RemitOva sells billing packages, not internet) resolve to the nearest current page.
foreach (['home', 'business', 'hotspot'] as $legacy) {
    Route::redirect('/packages/'.$legacy, '/packages', 301);
}
Route::get('/packages/{slug}', [PageController::class, 'package'])->name('packages.show')->where('slug', '[a-z0-9-]+');
// Former consumer-internet pages (RemitOva sells billing packages, not internet) resolve to the nearest current page.
foreach (['internet-access', 'fiber-internet', 'wifi-hotspots', 'online-billing', 'business-solutions', 'network-monitoring', 'technical-support'] as $legacy) {
    Route::redirect('/services/'.$legacy, '/services', 301);
}
Route::get('/pricing', [PageController::class, 'pricing'])->name('pricing');
Route::get('/features', [PageController::class, 'features'])->name('features');
Route::get('/billing', [PageController::class, 'billing'])->name('billing');
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::get('/faq', [PageController::class, 'support'])->name('faq');
Route::get('/support', [PageController::class, 'support'])->name('support');
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'terms')->name('terms');
Route::redirect('/reseller/dashboard', '/dashboard')->name('reseller.dashboard');
// Reseller console sections (12.05): each section has its own URL and page, rendered from the same console view.
Route::get('/reseller/{section}', [\App\Http\Controllers\ResellerConsoleController::class, 'show'])
    ->whereIn('section', array_keys(\App\Http\Controllers\ResellerConsoleController::SECTIONS))->name('reseller.section');
Route::redirect('/reseller/settings', '/security')->name('reseller.settings');
Route::redirect('/reseller/profile', '/security')->name('reseller.profile');
Route::redirect('/admin/dashboard', '/admin')->name('legacy.admin.dashboard');
Route::redirect('/admin/resellers', '/admin')->name('legacy.admin.resellers');
Route::redirect('/admin/reseller-plans', '/admin')->name('legacy.admin.plans');
Route::redirect('/admin/sms', '/admin')->name('legacy.admin.sms');
Route::redirect('/admin/sms-settings', '/admin')->name('legacy.admin.sms-settings');
Route::redirect('/admin/gateways', '/admin')->name('legacy.admin.gateways');
Route::redirect('/admin/themes', '/admin')->name('legacy.admin.themes');
Route::redirect('/admin/revenue', '/admin')->name('legacy.admin.revenue');
Route::redirect('/admin/audit-log', '/admin')->name('legacy.admin.audit');
Route::redirect('/admin/fraud', '/admin')->name('legacy.admin.fraud');
Route::redirect('/admin/settings', '/admin')->name('legacy.admin.settings');
Route::redirect('/admin/users', '/admin')->name('legacy.admin.users');
Route::redirect('/login', '/login')->name('login');
Route::view('/forgot-password', 'password-reset', ['token'=>'','email'=>'']);
Route::get('/reset-password', fn(\Illuminate\Http\Request $request) => view('password-reset',['token'=>(string)$request->query('token'),'email'=>(string)$request->query('email')]));
Route::redirect('/register', '/register')->name('register');
Route::view('/verify', 'auth', ['mode'=>'verify'])->name('verify');
// Keep the historical reseller landing URL on the operations dashboard. Customer purchases live at the main Remitova /portal/isp page.
Route::view('/dashboard', 'dashboard')->name('dashboard');
// Customer portal (hotspot-only, as it started): the client dashboard opens only for a device connected to a
// reseller's Wi-Fi/hotspot. The router's captive redirect lands on /connect/{slug}, the customer pays or
// redeems a voucher there, and the portal sends the device here to view the connection. Off-network visitors
// get the "connect to your network" panel — never a public dashboard or a directory of customer networks.
Route::get('/client/dashboard', static fn (\Illuminate\Http\Request $request) => view('client-dashboard', ['clientNetwork' => $request->attributes->get('client_network')]))->middleware('client.hotspot')->name('client.dashboard');
Route::get('/client/billing', static fn (\Illuminate\Http\Request $request) => view('client-billing', ['clientNetwork' => $request->attributes->get('client_network')]))->middleware('client.hotspot')->name('client.billing');
Route::view('/admin', 'admin')->name('admin.dashboard');
Route::view('/admin/shop', 'admin-shop')->name('admin.shop');
Route::redirect('/admin/login', '/admin/remitova/isp')->name('admin.login');
Route::view('/admin/mfa', 'admin-mfa')->name('admin.mfa');
Route::view('/mfa', 'mfa')->name('mfa.challenge');
Route::view('/recover-2fa', 'recover-2fa')->name('mfa.recover');
// Where a social sign-in lands: the page exchanges the single-use ticket for a session (no token ever travels in a URL).
Route::view('/auth/social/finish', 'social-finish')->name('social.finish');
Route::view('/security', 'security')->name('security.settings');
// Public information pages (master feature set): status page, knowledge base, changelog.
Route::get('/status', [\App\Http\Controllers\PublicInfoController::class, 'status'])->name('status.page');
Route::get('/kb', [\App\Http\Controllers\PublicInfoController::class, 'kb'])->name('kb.index');
Route::get('/kb/{slug}', [\App\Http\Controllers\PublicInfoController::class, 'kbArticle'])->name('kb.article');
Route::get('/changelog', [\App\Http\Controllers\PublicInfoController::class, 'changelog'])->name('changelog');
// Public trust surface (extended feature specification AM.168-AM.170, AP.230): trust centre, privacy centre, DSR form, security.txt, investor view.
Route::get('/trust-center', [\App\Http\Controllers\PublicInfoController::class, 'trustCenter'])->name('trust.center');
Route::get('/privacy-center', [\App\Http\Controllers\PublicInfoController::class, 'privacyCenter'])->name('privacy.center');
Route::get('/privacy/request', [\App\Http\Controllers\PublicInfoController::class, 'privacyRequest'])->name('privacy.request');
Route::get('/investor/{token}', [\App\Http\Controllers\PublicInfoController::class, 'investor'])->name('investor.view')->where('token', '[A-Za-z0-9]{16,64}');
Route::get('/.well-known/security.txt', [\App\Http\Controllers\PublicInfoController::class, 'securityTxt'])->name('security.txt');
Route::get('/admin-manifest.webmanifest', [\App\Http\Controllers\PublicInfoController::class, 'adminManifest'])->name('admin.manifest');
// Back from a hosted checkout (Paystack / PayPal) for a platform invoice: confirm with the provider, then return to the reseller console.
Route::get('/platform/pay/{provider}/return', [\App\Http\Controllers\PlatformPaymentReturnController::class,'show'])->whereIn('provider', ['paystack','paypal'])->name('platform.payment.return');
Route::get('/connect/{slug}', [\App\Http\Controllers\HotspotPortalController::class,'show'])->name('captive.portal')->where('slug', '[a-z0-9-]+');
// Dynamic, branded Open Graph images for existing pages and every published CMS page / article.
Route::get('/og/default.svg', [\App\Http\Controllers\OgImageController::class,'default'])->name('og.default');
Route::get('/og/cms/{slug}.svg', [\App\Http\Controllers\OgImageController::class,'cms'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('og.cms');
// Platform logo set by the admin (falls back to the built-in RemitOva mark).
Route::get('/branding/site-logo', [\App\Http\Controllers\Api\PlatformSettingsController::class,'siteLogo'])->name('branding.site.logo');
Route::get('/branding/{file}', [\App\Http\Controllers\HotspotPortalController::class,'logo'])->where('file', '[A-Za-z0-9._-]+');
Route::get('/invoices/{invoice}/print', [\App\Http\Controllers\InvoicePrintController::class,'show'])->name('invoice.print')->middleware('signed')->whereNumber('invoice');
Route::get('/hotspot/preview/{template}', [\App\Http\Controllers\HotspotPortalController::class,'preview'])->name('hotspot.preview')->where('template', '[a-z0-9-]+');
// Add-on domains: the marker the HTTPS check looks for, and the ACME HTTP-01 answer for verified domains.
Route::get('/.well-known/netbill-probe', [\App\Http\Controllers\CustomDomainController::class,'probe'])->name('custom-domain.probe');
Route::get('/.well-known/acme-challenge/{token}', [\App\Http\Controllers\CustomDomainController::class,'acmeChallenge'])->name('custom-domain.acme')->where('token', '[A-Za-z0-9_-]{1,190}');

// Searchable, paginated public CMS content and search metadata; admin records are managed through the dashboard API.
// Unified RemitOva blog: the ISP portal newsroom lives on the main website
// (a single /blog across both portals). Legacy /isp/blog URLs 301-redirect.
Route::get('/blog', function () {
    $main = preg_replace('#/isp$#', '', rtrim((string) config('app.url'), '/'));

    return redirect()->to($main.'/blog', 301);
})->name('blog.index');
Route::get('/blog/{slug}', function (string $slug) {
    $main = preg_replace('#/isp$#', '', rtrim((string) config('app.url'), '/'));

    return redirect()->to($main.'/blog/'.$slug, 301);
})->name('blog.article')->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
Route::get('/sitemap.xml', [\App\Http\Controllers\PublicInfoController::class, 'sitemap'])->name('sitemap');
Route::get('/sitemap/core.xml', [\App\Http\Controllers\PublicInfoController::class, 'sitemapCore'])->name('sitemap.core');
Route::get('/sitemap/pages/{page}.xml', [\App\Http\Controllers\PublicInfoController::class, 'sitemapPages'])->whereNumber('page')->name('sitemap.pages');
Route::get('/sitemap/kb/{page}.xml', [\App\Http\Controllers\PublicInfoController::class, 'sitemapKnowledgeBase'])->whereNumber('page')->name('sitemap.kb');
Route::get('/sitemap/products/{page}.xml', [\App\Http\Controllers\PublicInfoController::class, 'sitemapProducts'])->whereNumber('page')->name('sitemap.products');
Route::get('/sitemap', [\App\Http\Controllers\PublicInfoController::class, 'sitemapPage'])->name('sitemap.page');
Route::get('/feed.xml', [\App\Http\Controllers\PublicInfoController::class, 'feed'])->name('feed');
Route::get('/robots.txt', [\App\Http\Controllers\PublicInfoController::class, 'robots'])->name('robots');
Route::get('/email/unsubscribe/{token}', [\App\Http\Controllers\EmailUnsubscribeController::class, 'show'])->middleware('signed:relative')->name('email.unsubscribe.show')->where('token', '[A-Za-z0-9_-]{40,4096}');
Route::post('/email/unsubscribe/{token}', [\App\Http\Controllers\EmailUnsubscribeController::class, 'store'])->middleware('signed:relative')->name('email.unsubscribe.store')->where('token', '[A-Za-z0-9_-]{40,4096}');

// Keep this one-segment CMS route last so it cannot shadow any fixed or nested application URL.
Route::get('/{slug}', [\App\Http\Controllers\PublicInfoController::class, 'sitePage'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('site-pages.show');
