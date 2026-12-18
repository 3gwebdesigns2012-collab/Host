<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\SmsLogController;
use App\Http\Controllers\Api\AdminCatalogController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\VoucherController;
use App\Http\Controllers\Api\NetworkController;
use App\Http\Controllers\Api\PlatformAdminController;
use App\Http\Controllers\Api\AdminMonitoringController;
use App\Http\Controllers\Api\ResellerOverviewController;
use App\Http\Controllers\Api\ClientPortalController;
use App\Http\Controllers\Api\MpesaController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\TwoFactorController;
use App\Http\Controllers\Api\SmsController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PublicCheckoutController;
use App\Http\Controllers\Api\RadiusController;
use App\Http\Controllers\Api\SnapCashPayController;
use App\Http\Controllers\Api\ResellerController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\AccountTokenController;
use App\Services\Access\AccessGate;
use Illuminate\Http\Request;

// Private machine interface: timestamp/body-bound HMAC, no browser/session credentials.
Route::prefix('internal/remitova/v1')->middleware(\App\Http\Middleware\VerifyRemitovaServiceRequest::class)->group(function (): void {
    Route::get('/health', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'health']);
    Route::get('/catalog', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'catalog']);
    Route::post('/catalog/plans', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'savePlan']);
    Route::put('/catalog/plans/{id}', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'savePlan'])->whereNumber('id');
    Route::post('/catalog/packages', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'savePackage']);
    Route::put('/catalog/packages/{id}', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'savePackage'])->whereNumber('id');
    Route::post('/portal-summary', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'portalSummary']);
    Route::post('/customer-checkout-intents', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'createCustomerCheckoutIntent']);
    Route::post('/customer-bundle-fulfillments', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'fulfillCustomerBundle']);
    Route::post('/customer-bundle-access', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'customerBundleAccess']);
    Route::post('/reseller-plan-fulfillments', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'fulfillResellerPlan']);
    Route::post('/sso-tickets', [\App\Http\Controllers\Api\InternalRemitovaController::class, 'createSsoTicket']);
});

// Public guest shop API. Signed URLs protect order status, retry, order details and receipt downloads.
Route::get('/shop/catalog', [\App\Http\Controllers\ShopController::class, 'catalog'])->middleware('throttle:60,1,get_shop_catalog');
Route::get('/shop/checkout-options', [\App\Http\Controllers\ShopController::class, 'checkoutOptions'])->middleware('throttle:60,1,get_shop_checkout_options');
Route::post('/shop/orders', [\App\Http\Controllers\ShopController::class, 'createOrder'])->middleware('throttle:5,1,post_shop_orders');
Route::get('/shop/orders/{reference}/status', [\App\Http\Controllers\ShopController::class, 'orderStatus'])->middleware(['signed', 'throttle:120,1,get_shop_order_status'])->name('shop.order.status')->where('reference', '[A-Za-z0-9-]+');
Route::post('/shop/orders/{reference}/retry-payment', [\App\Http\Controllers\ShopController::class, 'retryPayment'])->middleware(['signed', 'throttle:5,1,post_shop_order_retry'])->name('shop.order.retry')->where('reference', '[A-Za-z0-9-]+');
Route::post('/shop/payments/mpesa/callback', [\App\Http\Controllers\ShopController::class, 'mpesaCallback'])->middleware('throttle:120,1,post_shop_mpesa_callback');
Route::post('/shop/payments/{provider}/webhook', [\App\Http\Controllers\ShopController::class, 'paymentWebhook'])->middleware('throttle:120,1,post_shop_payment_webhook')->whereIn('provider', ['paystack', 'paypal', 'snapcashpay']);

// All credentials are managed by Remitova. Keep these paths as explicit tombstones so stale clients cannot create a second identity store.
$mainIdentityOnly = static fn () => response()->json([
    'message' => 'Sign in and register through the Remitova main website.',
    'login_url' => '/login',
    'register_url' => '/register',
], 410);
Route::post('/register', $mainIdentityOnly)->middleware('throttle:5,1,post_register');
Route::post('/login', $mainIdentityOnly)->middleware('throttle:8,1,post_login');
Route::post('/admin/login', static fn () => response()->json([
    'message' => 'Administrator access must start from the Remitova main website.',
    'login_url' => '/admin/login',
], 410))->middleware('throttle:8,1,post_admin_login');
Route::post('/admin/2fa/enrol', [AdminAuthController::class,'enrol'])->middleware(['auth:sanctum','throttle:8,1,post_admin_2fa_enrol']);
Route::middleware('auth:sanctum')->get('/admin/session', [AdminAuthController::class,'session'])->middleware('throttle:30,1,get_admin_session');
Route::post('/password/forgot', [PasswordResetController::class,'requestLink'])->middleware('throttle:5,1,post_password_forgot');
Route::post('/password/reset', [PasswordResetController::class,'reset'])->middleware('throttle:5,1,post_password_reset');
// Social sign-in (Google, Facebook, Apple): the administrator stores the keys; the browser is sent to the provider
// and comes back to the callback, which hands it a single-use ticket to exchange for a session.
$socialAuth = \App\Http\Controllers\Api\SocialAuthController::class;
$socialProviders = array_keys(\App\Services\Auth\SocialLoginService::registry());
Route::get('/auth/social/providers', [$socialAuth,'providers'])->middleware('throttle:120,1,get_auth_social_providers');
Route::get('/auth/social/{provider}/redirect', [$socialAuth,'redirect'])->middleware('throttle:60,1,get_auth_social_provider_redirect')->whereIn('provider', $socialProviders);
// Google and Facebook redirect back (GET); Apple posts the authorization code back (POST).
Route::get('/auth/social/{provider}/callback', [$socialAuth,'callback'])->middleware('throttle:60,1,get_auth_social_provider_callback')->whereIn('provider', $socialProviders);
Route::post('/auth/social/{provider}/callback', [$socialAuth,'callback'])->middleware('throttle:60,1,post_auth_social_provider_callback')->whereIn('provider', $socialProviders);
Route::post('/auth/social/finish', [$socialAuth,'finish'])->middleware('throttle:60,1,post_auth_social_finish');
Route::post('/contact', [ContactController::class,'store'])->middleware('throttle:5,1,post_contact');
Route::middleware(['auth:sanctum','block.enrolment'])->post('/account/password',[AccountTokenController::class,'changePassword'])->middleware('throttle:5,1,post_account_password');
Route::middleware(['auth:sanctum','block.enrolment'])->prefix('account/tokens')->group(function(){
    Route::get('/',[AccountTokenController::class,'index'])->middleware('throttle:20,1,get');
    Route::delete('/{id}',[AccountTokenController::class,'revoke'])->whereNumber('id')->middleware('throttle:10,1,delete_id');
});
// Shared-host scheduler: cron services POST here with the CRON_TOKEN bearer when `php artisan schedule:run` is unavailable.
Route::post('/system/scheduler', \App\Http\Controllers\Api\SystemSchedulerController::class)->middleware('throttle:5,1,post_system_scheduler');
Route::get('/portal/{slug}/packages', [PublicCheckoutController::class,'packages'])->middleware('throttle:60,1,get_portal_slug_packages');
Route::get('/banks', [PublicCheckoutController::class,'banks'])->middleware('throttle:30,1,get_banks');
// Preserve each reseller's captive-portal checkout: it uses that reseller's packages, enabled gateways,
// payment callbacks and network fulfilment. Remitova's own ISP catalogue has its separate main-site checkout.
Route::post('/portal/{slug}/checkout', [PublicCheckoutController::class,'checkout'])->middleware('throttle:5,1,post_portal_slug_checkout');
Route::post('/portal/{slug}/customer/lookup', [PublicCheckoutController::class,'customerLookup'])->middleware('throttle:30,1,post_portal_slug_customer_lookup');
Route::post('/portal/{slug}/customer/otp', [PublicCheckoutController::class,'customerOtp'])->middleware('throttle:3,1,post_portal_slug_customer_otp');
Route::post('/portal/{slug}/customer/verify', [PublicCheckoutController::class,'customerVerify'])->middleware('throttle:8,1,post_portal_slug_customer_verify');
Route::get('/portal/networks', [ClientPortalController::class,'networks'])->middleware('throttle:30,1,get_portal_networks');
Route::get('/portal/session', [ClientPortalController::class,'overview'])->middleware('throttle:60,1,get_portal_session');
Route::patch('/portal/profile', [ClientPortalController::class,'updateProfile'])->middleware('throttle:5,1,patch_portal_profile');
Route::get('/portal/receipts', [ClientPortalController::class,'receipts'])->middleware('throttle:30,1,get_portal_receipts');
Route::get('/portal/receipts/export.csv', [ClientPortalController::class,'exportReceipts'])->middleware('throttle:5,1,get_portal_receipts_export_csv');
Route::get('/portal/data-export', [ClientPortalController::class,'exportData'])->middleware('throttle:5,1,get_portal_data_export');
Route::delete('/portal/account', [ClientPortalController::class,'eraseData'])->middleware('throttle:3,1,delete_portal_account');
Route::get('/portal/tickets', [ClientPortalController::class,'tickets'])->middleware('throttle:30,1,get_portal_tickets');
Route::post('/portal/tickets', [ClientPortalController::class,'createTicket'])->middleware('throttle:5,1,post_portal_tickets');
Route::post('/portal/{slug}/redeem-voucher', [VoucherController::class,'redeem'])->middleware('throttle:5,1,post_portal_slug_redeem_voucher');
Route::post('/portal/router-login', [ClientPortalController::class,'routerLogin'])->middleware('throttle:10,1,post_portal_router_login');
// ---- Master feature set: captive-portal extensions (131–170) and public compliance pages (220–240).
$portalExt = \App\Http\Controllers\Api\PortalExtensionsController::class;
Route::get('/portal/{slug}/info', [$portalExt,'info'])->middleware('throttle:120,1,get_portal_slug_info');
Route::post('/portal/{slug}/track', [$portalExt,'track'])->middleware('throttle:120,1,post_portal_slug_track');
Route::get('/portal/{slug}/ab', [$portalExt,'ab'])->middleware('throttle:120,1,get_portal_slug_ab');
Route::post('/portal/{slug}/ab/convert', [$portalExt,'abConvert'])->middleware('throttle:30,1,post_portal_slug_ab_convert');
Route::post('/portal/{slug}/coupon', [$portalExt,'couponQuote'])->middleware('throttle:30,1,post_portal_slug_coupon');
Route::post('/portal/{slug}/speed-test', [$portalExt,'speedTest'])->middleware('throttle:10,1,post_portal_slug_speed_test');
Route::post('/portal/{slug}/speed-probe', [$portalExt,'speedProbe'])->middleware('throttle:20,1,post_portal_slug_speed_probe');
Route::get('/portal/{slug}/speed-tests', [$portalExt,'speedTests'])->middleware('throttle:30,1,get_portal_slug_speed_tests');
Route::post('/portal/{slug}/guest-pass/redeem', [$portalExt,'guestPassRedeem'])->middleware('throttle:10,1,post_portal_slug_guest_pass_redeem');
Route::get('/portal/{slug}/page/{page}', [$portalExt,'page'])->middleware('throttle:60,1,get_portal_slug_page');
Route::post('/cookie-consent', [$portalExt,'cookieConsent'])->middleware('throttle:20,1,post_cookie_consent');
Route::get('/public/status', [$portalExt,'status'])->middleware('throttle:60,1,get_public_status');
Route::get('/public/kb', [$portalExt,'kb'])->middleware('throttle:60,1,get_public_kb');
Route::get('/public/kb/{slug}', [$portalExt,'kbArticle'])->middleware('throttle:60,1,get_public_kb_slug');
Route::get('/public/changelog', [$portalExt,'changelog'])->middleware('throttle:60,1,get_public_changelog');
// Customer (portal bearer = client session token): live usage, top-up, receipt PDF, notification centre, referral, marketing preference.
Route::get('/portal/live', [$portalExt,'live'])->middleware('throttle:120,1,get_portal_live');
Route::post('/portal/topup', [$portalExt,'topup'])->middleware('throttle:10,1,post_portal_topup');
Route::get('/portal/receipts/{reference}.pdf', [$portalExt,'receiptPdf'])->middleware('throttle:10,1,get_portal_receipt_pdf');
Route::get('/portal/notifications', [$portalExt,'notifications'])->middleware('throttle:60,1,get_portal_notifications');
Route::post('/portal/notifications/{id}/read', [$portalExt,'markRead'])->middleware('throttle:30,1,post_portal_notifications_read')->whereNumber('id');
Route::get('/portal/referral', [$portalExt,'referral'])->middleware('throttle:30,1,get_portal_referral');
Route::patch('/portal/marketing', [$portalExt,'updateMarketing'])->middleware('throttle:10,1,patch_portal_marketing');
Route::post('/router-heartbeat/{id}', [NetworkController::class,'heartbeat'])->middleware('throttle:120,1,post_router_heartbeat_id');
Route::post('/mpesa/callback', [MpesaController::class,'callback'])->middleware('throttle:120,1,post_mpesa_callback');
Route::post('/otp/send', [RegistrationController::class,'resend'])->middleware('throttle:3,1,post_otp_send');
Route::post('/otp/verify', [RegistrationController::class,'verify'])->middleware('throttle:8,1,post_otp_verify');
// TLS helpers for add-on domains (on-demand TLS ask endpoint, ACME HTTP-01 answers); need CUSTOM_DOMAIN_TLS_SECRET.
Route::get('/internal/tls/allowed', [\App\Http\Controllers\Api\CustomDomainTlsController::class,'allowed'])->middleware('throttle:120,1,get_internal_tls_allowed');
Route::post('/internal/acme/challenges', [\App\Http\Controllers\Api\CustomDomainTlsController::class,'storeChallenge'])->middleware('throttle:60,1,post_internal_acme_challenges');
Route::delete('/internal/acme/challenges/{token}', [\App\Http\Controllers\Api\CustomDomainTlsController::class,'destroyChallenge'])->middleware('throttle:60,1,delete_internal_acme_challenges_token')->where('token', '[A-Za-z0-9_-]{1,190}');
Route::post('/auth/2fa/verify', [TwoFactorController::class,'verifyChallenge'])->middleware('throttle:8,1,post_auth_2fa_verify');
Route::post('/auth/2fa/recover', [TwoFactorController::class,'recover'])->middleware('throttle:5,1,post_auth_2fa_recover');

