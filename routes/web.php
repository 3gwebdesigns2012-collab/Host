<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use App\Http\Controllers\AboutController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountSecurityNotificationController;
use App\Http\Controllers\Admin\AdvertisingAdminController as AdminAdvertisingController;
use App\Http\Controllers\Admin\AiSecuritySettingsController as AdminAiSecurityController;
use App\Http\Controllers\Admin\BiFinanceEtimsController as AdminBiFinanceController;
use App\Http\Controllers\Admin\BrandAndCommunicationsController as AdminBrandCommsController;
use App\Http\Controllers\Admin\CmsPageController as AdminCmsPageController;
use App\Http\Controllers\Admin\EmailBrandingController as AdminEmailBrandingController;
use App\Http\Controllers\Admin\GrowthSettingsAdminController as AdminGrowthSettingsController;
use App\Http\Controllers\Admin\OperationsController as AdminOpsController;
use App\Http\Controllers\Admin\OperationsEcosystemController as AdminEcosystemController;
use App\Http\Controllers\Admin\AdminCareerController;
use App\Http\Controllers\Admin\AdminProfileMenuCronController;
use App\Http\Controllers\Admin\AdminSalesAgentController;
use App\Http\Controllers\Admin\AdminTenantController;
use App\Http\Controllers\Admin\AdminUserCreationController;
use App\Http\Controllers\SalesAgentPortalController;
use App\Http\Controllers\TenantPublicController;
use App\Http\Controllers\Admin\Part7UltimateAdminController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\SmsController as AdminSmsController;
use App\Http\Controllers\Admin\SocialAutopostController as AdminSocialAutopostController;
use App\Http\Controllers\Admin\UserManagementController as AdminUserController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\Admin\AdminPart10Controller;
use App\Http\Controllers\CareerController;
use App\Http\Controllers\Part10CareerController;
use App\Http\Controllers\SalesAgentWalletController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ConversionController;
use App\Http\Controllers\DocumentVerifyController;
use App\Http\Controllers\EditorUploadController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PlatformUtilityController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PressController;
use App\Http\Controllers\ProfessionalPortalController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\TestimonialController;
use App\Http\Controllers\UnifiedCheckoutController;
use App\Http\Controllers\UserTrustAffiliateController;
use App\Http\Controllers\Admin\AdminPart11FortressController;
use App\Http\Controllers\Admin\AdminSystemToolsController;
use App\Http\Controllers\SalesAgentVideoStudioController;
use App\Http\Controllers\TrustAndRumController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Hostinger First-Time Web Installer (auto-locked after install; never re-prompts)
|--------------------------------------------------------------------------
*/
Route::prefix('install')->name('installer.')->group(function () {
    Route::get('/', [InstallerController::class, 'index'])->name('index');
    Route::post('/test-db', [InstallerController::class, 'testDatabase'])->name('test-db');
    Route::post('/test-smtp', [InstallerController::class, 'testSmtp'])->name('test-smtp');
    Route::post('/run', [InstallerController::class, 'run'])->name('run');
});

// WHMCS-style action API (identifier + secret, server-to-server). See
// app/Http/Controllers/RemitovaActionApiController.php for supported commands.
Route::match(['get', 'post'], '/api.php', [\App\Http\Controllers\RemitovaActionApiController::class, 'handle'])
    ->name('remitova.action.api');

// Dedicated public Remitova domain catalog route, before the legacy and section catch-alls.
Route::get('/domains', [\App\Http\Controllers\PortalController::class, 'domains'])
    ->name('remitova.domains.index');

/*
|--------------------------------------------------------------------------
| SEO Sitemaps, RSS Feeds, Robots.txt, Short Links & PWA Offline
|--------------------------------------------------------------------------
*/
// Every sitemap page carries at most SitemapController::MAX_URLS_PER_PAGE (50) <loc> entries.
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemap-index.xml', [SitemapController::class, 'sitemapIndex'])->name('sitemap.index');
Route::get('/sitemap-index-{page}.xml', [SitemapController::class, 'nestedIndex'])->whereNumber('page')->name('sitemap.index.page');
Route::get('/sitemap-pages-{page}.xml', [SitemapController::class, 'pages'])->whereNumber('page')->name('sitemap.pages');
Route::get('/sitemap-services.xml', [SitemapController::class, 'services'])->defaults('page', 1)->name('sitemap.services');
Route::get('/sitemap-services-{page}.xml', [SitemapController::class, 'services'])->whereNumber('page')->name('sitemap.services.page');
Route::get('/sitemap-cms-{page}.xml', [SitemapController::class, 'cmsPages'])->whereNumber('page')->name('sitemap.cms.page');
Route::get('/sitemap-blog.xml', [SitemapController::class, 'blog'])->name('sitemap.blog');
Route::get('/sitemap-blog-{page}.xml', [SitemapController::class, 'blogPage'])->whereNumber('page')->name('sitemap.blog.page');
Route::get('/og/blog/{slug}.jpg', [\App\Http\Controllers\OgImageController::class, 'blog'])->where('slug', '[A-Za-z0-9\-_]+')->name('og.blog');
Route::get('/og/page/{key}.jpg', [\App\Http\Controllers\OgImageController::class, 'page'])->where('key', '[A-Za-z0-9\.\-_]+')->name('og.page');
Route::get('/sitemap-images.xml', [SitemapController::class, 'images'])->name('sitemap.images');
Route::get('/sitemap-images-{page}.xml', [SitemapController::class, 'images'])->whereNumber('page')->name('sitemap.images.page');
Route::get('/sitemap-image.xml', [SitemapController::class, 'images'])->name('sitemap.image');
Route::get('/sitemap-video.xml', [SitemapController::class, 'videos'])->name('sitemap.video');
Route::get('/sitemap-news.xml', [SitemapController::class, 'news'])->name('sitemap.news');
Route::get('/blog/feed.xml', [SitemapController::class, 'rssBlog'])->name('rss.blog');
Route::get('/blog/feed.json', [SitemapController::class, 'jsonBlog'])->name('rss.blog.json');
Route::get('/services/feed.xml', [SitemapController::class, 'rssServices'])->name('rss.services');
Route::get('/robots.txt', [DocumentVerifyController::class, 'robots'])->name('robots');
Route::get('/llms.txt', [DocumentVerifyController::class, 'llms'])->name('llms');
Route::get('/.well-known/security.txt', [DocumentVerifyController::class, 'securityTxt'])->name('security.txt');
Route::get('/trust-center', [TrustAndRumController::class, 'trustCenter'])->name('trust.center');
Route::get('/v/share/{token}', [SalesAgentVideoStudioController::class, 'publicShareRedirect'])->where('token', '[A-Za-z0-9\-_]{6,48}')->name('video.share.redirect');
Route::get('/manifest.json', [TenantPublicController::class, 'manifest'])->name('tenant.manifest');
Route::get('/tenant-og.svg', [TenantPublicController::class, 'ogImageSvg'])->name('tenant.og');
Route::get('/brand-assets.zip', [TenantPublicController::class, 'brandAssetsZip'])->name('tenant.brand-zip');
Route::get('/legal/{slug}', [TenantPublicController::class, 'legalPage'])
    ->whereIn('slug', ['terms', 'privacy', 'cookies', 'disclaimer', 'refund', 'aml'])
    ->name('tenant.legal');
Route::get('/switch-currency/{code}', [TenantPublicController::class, 'switchCurrency'])->name('tenant.switch-currency');
Route::get('/switch-language/{code}', [TenantPublicController::class, 'switchLanguage'])->name('tenant.switch-language');
Route::post('/api/v1/tenants/{slug}/gateways/{gateway}/webhook', [TenantPublicController::class, 'gatewayWebhook'])->name('tenant.gateway.webhook');
Route::get('/offline', [LegalController::class, 'offline'])->name('offline');

/*
|--------------------------------------------------------------------------
| 1.1 Public & Marketing Pages (Strict Standalone Routes — No Consolidation)
|--------------------------------------------------------------------------
*/
Route::get('/', [\App\Http\Controllers\PortalController::class, 'home'])->name('home');

// Register before legacy route declarations so retired automotive URLs cannot reach old handlers.
require __DIR__.'/legacy-automotive.php';

// Retire public automotive workflows while keeping historical admin data intact.

// About hierarchy
Route::get('/about', [\App\Http\Controllers\PortalController::class, 'show'])->defaults('section', 'about')->name('about');
Route::get('/about/story', [AboutController::class, 'story'])->name('about.story');
Route::get('/about/team', [AboutController::class, 'team'])->name('about.team');
Route::get('/about/mission', [AboutController::class, 'mission'])->name('about.mission');
Route::permanentRedirect('/about-us', '/about');
Route::permanentRedirect('/about-us/our-story', '/about/story');
Route::permanentRedirect('/about-us/team', '/about/team');
Route::permanentRedirect('/about-us/mission-vision', '/about/mission');

// CMS-backed standalone public pages
Route::get('/how-it-works', [LegalController::class, 'showCmsPage'])->defaults('slug', 'how-it-works')->name('how-it-works');
Route::get('/why-choose-us', [LegalController::class, 'showCmsPage'])->defaults('slug', 'why-choose-us')->name('why-choose-us');
Route::get('/safety-tips', [LegalController::class, 'showCmsPage'])->defaults('slug', 'safety-tips')->name('safety-tips');
Route::get('/refund-policy', [LegalController::class, 'showCmsPage'])->defaults('slug', 'refund-policy')->name('refund');
Route::get('/disclaimer', [LegalController::class, 'showCmsPage'])->defaults('slug', 'disclaimer')->name('disclaimer');
Route::redirect('/advertise', '/services', 301)->name('advertise');
Route::redirect('/pricing', '/packages', 301)->name('pricing');

// Contact hierarchy
Route::get('/contact', [\App\Http\Controllers\PortalController::class, 'show'])->defaults('section', 'contact')->name('contact');
Route::post('/contact', [ContactController::class, 'submit'])->name('contact.submit');
Route::get('/contact/sales', [ContactController::class, 'sales'])->name('contact.sales');
Route::get('/contact/support', [ContactController::class, 'support'])->name('contact.support');
Route::get('/contact/offices', [ContactController::class, 'offices'])->name('contact.offices');
Route::permanentRedirect('/contact-us', '/contact');
Route::permanentRedirect('/contact-us/sales', '/contact/sales');
Route::permanentRedirect('/contact-us/support', '/contact/support');
Route::permanentRedirect('/contact-us/offices', '/contact/offices');

