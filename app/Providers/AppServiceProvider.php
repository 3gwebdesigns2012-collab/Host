<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Providers;

use App\Contracts\AiAssistantInterface;
use App\Contracts\ImageEnhancerInterface;
use App\Contracts\KycProviderInterface;
use App\Contracts\SmsProviderInterface;
use App\Models\CmsPage;
use App\Models\Setting;
use App\Models\User;
use App\Observers\UserWhmcsSyncObserver;
use App\Services\AiAssistantService;
use App\Services\DeploymentUpgradeService;
use App\Services\ManualKycService;
use App\Services\ReplicateImageEnhancerService;
use App\Services\Sms\SmsManager;
use App\Services\TenantManager;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use App\Support\BrandingConfig;
use App\Support\SiteUrl;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Load global tenant() / site_url() / tenant_url() / tenant_money() helpers directly (works on FTP deploy without composer dump-autoload)
        $siteUrlFile = app_path('Support/SiteUrl.php');
        if (is_file($siteUrlFile)) {
            require_once $siteUrlFile;
        }
        $tenantHelpers = app_path('Support/tenant_helpers.php');
        if (is_file($tenantHelpers)) {
            require_once $tenantHelpers;
        }

        $this->app->singleton(TenantManager::class, static fn () => new TenantManager());
        $this->app->bind(KycProviderInterface::class, ManualKycService::class);
        $this->app->bind(ImageEnhancerInterface::class, ReplicateImageEnhancerService::class);
        $this->app->bind(AiAssistantInterface::class, AiAssistantService::class);
        $this->app->bind(SmsProviderInterface::class, static fn ($app) => $app->make(SmsManager::class)->provider());
    }

    public function boot(): void
    {
        // Enforce MySQL / MariaDB ONLY policy (strip Laravel 12 framework-merged drivers)
        Config::set('database.connections', array_intersect_key(
            (array) config('database.connections', []),
            ['mysql' => true, 'mariadb' => true]
        ));

        // Before the web installer finishes creating MySQL tables, fall back to DB-free
        // file session/cache and sync queue so GET / and GET /install never return HTTP 500.
        if (! DeploymentUpgradeService::isInstalled() && ! $this->app->runningUnitTests()) {
            Config::set('session.driver', 'file');
            Config::set('cache.default', 'file');
            Config::set('queue.default', 'sync');
        }

        Paginator::useTailwind();

        // WHMCS identity mirror: every Laravel user gets its tblclients row
        // (fail-soft pre-install; see WHMCS-INTEGRATION.md §3).
        User::observe(UserWhmcsSyncObserver::class);

        // Stamp last_login_at, last_login_ip & last_seen_at across every auth guard/method
        Event::listen(Login::class, static function (Login $event): void {
            try {
                if (isset($event->user->id)) {
                    $payload = [
                        'last_login_at' => now(),
                        'last_login_ip' => request()->ip(),
                    ];
                    if (Schema::hasColumn('users', 'last_seen_at')) {
                        $payload['last_seen_at'] = now();
                    }
                    DB::table('users')->where('id', $event->user->id)->update($payload);
                }
            } catch (Throwable) {
                // Pre-migration safety
            }
        });

        $this->hydrateRuntimeConfigFromDatabase();
        $this->shareGlobalViewVariables();
        $this->registerMultiTenantQueueHooks();
    }

    /**
     * Propagate tenant_id inside queued job payloads and rehydrate tenant context on execution.
     */
    protected function registerMultiTenantQueueHooks(): void
    {
        try {
            Queue::createPayloadUsing(function () {
                if (! $this->app->bound(TenantManager::class)) {
                    return [];
                }
                $t = $this->app->make(TenantManager::class)->current();

                return $t ? ['tenant_id' => (int) $t->id] : [];
            });

            Queue::before(function (JobProcessing $event): void {
                try {
                    $payload = $event->job->payload();
                    $tid = (int) ($payload['tenant_id'] ?? 0);
                    if ($tid > 0 && Schema::hasTable('tenants')) {
                        $tenant = \App\Models\Tenant::query()->with('branding')->find($tid);
                        if ($tenant) {
                            $this->app->make(TenantManager::class)->setCurrent($tenant);
                        }
                    }
                } catch (Throwable) {
                }
            });
        } catch (Throwable) {
        }
    }

    /**
     * Load admin-managed settings stored in MySQL `settings` table into Laravel runtime config
     * (SMTP mail, App URL/Name, Socialite OAuth credentials, SMS keys, AI keys, Payments).
     */
    protected function hydrateRuntimeConfigFromDatabase(): void
    {
        if (! DeploymentUpgradeService::isInstalled()) {
            return;
        }

        try {
            if (! Schema::hasTable('settings')) {
                return;
            }

            if ($siteName = Setting::getValue('general.site_name')) {
                Config::set('app.name', (string) $siteName);
            }
            // Dynamically resolve app.url: never let a stale DB general.app_url override a live HTTP request on a different domain
            $reqOrigin = SiteUrl::requestBaseUrl();
            $dbAppUrl = trim((string) Setting::getValue('general.app_url', ''));
            if ($reqOrigin !== null && (! $this->app->runningUnitTests() || ! in_array(SiteUrl::normalizeHost($reqOrigin, true), ['localhost', '127.0.0.1'], true))) {
                Config::set('app.url', $reqOrigin);
                Config::set('filesystems.disks.public.url', $reqOrigin.'/storage');
                Config::set('import.company.website', $reqOrigin);
            } elseif (SiteUrl::isValidHttpUrl($dbAppUrl) && ! SiteUrl::isLegacyDomain($dbAppUrl)) {
                $cleanDbUrl = rtrim($dbAppUrl, '/');
                Config::set('app.url', $cleanDbUrl);
                Config::set('filesystems.disks.public.url', $cleanDbUrl.'/storage');
                Config::set('import.company.website', $cleanDbUrl);
            } elseif (SiteUrl::isValidHttpUrl((string) config('app.url'))) {
                $cleanCfgUrl = rtrim((string) config('app.url'), '/');
                Config::set('filesystems.disks.public.url', $cleanCfgUrl.'/storage');
                Config::set('import.company.website', $cleanCfgUrl);
            }
            if ($tz = Setting::getValue('general.timezone')) {
                Config::set('app.timezone', (string) $tz);
            }

            // Dynamic SMTP Mail Configuration
            if ($mailer = Setting::getValue('smtp.mailer')) {
                Config::set('mail.default', (string) $mailer);
            }
            if ($host = Setting::getValue('smtp.host')) {
                Config::set('mail.mailers.smtp.host', (string) $host);
            }
            if ($port = Setting::getValue('smtp.port')) {
                Config::set('mail.mailers.smtp.port', (int) $port);
            }
            if ($user = Setting::getValue('smtp.username')) {
                Config::set('mail.mailers.smtp.username', (string) $user);
            }
            if ($pass = Setting::getValue('smtp.password')) {
                Config::set('mail.mailers.smtp.password', (string) $pass);
            }
            if ($enc = Setting::getValue('smtp.encryption')) {
                Config::set('mail.mailers.smtp.encryption', $enc === 'none' ? null : (string) $enc);
            }
            if ($fromAddr = Setting::getValue('smtp.from_address')) {
                Config::set('mail.from.address', (string) $fromAddr);
            } elseif (
                ($smtpUser = trim((string) config('mail.mailers.smtp.username', ''))) !== ''
                && filter_var($smtpUser, FILTER_VALIDATE_EMAIL)
                && in_array(strtolower(trim((string) config('mail.from.address', ''))), ['', 'noreply@localhost'], true)
            ) {
                Config::set('mail.from.address', $smtpUser);
            } elseif (in_array(strtolower(trim((string) config('mail.from.address', ''))), ['', 'noreply@localhost'], true)) {
                Config::set('mail.from.address', SiteUrl::email('noreply'));
            }
            if ($fromName = Setting::getValue('smtp.from_name')) {
                Config::set('mail.from.name', (string) $fromName);
            }
            if (trim((string) config('kenya.support_email', '')) === '') {
                Config::set('kenya.support_email', SiteUrl::email('info'));
            }
            if ((int) config('mail.mailers.smtp.timeout', 0) <= 0) {
                Config::set('mail.mailers.smtp.timeout', max(3, (int) env('MAIL_TIMEOUT', 8)));
            }

            // Dynamic Social Login (Google, Facebook, Apple)
            foreach (['google', 'facebook', 'apple'] as $provider) {
                $cid = Setting::getValue("social.{$provider}_client_id");
                $csec = Setting::getValue("social.{$provider}_client_secret");
                $redir = Setting::getValue("social.{$provider}_redirect_uri");
                if ($cid) {
                    Config::set("services.{$provider}.client_id", (string) $cid);
                }
                if ($csec) {
                    Config::set("services.{$provider}.client_secret", (string) $csec);
                }
                if ($redir) {
                    $resolvedRedir = SiteUrl::expandPlaceholders((string) $redir, null, true);
                    Config::set("services.{$provider}.redirect", $resolvedRedir);
                }
            }

            // Dynamic SMS Providers (Vertext, Africa's Talking, Twilio)
            if ($vKey = Setting::getValue('sms.vertext_api_key')) {
                Config::set('services.vertext.api_key', (string) $vKey);
            }
            if ($vUrl = Setting::getValue('sms.vertext_base_url')) {
                Config::set('services.vertext.base_url', (string) $vUrl);
            }
            if ($atUser = Setting::getValue('sms.at_username')) {
                Config::set('services.africastalking.username', (string) $atUser);
            }
            if ($atKey = Setting::getValue('sms.at_api_key')) {
                Config::set('services.africastalking.api_key', (string) $atKey);
            }
            if ($atSender = Setting::getValue('sms.at_sender_id')) {
                Config::set('services.africastalking.sender_id', (string) $atSender);
            }
        } catch (Throwable) {
            // Safe skip if DB is temporarily unreachable before install
        }
    }

    protected function shareGlobalViewVariables(): void
    {
        $cachedSettings = null;
        $cachedFooterPages = null;
        $cachedAppId = null;

        View::composer('*', static function ($view) use (&$cachedSettings, &$cachedFooterPages, &$cachedAppId): void {
            $appId = spl_object_id(app()).':'.(app()->bound('request') ? spl_object_id(app('request')) : 0);
            if ($cachedAppId !== $appId) {
                $cachedSettings = null;
                $cachedFooterPages = null;
                $cachedAppId = $appId;
            }

            if (! $view->offsetExists('siteSettings')) {
                if ($cachedSettings === null) {
                    $brand = BrandingConfig::site();
                    $cachedSettings = [
                        'site_name' => $brand['trade_name'] ?? config('app.name', SiteUrl::host()),
                        'tagline' => $brand['tagline'] ?? 'Innovate. Develop. Dominate.',
                        'phone' => $brand['phone_primary'] ?? '',
                        'email' => $brand['email_primary'] ?? '',
                        'whatsapp' => $brand['whatsapp_digits'] ?? '',
                        'address' => $brand['physical_address'] ?? 'Nairobi, Kenya',
                        'announcement' => Setting::getValue('general.announcement_banner', ''),
                        'ga4_id' => Setting::getValue('seo.ga4_id', ''),
                        'gtm_id' => Setting::getValue('seo.gtm_id', ''),
                        'fb_pixel_id' => Setting::getValue('seo.fb_pixel_id', ''),
                        'google_verify' => Setting::getValue('seo.google_verification', ''),
                        'bing_verify' => Setting::getValue('seo.bing_verification', ''),
                        'active_sms' => Setting::getValue('sms.active_provider', 'vertext'),
                        'google_login_enabled' => (bool) Setting::getValue('social.google_enabled', false),
                        'facebook_login_enabled' => (bool) Setting::getValue('social.facebook_enabled', false),
                        'apple_login_enabled' => (bool) Setting::getValue('social.apple_enabled', false),
                        'cookie_banner_text' => Setting::getValue('security.cookie_banner_text', 'We use cookies to improve your browsing experience in compliance with the Kenya Data Protection Act (KDPA 2019).'),
                    ];
                }
                $view->with('siteSettings', $cachedSettings);
            }

            if (! $view->offsetExists('customFooterPages')) {
                if ($cachedFooterPages === null) {
                    try {
                        $cachedFooterPages = Cache::remember('kad_footer_cms_pages_v1', 300, static function () {
                            return Schema::hasTable('cms_pages')
                                ? CmsPage::query()->where('is_published', true)->where('is_system', false)->where('show_in_footer', true)->orderBy('sort_order')->get()
                                : collect();
                        });
                    } catch (Throwable) {
                        $cachedFooterPages = collect();
                    }
                }
                $view->with('customFooterPages', $cachedFooterPages);
            }
        });
    }
}