Route::post('/radius/accounting', [RadiusController::class,'accounting'])->middleware('throttle:300,1,post_radius_accounting');
Route::post('/radius/authorize', [RadiusController::class,'authorize'])->middleware('throttle:600,1,post_radius_authorize');
Route::post('/radius/post-auth', [RadiusController::class,'postAuth'])->middleware('throttle:600,1,post_radius_post_auth');
Route::post('/radius/acct', [RadiusController::class,'accountingRest'])->middleware('throttle:600,1,post_radius_acct');
Route::post('/platform/{provider}/webhook', [\App\Http\Controllers\Api\PlatformWebhookController::class,'handle'])->middleware('throttle:120,1,post_platform_provider_webhook')->whereIn('provider', ['paystack','paypal','snapcashpay']);
Route::post('/platform/mpesa/callback', function (\Illuminate\Http\Request $request, \App\Services\Billing\PlatformBillingService $billing) { $result = $billing->handleStkCallback((array) $request->input('Body.stkCallback', [])); return response()->json(['ResultCode' => $result === 'ignored' ? 1 : 0, 'ResultDesc' => ucfirst($result)]); })->middleware('throttle:120,1,post_platform_mpesa_callback');

Route::post('/access/authorize', function (Request $request, AccessGate $gate) {
    $configured = (string)config('services.access_control_token');
    $provided = (string)$request->bearerToken();
    abort_if($configured === '' || $provided === '' || !hash_equals($configured, $provided), 401);
    $data = $request->validate(['session_token'=>['required','string','max:512']]);
    return response()->json(['authorized'=>$gate->allowed($data['session_token'])]);
})->middleware('throttle:120,1,post_access_authorize');