// FAQ hierarchy
Route::redirect('/faq', '/knowledgebase', 301)->name('faq');

// Careers & Recruitment (public free-application wizard, hiring policy/FAQ, historical receipts and offer e-sign)
Route::get('/careers', [CareerController::class, 'index'])->name('careers');
Route::get('/careers/track', [CareerController::class, 'track'])->name('careers.track');
Route::get('/careers/fee-policy', [Part10CareerController::class, 'feePolicy'])->name('careers.fee-policy');
Route::get('/careers/fee-faq', [Part10CareerController::class, 'feeFaq'])->name('careers.fee-faq');
Route::get('/careers/applications/{code}/receipt', [Part10CareerController::class, 'feeReceipt'])->name('careers.receipt');
Route::post('/careers/applications/{code}/withdraw', [Part10CareerController::class, 'withdraw'])->name('careers.withdraw');
Route::get('/careers/applications/{code}/offer', [Part10CareerController::class, 'viewOffer'])->name('careers.offer.view');
Route::post('/careers/applications/{code}/offer/sign', [Part10CareerController::class, 'signOffer'])->name('careers.offer.sign');
Route::post('/careers/alerts', [CareerController::class, 'subscribeAlert'])->name('careers.alerts');
Route::get('/careers/feed.xml', [CareerController::class, 'rssFeed'])->name('careers.feed');
// Preserve pre-transformation career links after the seeded role slugs were modernized.
Route::redirect('/careers/regional-dealer-partnerships-nairobi', '/careers/regional-technology-partnerships-nairobi', 301);
Route::redirect('/careers/mombasa-port-importer-sales-agent', '/careers/coastal-cloud-hosting-account-executive', 301);
Route::redirect('/careers/certified-mobile-vehicle-inspector', '/careers/software-quality-assurance-analyst', 301);
Route::redirect('/careers/automotive-finance-insurance-coordinator', '/careers/technology-partnerships-coordinator', 301);

Route::get('/careers/{slug}/apply', [Part10CareerController::class, 'showWizard'])->name('careers.apply.wizard');
Route::post('/careers/{slug}/apply/parse-resume', [Part10CareerController::class, 'parseResumePreview'])->name('careers.apply.parse-resume');
Route::post('/careers/{slug}/apply/draft', [Part10CareerController::class, 'saveDraft'])->name('careers.apply.draft');
Route::post('/careers/{slug}/apply', [Part10CareerController::class, 'submit'])->name('careers.apply');
Route::get('/careers/{slug}', [CareerController::class, 'show'])->name('careers.show');

// Public Sales Agent Wallet Terms & FAQ + convenience redirects
Route::get('/sales-agent/wallet-terms', [Part10CareerController::class, 'walletTerms'])->name('wallet.terms');
Route::get('/sales-agent/wallet-faq', [Part10CareerController::class, 'walletFaq'])->name('wallet.faq');
Route::redirect('/sales-agent/verify', '/portal/sales-agent/verify', 302);
Route::redirect('/sales-agent/wallet', '/portal/sales-agent/wallet', 302);

// Pure-PHP SVG CAPTCHA refresh endpoint (all public/auth forms)
Route::get('/captcha/refresh/{formKey}', [AuthController::class, 'refreshCaptchaImage'])
    ->where('formKey', '[a-z0-9_]+')
    ->name('captcha.refresh');

// Welcome Email Open-Tracking 1x1 Transparent GIF Pixel
Route::get('/track/welcome/{token}.gif', [AdminUserCreationController::class, 'openPixel'])
    ->where('token', '[A-Za-z0-9_-]+')
    ->name('welcome.pixel');

// Forced First-Login OTP Verification & Password Change
Route::middleware('auth')->group(function () {
    Route::get('/account/first-login-otp', [AuthController::class, 'showFirstLoginOtp'])->name('account.first-login-otp');
    Route::post('/account/first-login-otp', [AuthController::class, 'verifyFirstLoginOtp'])->middleware('throttle:12,1')->name('account.first-login-otp.verify');
    Route::post('/account/first-login-otp/resend', [AuthController::class, 'resendFirstLoginOtp'])->middleware('throttle:6,1')->name('account.first-login-otp.resend');
    Route::get('/account/force-password', [AuthController::class, 'showForcePasswordChange'])->name('account.force-password');
    Route::post('/account/force-password', [AuthController::class, 'updateForcePasswordChange'])->name('account.force-password.update');
});

// Private Sales Agents Portal (STRICTLY PRIVATE — NO public directory or profile!)
Route::prefix('portal/sales-agent')->name('sales-agent.')->middleware(['auth', 'not_banned'])->group(function () {
    Route::get('/', [SalesAgentPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('/verify', [SalesAgentWalletController::class, 'showVerifyWizard'])->name('verify');
    Route::post('/verify', [SalesAgentWalletController::class, 'submitVerifyWizard'])->name('verify.submit');
    Route::get('/wallet', [SalesAgentWalletController::class, 'wallet'])->name('wallet');
    Route::get('/wallet/withdraw', [SalesAgentWalletController::class, 'redirectToWallet'])->name('wallet.withdraw.get');
    Route::post('/wallet/withdraw', [SalesAgentWalletController::class, 'requestWithdrawal'])->name('wallet.withdraw');
    Route::post('/wallet/payouts/{payout}/sync', [SalesAgentWalletController::class, 'syncPayoutStatus'])->whereNumber('payout')->name('wallet.payout-sync');
    Route::post('/wallet/topup', [SalesAgentWalletController::class, 'topUp'])->name('wallet.topup');
    Route::post('/wallet/spend', [SalesAgentWalletController::class, 'spend'])->name('wallet.spend');
    Route::get('/wallet/statement', [SalesAgentWalletController::class, 'statement'])->name('wallet.statement');
    Route::get('/wallet/export.csv', [SalesAgentWalletController::class, 'exportCsv'])->name('wallet.export');
    Route::get('/onboarding', [SalesAgentPortalController::class, 'onboarding'])->name('onboarding');
    Route::post('/onboarding', [SalesAgentPortalController::class, 'saveOnboarding'])->name('onboarding.save');
    Route::get('/referrals', [SalesAgentPortalController::class, 'referrals'])->name('referrals');
    Route::post('/referrals/{referral}/note', [SalesAgentPortalController::class, 'updateReferralNote'])->whereNumber('referral')->name('referrals.note');
    Route::get('/earnings', [SalesAgentPortalController::class, 'earnings'])->name('earnings');
    Route::get('/payouts', [SalesAgentPortalController::class, 'payouts'])->name('payouts');
    Route::get('/payouts/{payout}/receipt', [SalesAgentPortalController::class, 'payoutReceipt'])->whereNumber('payout')->name('payouts.receipt');
    Route::get('/banners', [SalesAgentPortalController::class, 'banners'])->name('banners');
    Route::get('/banners/{template}/svg', [SalesAgentPortalController::class, 'bannerSvg'])->whereNumber('template')->name('banners.svg');
    Route::get('/banners/{template}/png', [SalesAgentPortalController::class, 'bannerPng'])->whereNumber('template')->name('banners.png');
    Route::post('/banners/{template}/png', [SalesAgentPortalController::class, 'downloadRenderedBanner'])->whereNumber('template')->name('banners.png.download');
    Route::get('/messages', [SalesAgentPortalController::class, 'messages'])->name('messages');
    Route::post('/messages', [SalesAgentPortalController::class, 'sendMessage'])->name('messages.send');
});
Route::get('/press', [PressController::class, 'index'])->name('press');
Route::get('/testimonials', [TestimonialController::class, 'index'])->name('testimonials');
Route::get('/partners', [PartnerController::class, 'index'])->name('partners');

// Legal & Custom CMS Pages
Route::get('/sitemap', [LegalController::class, 'sitemap'])->name('sitemap.html');
Route::get('/privacy-policy', [LegalController::class, 'privacy'])->name('privacy');
Route::get('/terms-of-service', [LegalController::class, 'terms'])->name('terms');
Route::get('/cookie-policy', [LegalController::class, 'cookies'])->name('cookies');
Route::get('/page/{slug}', [LegalController::class, 'showCmsPage'])->name('cms.page');

// Blog / Editorial Standalone Pages
Route::get('/blog', [BlogController::class, 'index'])->name('blog');
Route::get('/blog/category/{slug}', [BlogController::class, 'category'])->name('blog.category');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

// Shared Remitova public utility endpoints.
Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])->name('newsletter.subscribe');
Route::post('/currency', [HomeController::class, 'setCurrency'])->name('currency.set');
Route::post('/ai/chat', [AiController::class, 'chat'])->middleware('throttle:30,1')->name('ai.chat');
Route::post('/api/v1/rum', [TrustAndRumController::class, 'collectRum'])->middleware('throttle:120,1')->name('api.rum.collect');
Route::get('/t/email-open/{token}.gif', [PlatformUtilityController::class, 'emailOpenPixel'])->name('email.track.open');
Route::get('/data-security-compliance', [PlatformUtilityController::class, 'dataSecurityCompliance'])->name('legal.data-security');
Route::post('/api/v1/push/subscribe', [PlatformUtilityController::class, 'subscribePush'])->middleware('throttle:30,1')->name('api.push.subscribe');
Route::post('/api/v1/drafts/save', [PlatformUtilityController::class, 'saveDraft'])->middleware('throttle:60,1')->name('api.drafts.save');
Route::get('/api/v1/drafts/load', [PlatformUtilityController::class, 'loadDraft'])->middleware('throttle:60,1')->name('api.drafts.load');
Route::delete('/api/v1/drafts/{formKey}', [PlatformUtilityController::class, 'clearDraft'])->middleware('throttle:60,1')->name('api.drafts.clear');

/*
|--------------------------------------------------------------------------
| 1.4 Authentication, Social Logins & Unified 6-Digit Account Verification
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:12,1')->name('login.post');

    // Dedicated Separated Staff Login URLs (Admin & Support Team)
    Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->name('admin.login');
    Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:10,1')->name('admin.login.post');
    Route::get('/support/login', [AuthController::class, 'showSupportLogin'])->name('support.login');
    Route::post('/support/login', [AuthController::class, 'supportLogin'])->middleware('throttle:10,1')->name('support.login.post');

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::redirect('/register/dealer', '/register', 302)->name('register.dealer');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:8,1')->name('register.post');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1')->name('password.update');

    Route::get('/two-factor-challenge', [AuthController::class, 'showTwoFactorChallenge'])->name('two-factor.login');
    Route::post('/two-factor-challenge', [AuthController::class, 'verifyTwoFactorChallenge'])->middleware('throttle:6,1')->name('two-factor.verify');

    // Social Login via Laravel Socialite (Google, Facebook, Apple — configured by Admin in DB)
    Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'facebook', 'apple'])
        ->name('social.redirect');
    Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->whereIn('provider', ['google', 'facebook', 'apple'])
        ->name('social.callback');
});

// Unified 6-digit OTP verification (same code emailed + sent via single-recipient SMS; inline entry)
Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmailLink'])->whereNumber('id')->name('verification.verify-link');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/verify-account', [AuthController::class, 'showVerifyAccount'])->name('verification.notice');
    Route::post('/verify-account', [AuthController::class, 'verifyAccountCode'])->middleware('throttle:10,1')->name('verification.verify');
    Route::post('/verify-account/resend', [AuthController::class, 'resendVerificationCode'])->middleware('throttle:4,1')->name('verification.resend');
    Route::post('/verify-account/switch', [AuthController::class, 'switchVerificationChannel'])->middleware('throttle:6,1')->name('verification.switch');
    Route::get('/confirm-password', [AuthController::class, 'showConfirmPassword'])->name('password.confirm');
    Route::post('/confirm-password', [AuthController::class, 'confirmPassword'])->name('password.confirm.post');
    Route::post('/admin/impersonate/stop', [AdminUserController::class, 'stopImpersonating'])->name('admin.impersonate.stop');
});

/*
|--------------------------------------------------------------------------
| Authenticated & Verified Area
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'not_banned', 'verified.account'])->group(function () {
    Route::get('/dashboard', [AuthController::class, 'dashboardRedirect'])->name('dashboard');
    Route::post('/editor/upload-image', [EditorUploadController::class, 'uploadImage'])->middleware('throttle:30,1')->name('editor.upload-image');
    Route::post('/editor/upload-file', [EditorUploadController::class, 'uploadFile'])->middleware('throttle:30,1')->name('editor.upload-file');

    // Phase-1 compatible client shortcuts

    /*
    |----------------------------------------------------------------------
    | 1.5 Client Account Portal (/account/* — 16 Standalone Pages)
    |----------------------------------------------------------------------
    */
    Route::prefix('account')->name('account.')->group(function () {
        Route::redirect('/dashboard', '/portal', 302)->name('dashboard');
        Route::get('/profile', [AccountController::class, 'profile'])->name('profile');
        // One-login WHMCS handoff (root-based entry, never a /whmcs URL).
        Route::get('/whmcs', [\App\Http\Controllers\WhmcsSsoController::class, 'client'])->name('whmcs');
        Route::put('/profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::get('/security', [AccountController::class, 'security'])->name('security');
        Route::put('/security/password', [AccountController::class, 'updatePassword'])->name('security.password');
        Route::post('/security/password-policy', [AccountSecurityNotificationController::class, 'updatePassword'])->name('security.password.policy');
        Route::get('/security/2fa', [AccountSecurityNotificationController::class, 'show2fa'])->name('security.2fa');
        Route::post('/security/2fa/enable', [AccountSecurityNotificationController::class, 'enable2fa'])->name('security.2fa.enable');
        Route::post('/security/2fa/backup', [AccountSecurityNotificationController::class, 'regenerateBackupCodes'])->name('security.2fa.backup');
        Route::post('/security/2fa/disable', [AccountSecurityNotificationController::class, 'disable2fa'])->name('security.2fa.disable');

        Route::get('/notifications', [AccountSecurityNotificationController::class, 'notifications'])->name('notifications');
        Route::put('/notifications', [AccountController::class, 'updateNotifications'])->name('notifications.update');
        Route::get('/notifications/unread', [AccountSecurityNotificationController::class, 'unreadSummary'])->name('notifications.unread');
        Route::post('/notifications/read-all', [AccountSecurityNotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [AccountSecurityNotificationController::class, 'markRead'])->whereNumber('notification')->name('notifications.read');
        Route::post('/notifications/preferences', [AccountSecurityNotificationController::class, 'saveNotificationPreferences'])->name('notifications.preferences');
        Route::redirect('/wishlist', '/portal/services', 302)->name('wishlist');
        Route::redirect('/saved-searches', '/portal/projects', 302)->name('saved-searches');
        Route::redirect('/messages', '/portal/support', 302)->name('messages');
        Route::post('/messages', static fn () => abort(410, 'Use the Remitova support desk to contact our team.'))->name('messages.send');
        Route::redirect('/inquiries', '/portal/support', 302)->name('inquiries');
        Route::redirect('/reviews', '/portal', 302)->name('reviews');
        Route::redirect('/compare-history', '/portal/services', 302)->name('compare-history');
        Route::redirect('/viewing-history', '/portal/services', 302)->name('viewing-history');
        Route::redirect('/orders', '/portal/orders', 302)->name('orders');
        Route::redirect('/subscription', '/portal/billing', 302)->name('subscription');
        Route::redirect('/invoices', '/portal/invoices', 302)->name('invoices');
        Route::redirect('/referrals', '/portal', 302)->name('referrals');
        Route::get('/export-data', [AccountController::class, 'exportData'])->name('export-data');
        Route::get('/delete-account', [AccountController::class, 'deleteAccount'])->name('delete');
        Route::delete('/delete-account', [AccountController::class, 'destroyAccount'])->name('destroy');
    });

    /*
    |----------------------------------------------------------------------
    | 1.7 Enterprise Super Admin Panel (/admin/*)
    |----------------------------------------------------------------------
    */
    Route::middleware(['role:admin,super_admin,superadmin,moderator,editor,support,support_staff,analyst', 'support.guard'])->prefix('admin')->name('admin.')->group(function () {
        Route::redirect('/', '/admin/remitova')->name('index');
        Route::get('/whmcs', static fn () => redirect('/admin-portal'))->name('admin.whmcs');
        Route::redirect('/dashboard', '/admin/remitova')->name('dashboard');
        // Straight SSO into the WHMCS admin — the only admin entry, never a
        // /whmcs folder or tab (WHMCS-INTEGRATION.md §4).
        Route::get('/billing', [\App\Http\Controllers\WhmcsSsoController::class, 'admin'])->name('billing');
        Route::get('/settings/payments', [AdminSettingsController::class, 'payments'])->name('settings.payments');
        Route::post('/settings/payments/gateway/{gateway}', [AdminSettingsController::class, 'updatePaymentGateway'])
            ->whereNumber('gateway')->name('settings.payments.gateway');

        // Parts 51–59: Multi-Tenancy & Multi-Country White-Label Command Center (Global Super-Admin Only)
        Route::prefix('tenants')->name('tenants.')->group(function () {
            Route::get('/', [AdminTenantController::class, 'index'])->name('index');
            Route::post('/switch', [AdminTenantController::class, 'switchTenant'])->name('switch');
            Route::get('/switch', [AdminTenantController::class, 'switchTenant'])->name('switch.get');
            Route::post('/policy', [AdminTenantController::class, 'saveGlobalPolicy'])->name('policy');
            Route::get('/create', [AdminTenantController::class, 'create'])->name('create');
            Route::post('/', [AdminTenantController::class, 'store'])->name('store');
            Route::post('/{id}/restore', [AdminTenantController::class, 'restore'])->whereNumber('id')->name('restore');
            Route::get('/{tenant}', [AdminTenantController::class, 'show'])->whereNumber('tenant')->name('show');
            Route::patch('/{tenant}/status', [AdminTenantController::class, 'updateStatus'])->whereNumber('tenant')->name('status');
            Route::post('/{tenant}/pin', [AdminTenantController::class, 'togglePin'])->whereNumber('tenant')->name('pin');
            Route::post('/{tenant}/clone', [AdminTenantController::class, 'clone'])->whereNumber('tenant')->name('clone');
            Route::delete('/{tenant}', [AdminTenantController::class, 'destroy'])->whereNumber('tenant')->name('destroy');
            Route::get('/{tenant}/export-json', [AdminTenantController::class, 'exportJson'])->whereNumber('tenant')->name('export-json');
            Route::post('/{tenant}/domains', [AdminTenantController::class, 'addDomain'])->whereNumber('tenant')->name('domains.store');
            Route::post('/{tenant}/domains/{domain}/verify', [AdminTenantController::class, 'verifyDomain'])->whereNumber(['tenant', 'domain'])->name('domains.verify');
            Route::patch('/{tenant}/domains/{domain}/ssl', [AdminTenantController::class, 'updateDomainSsl'])->whereNumber(['tenant', 'domain'])->name('domains.ssl');
            Route::delete('/{tenant}/domains/{domain}', [AdminTenantController::class, 'deleteDomain'])->whereNumber(['tenant', 'domain'])->name('domains.destroy');
            Route::post('/{tenant}/branding', [AdminTenantController::class, 'saveBranding'])->whereNumber('tenant')->name('branding.save');
            Route::post('/{tenant}/branding/revert/{index}', [AdminTenantController::class, 'revertBranding'])->whereNumber(['tenant', 'index'])->name('branding.revert');
            Route::post('/{tenant}/ai-brand/generate', [AdminTenantController::class, 'generateAiBrand'])->whereNumber('tenant')->name('ai-brand.generate');
            Route::post('/{tenant}/ai-brand/apply', [AdminTenantController::class, 'applyAiBrand'])->whereNumber('tenant')->name('ai-brand.apply');
            Route::get('/{tenant}/brand-guidelines', [AdminTenantController::class, 'brandGuidelines'])->whereNumber('tenant')->name('brand-guidelines');
            Route::get('/{tenant}/brand-assets.zip', [AdminTenantController::class, 'downloadBrandZip'])->whereNumber('tenant')->name('brand-zip');
            Route::post('/{tenant}/currencies', [AdminTenantController::class, 'saveCurrency'])->whereNumber('tenant')->name('currencies.save');
            Route::post('/{tenant}/gateways', [AdminTenantController::class, 'saveGateway'])->whereNumber('tenant')->name('gateways.save');
            Route::post('/{tenant}/languages', [AdminTenantController::class, 'saveLanguage'])->whereNumber('tenant')->name('languages.save');
            Route::get('/{tenant}/languages/{language}/xliff', [AdminTenantController::class, 'exportXliff'])->whereNumber(['tenant', 'language'])->name('languages.xliff');
            Route::post('/{tenant}/settings', [AdminTenantController::class, 'saveSettings'])->whereNumber('tenant')->name('settings.save');
            Route::post('/{tenant}/feature-flags', [AdminTenantController::class, 'saveFeatureFlags'])->whereNumber('tenant')->name('flags.save');
            Route::post('/{tenant}/legal', [AdminTenantController::class, 'saveLegalPage'])->whereNumber('tenant')->name('legal.save');
            Route::post('/{tenant}/seed-content', [AdminTenantController::class, 'seedContent'])->whereNumber('tenant')->name('seed-content');
        });

        // Admin Detailed Profile, Avatar Upload, Menu Editor, Hosting Cron Jobs & Cache Optimizer
        Route::get('/profile', [AdminProfileMenuCronController::class, 'profile'])->name('profile');
        Route::put('/profile', [AdminProfileMenuCronController::class, 'updateProfile'])->name('profile.update');
        Route::get('/menus', [AdminProfileMenuCronController::class, 'menus'])->name('menus.index');
        Route::post('/menus', [AdminProfileMenuCronController::class, 'storeMenu'])->name('menus.store');
        Route::post('/menus/save-order', [AdminProfileMenuCronController::class, 'saveMenuOrder'])->name('menus.save-order');
        Route::post('/menus/sync-missing', [AdminProfileMenuCronController::class, 'syncMissingMenus'])->name('menus.sync');
        Route::post('/menus/reset', [AdminProfileMenuCronController::class, 'resetMenus'])->name('menus.reset');
        Route::delete('/menus/{item}', [AdminProfileMenuCronController::class, 'deleteMenu'])->whereNumber('item')->name('menus.destroy');
        Route::get('/cron-jobs', [AdminProfileMenuCronController::class, 'cronJobs'])->name('cron.index');
        Route::post('/cron-jobs/run', [AdminProfileMenuCronController::class, 'runCronJob'])->name('cron.run');
        Route::post('/cron-jobs/rotate-token', [AdminProfileMenuCronController::class, 'rotateCronToken'])->name('cron.rotate-token');
        Route::post('/system/optimize-cache', [AdminProfileMenuCronController::class, 'optimizeCaches'])->name('system.optimize-cache');

        // Shared security, AI, API-scope, integration and PWA controls retained for the IT platform.
        Route::prefix('ultimate')->name('part7.')->group(function () {
            Route::get('/feature-flags', [Part7UltimateAdminController::class, 'featureFlags'])->name('flags');
            Route::post('/feature-flags', [Part7UltimateAdminController::class, 'storeFlag'])->name('flags.store');
            Route::post('/feature-flags/{flag}/toggle', [Part7UltimateAdminController::class, 'toggleFlag'])->whereNumber('flag')->name('flags.toggle');
            Route::get('/mobile-app', [Part7UltimateAdminController::class, 'mobileApp'])->name('mobile');
            Route::put('/mobile-app/{config}', [Part7UltimateAdminController::class, 'updateMobileConfig'])->whereNumber('config')->name('mobile.update');
            Route::get('/integrations', [Part7UltimateAdminController::class, 'integrations'])->name('integrations');
            Route::put('/integrations/{client}', [Part7UltimateAdminController::class, 'updateIntegration'])->whereNumber('client')->name('integrations.update');
            Route::get('/ai-models', [Part7UltimateAdminController::class, 'aiModels'])->name('ai-models');
            Route::post('/ai-models/{provider}/toggle', [Part7UltimateAdminController::class, 'toggleAiModel'])->whereNumber('provider')->name('ai-models.toggle');
            Route::get('/api-scopes', [Part7UltimateAdminController::class, 'apiScopes'])->name('api-scopes');
            Route::post('/api-scopes/{scope}/toggle', [Part7UltimateAdminController::class, 'toggleApiScope'])->whereNumber('scope')->name('api-scopes.toggle');
            Route::get('/sessions', [Part7UltimateAdminController::class, 'sessionsConsole'])->name('sessions');
            Route::delete('/sessions/{sessionId}', [Part7UltimateAdminController::class, 'revokeSession'])->name('sessions.revoke');
        });

        // Full User & Dealer Profile Controls (+ Live Online Users Monitor + Part 46 Admin User Creation Hub)
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/online', [AdminUserController::class, 'online'])->name('users.online');
        Route::get('/users/create-hub', [AdminUserCreationController::class, 'hub'])->name('users.create-hub');
        Route::post('/users/create-hub/single', [AdminUserCreationController::class, 'storeSingle'])->name('users.create-hub.single');
        Route::post('/users/create-hub/bulk-preview', [AdminUserCreationController::class, 'bulkPreview'])->name('users.create-hub.bulk-preview');
        Route::post('/users/create-hub/bulk', [AdminUserCreationController::class, 'storeBulk'])->name('users.create-hub.bulk');
        Route::get('/users/create-hub/template.csv', [AdminUserCreationController::class, 'downloadCsvTemplate'])->name('users.create-hub.template');
        Route::get('/users/create-hub/export.csv', [AdminUserCreationController::class, 'exportCsv'])->name('users.create-hub.export');
        Route::post('/users/create-hub/{creation}/resend', [AdminUserCreationController::class, 'resendWelcome'])->whereNumber('creation')->name('users.create-hub.resend');
        Route::post('/users/create-hub/{creation}/reset-password', [AdminUserCreationController::class, 'resetPassword'])->whereNumber('creation')->name('users.create-hub.reset-password');
        Route::post('/users/create-hub/{creation}/revoke', [AdminUserCreationController::class, 'revoke'])->whereNumber('creation')->name('users.create-hub.revoke');
        Route::post('/users/create-hub/{creation}/reactivate', [AdminUserCreationController::class, 'reactivate'])->whereNumber('creation')->name('users.create-hub.reactivate');

        Route::get('/settings/user-creation', [AdminUserCreationController::class, 'settings'])->name('settings.user-creation');
        Route::post('/settings/user-creation', [AdminUserCreationController::class, 'updateSettings'])->name('settings.user-creation.save');
        Route::post('/settings/user-creation/test-email', [AdminUserCreationController::class, 'sendTestEmail'])->name('settings.user-creation.test-email');
        Route::post('/settings/user-creation/types', [AdminUserCreationController::class, 'saveUserType'])->name('settings.user-creation.types.save');

        // Part 47 — Admin Sales Agents, Commission Matrix & Mass M-Pesa Payouts
        Route::get('/sales-agents', [AdminSalesAgentController::class, 'index'])->name('sales-agents.index');
        Route::get('/sales-agents/payouts', [AdminSalesAgentController::class, 'payouts'])->name('sales-agents.payouts');
        Route::post('/sales-agents/payouts/execute', [AdminSalesAgentController::class, 'executeMassPayout'])->name('sales-agents.payouts.execute');
        Route::post('/sales-agents/payouts/{payout}/dispatch', [AdminSalesAgentController::class, 'dispatchPayout'])->whereNumber('payout')->name('sales-agents.payouts.dispatch');
        Route::post('/sales-agents/payouts/{payout}/sync', [AdminSalesAgentController::class, 'syncPayout'])->whereNumber('payout')->name('sales-agents.payouts.sync');
        Route::post('/sales-agents/payouts/{payout}/retry', [AdminSalesAgentController::class, 'retryPayout'])->whereNumber('payout')->name('sales-agents.payouts.retry');
        Route::get('/sales-agents/payouts/export.csv', [AdminSalesAgentController::class, 'exportPayoutsCsv'])->name('sales-agents.payouts.export');
        Route::post('/sales-agents/earnings/{earning}/approve', [AdminSalesAgentController::class, 'approveEarning'])->whereNumber('earning')->name('sales-agents.earnings.approve');
        Route::post('/sales-agents/earnings/auto-approve', [AdminSalesAgentController::class, 'autoApproveAll'])->name('sales-agents.earnings.auto-approve');
        Route::post('/sales-agents/broadcast', [AdminSalesAgentController::class, 'sendBroadcast'])->name('sales-agents.broadcast');
        Route::get('/sales-agents/{agent}', [AdminSalesAgentController::class, 'show'])->whereNumber('agent')->name('sales-agents.show');
        Route::post('/sales-agents/{agent}/kyc', [AdminSalesAgentController::class, 'updateKyc'])->whereNumber('agent')->name('sales-agents.kyc');
        Route::post('/sales-agents/{agent}/status', [AdminSalesAgentController::class, 'updateStatus'])->whereNumber('agent')->name('sales-agents.status');
        Route::post('/sales-agents/{agent}/bonus', [AdminSalesAgentController::class, 'adjustBonus'])->whereNumber('agent')->name('sales-agents.bonus');

        Route::get('/settings/sales-agents', [AdminSalesAgentController::class, 'settings'])->name('settings.sales-agents');
        Route::post('/settings/sales-agents', [AdminSalesAgentController::class, 'updateSettings'])->name('settings.sales-agents.save');

        // PR #31: Admin-Only System Tools (Website File Manager & Database Explorer — 403 for Support Staff)
        Route::get('/system/files', [AdminSystemToolsController::class, 'filesIndex'])->name('system.files');
        Route::post('/system/files/save', [AdminSystemToolsController::class, 'filesSave'])->name('system.files.save');
        Route::post('/system/files/create', [AdminSystemToolsController::class, 'filesCreate'])->name('system.files.create');
        Route::post('/system/files/restore', [AdminSystemToolsController::class, 'filesRestoreBackup'])->name('system.files.restore');
        Route::get('/system/database', [AdminSystemToolsController::class, 'databaseIndex'])->name('system.database');
        Route::post('/system/database/{table}/insert', [AdminSystemToolsController::class, 'databaseInsert'])->name('system.database.insert');
        Route::post('/system/database/{table}/update', [AdminSystemToolsController::class, 'databaseUpdate'])->name('system.database.update');
        Route::post('/system/database/{table}/delete', [AdminSystemToolsController::class, 'databaseDelete'])->name('system.database.delete');
        Route::get('/system/database/{table}/export', [AdminSystemToolsController::class, 'databaseExport'])->name('system.database.export');

        // PR #31: Per-Tenant SEO Files (.htaccess, robots.txt, llms.txt, security.txt) & Head/Analytics Codes
        Route::get('/settings/seo-files', [AdminPart11FortressController::class, 'seoFilesIndex'])->name('settings.seo-files');
        Route::post('/settings/seo-files/config', [AdminPart11FortressController::class, 'saveSeoConfig'])->name('settings.seo-files.config');
        Route::post('/settings/seo-files/file', [AdminPart11FortressController::class, 'saveTenantSeoFile'])->name('settings.seo-files.file');
        Route::post('/settings/seo-files/htaccess', [AdminPart11FortressController::class, 'saveServerHtaccess'])->name('settings.seo-files.htaccess');
        Route::post('/settings/seo-files/indexnow', [AdminPart11FortressController::class, 'pingIndexNow'])->name('settings.seo-files.indexnow');

        // PR #31: 29 WhatsApp API + 20 Global SMS Providers & Smart Auto-Routing Hub
        Route::get('/settings/messaging-providers', [AdminPart11FortressController::class, 'messagingIndex'])->name('settings.messaging-providers');
        Route::post('/settings/messaging-providers/toggle', [AdminPart11FortressController::class, 'messagingToggleGlobal'])->name('settings.messaging-providers.toggle');
        Route::post('/settings/messaging-providers/test', [AdminPart11FortressController::class, 'messagingSendTest'])->name('settings.messaging-providers.test');
        Route::post('/settings/messaging-providers/{provider}', [AdminPart11FortressController::class, 'messagingUpdate'])->whereNumber('provider')->name('settings.messaging-providers.update');

        // PR #31: Part 11 Security Fortress (SHA-256 audit chain, WAF rules, Compliance/DSAR) & Sub-1s Performance
        Route::get('/settings/security-fortress', [AdminPart11FortressController::class, 'securityFortressIndex'])->name('settings.security-fortress');
        Route::post('/settings/security-fortress/policy', [AdminPart11FortressController::class, 'saveSecurityPolicy'])->name('settings.security-fortress.policy');
        Route::post('/settings/security-fortress/waf', [AdminPart11FortressController::class, 'saveWafRule'])->name('settings.security-fortress.waf');
        Route::get('/settings/security-fortress/export.csv', [AdminPart11FortressController::class, 'exportSecurityLogs'])->name('settings.security-fortress.export');
        Route::get('/settings/performance-budgets', [AdminPart11FortressController::class, 'performanceIndex'])->name('settings.performance-budgets');
        Route::post('/settings/performance-budgets', [AdminPart11FortressController::class, 'savePerformanceBudget'])->name('settings.performance-budgets.save');

        // PR #31: Part 12 AI Video Studio Admin Console (Admin-Only)
        Route::get('/video-studio', [SalesAgentVideoStudioController::class, 'adminIndex'])->name('video-studio.index');
        Route::post('/video-studio/branding', [SalesAgentVideoStudioController::class, 'adminSaveBranding'])->name('video-studio.branding');
        Route::post('/video-studio/templates', [SalesAgentVideoStudioController::class, 'adminStoreTemplate'])->name('video-studio.templates.store');
        Route::post('/video-studio/templates/{template}/toggle', [SalesAgentVideoStudioController::class, 'adminToggleTemplate'])->whereNumber('template')->name('video-studio.templates.toggle');
        Route::post('/settings/sales-agents/matrix', [AdminSalesAgentController::class, 'updateMatrix'])->name('settings.sales-agents.matrix');
        Route::post('/settings/sales-agents/banners', [AdminSalesAgentController::class, 'saveBannerTemplate'])->name('settings.sales-agents.banners');

        // Part 48 — Admin Careers & Recruitment Management
        Route::get('/careers', [AdminCareerController::class, 'index'])->name('careers.index');
        Route::post('/careers/jobs', [AdminCareerController::class, 'saveJob'])->name('careers.jobs.save');
        Route::post('/careers/jobs/{job}/toggle', [AdminCareerController::class, 'toggleJob'])->whereNumber('job')->name('careers.jobs.toggle');
        Route::delete('/careers/jobs/{job}', [AdminCareerController::class, 'deleteJob'])->whereNumber('job')->name('careers.jobs.delete');
        Route::post('/careers/copy', [AdminCareerController::class, 'updatePageCopy'])->name('careers.copy.save');
        Route::get('/careers/applications', [AdminCareerController::class, 'applications'])->name('careers.applications');
        Route::get('/careers/applications/{application}', [AdminPart10Controller::class, 'showApplication'])->whereNumber('application')->name('careers.applications.show');
        Route::post('/careers/applications/bulk-ai', [AdminPart10Controller::class, 'bulkAiSort'])->name('careers.applications.bulk-ai');
        Route::post('/careers/applications/{application}/ai-sort', [AdminPart10Controller::class, 'aiSortApplication'])->whereNumber('application')->name('careers.applications.ai-sort');
        Route::post('/careers/applications/{application}/reparse', [AdminPart10Controller::class, 'reparseResume'])->whereNumber('application')->name('careers.applications.reparse');
        Route::post('/careers/applications/{application}/review', [AdminPart10Controller::class, 'overrideAiRecommendation'])->whereNumber('application')->name('careers.applications.review');
        Route::post('/careers/applications/{application}/interview', [AdminPart10Controller::class, 'scheduleInterview'])->whereNumber('application')->name('careers.applications.interview');
        Route::post('/careers/applications/{application}/offer', [AdminPart10Controller::class, 'sendOfferLetter'])->whereNumber('application')->name('careers.applications.offer');
        Route::post('/careers/applications/{application}/refund', [AdminPart10Controller::class, 'refundApplicationFee'])->whereNumber('application')->name('careers.applications.refund');
        Route::get('/careers/applications/{application}/gdpr-export', [AdminPart10Controller::class, 'gdprExport'])->whereNumber('application')->name('careers.applications.gdpr-export');
        Route::delete('/careers/applications/{application}/gdpr-delete', [AdminPart10Controller::class, 'gdprDelete'])->whereNumber('application')->name('careers.applications.gdpr-delete');
        Route::post('/careers/applications/{application}', [AdminCareerController::class, 'updateApplication'])->whereNumber('application')->name('careers.applications.update');
        Route::get('/careers/applications/{application}/resume', [AdminCareerController::class, 'downloadResume'])->whereNumber('application')->name('careers.applications.resume');
        Route::get('/careers/applications/export.csv', [AdminPart10Controller::class, 'exportApplicationsCsv'])->name('careers.applications.export');

        // Part 66: 100 Polite Communication Templates (50 Email + 25 SMS + 25 WhatsApp)
        Route::get('/careers/templates', [AdminPart10Controller::class, 'templates'])->name('careers.templates');
        Route::post('/careers/templates/{template}', [AdminPart10Controller::class, 'saveTemplate'])->whereNumber('template')->name('careers.templates.save');

        // Part 67: Admin Settings Consoles (Careers Fees & AI, Agent Payouts & Verification Gate, Wallets)
        Route::get('/settings/careers', [AdminPart10Controller::class, 'careerSettings'])->name('settings.careers');
        Route::post('/settings/careers', [AdminPart10Controller::class, 'saveCareerSettings'])->name('settings.careers.save');

        Route::get('/settings/agents', [AdminPart10Controller::class, 'agentPayoutSettings'])->name('settings.agents');
        Route::post('/settings/agents', [AdminPart10Controller::class, 'saveAgentPayoutSettings'])->name('settings.agents.save');
        Route::post('/settings/agents/{agent}/approve-gate', [AdminPart10Controller::class, 'approveAgentGate'])->whereNumber('agent')->name('settings.agents.approve-gate');

        Route::get('/settings/wallets', [AdminPart10Controller::class, 'walletsConsole'])->name('settings.wallets');
        Route::post('/settings/wallets/{wallet}/adjust', [AdminPart10Controller::class, 'adjustWallet'])->whereNumber('wallet')->name('settings.wallets.adjust');
        Route::post('/settings/wallets/{wallet}/freeze', [AdminPart10Controller::class, 'toggleWalletFreeze'])->whereNumber('wallet')->name('settings.wallets.freeze');
        Route::post('/settings/wallets/tx/{tx}/reverse', [AdminPart10Controller::class, 'reverseWalletTx'])->whereNumber('tx')->name('settings.wallets.tx.reverse');

        Route::get('/users/{id}', [AdminUserController::class, 'show'])->whereNumber('id')->name('users.show');
        Route::put('/users/{id}', [AdminUserController::class, 'update'])->whereNumber('id')->name('users.update');
        Route::patch('/users/{id}/activate', [AdminUserController::class, 'activate'])->whereNumber('id')->name('users.activate');
        Route::patch('/users/{id}/suspend', [AdminUserController::class, 'suspend'])->whereNumber('id')->name('users.suspend');
        Route::patch('/users/{id}/ban-account', [AdminUserController::class, 'ban'])->whereNumber('id')->name('users.ban-account');
        Route::patch('/users/{id}/verify-account', [AdminUserController::class, 'verifyAccount'])->whereNumber('id')->name('users.verify-account');
        Route::post('/users/{id}/impersonate', [AdminUserController::class, 'impersonate'])->whereNumber('id')->name('users.impersonate');
        Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])->whereNumber('id')->name('users.destroy');

        // Historical listing data is retained for audit compatibility; no public listing workflow is exposed.

        // SMS Gateway Center (Vertext & Africa's Talking, Balance, Single, Bulk, Search, CSV Export, 3/page)
        Route::get('/sms', [AdminSmsController::class, 'index'])->name('sms.index');
        Route::post('/sms/provider', [AdminSmsController::class, 'setActiveProvider'])->name('sms.provider');
        Route::get('/sms/balance', [AdminSmsController::class, 'checkBalance'])->name('sms.balance');
        Route::get('/sms/diagnostics', [AdminSmsController::class, 'diagnostics'])->name('sms.diagnostics');
        Route::post('/sms/send-single', [AdminSmsController::class, 'sendSingle'])->name('sms.send-single');
        Route::post('/sms/send-bulk', [AdminSmsController::class, 'sendBulk'])->name('sms.send-bulk');
        Route::get('/sms/export', [AdminSmsController::class, 'exportCsv'])->name('sms.export');

        // Full CMS Page Builder (TinyMCE Community Edition + Per-Page SEO Meta)
        Route::get('/pages', [AdminCmsPageController::class, 'index'])->name('pages.index');
        Route::get('/pages/create', [AdminCmsPageController::class, 'create'])->name('pages.create');
        Route::post('/pages', [AdminCmsPageController::class, 'store'])->name('pages.store');
        Route::get('/pages/{id}/edit', [AdminCmsPageController::class, 'edit'])->whereNumber('id')->name('pages.edit');
        Route::put('/pages/{id}', [AdminCmsPageController::class, 'update'])->whereNumber('id')->name('pages.update');
        Route::delete('/pages/{id}', [AdminCmsPageController::class, 'destroy'])->whereNumber('id')->name('pages.destroy');

        // Blog Social Autopost & Syndication Hub (28 Platforms: Direct API, 1-Click OAuth, Webhooks & RSS)
        Route::get('/blog/social-autopost', [AdminSocialAutopostController::class, 'index'])->name('blog.social-autopost.index');
        Route::post('/blog/social-autopost/settings', [AdminSocialAutopostController::class, 'saveSettings'])->name('blog.social-autopost.settings');
        Route::post('/blog/social-autopost/accounts', [AdminSocialAutopostController::class, 'storeAccount'])->name('blog.social-autopost.accounts.store');
        Route::post('/blog/social-autopost/accounts/{account}/toggle', [AdminSocialAutopostController::class, 'toggleAccount'])->whereNumber('account')->name('blog.social-autopost.accounts.toggle');
        Route::post('/blog/social-autopost/accounts/{account}/test', [AdminSocialAutopostController::class, 'testAccount'])->whereNumber('account')->name('blog.social-autopost.accounts.test');
        Route::delete('/blog/social-autopost/accounts/{account}', [AdminSocialAutopostController::class, 'destroyAccount'])->whereNumber('account')->name('blog.social-autopost.accounts.destroy');
        Route::post('/blog/social-autopost/queue-latest', [AdminSocialAutopostController::class, 'queueLatest'])->name('blog.social-autopost.queue-latest');
        Route::post('/blog/social-autopost/queue-post/{post}', [AdminSocialAutopostController::class, 'queueSinglePost'])->whereNumber('post')->name('blog.social-autopost.queue-post');
        Route::post('/blog/social-autopost/run-now', [AdminSocialAutopostController::class, 'runNow'])->name('blog.social-autopost.run-now');
        Route::post('/blog/social-autopost/retry-failed', [AdminSocialAutopostController::class, 'retryFailed'])->name('blog.social-autopost.retry-failed');
        Route::post('/blog/social-autopost/clear-queued', [AdminSocialAutopostController::class, 'clearQueued'])->name('blog.social-autopost.clear-queued');
        Route::delete('/blog/social-autopost/logs/{log}', [AdminSocialAutopostController::class, 'destroyLog'])->whereNumber('log')->name('blog.social-autopost.logs.destroy');
        Route::get('/blog/social-autopost/oauth/{account}/redirect', [AdminSocialAutopostController::class, 'oauthRedirect'])->whereNumber('account')->name('blog.social-autopost.oauth.redirect');
        Route::get('/blog/social-autopost/oauth/{platform}/callback', [AdminSocialAutopostController::class, 'oauthCallback'])->where('platform', '[a-z0-9_]+')->name('blog.social-autopost.oauth.callback');

        // Blog CMS (TinyMCE Community Edition + SEO)
        Route::get('/blog', [AdminOpsController::class, 'blogIndex'])->name('blog.index');
        Route::get('/blog/create', [AdminOpsController::class, 'blogCreate'])->name('blog.create');
        Route::get('/blog/{id}/edit', [AdminOpsController::class, 'blogEdit'])->whereNumber('id')->name('blog.edit');
        Route::post('/blog/save', [AdminOpsController::class, 'blogSave'])->name('blog.save');
        Route::post('/blog/generate-bulk', [AdminOpsController::class, 'blogGenerateBulk'])->name('blog.generate-bulk');
        Route::post('/blog/deduplicate', [AdminOpsController::class, 'blogDeduplicate'])->name('blog.deduplicate');
        Route::put('/blog/{id}', [AdminOpsController::class, 'blogSave'])->whereNumber('id')->name('blog.update');

        // Database-Backed Settings & Part 15 Enterprise Configuration Suite
        // (ALL static routes strictly registered BEFORE POST /settings/{group} catch-all)
        Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings.index');
        Route::get('/settings/social-logins', [AdminSettingsController::class, 'socialLogins'])->name('settings.social');
        Route::get('/settings/ai-providers', [AdminAiSecurityController::class, 'ai'])->name('settings.ai');
        Route::get('/settings/documents', [AdminSettingsController::class, 'documents'])->name('settings.documents');
        Route::post('/settings/documents', [AdminSettingsController::class, 'saveDocuments'])->name('settings.documents.save');
        Route::post('/settings/documents/add', [AdminSettingsController::class, 'storeDocumentRule'])->name('settings.documents.store');
        Route::post('/settings/documents/branding', [AdminEmailBrandingController::class, 'savePdfBranding'])->name('settings.documents.branding');

        // Part 5 (PR #6): Unified Email Master Branding, Smart OTP, Document Verification Registry, Dealer Packages & Multi-Gateway Payments
        Route::get('/settings/emails', [AdminEmailBrandingController::class, 'emails'])->name('settings.emails');
        Route::post('/settings/emails', [AdminEmailBrandingController::class, 'saveEmails'])->name('settings.emails.save');
        Route::get('/settings/emails/preview', [AdminEmailBrandingController::class, 'previewEmail'])->name('settings.emails.preview');

        Route::get('/documents/registry', [AdminEmailBrandingController::class, 'registry'])->name('documents.registry');
        Route::post('/documents/registry/{doc}/toggle', [AdminEmailBrandingController::class, 'toggleDocumentStatus'])->whereNumber('doc')->name('documents.registry.toggle');


        Route::get('/settings/features', [AdminSettingsController::class, 'features'])->name('settings.features');
        Route::post('/settings/features', [AdminSettingsController::class, 'saveFeatures'])->name('settings.features.save');
        Route::get('/settings/notifications', [AdminSettingsController::class, 'notifications'])->name('settings.notifications');
        Route::post('/settings/notifications/{template}', [AdminSettingsController::class, 'saveNotificationTemplate'])->whereNumber('template')->name('settings.notifications.save');
        Route::get('/settings/currencies', [AdminSettingsController::class, 'currencies'])->name('settings.currencies');
        Route::post('/settings/currencies', [AdminSettingsController::class, 'saveCurrencies'])->name('settings.currencies.save');
        Route::post('/settings/currencies/sync', [AdminSettingsController::class, 'syncCurrencies'])->name('settings.currencies.sync');
        // Quick module settings aliases

        // Part 5 (PR #7): Verification Gate, Advertising & Code, Addon Domains, Gated Contacts, Global Search, 10 Pro Portals & SEO
        Route::get('/global-search', [AdminGrowthSettingsController::class, 'globalSearch'])->name('global-search');


        Route::get('/settings/custom-code', [AdminAdvertisingController::class, 'customCode'])->name('settings.custom-code');
        Route::post('/settings/custom-code/global', [AdminAdvertisingController::class, 'saveGlobalCustomCode'])->name('settings.custom-code.save-global');
        Route::get('/settings/advertising', [AdminAdvertisingController::class, 'index'])->name('settings.advertising');
        Route::post('/settings/advertising/ads', [AdminAdvertisingController::class, 'storeAd'])->name('settings.advertising.ads.store');
        Route::put('/settings/advertising/ads/{ad}', [AdminAdvertisingController::class, 'updateAd'])->whereNumber('ad')->name('settings.advertising.ads.update');
        Route::delete('/settings/advertising/ads/{ad}', [AdminAdvertisingController::class, 'destroyAd'])->whereNumber('ad')->name('settings.advertising.ads.destroy');
        Route::post('/settings/advertising/snippets', [AdminAdvertisingController::class, 'storeSnippet'])->name('settings.advertising.snippets.store');
        Route::put('/settings/advertising/snippets/{snippet}', [AdminAdvertisingController::class, 'updateSnippet'])->whereNumber('snippet')->name('settings.advertising.snippets.update');
        Route::delete('/settings/advertising/snippets/{snippet}', [AdminAdvertisingController::class, 'destroySnippet'])->whereNumber('snippet')->name('settings.advertising.snippets.destroy');



        Route::get('/settings/professionals', [AdminGrowthSettingsController::class, 'professionals'])->name('settings.professionals');
        Route::post('/settings/professionals/types/{type}', [AdminGrowthSettingsController::class, 'updatePortalType'])->whereNumber('type')->name('settings.professionals.type');
        Route::post('/settings/professionals/tiers/{tier}', [AdminGrowthSettingsController::class, 'updateBadgeTier'])->whereNumber('tier')->name('settings.professionals.tier');
        Route::post('/settings/professionals/profiles/{profile}/review', [AdminGrowthSettingsController::class, 'reviewProfessional'])->whereNumber('profile')->name('settings.professionals.review');

        Route::get('/settings/seo', [AdminGrowthSettingsController::class, 'seo'])->name('settings.seo');
        Route::post('/settings/seo/global', [AdminGrowthSettingsController::class, 'saveSeoGlobal'])->name('settings.seo.global');
        Route::post('/settings/seo/pages/{seoPage}', [AdminGrowthSettingsController::class, 'saveSeoPage'])->whereNumber('seoPage')->name('settings.seo.page');

        // Part 5 (PR #8): AI Image Enhancement, 15-Provider AI Assistant, Self-Hosted TinyMCE & Security/2FA/CAPTCHA Console
        Route::get('/settings/images', [AdminAiSecurityController::class, 'images'])->name('settings.images');
        Route::post('/settings/images', [AdminAiSecurityController::class, 'saveImages'])->name('settings.images.save');
        Route::post('/settings/images/test', [AdminAiSecurityController::class, 'testEnhanceImage'])->name('settings.images.test');
        Route::post('/settings/images/{log}/revert', [AdminAiSecurityController::class, 'revertEnhancedImage'])->whereNumber('log')->name('settings.images.revert');

        Route::get('/settings/ai', [AdminAiSecurityController::class, 'ai'])->name('settings.ai.hub');
        Route::post('/settings/ai/sync', [AdminAiSecurityController::class, 'syncAiProviders'])->name('settings.ai.sync');
        Route::post('/settings/ai/global', [AdminAiSecurityController::class, 'saveAiGlobal'])->name('settings.ai.global');
        Route::post('/settings/ai/provider/{provider}', [AdminAiSecurityController::class, 'updateAiProvider'])->whereNumber('provider')->name('settings.ai.provider');
        Route::post('/settings/ai/test', [AdminAiSecurityController::class, 'testAiChat'])->name('settings.ai.test');

        Route::get('/settings/editor', [AdminAiSecurityController::class, 'editor'])->name('settings.editor');
        Route::post('/settings/editor', [AdminAiSecurityController::class, 'saveEditor'])->name('settings.editor.save');

        Route::get('/settings/security', [AdminAiSecurityController::class, 'security'])->name('settings.security');
        Route::post('/settings/security', [AdminAiSecurityController::class, 'saveSecurity'])->name('settings.security.save');
        Route::post('/settings/security/block-ip', [AdminAiSecurityController::class, 'blockIp'])->name('settings.security.block-ip');
        Route::delete('/settings/security/block-ip/{blockedIp}', [AdminAiSecurityController::class, 'unblockIp'])->whereNumber('blockedIp')->name('settings.security.unblock-ip');

        // PR #9: Master Brand Identity, 4x2 Footer, Social Links, Event Triggers, Email Open Tracking & Bulk Email/SMS
        Route::get('/settings/brand', [AdminBrandCommsController::class, 'brand'])->name('settings.brand');
        Route::post('/settings/brand', [AdminBrandCommsController::class, 'saveBrand'])->name('settings.brand.save');
        Route::get('/settings/triggers', [AdminBrandCommsController::class, 'triggers'])->name('settings.triggers');
        Route::post('/settings/triggers/sync', [AdminBrandCommsController::class, 'syncTriggers'])->name('settings.triggers.sync');
        Route::post('/settings/triggers/store', [AdminBrandCommsController::class, 'storeTrigger'])->name('settings.triggers.store');
        Route::post('/settings/triggers/bulk-toggle', [AdminBrandCommsController::class, 'bulkToggleTriggers'])->name('settings.triggers.bulk');
        Route::post('/settings/triggers/{trigger}', [AdminBrandCommsController::class, 'updateTrigger'])->whereNumber('trigger')->name('settings.triggers.update');
        Route::post('/settings/triggers/{trigger}/test', [AdminBrandCommsController::class, 'testTrigger'])->whereNumber('trigger')->name('settings.triggers.test');
        Route::get('/communications/email-tracking', [AdminBrandCommsController::class, 'emailTracking'])->name('communications.email-tracking');
        Route::get('/communications/bulk', [AdminBrandCommsController::class, 'bulkIndex'])->name('communications.bulk');
        Route::post('/communications/bulk', [AdminBrandCommsController::class, 'sendBulk'])->name('communications.bulk.send');

        // Retired automotive professional-vendor subscriptions. IT service catalog is managed in Remitova.
        Route::redirect('/professionals/packages', '/admin/remitova/catalog', 302)->name('professionals.packages');
        Route::post('/professionals/packages/policy', static fn () => abort(410, 'Legacy vendor packages are retired. Manage Remitova services in the catalog.'))->name('professionals.packages.policy');
        Route::post('/professionals/packages/{package}', static fn () => abort(410, 'Legacy vendor packages are retired. Manage Remitova services in the catalog.'))->whereNumber('package')->name('professionals.packages.update');
        Route::post('/professionals/subscriptions/{subscription}/activate', static fn () => abort(410, 'Legacy vendor subscriptions are retired.'))->whereNumber('subscription')->name('professionals.subscriptions.activate');

        // PR #11: BI, AI Revenue Forecast, Accounting Ledger, KRA Tax Calculators, Optional eTIMS, 32 AI Agents & Dealer CRM/Scorecards
        Route::get('/ai-automation', [AdminBiFinanceController::class, 'aiAutomation'])->name('bi.ai-automation');
        Route::post('/ai-automation/agents/{agent}/toggle', [AdminBiFinanceController::class, 'toggleAgent'])->whereNumber('agent')->name('bi.agents.toggle');
        Route::post('/ai-automation/rules/{rule}/toggle', [AdminBiFinanceController::class, 'toggleAutomationRule'])->whereNumber('rule')->name('bi.rules.toggle');
        Route::post('/ai-automation/journeys/{journey}/toggle', [AdminBiFinanceController::class, 'toggleJourney'])->whereNumber('journey')->name('bi.journeys.toggle');


        // PR #12 (Parts 37–39): Auctions/Rentals/Multi-Lender Ops, Support SLA, Fraud Scanner, KDPA/GDPR DSAR, Affiliates & Partner API
        Route::get('/support-ops', [AdminEcosystemController::class, 'supportOps'])->name('ops.support');
        Route::post('/support-ops/tickets/{ticket}/assign', [AdminEcosystemController::class, 'assignTicket'])->whereNumber('ticket')->name('ops.support.assign');
        Route::post('/support-ops/tickets/{ticket}/resolve', [AdminEcosystemController::class, 'resolveTicket'])->whereNumber('ticket')->name('ops.support.resolve');
        Route::get('/fraud-ops', [AdminEcosystemController::class, 'fraudOps'])->name('ops.fraud');
        Route::post('/fraud-ops/risk-list', [AdminEcosystemController::class, 'storeRiskList'])->name('ops.fraud.risk-list.store');
        Route::post('/fraud-ops/rules/{rule}/toggle', [AdminEcosystemController::class, 'toggleFraudRule'])->whereNumber('rule')->name('ops.fraud.rules.toggle');
        Route::get('/compliance-dsar', [AdminEcosystemController::class, 'complianceDsar'])->name('ops.compliance');
        Route::post('/compliance-dsar/{dsar}', [AdminEcosystemController::class, 'updateDsar'])->whereNumber('dsar')->name('ops.compliance.dsar.update');
        Route::get('/affiliates', [AdminEcosystemController::class, 'affiliates'])->name('ops.affiliates');
        Route::post('/affiliates/payouts/{payout}', [AdminEcosystemController::class, 'approvePayout'])->whereNumber('payout')->name('ops.affiliates.payout.approve');

        // Test buttons & group catch-all
        Route::post('/settings/test/smtp', [AdminSettingsController::class, 'testSmtp'])->name('settings.test-smtp');
        Route::post('/settings/test/ai', [AdminSettingsController::class, 'testAi'])->name('settings.test-ai');
        // Collision-free group settings endpoint (prevents /settings/security, /settings/fees, etc. colliding with static POST routes)
        Route::post('/settings/group/{group}', [AdminSettingsController::class, 'saveGroup'])->name('settings.save');
        Route::post('/settings/{group}', [AdminSettingsController::class, 'saveGroup'])->name('settings.save.legacy');

        // Part 15: Dedicated Admin Audit Log Viewer + CSV Export
        Route::get('/audit-log', [AdminSettingsController::class, 'auditLog'])->name('audit-log.index');
        Route::get('/audit-log/export', [AdminSettingsController::class, 'exportAuditLogCsv'])->name('audit-log.export');

        Route::prefix('professionals')->name('professionals.')->group(function () {
            Route::redirect('/', '/admin/remitova/catalog', 302)->name('index');
            Route::post('/providers', static fn () => abort(410, 'Legacy automotive provider records are retired.'))->name('providers.store');
            Route::post('/partners', static fn () => abort(410, 'Legacy automotive partner records are retired.'))->name('partners.store');
            Route::patch('/bookings/{booking}', static fn () => abort(410, 'Legacy directory bookings are retired. Use the Remitova project workspace.'))->whereNumber('booking')->name('bookings.update');
        });

        // Service operations, fraud controls, SEO, RBAC, audit & system health
        Route::get('/subscriptions', [AdminOpsController::class, 'subscriptions'])->name('subscriptions.index');
        Route::get('/transactions', [AdminOpsController::class, 'transactions'])->name('transactions.index');
        Route::get('/payouts', [AdminOpsController::class, 'payouts'])->name('payouts.index');
        Route::patch('/payouts/{id}', [AdminOpsController::class, 'updatePayout'])->whereNumber('id')->name('payouts.update');
        Route::get('/reports', [AdminOpsController::class, 'reports'])->name('reports.index');
        Route::get('/fraud', [AdminOpsController::class, 'fraud'])->name('fraud.index');
        Route::get('/fraud/flagged-users', [AdminOpsController::class, 'flaggedUsers'])->name('fraud.users');
        Route::patch('/fraud/{id}', [AdminOpsController::class, 'resolveFraud'])->whereNumber('id')->name('fraud.resolve');
        Route::get('/seo', [AdminOpsController::class, 'seo'])->name('seo.index');
        Route::post('/seo/redirects', [AdminOpsController::class, 'storeRedirect'])->name('seo.redirects.store');
        Route::delete('/seo/redirects/{id}', [AdminOpsController::class, 'destroyRedirect'])->whereNumber('id')->name('seo.redirects.destroy');
        Route::get('/roles', [AdminOpsController::class, 'roles'])->name('roles.index');
        Route::get('/permissions', [AdminOpsController::class, 'permissions'])->name('permissions.index');
        Route::get('/audit-logs', [AdminOpsController::class, 'auditLogs'])->name('audit-logs.index');
        Route::get('/backups', [AdminOpsController::class, 'backups'])->name('backups.index');
        Route::get('/backups/download', [AdminOpsController::class, 'downloadBackup'])->name('backups.download');
        Route::get('/system-health', [AdminOpsController::class, 'systemHealth'])->name('system-health.index');
        Route::post('/system-health/clear-cache', [AdminOpsController::class, 'clearCaches'])->name('system-health.clear-cache');
        Route::post('/system-health/sync-all', [AdminOpsController::class, 'syncAllReferenceData'])->name('system-health.sync-all');
        Route::get('/faqs', [AdminOpsController::class, 'faqs'])->name('faqs.index');
        Route::post('/faqs', [AdminOpsController::class, 'storeFaq'])->name('faqs.store');
        Route::delete('/faqs/{id}', [AdminOpsController::class, 'destroyFaq'])->whereNumber('id')->name('faqs.destroy');
        Route::get('/testimonials', [AdminOpsController::class, 'testimonials'])->name('testimonials.index');

        // Phase-1 compatible quick inline actions
        Route::patch('/users/{user}/verify', [AdminDashboardController::class, 'toggleVerifyUser'])->name('users.verify');
        Route::patch('/users/{user}/ban', [AdminDashboardController::class, 'toggleBanUser'])->name('users.ban');
        Route::post('/seo', [AdminDashboardController::class, 'updateSeo'])->name('seo.update');
        Route::post('/blog', [AdminDashboardController::class, 'storeBlogPost'])->name('blog.store');
        Route::delete('/blog/{post}', [AdminDashboardController::class, 'destroyBlogPost'])->name('blog.destroy');
    });
});