$consoleSettings = \App\Http\Controllers\Api\ConsoleSettingsController::class;
Route::middleware(['auth:sanctum','block.enrolment','main.admin'])->prefix('admin')->group(function () use ($consoleSettings) {
    Route::get('/summary', [PlatformAdminController::class,'summary'])->middleware('throttle:30,1,get_summary');
    // Guest shop inventory, order operations, delivery gates and payment-method switches.
    $shopAdmin = \App\Http\Controllers\Api\ShopAdminController::class;
    Route::get('/shop/summary', [$shopAdmin, 'dashboard'])->middleware('throttle:30,1,get_admin_shop_summary');
    Route::get('/shop/products', [$shopAdmin, 'products'])->middleware('throttle:60,1,get_admin_shop_products');
    Route::post('/shop/products', [$shopAdmin, 'storeProduct'])->middleware('throttle:20,1,post_admin_shop_products');
    Route::put('/shop/products/{id}', [$shopAdmin, 'updateProduct'])->middleware('throttle:20,1,put_admin_shop_products')->whereNumber('id');
    Route::delete('/shop/products/{id}', [$shopAdmin, 'deleteProduct'])->middleware('throttle:10,1,delete_admin_shop_products')->whereNumber('id');
    Route::get('/shop/orders', [$shopAdmin, 'orders'])->middleware('throttle:60,1,get_admin_shop_orders');
    Route::get('/shop/orders/{id}', [$shopAdmin, 'showOrder'])->middleware('throttle:60,1,get_admin_shop_order')->whereNumber('id');
    Route::put('/shop/orders/{id}', [$shopAdmin, 'updateOrder'])->middleware('throttle:20,1,put_admin_shop_order')->whereNumber('id');
    Route::get('/shop/settings', [$shopAdmin, 'settings'])->middleware('throttle:30,1,get_admin_shop_settings');
    Route::put('/shop/settings', [$shopAdmin, 'saveSettings'])->middleware('throttle:10,1,put_admin_shop_settings');
    Route::get('/queue-health', [PlatformAdminController::class,'queueHealth'])->middleware('throttle:15,1,get_queue_health');
    // Monitoring drawer pages (13.02): system health, router health across resellers, activity log, queue, storage.
    Route::get('/monitoring/system', [AdminMonitoringController::class,'system'])->middleware('throttle:30,1,get_monitoring_system');
    Route::get('/monitoring/routers', [AdminMonitoringController::class,'routers'])->middleware('throttle:30,1,get_monitoring_routers');
    Route::get('/monitoring/jobs', [AdminMonitoringController::class,'jobs'])->middleware('throttle:30,1,get_monitoring_jobs');
    Route::get('/monitoring/storage', [AdminMonitoringController::class,'storage'])->middleware('throttle:30,1,get_monitoring_storage');
    Route::get('/monitoring/audit.csv', [AdminMonitoringController::class,'auditCsv'])->middleware('throttle:5,1,get_monitoring_audit_csv');
    Route::get('/monitoring/audit', [AdminMonitoringController::class,'audit'])->middleware('throttle:30,1,get_monitoring_audit');
    Route::get('/retention', [PlatformAdminController::class,'retention'])->middleware('throttle:15,1,get_retention');
    Route::get('/fraud', [PlatformAdminController::class,'fraud'])->middleware('throttle:15,1,get_admin_fraud');
    Route::get('/resellers', [PlatformAdminController::class,'resellers'])->middleware('throttle:30,1,get_resellers');
    Route::get('/resellers/export.csv', [PlatformAdminController::class,'exportResellers'])->middleware('throttle:5,1,get_resellers_export_csv');
    Route::get('/resellers/{resellerId}', [PlatformAdminController::class,'resellerDetail'])->middleware('throttle:30,1,get_resellers_resellerid');
    Route::get('/resellers/{resellerId}/invoices', [PlatformAdminController::class,'invoices'])->middleware('throttle:30,1,get_resellers_resellerid_invoices');
    Route::get('/resellers/{resellerId}/subscriptions', [PlatformAdminController::class,'subscriptionHistory'])->middleware('throttle:30,1,get_resellers_resellerid_subscriptions');
    Route::get('/resellers/{resellerId}/audit-events', [PlatformAdminController::class,'auditEvents'])->middleware('throttle:30,1,get_resellers_resellerid_audit_events');
    Route::post('/resellers/{resellerId}/subscription', [PlatformAdminController::class,'assignPlan'])->middleware('throttle:10,1,post_resellers_resellerid_subscription');
    Route::patch('/resellers/{resellerId}/status', [PlatformAdminController::class,'setStatus'])->middleware('throttle:10,1,patch_resellers_resellerid_status');
    Route::put('/resellers/{resellerId}', [PlatformAdminController::class,'update'])->middleware('throttle:15,1,put_resellers_resellerid')->whereNumber('resellerId');
    Route::delete('/resellers/{resellerId}', [PlatformAdminController::class,'destroy'])->middleware('throttle:5,1,delete_resellers_resellerid')->whereNumber('resellerId');
    Route::post('/resellers/{resellerId}/impersonate', [PlatformAdminController::class,'impersonate'])->middleware('throttle:10,1,post_resellers_resellerid_impersonate')->whereNumber('resellerId');
    Route::post('/users/two-factor/disable', [PlatformAdminController::class,'disableUserTwoFactor'])->middleware('throttle:5,1,post_users_two_factor_disable');
    Route::delete('/impersonations/{tokenId}', [PlatformAdminController::class,'endImpersonation'])->middleware('throttle:10,1,delete_impersonations_tokenid')->whereNumber('tokenId');
    Route::get('/plans', [PlatformAdminController::class,'plans'])->middleware('throttle:30,1,get_plans');
    Route::put('/plans/{planId}', [PlatformAdminController::class,'updatePlan'])->middleware('throttle:15,1,put_plans_planid');
    Route::post('/plans', [PlatformAdminController::class,'storePlan'])->middleware('throttle:10,1,post_plans');
    Route::delete('/plans/{planId}', [PlatformAdminController::class,'destroyPlan'])->middleware('throttle:10,1,delete_plans_planid');
    Route::get('/platform/billing-credentials', [PlatformAdminController::class,'platformCredentials'])->middleware('throttle:15,1,get_admin_platform_billing_credentials');
    Route::put('/platform/billing-credentials', [PlatformAdminController::class,'platformCredentials'])->middleware('throttle:10,1,put_admin_platform_billing_credentials');
    Route::get('/platform-invoices', [PlatformAdminController::class,'platformInvoices'])->middleware('throttle:30,1,get_admin_platform_invoices');
    Route::post('/platform-invoices/{invoiceId}/mark-paid', [PlatformAdminController::class,'markPlatformInvoicePaid'])->middleware('throttle:20,1,post_admin_platform_invoices_id_mark_paid');
    Route::get('/sms/providers', [SmsController::class,'platformSettings'])->middleware('throttle:30,1,get_sms_providers');
    Route::put('/sms/providers/{provider}', [SmsController::class,'savePlatform'])->middleware('throttle:5,1,put_sms_providers_provider');
    Route::post('/sms/active-sender', [SmsController::class,'activatePlatform'])->middleware('throttle:5,1,post_sms_active_sender');
    Route::post('/sms/test', [SmsController::class,'platformTest'])->middleware('throttle:5,1,post_sms_test');
    // ---- Master feature set (Admin 1–40): KYC, ledger, commissions, SMS credits, leaderboard, reports, alerts, onboarding, audit chain, bulk, security, API keys, refunds, themes, currency, status, e-mail previews, retention, sandbox.
    $adminOps = \App\Http\Controllers\Api\PlatformOperationsController::class;
    Route::get('/ops/kyc', [$adminOps,'kyc'])->middleware('throttle:30,1,get_admin_ops_kyc');
    Route::post('/resellers/{resellerId}/kyc', [$adminOps,'kycReview'])->middleware('throttle:20,1,post_admin_resellers_kyc')->whereNumber('resellerId');
    Route::get('/ops/ledger', [$adminOps,'ledger'])->middleware('throttle:30,1,get_admin_ops_ledger');
    Route::post('/ops/ledger', [$adminOps,'ledgerStore'])->middleware('throttle:20,1,post_admin_ops_ledger');
    Route::get('/ops/ledger/export.csv', [$adminOps,'ledgerExport'])->middleware('throttle:5,1,get_admin_ops_ledger_csv');
    Route::get('/ops/commissions', [$adminOps,'commissions'])->middleware('throttle:30,1,get_admin_ops_commissions');
    Route::post('/ops/commissions', [$adminOps,'commissionStore'])->middleware('throttle:20,1,post_admin_ops_commissions');
    Route::post('/ops/commissions/{id}/status', [$adminOps,'commissionStatus'])->middleware('throttle:20,1,post_admin_ops_commissions_status')->whereNumber('id');
    Route::get('/ops/sms-credits', [$adminOps,'smsCredits'])->middleware('throttle:30,1,get_admin_ops_sms_credits');
    Route::post('/ops/sms-credits', [$adminOps,'smsCreditAdjust'])->middleware('throttle:20,1,post_admin_ops_sms_credits');
    Route::get('/ops/leaderboard', [$adminOps,'leaderboard'])->middleware('throttle:15,1,get_admin_ops_leaderboard');
    Route::get('/ops/reports/run', [$adminOps,'reportRun'])->middleware('throttle:10,1,get_admin_ops_reports_run');
    Route::get('/ops/alerts', [$adminOps,'alertsEvaluate'])->middleware('throttle:15,1,get_admin_ops_alerts');
    Route::get('/ops/onboarding', [$adminOps,'onboardingAll'])->middleware('throttle:15,1,get_admin_ops_onboarding');
    Route::get('/ops/onboarding/{resellerId}', [$adminOps,'onboarding'])->middleware('throttle:30,1,get_admin_ops_onboarding_reseller')->whereNumber('resellerId');
    Route::get('/ops/audit/chain', [$adminOps,'auditChain'])->middleware('throttle:5,1,get_admin_ops_audit_chain');
    Route::post('/ops/audit/chain', [$adminOps,'auditChainRebuild'])->middleware('throttle:2,1,post_admin_ops_audit_chain');
    Route::get('/ops/bulk', [$adminOps,'bulkLog'])->middleware('throttle:30,1,get_admin_ops_bulk');
    Route::post('/ops/bulk', [$adminOps,'bulk'])->middleware('throttle:10,1,post_admin_ops_bulk');
    Route::get('/ops/security', [$adminOps,'security'])->middleware('throttle:30,1,get_admin_ops_security');
    Route::get('/ops/login-events', [$adminOps,'loginEvents'])->middleware('throttle:30,1,get_admin_ops_login_events');
    Route::get('/ops/sessions', [$adminOps,'sessions'])->middleware('throttle:30,1,get_admin_ops_sessions');
    Route::delete('/ops/sessions/{id}', [$adminOps,'revokeSession'])->middleware('throttle:20,1,delete_admin_ops_sessions_id')->whereNumber('id');
    Route::post('/ops/lockouts/{id}/unlock', [$adminOps,'unlock'])->middleware('throttle:20,1,post_admin_ops_lockouts_unlock')->whereNumber('id');
    Route::get('/ops/api-keys', [$adminOps,'apiKeys'])->middleware('throttle:30,1,get_admin_ops_api_keys');
    Route::post('/ops/api-keys/{id}/revoke', [$adminOps,'revokeApiKey'])->middleware('throttle:20,1,post_admin_ops_api_keys_revoke')->whereNumber('id');
    Route::get('/ops/refunds', [$adminOps,'refunds'])->middleware('throttle:30,1,get_admin_ops_refunds');
    Route::post('/ops/refunds/{id}/process', [$adminOps,'refundProcess'])->middleware('throttle:20,1,post_admin_ops_refunds_process')->whereNumber('id');
    Route::get('/ops/themes', [$adminOps,'themes'])->middleware('throttle:30,1,get_admin_ops_themes');
    Route::get('/ops/currency/convert', [$adminOps,'convert'])->middleware('throttle:30,1,get_admin_ops_currency_convert');
    Route::get('/ops/status-page', [$adminOps,'statusPage'])->middleware('throttle:30,1,get_admin_ops_status_page');
    Route::post('/ops/email-previews/{id}/send', [$adminOps,'emailSend'])->middleware('throttle:5,1,post_admin_ops_email_previews_send')->whereNumber('id');
    Route::post('/ops/retention/purge', [$adminOps,'retentionPurge'])->middleware('throttle:2,1,post_admin_ops_retention_purge');
    Route::get('/ops/sandbox', [$adminOps,'sandboxTransactions'])->middleware('throttle:30,1,get_admin_ops_sandbox');
    // Generic record sets (announcements, maintenance, feature flags, IP bans, KB, changelog, status, themes, currency, tax, e-mail previews, webhook subscriptions, A/B, alerts, schedules, lockouts, report runs).
    // Add-on domains: every reseller's domain, suspend / resume, re-run the DNS and HTTPS check.
    $adminDomains = \App\Http\Controllers\Api\AdminCustomDomainController::class;
    Route::get('/custom-domains', [$adminDomains,'index'])->middleware('throttle:60,1,get_admin_custom_domains');
    Route::post('/custom-domains/{id}/suspend', [$adminDomains,'suspend'])->middleware('throttle:20,1,post_admin_custom_domains_suspend')->whereNumber('id');
    Route::post('/custom-domains/{id}/resume', [$adminDomains,'resume'])->middleware('throttle:20,1,post_admin_custom_domains_resume')->whereNumber('id');
    Route::post('/custom-domains/{id}/probe', [$adminDomains,'probe'])->middleware('throttle:20,1,post_admin_custom_domains_probe')->whereNumber('id');
    $adminRecords = array_keys(\App\Support\RecordCatalog::all());
    $recordCtl = \App\Http\Controllers\Api\RecordController::class;
    Route::post('/records/site-pages/images', [\App\Http\Controllers\Api\SitePageMediaController::class,'store'])->middleware('throttle:30,1,post_admin_site_page_media');
    Route::delete('/records/site-pages/images', [\App\Http\Controllers\Api\SitePageMediaController::class,'destroy'])->middleware('throttle:30,1,delete_admin_site_page_media');
    Route::get('/records/{resource}', [$recordCtl,'index'])->middleware('throttle:240,1,get_admin_records')->whereIn('resource', $adminRecords);
    Route::get('/records/{resource}/export.csv', [$recordCtl,'export'])->middleware('throttle:10,1,get_admin_records_csv')->whereIn('resource', $adminRecords);
    Route::get('/records/{resource}/{id}', [$recordCtl,'show'])->middleware('throttle:120,1,get_admin_records_id')->whereIn('resource', $adminRecords)->whereNumber('id');
    Route::post('/records/site-pages/generate', [$recordCtl,'generateBlogDrafts'])->middleware('throttle:1,1,post_admin_blog_drafts_generate');
    Route::post('/records/site-pages/publish-all', [$recordCtl,'publishGeneratedBlogPosts'])->middleware('throttle:1,1,post_admin_blog_posts_publish_all');
    Route::post('/records/{resource}', [$recordCtl,'store'])->middleware('throttle:30,1,post_admin_records')->whereIn('resource', $adminRecords);
    Route::put('/records/{resource}/{id}', [$recordCtl,'update'])->middleware('throttle:30,1,put_admin_records_id')->whereIn('resource', $adminRecords)->whereNumber('id');
    Route::patch('/records/{resource}/{id}/toggle', [$recordCtl,'toggle'])->middleware('throttle:30,1,patch_admin_records_toggle')->whereIn('resource', $adminRecords)->whereNumber('id');
    Route::delete('/records/{resource}/{id}', [$recordCtl,'destroy'])->middleware('throttle:20,1,delete_admin_records_id')->whereIn('resource', $adminRecords)->whereNumber('id');
    Route::patch('/records/{resource}/{id}/restore', [$recordCtl,'restore'])->middleware('throttle:30,1,patch_admin_records_restore')->whereIn('resource', $adminRecords)->whereNumber('id');
    Route::get('/sms/balance', [SmsController::class,'platformBalance'])->middleware('throttle:10,1,get_sms_balance');
    Route::get('/whatsapp/settings', [NotificationController::class,'adminWhatsappSettings'])->middleware('throttle:30,1,get_whatsapp_settings');
    Route::put('/whatsapp/settings', [NotificationController::class,'adminSaveWhatsapp'])->middleware('throttle:5,1,put_whatsapp_settings');
    Route::get('/sms/logs', [SmsLogController::class,'index'])->middleware('throttle:30,1,get_sms_logs');
    Route::get('/sms/logs/export.csv', [SmsLogController::class,'export'])->middleware('throttle:5,1,get_sms_logs_export_csv');
    Route::get('/webhooks', [PlatformAdminController::class,'webhookEvents'])->middleware('throttle:30,1,get_webhooks');
    Route::post('/webhooks/{id}/retry', [PlatformAdminController::class,'retryWebhook'])->middleware('throttle:5,1,post_webhooks_id_retry');
    Route::get('/payment-methods', [AdminCatalogController::class,'index'])->middleware('throttle:30,1,get_payment_methods');
    // Platform settings (brand, contacts, website copy, sign-in and lifecycle policy) - main admin only.
    Route::get('/settings', [\App\Http\Controllers\Api\PlatformSettingsController::class,'show'])->middleware('throttle:30,1,get_admin_settings');
    Route::put('/settings/{group}', [\App\Http\Controllers\Api\PlatformSettingsController::class,'update'])->middleware('throttle:10,1,put_admin_settings_group')->whereIn('group', array_keys(\App\Services\Platform\PlatformSettings::DEFAULTS));
    Route::post('/settings/logo', [\App\Http\Controllers\Api\PlatformSettingsController::class,'uploadLogo'])->middleware('throttle:5,1,post_admin_settings_logo');
    Route::delete('/settings/logo', [\App\Http\Controllers\Api\PlatformSettingsController::class,'deleteLogo'])->middleware('throttle:5,1,delete_admin_settings_logo');
    // Social sign-in keys (Google, Facebook, Apple) - main admin only; secrets are write-only.
    Route::get('/social-login', [\App\Http\Controllers\Api\AdminSocialLoginController::class,'index'])->middleware('throttle:30,1,get_admin_social_login');
    Route::put('/social-login/{provider}', [\App\Http\Controllers\Api\AdminSocialLoginController::class,'update'])->middleware('throttle:10,1,put_admin_social_login_provider')->whereIn('provider', array_keys(\App\Services\Auth\SocialLoginService::registry()));
    // Notification triggers (which situations are announced, to whom, how, how long before) - main admin only.
    Route::get('/notification-triggers', [\App\Http\Controllers\Api\NotificationTriggerController::class,'index'])->middleware('throttle:30,1,get_admin_notification_triggers');
    Route::post('/notification-triggers', [\App\Http\Controllers\Api\NotificationTriggerController::class,'store'])->middleware('throttle:10,1,post_admin_notification_triggers');
    Route::put('/notification-triggers/{id}', [\App\Http\Controllers\Api\NotificationTriggerController::class,'update'])->middleware('throttle:20,1,put_admin_notification_triggers_id')->whereNumber('id');
    Route::delete('/notification-triggers/{id}', [\App\Http\Controllers\Api\NotificationTriggerController::class,'destroy'])->middleware('throttle:10,1,delete_admin_notification_triggers_id')->whereNumber('id');
    Route::put('/payment-methods/{id}/switch', [AdminCatalogController::class,'toggle'])->middleware('throttle:10,1,put_payment_methods_id_switch');
    // Reseller package payments: gateway keys (M-Pesa, Paystack, PayPal, SnapCashPay — entered key by key), manual activation, settlement.
    Route::get('/platform/gateways', [PlatformAdminController::class,'gateways'])->middleware('throttle:30,1,get_admin_platform_gateways');
    Route::put('/platform/gateways/{provider}', [PlatformAdminController::class,'saveGateway'])->middleware('throttle:10,1,put_admin_platform_gateways_provider')->whereIn('provider', array_keys(\App\Services\Billing\PlatformPaymentGateways::PROVIDERS));
    Route::get('/credential-fields', [PlatformAdminController::class,'credentialFields'])->middleware('throttle:30,1,get_admin_credential_fields');
    Route::post('/resellers/{resellerId}/activate', [PlatformAdminController::class,'activate'])->middleware('throttle:10,1,post_resellers_resellerid_activate')->whereNumber('resellerId');
    // ---- Console-managed services: SMTP server, AI providers and keys, reseller assistant + guide.
    $consoleSettings = \App\Http\Controllers\Api\ConsoleSettingsController::class;
    Route::get('/mail-settings', [$consoleSettings,'mail'])->middleware('throttle:30,1,get_admin_mail_settings');
    Route::put('/mail-settings', [$consoleSettings,'saveMail'])->middleware('throttle:10,1,put_admin_mail_settings');
    Route::post('/mail-settings/test', [$consoleSettings,'testMail'])->middleware('throttle:5,1,post_admin_mail_settings_test');
    Route::get('/email-template/preview', [$consoleSettings,'emailPreview'])->middleware('throttle:20,1,get_admin_email_template_preview');
    Route::get('/ai-providers', [$consoleSettings,'aiProviders'])->middleware('throttle:30,1,get_admin_ai_providers');
    Route::put('/ai-providers/{provider}', [$consoleSettings,'saveAiProvider'])->middleware('throttle:10,1,put_admin_ai_providers_provider')->where('provider', '[a-z0-9-]+');
    Route::post('/ai-providers/{provider}/test', [$consoleSettings,'testAiProvider'])->middleware('throttle:5,1,post_admin_ai_providers_provider_test')->where('provider', '[a-z0-9-]+');
    Route::get('/assistant', [$consoleSettings,'assistant'])->middleware('throttle:30,1,get_admin_assistant');
    Route::put('/assistant', [$consoleSettings,'saveAssistant'])->middleware('throttle:10,1,put_admin_assistant');
    Route::post('/assistant/ask', [$consoleSettings,'askAssistantAdmin'])->middleware('throttle:10,1,post_admin_assistant_ask');
});