// ============================================================================
// PART 2: CONVERSION ENGINE, FEEDS, QR CODES, PROGRAMMATIC SEO & STATUS PAGE
// ============================================================================
Route::get('/qr/{type}/{key}', [ConversionController::class, 'qrCode'])->name('qr.code');
// Platform status is public; operational admin controls remain behind their own authenticated routes.
Route::get('/status', [StatusController::class, 'index'])->name('status.public');
Route::redirect('/Status', '/status', 301)->name('status.public.caps');

// Remitova public service catalogue replaces the retired automotive service hub.
Route::prefix('services')->name('services.')->group(function () {
    Route::get('/', [\App\Http\Controllers\PortalController::class, 'show'])->defaults('section', 'services')->name('index');
    Route::get('/inspections', static fn () => redirect('/services', 302))->name('inspections');
    Route::post('/book', static fn () => redirect('/services', 302))->name('book');
    Route::get('/verify/{token}', static fn () => redirect('/services', 302))->name('verify');
});

// ============================================================================
// PART 5 (PR #6): PUBLIC DOCUMENT QR/BARCODE VERIFY, UNSUBSCRIBE & UNIFIED CHECKOUT
// ============================================================================
Route::get('/verify-document', [DocumentVerifyController::class, 'index'])->name('documents.verify.index');
Route::get('/verify-document/{code}', [DocumentVerifyController::class, 'show'])->name('documents.verify.show');
Route::get('/emails/unsubscribe/{token}', [DocumentVerifyController::class, 'unsubscribe'])->name('emails.unsubscribe');

Route::get('/storage/{path}', [\App\Http\Controllers\PublicStorageController::class, 'serve'])
    ->where('path', '.+')
    ->name('storage.public.fallback');

Route::get('/checkout/callback/{gateway}', [UnifiedCheckoutController::class, 'callback'])->name('checkout.callback');
Route::get('/checkout/receipt/{reference}/pdf', [UnifiedCheckoutController::class, 'receiptPdf'])->name('checkout.receipt.pdf');

Route::middleware(['auth', 'not_banned'])->group(function () {
    Route::get('/checkout/pay/{reference}', [UnifiedCheckoutController::class, 'pay'])->name('checkout.pay');
    Route::post('/checkout/pay/{reference}/hosted', [UnifiedCheckoutController::class, 'hostedPay'])->name('checkout.pay.hosted');
    Route::get('/checkout/status/{reference}', [UnifiedCheckoutController::class, 'status'])->name('checkout.status');
    Route::post('/checkout/status/{reference}/verify', [UnifiedCheckoutController::class, 'verifyStatus'])->name('checkout.status.verify');
    Route::post('/checkout/status/{reference}/submit-otp', [UnifiedCheckoutController::class, 'submitOtp'])->name('checkout.status.otp');
    Route::post('/checkout/initiate', [UnifiedCheckoutController::class, 'initiatePayment'])->name('checkout.initiate');

    // Part 28: 10-Step Professional Resume & Portal Wizard
    Route::get('/professional/wizard/{step?}', [ProfessionalPortalController::class, 'wizard'])->whereNumber('step')->name('professional.wizard');
    Route::post('/professional/wizard/{step}', [ProfessionalPortalController::class, 'saveWizardStep'])->whereNumber('step')->name('professional.wizard.save');
});