Route::middleware(['auth:sanctum','block.enrolment'])->group(function () {
    Route::get('/sessions/live', [RadiusController::class,'live'])->middleware('throttle:60,1,get_sessions_live');
    Route::post('/sessions/{id}/disconnect', [RadiusController::class,'forceDisconnect'])->middleware('throttle:20,1,post_sessions_id_disconnect');
    Route::post('/auth/2fa/setup', [TwoFactorController::class,'setup'])->middleware('throttle:5,1,post_auth_2fa_setup');
    Route::post('/auth/2fa/confirm', [TwoFactorController::class,'confirm'])->middleware('throttle:8,1,post_auth_2fa_confirm');
    Route::post('/auth/2fa/disable', [TwoFactorController::class,'disable'])->middleware('throttle:5,1,post_auth_2fa_disable');
    // Connected social accounts: a provider is only ever attached to an account by its owner, while signed in.
    Route::get('/account/social', [\App\Http\Controllers\Api\SocialAuthController::class,'connections'])->middleware('throttle:30,1,get_account_social');
    Route::post('/auth/social/link-intent', [\App\Http\Controllers\Api\SocialAuthController::class,'linkIntent'])->middleware('throttle:20,1,post_auth_social_link_intent');
    Route::delete('/account/social/{id}', [\App\Http\Controllers\Api\SocialAuthController::class,'disconnect'])->whereNumber('id')->middleware('throttle:10,1,delete_account_social_id');
    Route::post('/logout', [RegistrationController::class,'logout']);
    Route::get('/sms/logs', [SmsLogController::class,'index'])->middleware('throttle:60,1,get_sms_logs');
    Route::get('/sms/logs/export.csv', [SmsLogController::class,'export'])->middleware('throttle:10,1,get_sms_logs_export_csv');
    Route::get('/sms/logs/export-all.csv', [SmsLogController::class,'export'])->middleware('throttle:5,1,get_sms_logs_export_all_csv');
});

Route::middleware(['auth:sanctum','block.enrolment'])->prefix('reseller')->group(function () use ($consoleSettings) {
    Route::get('/workspaces', [ResellerController::class,'workspaces'])->middleware('throttle:30,1,get_workspaces');
    Route::get('/summary', [ResellerController::class,'summary'])->middleware('throttle:60,1,get_summary');
    // Overview (13.03): analytics + system health only; management stays on the section pages.
    Route::get('/overview', [ResellerOverviewController::class,'show'])->middleware('throttle:30,1,get_overview');
    Route::get('/team', [TeamController::class,'index'])->middleware('throttle:30,1,get_team');
    Route::get('/preferences', [ResellerController::class,'preferences'])->middleware('throttle:30,1,get_preferences');
    Route::put('/preferences', [ResellerController::class,'updatePreferences'])->middleware(['throttle:10,1,put_preferences','reseller.role:manager']);
    Route::post('/team', [TeamController::class,'add'])->middleware(['throttle:10,1,post_team','reseller.role:manager']);
    Route::delete('/team/leave', [TeamController::class,'leave'])->middleware('throttle:3,1,delete_team_leave');
    Route::patch('/team/{userId}/role', [TeamController::class,'updateRole'])->middleware(['throttle:15,1,patch_team_userid_role','reseller.role:manager']);
    Route::patch('/team/{userId}/owner', [TeamController::class,'transferOwnership'])->middleware(['throttle:5,1,patch_team_userid_owner','reseller.role:manager']);
    Route::delete('/team/{userId}', [TeamController::class,'remove'])->middleware(['throttle:10,1,delete_team_userid','reseller.role:manager']);
    Route::get('/snapcashpay/balance', [SnapCashPayController::class,'balance'])->middleware('throttle:30,1,get_snapcashpay_balance');
    Route::get('/snapcashpay/rates', [SnapCashPayController::class,'rates'])->middleware('throttle:30,1,get_snapcashpay_rates');
    Route::post('/snapcashpay/accounts/lookup', [SnapCashPayController::class,'lookup'])->middleware(['throttle:20,1,post_snapcashpay_accounts_lookup','reseller.role:manager']);
    Route::get('/snapcashpay/transactions', [SnapCashPayController::class,'transactions'])->middleware('throttle:30,1,get_snapcashpay_transactions');
    Route::get('/reports/revenue', [ReportController::class,'revenue'])->middleware('throttle:30,1,get_reports_revenue');
    Route::get('/reports/payments', [ReportController::class,'paymentHistory'])->middleware('throttle:30,1,get_reports_payments');
    Route::get('/reports/usage', [ReportController::class,'usage'])->middleware('throttle:30,1,get_reports_usage');
    Route::get('/reports/usage.csv', [ReportController::class,'exportUsage'])->middleware('throttle:5,1,get_reports_usage_csv');
    Route::get('/reports/revenue/breakdown', [ReportController::class,'breakdown'])->middleware('throttle:30,1,get_reports_revenue_breakdown');
    Route::get('/reports/revenue/breakdown.csv', [ReportController::class,'exportBreakdown'])->middleware('throttle:5,1,get_reports_revenue_breakdown_csv');
    Route::get('/reports/top', [ReportController::class,'top'])->middleware('throttle:30,1,get_reports_top');
    Route::get('/reconciliation', [ReportController::class,'reconciliation'])->middleware('throttle:30,1,get_reconciliation');
    Route::get('/reconciliation/export.csv', [ReportController::class,'exportReconciliation'])->middleware('throttle:5,1,get_reconciliation_export_csv');
    Route::post('/payments/reconcile', [\App\Http\Controllers\Api\PaymentReconciliationController::class,'import'])->middleware(['throttle:5,1,post_payments_reconcile','reseller.role:manager']);
    Route::get('/payments/reconcile/imports', [\App\Http\Controllers\Api\PaymentReconciliationController::class,'history'])->middleware('throttle:30,1,get_payments_reconcile_imports');
    Route::get('/billing/settings', [\App\Http\Controllers\Api\InvoicingController::class,'settings'])->middleware('throttle:30,1,get_billing_settings');
    Route::put('/billing/settings', [\App\Http\Controllers\Api\InvoicingController::class,'updateSettings'])->middleware(['throttle:10,1,put_billing_settings','reseller.role:manager']);
    Route::get('/invoices', [\App\Http\Controllers\Api\InvoicingController::class,'index'])->middleware('throttle:60,1,get_invoices');
    Route::get('/invoices/vat-summary', [\App\Http\Controllers\Api\InvoicingController::class,'vatSummary'])->middleware('throttle:30,1,get_invoices_vat_summary');
    Route::post('/invoices', [\App\Http\Controllers\Api\InvoicingController::class,'store'])->middleware(['throttle:20,1,post_invoices','reseller.role:manager']);
    Route::get('/invoices/{id}', [\App\Http\Controllers\Api\InvoicingController::class,'show'])->middleware('throttle:60,1,get_invoices_id')->whereNumber('id');
    Route::post('/invoices/{id}/mark-paid', [\App\Http\Controllers\Api\InvoicingController::class,'markPaid'])->middleware(['throttle:20,1,post_invoices_id_mark_paid','reseller.role:manager'])->whereNumber('id');
    Route::post('/invoices/{id}/void', [\App\Http\Controllers\Api\InvoicingController::class,'void'])->middleware(['throttle:10,1,post_invoices_id_void','reseller.role:manager'])->whereNumber('id');
    Route::get('/billing/etims', [\App\Http\Controllers\Api\InvoicingController::class,'etimsSettings'])->middleware('throttle:30,1,get_billing_etims');
    Route::put('/billing/etims', [\App\Http\Controllers\Api\InvoicingController::class,'updateEtimsSettings'])->middleware(['throttle:10,1,put_billing_etims','reseller.role:manager']);
    Route::post('/invoices/{id}/etims', [\App\Http\Controllers\Api\InvoicingController::class,'submitEtims'])->middleware(['throttle:10,1,post_invoices_id_etims','reseller.role:manager'])->whereNumber('id');
    Route::get('/reports/payments.csv', [ReportController::class,'exportPayments'])->middleware('throttle:5,1,get_reports_payments_csv');
    Route::get('/sales-points', [NetworkController::class,'salesPoints'])->middleware('throttle:60,1,get_sales_points');
    Route::get('/sales-points/export.csv', [NetworkController::class,'exportSalesPoints'])->middleware('throttle:10,1,get_sales_points_export_csv');
    Route::post('/sales-points', [NetworkController::class,'createSalesPoint'])->middleware(['throttle:20,1,post_sales_points','reseller.role:manager']);
    Route::get('/hotspot-templates', [NetworkController::class,'hotspotTemplates'])->middleware('throttle:30,1,get_hotspot_templates');
    Route::put('/sales-points/{id}/branding', [NetworkController::class,'saveBranding'])->middleware(['throttle:20,1,put_sales_points_id_branding','reseller.role:manager']);
    Route::post('/sales-points/{id}/logo', [NetworkController::class,'uploadLogo'])->middleware(['throttle:10,1,post_sales_points_id_logo','reseller.role:manager']);
    Route::post('/sales-points/{id}/banner', [NetworkController::class,'uploadBanner'])->middleware(['throttle:10,1,post_sales_points_id_banner','reseller.role:manager']);
    Route::get('/routers', [NetworkController::class,'routers'])->middleware('throttle:60,1,get_routers');
    Route::get('/routers/export.csv', [NetworkController::class,'exportRouters'])->middleware('throttle:10,1,get_routers_export_csv');
    Route::post('/routers', [NetworkController::class,'createRouter'])->middleware(['throttle:20,1,post_routers','reseller.role:manager']);
    Route::post('/routers/transfer', [NetworkController::class,'transferSessions'])->middleware(['throttle:10,1,post_routers_transfer','reseller.role:manager']);
    Route::get('/subscription', [\App\Http\Controllers\Api\PlatformSubscriptionController::class,'overview'])->middleware('throttle:30,1,get_reseller_subscription');
    Route::post('/platform/choose-plan', [\App\Http\Controllers\Api\PlatformSubscriptionController::class,'choosePlan'])->middleware(['throttle:10,1,post_reseller_platform_choose_plan','reseller.role:manager']);
    Route::post('/subscription/invoices/{invoiceId}/pay', [\App\Http\Controllers\Api\PlatformSubscriptionController::class,'pay'])->middleware(['throttle:6,1,post_subscription_invoices_id_pay','reseller.role:manager']);
    Route::post('/subscription/invoices/{invoiceId}/paid-via-paybill', [\App\Http\Controllers\Api\PlatformSubscriptionController::class,'claimPaybill'])->middleware(['throttle:10,1,post_subscription_invoices_id_paybill','reseller.role:manager']);
    Route::patch('/routers/{id}/enabled', [NetworkController::class,'setEnabled'])->middleware(['throttle:20,1,patch_routers_id_enabled','reseller.role:manager']);
    Route::post('/routers/{id}/rotate-credentials', [NetworkController::class,'rotateRouterCredentials'])->middleware(['throttle:5,1,post_routers_id_rotate_credentials','reseller.role:manager']);
    Route::post('/routers/{id}/heartbeat-agent', [NetworkController::class,'installHeartbeatAgent'])->middleware(['throttle:10,1,post_routers_id_heartbeat_agent','reseller.role:manager']);
    Route::get('/routers/{id}/snapshots', [NetworkController::class,'snapshots'])->middleware('throttle:60,1,get_routers_id_snapshots');
    Route::post('/routers/{id}/snapshots', [NetworkController::class,'captureSnapshot'])->middleware('throttle:6,1,post_routers_id_snapshots','reseller.role:operator');
    Route::get('/routers/{id}/snapshots/diff', [NetworkController::class,'snapshotDiff'])->middleware('throttle:30,1,get_routers_id_snapshots_diff');
    Route::get('/routers/{id}/snapshots/{snapshot}', [NetworkController::class,'downloadSnapshot'])->middleware('throttle:30,1,get_routers_id_snapshots_snapshot');
    Route::delete('/routers/{id}/snapshots/{snapshot}', [NetworkController::class,'deleteSnapshot'])->middleware('throttle:10,1,delete_routers_id_snapshots_snapshot','reseller.role:manager');
    Route::get('/vouchers', [VoucherController::class,'index'])->middleware('throttle:60,1,get_vouchers');
    Route::get('/vouchers/export.csv', [VoucherController::class,'export'])->middleware('throttle:10,1,get_vouchers_export_csv');
    Route::post('/vouchers', [VoucherController::class,'generate'])->middleware(['throttle:10,1,post_vouchers','reseller.role:operator']);
    Route::get('/payments/{reference}', [CheckoutController::class,'status'])->middleware('throttle:60,1,get_payments_reference');
    Route::get('/packages', [ResellerController::class,'packages'])->middleware('throttle:60,1,get_packages');
    Route::get('/packages/export.csv', [ResellerController::class,'exportPackages'])->middleware('throttle:10,1,get_packages_export_csv');
    Route::post('/packages', [ResellerController::class,'createPackage'])->middleware(['throttle:20,1,post_packages','reseller.role:manager']);
    Route::put('/packages/{id}', [ResellerController::class,'updatePackage'])->middleware(['throttle:30,1,put_packages_id','reseller.role:manager']);
    Route::delete('/packages/{id}', [ResellerController::class,'disablePackage'])->middleware(['throttle:20,1,delete_packages_id','reseller.role:manager']);
    Route::get('/clients', [ResellerController::class,'clients'])->middleware('throttle:60,1,get_clients');
    Route::get('/clients/export.csv', [ResellerController::class,'exportClients'])->middleware('throttle:10,1,get_clients_export_csv');
    Route::get('/sms/providers', [SmsController::class,'settings']);
    Route::put('/sms/providers/{provider}', [SmsController::class,'save'])->middleware('reseller.role:manager');
    Route::post('/sms/active-sender', [SmsController::class,'activate'])->middleware('reseller.role:manager');
    Route::post('/sms/send', [SmsController::class,'send'])->middleware(['throttle:10,1,post_sms_send','reseller.role:operator']);
    Route::get('/notifications/templates', [NotificationController::class,'templates'])->middleware('throttle:60,1,get_notifications_templates');
    // ---- Master feature set (Reseller 41–130): account/security/API keys, notifications, digests, onboarding, packages, payments, routers, RADIUS, themes, portal analytics, A/B, speed tests, guest passes, referrals, domains, sandbox, KPIs, comparisons, reports, alerts, SLA.
    $ops = \App\Http\Controllers\Api\ResellerOperationsController::class;
    Route::get('/account', [$ops,'account'])->middleware('throttle:30,1,get_reseller_account');
    Route::put('/account', [$ops,'updateAccount'])->middleware('throttle:10,1,put_reseller_account');
    Route::get('/account/security', [$ops,'security'])->middleware('throttle:30,1,get_reseller_account_security');
    Route::put('/account/security', [$ops,'updateSecurity'])->middleware('throttle:10,1,put_reseller_account_security');
    Route::post('/account/kyc', [$ops,'submitKyc'])->middleware('throttle:5,1,post_reseller_account_kyc');
    Route::get('/account/sessions', [$ops,'sessions'])->middleware('throttle:30,1,get_reseller_account_sessions');
    Route::delete('/account/sessions/{id}', [$ops,'revokeSession'])->middleware('throttle:10,1,delete_reseller_account_sessions_id')->whereNumber('id');
    Route::get('/account/login-events', [$ops,'loginEvents'])->middleware('throttle:30,1,get_reseller_account_login_events');
    Route::get('/api-keys', [$ops,'apiKeys'])->middleware('throttle:30,1,get_reseller_api_keys');
    Route::post('/api-keys', [$ops,'createApiKey'])->middleware('throttle:10,1,post_reseller_api_keys');
    Route::delete('/api-keys/{id}', [$ops,'revokeApiKey'])->middleware('throttle:10,1,delete_reseller_api_keys_id')->whereNumber('id');
    Route::get('/notifications', [$ops,'notifications'])->middleware('throttle:60,1,get_reseller_notifications');
    Route::post('/notifications/{id}/read', [$ops,'markNotificationRead'])->middleware('throttle:30,1,post_reseller_notifications_read')->whereNumber('id');
    Route::post('/notifications/read-all', [$ops,'markAllNotificationsRead'])->middleware('throttle:10,1,post_reseller_notifications_read_all');
    Route::get('/digest', [$ops,'digest'])->middleware('throttle:30,1,get_reseller_digest');
    Route::put('/digest', [$ops,'updateDigest'])->middleware('throttle:10,1,put_reseller_digest');
    Route::get('/onboarding', [$ops,'onboarding'])->middleware('throttle:30,1,get_reseller_onboarding');
    Route::post('/onboarding/{step}/complete', [$ops,'completeOnboardingStep'])->middleware('throttle:20,1,post_reseller_onboarding_complete');
    Route::post('/packages/{id}/clone', [$ops,'clonePackage'])->middleware('throttle:10,1,post_reseller_packages_clone')->whereNumber('id');
    Route::post('/packages/bulk', [$ops,'bulkPackages'])->middleware('throttle:10,1,post_reseller_packages_bulk');
    Route::get('/bulk', [$ops,'bulkLog'])->middleware('throttle:30,1,get_reseller_bulk');
    Route::get('/package-payment-methods', [$ops,'packagePaymentMethods'])->middleware('throttle:30,1,get_reseller_package_payment_methods');
    Route::put('/package-payment-methods', [$ops,'setPackagePaymentMethod'])->middleware('throttle:30,1,put_reseller_package_payment_methods');
    Route::post('/payment-methods/{code}/test', [$ops,'testPaymentMethod'])->middleware('throttle:10,1,post_reseller_payment_methods_test');
    Route::post('/payments/{id}/retry', [$ops,'retryPayment'])->middleware('throttle:10,1,post_reseller_payments_retry')->whereNumber('id');
    Route::get('/payment-retries', [$ops,'paymentRetries'])->middleware('throttle:30,1,get_reseller_payment_retries');
    Route::get('/refunds', [$ops,'refunds'])->middleware('throttle:30,1,get_reseller_refunds');
    Route::post('/refunds', [$ops,'requestRefund'])->middleware('throttle:10,1,post_reseller_refunds');
    Route::get('/reconciliation', [$ops,'reconciliation'])->middleware('throttle:15,1,get_reseller_reconciliation');
    Route::post('/routers/{id}/remote-command', [$ops,'remoteCommand'])->middleware('throttle:10,1,post_reseller_routers_remote_command')->whereNumber('id');
    Route::post('/routers/{id}/detect', [$ops,'detectRouter'])->middleware('throttle:6,1,post_reseller_routers_detect')->whereNumber('id');
    Route::put('/routers/{id}/type', [$ops,'setRouterType'])->middleware('throttle:20,1,put_reseller_routers_type')->whereNumber('id');
    Route::post('/routers/{id}/sync-profiles', [$ops,'syncProfiles'])->middleware('throttle:6,1,post_reseller_routers_sync_profiles')->whereNumber('id');
    Route::get('/shaping-profiles', [$ops,'shapingProfiles'])->middleware('throttle:60,1,get_reseller_shaping_profiles');
    Route::post('/routers/{id}/failover', [$ops,'failover'])->middleware('throttle:10,1,post_reseller_routers_failover')->whereNumber('id');
    Route::get('/router-sync-runs', [$ops,'syncRuns'])->middleware('throttle:30,1,get_reseller_router_sync_runs');
    Route::get('/radius/overview', [$ops,'radiusOverview'])->middleware('throttle:30,1,get_reseller_radius_overview');
    Route::post('/radius/sync', [$ops,'radiusSync'])->middleware('throttle:10,1,post_reseller_radius_sync');
    Route::post('/routers/{id}/radius/reconcile', [$ops,'radiusReconcile'])->middleware('throttle:10,1,post_reseller_routers_radius_reconcile')->whereNumber('id');
    Route::post('/radius/cleanup', [$ops,'radiusCleanup'])->middleware('throttle:6,1,post_reseller_radius_cleanup');
    Route::get('/radius/export.csv', [$ops,'radiusExport'])->middleware('throttle:5,1,get_reseller_radius_export_csv');
    Route::get('/themes/versions', [$ops,'themeVersions'])->middleware('throttle:30,1,get_reseller_themes_versions');
    Route::post('/themes/versions', [$ops,'publishThemeVersion'])->middleware('throttle:10,1,post_reseller_themes_versions');
    Route::post('/themes/versions/{id}/activate', [$ops,'activateThemeVersion'])->middleware('throttle:10,1,post_reseller_themes_versions_activate')->whereNumber('id');
    Route::get('/themes/qr', [$ops,'qr'])->middleware('throttle:15,1,get_reseller_themes_qr');
    Route::get('/portal/analytics', [$ops,'portalAnalytics'])->middleware('throttle:30,1,get_reseller_portal_analytics');
    Route::post('/ab-tests/{id}/conclude', [$ops,'concludeAbTest'])->middleware('throttle:10,1,post_reseller_ab_tests_conclude')->whereNumber('id');
    Route::get('/speed-tests', [$ops,'speedTests'])->middleware('throttle:30,1,get_reseller_speed_tests');
    Route::get('/guest-passes', [$ops,'guestPasses'])->middleware('throttle:30,1,get_reseller_guest_passes');
    Route::post('/guest-passes', [$ops,'createGuestPasses'])->middleware('throttle:10,1,post_reseller_guest_passes');
    Route::get('/referral-links', [$ops,'referralLinks'])->middleware('throttle:30,1,get_reseller_referral_links');
    Route::post('/referral-links', [$ops,'createReferralLink'])->middleware('throttle:10,1,post_reseller_referral_links');
    Route::get('/custom-domains', [$ops,'customDomains'])->middleware('throttle:30,1,get_reseller_custom_domains');
    Route::post('/custom-domains', [$ops,'addCustomDomain'])->middleware('throttle:10,1,post_reseller_custom_domains');
    Route::put('/custom-domains/{id}', [$ops,'updateCustomDomain'])->middleware('throttle:10,1,put_reseller_custom_domains_id')->whereNumber('id');
    Route::post('/custom-domains/{id}/verify', [$ops,'verifyCustomDomain'])->middleware('throttle:10,1,post_reseller_custom_domains_verify')->whereNumber('id');
    Route::post('/custom-domains/{id}/check', [$ops,'checkCustomDomain'])->middleware('throttle:10,1,post_reseller_custom_domains_check')->whereNumber('id');
    Route::post('/custom-domains/{id}/primary', [$ops,'primaryCustomDomain'])->middleware('throttle:10,1,post_reseller_custom_domains_primary')->whereNumber('id');
    Route::delete('/custom-domains/{id}', [$ops,'deleteCustomDomain'])->middleware('throttle:10,1,delete_reseller_custom_domains_id')->whereNumber('id');
    Route::get('/sandbox', [$ops,'sandboxTransactions'])->middleware('throttle:30,1,get_reseller_sandbox');
    Route::post('/sandbox', [$ops,'sandboxTransaction'])->middleware('throttle:30,1,post_reseller_sandbox');
    Route::get('/kpis', [$ops,'kpis'])->middleware('throttle:30,1,get_reseller_kpis');
    Route::get('/analytics/compare', [$ops,'compare'])->middleware('throttle:30,1,get_reseller_analytics_compare');
    Route::get('/analytics/realtime', [$ops,'realtimeMap'])->middleware('throttle:60,1,get_reseller_analytics_realtime');
    Route::get('/reports/run', [$ops,'reportRun'])->middleware('throttle:10,1,get_reseller_reports_run');
    Route::get('/alerts', [$ops,'alertsEvaluate'])->middleware('throttle:15,1,get_reseller_alerts');
    Route::get('/sla', [$ops,'slaDesk'])->middleware('throttle:30,1,get_reseller_sla');
    Route::get('/email-previews', [$ops,'emailPreviews'])->middleware('throttle:30,1,get_reseller_email_previews');
    Route::post('/email-previews/{id}/send', [$ops,'emailSend'])->middleware('throttle:5,1,post_reseller_email_previews_send')->whereNumber('id');
    Route::put('/sales-points/{id}', [$ops,'updateSalesPoint'])->middleware('throttle:20,1,put_reseller_sales_points_id')->whereNumber('id');
    Route::post('/whatsapp/test-connection', [$ops,'whatsappTest'])->middleware('throttle:5,1,post_reseller_whatsapp_test_connection');
    // Generic record sets owned by the reseller (A/B, alerts, schedules, coupons, receipt templates, walled garden, KPIs, MAC allow-list, preferences, notifications, shaping profiles, remote commands, webhook subscriptions, report runs).
    $resellerRecords = array_keys(\App\Support\RecordCatalog::resellerResources());
    $recordCtl = \App\Http\Controllers\Api\RecordController::class;
    Route::get('/records/{resource}', [$recordCtl,'index'])->middleware('throttle:60,1,get_reseller_records')->whereIn('resource', $resellerRecords);
    Route::get('/records/{resource}/export.csv', [$recordCtl,'export'])->middleware('throttle:10,1,get_reseller_records_csv')->whereIn('resource', $resellerRecords);
    Route::get('/records/{resource}/{id}', [$recordCtl,'show'])->middleware('throttle:60,1,get_reseller_records_id')->whereIn('resource', $resellerRecords)->whereNumber('id');
    Route::post('/records/{resource}', [$recordCtl,'store'])->middleware('throttle:30,1,post_reseller_records')->whereIn('resource', $resellerRecords);
    Route::put('/records/{resource}/{id}', [$recordCtl,'update'])->middleware('throttle:30,1,put_reseller_records_id')->whereIn('resource', $resellerRecords)->whereNumber('id');
    Route::patch('/records/{resource}/{id}/toggle', [$recordCtl,'toggle'])->middleware('throttle:30,1,patch_reseller_records_toggle')->whereIn('resource', $resellerRecords)->whereNumber('id');
    Route::delete('/records/{resource}/{id}', [$recordCtl,'destroy'])->middleware('throttle:20,1,delete_reseller_records_id')->whereIn('resource', $resellerRecords)->whereNumber('id');
    Route::put('/notifications/templates/{event}', [NotificationController::class,'updateTemplate'])->middleware(['throttle:30,1,put_notifications_templates_event','reseller.role:manager']);
    Route::post('/notifications/templates/{event}/reset', [NotificationController::class,'resetTemplate'])->middleware(['throttle:10,1,post_notifications_templates_event_reset','reseller.role:manager']);
    Route::post('/notifications/preview', [NotificationController::class,'preview'])->middleware('throttle:30,1,post_notifications_preview');
    Route::get('/whatsapp/settings', [NotificationController::class,'whatsappSettings'])->middleware('throttle:30,1,get_whatsapp_settings');
    Route::put('/whatsapp/settings', [NotificationController::class,'saveWhatsapp'])->middleware(['throttle:5,1,put_whatsapp_settings','reseller.role:manager']);
    Route::post('/whatsapp/test', [NotificationController::class,'testWhatsapp'])->middleware(['throttle:5,1,post_whatsapp_test','reseller.role:operator']);
    Route::get('/campaigns', [NotificationController::class,'campaigns'])->middleware('throttle:60,1,get_campaigns');
    Route::get('/campaigns/audience', [NotificationController::class,'audienceCount'])->middleware('throttle:30,1,get_campaigns_audience');
    Route::post('/campaigns', [NotificationController::class,'createCampaign'])->middleware(['throttle:10,1,post_campaigns','reseller.role:manager']);
    Route::post('/campaigns/{id}/cancel', [NotificationController::class,'cancelCampaign'])->middleware(['throttle:10,1,post_campaigns_id_cancel','reseller.role:manager']);
    Route::get('/tickets', [ResellerController::class,'tickets'])->middleware('throttle:60,1,get_tickets');
    Route::get('/tickets/export.csv', [ResellerController::class,'exportTickets'])->middleware('throttle:10,1,get_tickets_export_csv');
    Route::patch('/tickets/{id}', [ResellerController::class,'respondToTicket'])->middleware(['throttle:30,1,patch_tickets_id','reseller.role:operator']);
    Route::get('/privacy-requests', [ResellerController::class,'privacyRequests'])->middleware('throttle:30,1,get_privacy_requests');
    Route::post('/clients/{clientId}/checkout', [CheckoutController::class,'start'])->middleware(['throttle:10,1,post_clients_clientid_checkout','reseller.role:operator']);
    Route::post('/clients/{clientId}/mpesa-stk', [MpesaController::class,'stk'])->middleware(['throttle:10,1,post_clients_clientid_mpesa_stk','reseller.role:operator']);
    Route::post('/clients', [ResellerController::class,'createClient'])->middleware(['throttle:20,1,post_clients','reseller.role:operator']);
    Route::patch('/clients/{id}', [ResellerController::class,'updateClient'])->middleware(['throttle:30,1,patch_clients_id','reseller.role:operator']);
    Route::patch('/clients/{id}/status', [ResellerController::class,'setClientStatus'])->middleware(['throttle:30,1,patch_clients_id_status','reseller.role:manager']);
    Route::get('/payment-methods', [ResellerController::class,'methods'])->middleware('throttle:60,1,get_payment_methods');
    Route::get('/credential-fields', [ResellerController::class,'credentialFields'])->middleware('throttle:60,1,get_reseller_credential_fields');
    Route::get('/payment-aggregators', [ResellerController::class,'aggregators'])->middleware('throttle:30,1,get_payment_aggregators');
    Route::put('/payment-methods/{code}', [ResellerController::class,'activateMethod'])->middleware(['throttle:15,1,put_payment_methods_code','reseller.role:manager']);
    Route::delete('/payment-methods/{code}', [ResellerController::class,'disableMethod'])->middleware(['throttle:15,1,delete_payment_methods_code','reseller.role:manager']);
    // ---- Setup assistant: answers from the platform's own guide, optionally through the activated AI provider.
    Route::get('/assistant', [$consoleSettings,'assistantStatus'])->middleware('throttle:30,1,get_reseller_assistant');
    Route::post('/assistant/ask', [$consoleSettings,'assistantAsk'])->middleware('throttle:10,1,post_reseller_assistant_ask');
});
// EXTENDED FEATURES:BEGIN
// Extended feature specification (sections AJ-AZ): insights, actions, portal extensions, public trust pages
$extInsight = \App\Http\Controllers\Api\ExtensionInsightController::class;
$extOps = \App\Http\Controllers\Api\ExtensionOpsController::class;
$portalExtX = \App\Http\Controllers\Api\PortalExtensionController::class;
Route::get('/public/ext/info', [$portalExtX,'publicInfo'])->middleware('throttle:60,1,get_public_ext_info');
Route::get('/public/ext/legal/{kind}', [$portalExtX,'legal'])->middleware('throttle:60,1,get_public_ext_legal_kind');
Route::post('/public/ext/dsr', [$portalExtX,'dsrRequest'])->middleware('throttle:3,1,post_public_ext_dsr');
Route::get('/investor/{token}', [$portalExtX,'investor'])->middleware('throttle:30,1,get_investor_token')->where('token', '[A-Za-z0-9]{16,64}');