// ============================================================================
// Public advertising, professional directory and regional storefront routes.
// ============================================================================
Route::get('/ads/{ad}/click', [AdminAdvertisingController::class, 'trackClick'])->whereNumber('ad')->name('ads.click');
Route::post('/ads/{ad}/impression', [AdminAdvertisingController::class, 'trackImpression'])->whereNumber('ad')->name('ads.impression');

Route::get('/professionals', [ProfessionalPortalController::class, 'directory'])->name('professionals.index');
Route::get('/account/get-an-agent', static fn () => redirect('/portal/projects', 302))->middleware('auth')->name('account.get-an-agent');
Route::post('/account/get-an-agent', static fn () => abort(410, 'This legacy service is no longer available. Submit a Remitova project brief instead.'))->middleware('auth')->name('account.get-an-agent.store');
Route::redirect('/professionals/packages', '/packages', 301)->name('professionals.packages');
Route::post('/professionals/packages/{package}/subscribe', static fn () => response()->json(['message' => 'Legacy KES-only provider plans are retired. Use Remitova USD-base service packages.'], 410))->middleware('auth')->whereNumber('package')->name('professionals.packages.subscribe');

Route::get('/professionals/type/{typeSlug}', [ProfessionalPortalController::class, 'directory'])->name('professionals.by-type');
Route::get('/pro/{slug}', [ProfessionalPortalController::class, 'show'])->name('professionals.show');
Route::get('/pro/{slug}/card', [ProfessionalPortalController::class, 'qrCard'])->name('professionals.card');
Route::get('/pro/{slug}/vcard', [ProfessionalPortalController::class, 'vcard'])->name('professionals.vcard');
Route::get('/pro/{slug}/cv.pdf', [ProfessionalPortalController::class, 'cvPdf'])->name('professionals.cv.pdf');

// ============================================================================
// PART 6 (PR #12 — PARTS 37–39): AUCTIONS, RENTALS, MULTI-LENDER, SUPPORT, DSAR & AFFILIATES
// ============================================================================



Route::middleware('auth')->group(function () {
    Route::get('/support-tickets', [UserTrustAffiliateController::class, 'tickets'])->name('support.tickets.index');
    Route::post('/support-tickets', [UserTrustAffiliateController::class, 'storeTicket'])->name('support.tickets.store');
    Route::post('/support-tickets/{ticket}/reply', [UserTrustAffiliateController::class, 'replyTicket'])->whereNumber('ticket')->name('support.tickets.reply');

    Route::get('/account/privacy-dsar', [UserTrustAffiliateController::class, 'privacyDsar'])->name('account.privacy.dsar');
    Route::get('/account/privacy-dsar/export.json', [UserTrustAffiliateController::class, 'downloadPersonalDataJson'])->name('account.privacy.export');
    Route::post('/account/privacy-dsar/request', [UserTrustAffiliateController::class, 'storeDsarRequest'])->name('account.privacy.dsar.store');

    Route::get('/affiliate-hub', static fn () => redirect()->route('sales-agent.dashboard')
        ->with('info', 'Referral partner activity is managed in the Remitova Services Referral Partner workspace.'))
        ->name('affiliate.hub');
    Route::post('/affiliate-hub/payout', static fn () => abort(410, 'This legacy payout form is retired. Request eligible service-referral payouts from your partner wallet.'))
        ->name('affiliate.payout');
});