// SCIM v2 provisioning (extended feature specification AM.163): bearer token per directory (hash-verified in ScimController).
Route::prefix('scim/v2')->middleware('throttle:120,1,scim')->group(function () {
    Route::get('/ServiceProviderConfig', [\App\Http\Controllers\Api\ScimController::class, 'serviceProviderConfig']);
    Route::get('/ResourceTypes', [\App\Http\Controllers\Api\ScimController::class, 'resourceTypes']);
    Route::get('/Schemas', [\App\Http\Controllers\Api\ScimController::class, 'schemas']);
    Route::get('/Users', [\App\Http\Controllers\Api\ScimController::class, 'listUsers']);
    Route::post('/Users', [\App\Http\Controllers\Api\ScimController::class, 'createUser']);
    Route::get('/Users/{id}', [\App\Http\Controllers\Api\ScimController::class, 'getUser'])->whereNumber('id');
    Route::patch('/Users/{id}', [\App\Http\Controllers\Api\ScimController::class, 'patchUser'])->whereNumber('id');
    Route::put('/Users/{id}', [\App\Http\Controllers\Api\ScimController::class, 'patchUser'])->whereNumber('id');
    Route::delete('/Users/{id}', [\App\Http\Controllers\Api\ScimController::class, 'deactivateUser'])->whereNumber('id');
    Route::get('/Groups', [\App\Http\Controllers\Api\ScimController::class, 'listGroups']);
    Route::get('/Groups/{id}', [\App\Http\Controllers\Api\ScimController::class, 'getGroup'])->whereNumber('id');
    Route::patch('/Groups/{id}', [\App\Http\Controllers\Api\ScimController::class, 'patchGroup'])->whereNumber('id');
});
Route::get('/portal/{slug}/ext/recommendations', [$portalExtX,'recommendations'])->middleware('throttle:60,1,get_portal_slug_ext_recommendations');
Route::get('/portal/{slug}/ext/info', [$portalExtX,'info'])->middleware('throttle:60,1,get_portal_slug_ext_info');
Route::get('/portal/{slug}/ext/faq', [$portalExtX,'faq'])->middleware('throttle:60,1,get_portal_slug_ext_faq');
Route::post('/portal/{slug}/ext/chat', [$portalExtX,'chat'])->middleware('throttle:20,1,post_portal_slug_ext_chat');
Route::post('/portal/{slug}/ext/nps', [$portalExtX,'nps'])->middleware('throttle:10,1,post_portal_slug_ext_nps');
Route::post('/portal/{slug}/ext/feedback', [$portalExtX,'feedback'])->middleware('throttle:10,1,post_portal_slug_ext_feedback');
Route::post('/portal/{slug}/ext/track', [$portalExtX,'track'])->middleware('throttle:60,1,post_portal_slug_ext_track');
Route::get('/portal/ext/session', [$portalExtX,'session'])->middleware('throttle:60,1,get_portal_ext_session');
Route::post('/portal/ext/session/pause', [$portalExtX,'pause'])->middleware('throttle:10,1,post_portal_ext_session_pause');
Route::post('/portal/ext/session/resume', [$portalExtX,'resume'])->middleware('throttle:10,1,post_portal_ext_session_resume');
Route::post('/portal/ext/session/extend', [$portalExtX,'extend'])->middleware('throttle:10,1,post_portal_ext_session_extend');
Route::get('/portal/ext/loyalty', [$portalExtX,'loyalty'])->middleware('throttle:30,1,get_portal_ext_loyalty');
Route::post('/portal/ext/loyalty/redeem', [$portalExtX,'redeemPoints'])->middleware('throttle:10,1,post_portal_ext_loyalty_redeem');
Route::get('/portal/ext/wallet', [$portalExtX,'wallet'])->middleware('throttle:30,1,get_portal_ext_wallet');
Route::get('/portal/ext/family', [$portalExtX,'family'])->middleware('throttle:30,1,get_portal_ext_family');
Route::post('/portal/ext/family', [$portalExtX,'addFamilyMember'])->middleware('throttle:10,1,post_portal_ext_family');
Route::delete('/portal/ext/family/{id}', [$portalExtX,'removeFamilyMember'])->middleware('throttle:10,1,delete_portal_ext_family_id')->whereNumber('id');
Route::get('/portal/ext/devices', [$portalExtX,'devices'])->middleware('throttle:30,1,get_portal_ext_devices');
Route::post('/portal/ext/devices/trust', [$portalExtX,'trustDevice'])->middleware('throttle:10,1,post_portal_ext_devices_trust');
Route::delete('/portal/ext/devices/{id}', [$portalExtX,'revokeDevice'])->middleware('throttle:10,1,delete_portal_ext_devices_id')->whereNumber('id');
Route::post('/portal/ext/push/subscribe', [$portalExtX,'pushSubscribe'])->middleware('throttle:5,1,post_portal_ext_push_subscribe');
Route::post('/portal/ext/push/test', [$portalExtX,'pushTest'])->middleware('throttle:3,1,post_portal_ext_push_test');
Route::post('/portal/ext/schedule', [$portalExtX,'schedulePurchase'])->middleware('throttle:10,1,post_portal_ext_schedule');
Route::get('/portal/ext/schedules', [$portalExtX,'schedules'])->middleware('throttle:30,1,get_portal_ext_schedules');
Route::delete('/portal/ext/schedules/{id}', [$portalExtX,'cancelSchedule'])->middleware('throttle:10,1,delete_portal_ext_schedules_id')->whereNumber('id');
Route::get('/portal/ext/usage', [$portalExtX,'usage'])->middleware('throttle:30,1,get_portal_ext_usage');
Route::get('/portal/ext/offers', [$portalExtX,'offers'])->middleware('throttle:30,1,get_portal_ext_offers');
Route::get('/portal/{slug}/ext/insights', [$portalExtX,'insights'])->middleware('throttle:30,1,get_portal_slug_ext_insights');
Route::get('/portal/{slug}/ext/grace-offer', [$portalExtX,'graceOffer'])->middleware('throttle:30,1,get_portal_slug_ext_grace_offer');
Route::get('/portal/{slug}/ext/upgrade/quote', [$portalExtX,'upgradeQuote'])->middleware('throttle:30,1,get_portal_slug_ext_upgrade_quote');
Route::post('/portal/{slug}/ext/paybill/verify', [$portalExtX,'paybillVerify'])->middleware('throttle:10,1,post_portal_slug_ext_paybill_verify');
$twoFactor = \App\Http\Controllers\Api\TwoFactorController::class;
Route::post('/auth/webauthn/options', [$twoFactor,'webauthnAssertOptions'])->middleware('throttle:8,1,post_auth_webauthn_options');
Route::post('/auth/webauthn/verify', [$twoFactor,'webauthnVerify'])->middleware('throttle:8,1,post_auth_webauthn_verify');
Route::middleware(['auth:sanctum','block.enrolment','main.admin'])->prefix('admin')->group(function () use ($extInsight, $extOps, $twoFactor) {
    Route::get('/insights/{key}', [$extInsight,'admin'])->middleware('throttle:240,1,get_admin_insights_key')->where('key', '[a-z0-9_]+');
    Route::get('/ext/{action}', [$extOps,'adminGet'])->middleware('throttle:30,1,get_admin_ext_action')->where('action', '[A-Za-z0-9_./-]+');
    Route::post('/ext/{action}', [$extOps,'adminPost'])->middleware('throttle:30,1,post_admin_ext_action')->where('action', '[A-Za-z0-9_./-]+');
    Route::post('/auth/webauthn/options', [$twoFactor,'webauthnOptions'])->middleware('throttle:5,1,post_admin_auth_webauthn_options');
    Route::post('/auth/webauthn/register', [$twoFactor,'webauthnRegister'])->middleware('throttle:5,1,post_admin_auth_webauthn_register');
});
Route::middleware(['auth:sanctum','block.enrolment'])->prefix('reseller')->group(function () use ($extInsight, $extOps) {
    Route::get('/insights/{key}', [$extInsight,'reseller'])->middleware('throttle:240,1,get_reseller_insights_key')->where('key', '[a-z0-9_]+');
    Route::get('/ext/{action}', [$extOps,'resellerGet'])->middleware('throttle:60,1,get_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');
    Route::post('/ext/{action}', [$extOps,'resellerPost'])->middleware('throttle:30,1,post_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');
    Route::put('/ext/{action}', [$extOps,'resellerPut'])->middleware('throttle:30,1,put_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');
    Route::delete('/ext/{action}', [$extOps,'resellerDelete'])->middleware('throttle:20,1,delete_reseller_ext_action')->where('action', '[A-Za-z0-9_./-]+');
});
// EXTENDED FEATURES:END
Route::post('/webhooks/snapcashpay', [WebhookController::class, 'snapcashpay'])->middleware('throttle:60,1,post_webhooks_snapcashpay');
Route::post('/webhooks/{provider}', [WebhookController::class, 'aggregator'])->middleware('throttle:120,1,post_webhooks_provider');

Route::get('/health', function () {
    $database = 'unavailable';
    try { DB::connection()->getPdo(); $database = 'ok'; } catch (Throwable) {}
    return response()->json(['status' => $database === 'ok' ? 'ok' : 'degraded', 'database' => $database, 'time' => now()->toIso8601String()], $database === 'ok' ? 200 : 503);
})->name('api.health');