// Shared-hosting tokenized HTTP Cron Job trigger (validated via constant-time hash_equals)
Route::get('/cron/run/{token}', [AdminProfileMenuCronController::class, 'publicCronTrigger'])
    ->where('token', '[A-Za-z0-9\-_]{16,128}')
    ->name('cron.http.trigger');

// PR #31: Service Referral Video Studio & Compliance DSAR
Route::middleware(['auth', 'not_banned'])->group(function () {
    // Part 11 Compliance DSAR Portal (complements legacy privacy-dsar)
    Route::get('/account/compliance-dsar', [TrustAndRumController::class, 'dsarIndex'])->name('account.compliance.dsar');
    Route::post('/account/compliance-dsar', [TrustAndRumController::class, 'dsarStore'])->name('account.compliance.dsar.store');
    Route::get('/account/compliance-dsar/export.json', [TrustAndRumController::class, 'dsarExportMyData'])->name('account.compliance.dsar.export');

    // Part 12 Sales Agent AI Video Generator, 120-Template Gallery & Voice/Webcam Recording Studio
    Route::prefix('portal/sales-agent')->name('sales-agent.')->group(function () {
        Route::get('/video-studio', [SalesAgentVideoStudioController::class, 'studio'])->name('video-studio');
        Route::post('/video-studio/script', [SalesAgentVideoStudioController::class, 'generateScript'])->name('video-studio.script');
        Route::post('/video-studio/save', [SalesAgentVideoStudioController::class, 'saveVideo'])->name('video-studio.save');
        Route::get('/video-studio/{video}/download', [SalesAgentVideoStudioController::class, 'downloadVideo'])->whereNumber('video')->name('video-studio.download');
        Route::get('/video-studio/{video}/captions.srt', [SalesAgentVideoStudioController::class, 'downloadSrt'])->whereNumber('video')->name('video-studio.srt');
        Route::post('/video-studio/{video}/share', [SalesAgentVideoStudioController::class, 'recordShare'])->whereNumber('video')->name('video-studio.share');
    });
});

// Remitova digital services and account platform routes.
require __DIR__."/remitova.php";

// Keep legacy redirects last so compatibility routes cannot shadow Remitova endpoints.
require __DIR__.'/legacy-redirects.php';
