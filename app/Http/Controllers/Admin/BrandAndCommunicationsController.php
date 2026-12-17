<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkCampaign;
use App\Models\EmailTrackingLog;
use App\Models\NotificationTrigger;
use App\Models\ProfessionalPortalType;
use App\Models\ProfessionalProfile;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\TriggerDispatchLog;
use App\Models\User;
use App\Services\AdminSettingsAuditService;
use App\Services\EmailTrackingService;
use App\Services\Sms\SmsManager;
use Database\Seeders\NotificationTriggersSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Super Admin hub for:
 * - Complete Brand & Company Identity + 4x2 Footer + Social Links + Web Push / PWA
 * - Editable Multi-Channel Event Notification Triggers (Email + SMS + WhatsApp)
 * - Outbound Email Open Tracking Logs (IP, location, device, minutes after sent; admin opens excluded)
 * - Bulk Email & Bulk SMS Studio (Clients, Organizations, IT Specialists, regions and account segments)
 */
class BrandAndCommunicationsController extends Controller
{
    public function __construct(
        protected AdminSettingsAuditService $audit,
    ) {}

    /* ===================== BRAND, FOOTER, SOCIALS & PUSH ===================== */
    public function brand(): View
    {
        if (Setting::query()->where('key', 'brand.company_legal_name')->doesntExist()) {
            app(NotificationTriggersSeeder::class)->run();
        }

        $pushCount = PushSubscription::query()->where('is_active', true)->count();
        $rawOffices = Setting::getValue('contact.offices_json', '');
        $decodedOffices = is_string($rawOffices) && $rawOffices !== '' ? json_decode($rawOffices, true) : (is_array($rawOffices) ? $rawOffices : []);
        $offices = is_array($decodedOffices) ? \App\Support\BrandingConfig::sanitizeOffices($decodedOffices) : [];

        return view('admin.settings.brand', compact('pushCount', 'offices'));
    }

    public function saveBrand(Request $request): RedirectResponse
    {
        $textKeys = [
            'brand.company_legal_name', 'brand.trade_name', 'brand.tagline',
            'brand.registration_number', 'brand.kra_pin', 'brand.vat_number',
            'brand.dpo_registration_no', 'brand.founded_year',
            'brand.phone_primary', 'brand.phone_secondary', 'brand.phone_support', 'brand.whatsapp_number',
            'brand.email_primary', 'brand.email_support', 'brand.email_sales', 'brand.email_dpo', 'brand.admin_alert_email',
            'brand.physical_address', 'brand.postal_address', 'brand.maps_url', 'brand.county', 'brand.working_hours',
            'brand.mpesa_paybill', 'brand.mpesa_account', 'brand.bank_details', 'brand.about_short',
            'footer.col1_note', 'footer.col2_title', 'footer.col2_links',
            'footer.col3_title', 'footer.col3_links', 'footer.col4_title', 'footer.col4_links',
            'footer.row2_text', 'footer.copyright',
            'social.facebook', 'social.twitter', 'social.instagram', 'social.tiktok',
            'social.youtube', 'social.linkedin', 'social.whatsapp_channel', 'social.telegram',
            'service_safety.notice_text',
            'push.mode', 'push.vapid_public_key', 'push.vapid_subject', 'push.onesignal_app_id',
            'pwa.app_short_name', 'pwa.prompt_interval_hours',
        ];

        foreach ($textKeys as $k) {
            $field = str_replace('.', '__', $k);
            if ($request->has($field)) {
                $val = trim((string) $request->input($field, ''));
                Setting::setValue($k, $val, explode('.', $k)[0], 'string');
            }
        }

        // Sync primary phone/email/company/address to legacy general/email/pdf branding keys so zero stale defaults persist
        $pPhone = trim((string) $request->input('brand__phone_primary', ''));
        $pEmail = trim((string) $request->input('brand__email_primary', ''));
        $pTrade = trim((string) $request->input('brand__trade_name', ''));
        $pReg = trim((string) $request->input('brand__registration_number', ''));
        $pAddr = trim((string) $request->input('brand__physical_address', ''));
        $pPostal = trim((string) $request->input('brand__postal_address', ''));
        $pCounty = trim((string) $request->input('brand__county', ''));
        $pHours = trim((string) $request->input('brand__working_hours', ''));
        $pMaps = \App\Support\BrandingConfig::safeMapsUrl((string) $request->input('brand__maps_url', ''));
        if ($request->has('brand__maps_url')) {
            Setting::setValue('brand.maps_url', $pMaps, 'brand', 'string');
        }
        if ($pTrade !== '') {
            Setting::setValue('general.site_name', $pTrade, 'general', 'string');
        }
        Setting::setValue('general.phone', $pPhone, 'general', 'string');
        Setting::setValue('general.email', $pEmail, 'general', 'string');
        if ($request->has('brand__physical_address')) {
            Setting::setValue('brand.physical_address', $pAddr, 'brand', 'string');
            Setting::setValue('general.address', $pAddr, 'general', 'string');
            Setting::setValue('email_branding.office_address', $pAddr, 'email_branding', 'string');
            Setting::setValue('pdf_branding.office_address', $pAddr, 'pdf_branding', 'string');
        }
        if ($request->has('brand__county') || $request->has('brand__postal_address')) {
            $cityLine = trim($pPostal !== '' ? $pPostal : $pCounty);
            if ($cityLine !== '') {
                Setting::setValue('email_branding.office_city', $cityLine, 'email_branding', 'string');
                Setting::setValue('pdf_branding.office_city', $cityLine, 'pdf_branding', 'string');
            }
        }
        if ($request->has('brand__working_hours') && $pHours !== '') {
            Setting::setValue('email_branding.office_hours', $pHours, 'email_branding', 'string');
        }
        Setting::setValue('email_branding.phone', $pPhone, 'email_branding', 'string');
        Setting::setValue('email_branding.email', $pEmail, 'email_branding', 'string');
        Setting::setValue('email_branding.whatsapp', trim((string) $request->input('brand__whatsapp_number', '')) ?: $pPhone, 'email_branding', 'string');
        Setting::setValue('pdf_branding.reg_no', $pReg, 'pdf_branding', 'string');

        // Save dynamic regional / branch office locations (used on /contact and /contact/offices)
        if ($request->boolean('offices_submitted')) {
            $submittedOffices = (array) $request->input('offices', []);
            $cleanOffices = \App\Support\BrandingConfig::sanitizeOffices($submittedOffices);
            Setting::setValue(
                'contact.offices_json',
                json_encode($cleanOffices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'contact',
                'json'
            );
        }

        // Secret keys (only update when non-empty)
        foreach (['push.vapid_private_key'] as $sk) {
            $val = trim((string) $request->input(str_replace('.', '__', $sk), ''));
            if ($val !== '') {
                Setting::setValue($sk, $val, explode('.', $sk)[0], 'secret', true);
            }
        }

        // Boolean toggles
        $boolKeys = [
            'service_safety.show_notice',
            'email_tracking.enabled',
            'email_tracking.notify_admin_on_open',
            'email_tracking.skip_admin_opens',
            'push.enabled',
            'pwa.prompt_enabled',
        ];
        foreach ($boolKeys as $bk) {
            Setting::setValue($bk, $request->boolean(str_replace('.', '__', $bk)) ? '1' : '0', explode('.', $bk)[0], 'boolean');
        }

        // Direct upload-only logo (light & dark) and favicon, with a reset to built-in Remitova brand assets
        if ($request->boolean('reset_default_logos')) {
            $keLogos = \App\Support\RemitovaBrandCatalog::logoPaths('KE');
            Setting::setValue('brand.logo_path', $keLogos['light'], 'brand', 'string');
            Setting::setValue('brand.logo_dark_path', $keLogos['dark'], 'brand', 'string');
            Setting::setValue('brand.favicon_path', \App\Support\RemitovaBrandCatalog::PRIMARY_FAVICON_PATH, 'brand', 'string');
            Setting::setValue('email_branding.logo_path', '/images/logos/remitova-logo.png', 'email_branding', 'string');
            Setting::setValue('images.watermark_logo_path', '/images/logos/remitova-logo.png', 'images', 'string');
        }

        $dir = public_path('uploads/branding');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $uploadMap = [
            'brand_logo' => 'brand.logo_path',
            'brand_logo_dark' => 'brand.logo_dark_path',
            'brand_favicon' => 'brand.favicon_path',
        ];
        foreach ($uploadMap as $inputName => $settingKey) {
            if ($request->hasFile($inputName)) {
                $request->validate([$inputName => 'file|mimes:png,jpg,jpeg,webp,svg,ico|max:4096']);
                $file = $request->file($inputName);
                $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
                $name = $inputName.'-'.date('YmdHis').'-'.Str::lower(Str::random(4)).'.'.$ext;
                $file->move($dir, $name);
                Setting::setValue($settingKey, '/uploads/branding/'.$name, 'brand', 'string');
                if ($inputName === 'brand_logo') {
                    Setting::setValue('email_branding.logo_path', '/uploads/branding/'.$name, 'email_branding', 'string');
                    Setting::setValue('images.watermark_logo_path', '/uploads/branding/'.$name, 'images', 'string');
                }
            }
        }

        // Sync legal name, registration number & logos to primary TenantBranding row so tenant console stays in sync
        try {
            $pLegal = trim((string) $request->input('brand__company_legal_name', ''));
            $pKra = trim((string) $request->input('brand__kra_pin', ''));
            $primaryTenant = \App\Models\Tenant::query()->where('is_primary', true)->first();
            if ($primaryTenant) {
                $tbUpdate = [];
                if ($pTrade !== '') {
                    $tbUpdate['brand_name'] = $pTrade;
                }
                if ($request->has('brand__company_legal_name') && $pLegal !== '') {
                    $tbUpdate['legal_entity_name'] = $pLegal;
                }
                if ($request->has('brand__registration_number')) {
                    $tbUpdate['registration_number'] = $pReg;
                }
                if ($request->has('brand__kra_pin')) {
                    $tbUpdate['tax_pin'] = $pKra;
                }
                if ($request->has('brand__tagline')) {
                    $tbUpdate['tagline'] = trim((string) $request->input('brand__tagline', ''));
                }
                if ($request->has('brand__physical_address')) {
                    $tbUpdate['physical_address'] = $pAddr;
                }
                if ($request->has('brand__postal_address')) {
                    $tbUpdate['postal_address'] = $pPostal;
                }
                if ($request->boolean('reset_default_logos') || $request->hasFile('brand_logo')) {
                    $tbUpdate['logo_path'] = (string) Setting::getValue('brand.logo_path', '');
                }
                if ($request->boolean('reset_default_logos') || $request->hasFile('brand_logo_dark')) {
                    $tbUpdate['logo_dark_path'] = (string) Setting::getValue('brand.logo_dark_path', '');
                }
                if ($request->boolean('reset_default_logos') || $request->hasFile('brand_favicon')) {
                    $tbUpdate['favicon_path'] = (string) Setting::getValue('brand.favicon_path', '');
                }
                if ($tbUpdate !== []) {
                    $primaryBranding = \App\Models\TenantBranding::query()->firstOrNew(['tenant_id' => $primaryTenant->id]);
                    if (! $primaryBranding->exists) {
                        $primaryBranding->brand_name = $pTrade !== '' ? $pTrade : 'Remitova';
                        $primaryBranding->logo_path = (string) Setting::getValue('brand.logo_path', '/images/logos/remitova-logo.png');
                        $primaryBranding->logo_dark_path = (string) Setting::getValue('brand.logo_dark_path', '/images/logos/remitova-logo-dark.png');
                        $primaryBranding->favicon_path = (string) Setting::getValue('brand.favicon_path', '/images/logos/remitova-favicon.svg');
                        $primaryBranding->is_active = true;
                    }
                    $primaryBranding->fill($tbUpdate)->save();
                    $currentTenant = app()->bound('tenant') ? app('tenant') : null;
                    if ($currentTenant instanceof \App\Models\Tenant && (int) $currentTenant->id === (int) $primaryTenant->id) {
                        $currentTenant->unsetRelation('branding');
                    }
                }
            }
            if ($pLegal !== '') {
                Setting::setValue('email_branding.company_name', $pLegal, 'email_branding', 'string');
                Setting::setValue('pdf_branding.company_name', $pLegal, 'pdf_branding', 'string');
            }
            if ($request->has('brand__kra_pin')) {
                Setting::setValue('pdf_branding.kra_pin', $pKra, 'pdf_branding', 'string');
            }
        } catch (\Throwable) {
            // Non-blocking sync when tenants table is absent in isolated tests
        }

        \App\Support\SeoMetaResolver::forgetCaches();
        $this->audit->logCustom('brand', 'brand.identity', 'updated', null, $pTrade ?: 'brand', false);

        return back()->with('success', 'Brand identity, company legal name, registration number, logos, 4×2 footer & integrations saved.');
    }

    /* ===================== EDITABLE EVENT NOTIFICATION TRIGGERS ===================== */
    public function triggers(Request $request): View
    {
        if (NotificationTrigger::query()->count() < 40) {
            app(NotificationTriggersSeeder::class)->run();
        }

        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');

        $allTriggers = NotificationTrigger::query()->orderBy('id')->get();
        $stats = [
            'total' => $allTriggers->count(),
            'active' => $allTriggers->where('is_active', true)->count(),
            'email_on' => $allTriggers->where('is_active', true)->where('send_email', true)->count(),
            'sms_on' => $allTriggers->where('is_active', true)->where('send_sms', true)->count(),
            'whatsapp_on' => $allTriggers->where('is_active', true)->where('send_whatsapp', true)->count(),
        ];

        $triggers = $allTriggers->filter(static function (NotificationTrigger $t) use ($q, $status): bool {
            if ($status === 'active' && ! $t->is_active) {
                return false;
            }
            if ($status === 'paused' && $t->is_active) {
                return false;
            }
            if ($status === 'email_off' && $t->send_email) {
                return false;
            }
            if ($status === 'sms_off' && $t->send_sms) {
                return false;
            }
            if ($status === 'whatsapp_off' && $t->send_whatsapp) {
                return false;
            }
            if ($q !== '') {
                $hay = strtolower($t->name.' '.$t->event_key.' '.$t->description.' '.$t->email_subject);
                return str_contains($hay, strtolower($q));
            }
            return true;
        })->values();

        $logs = TriggerDispatchLog::query()->latest()->paginate(25);

        return view('admin.settings.triggers', compact('triggers', 'logs', 'stats', 'q', 'status'));
    }

    public function syncTriggers(): RedirectResponse
    {
        $before = NotificationTrigger::query()->count();
        app(NotificationTriggersSeeder::class)->run();
        $after = NotificationTrigger::query()->count();
        $added = max(0, $after - $before);

        return back()->with('success', "Notification triggers synced ({$after} total, {$added} newly seeded; your existing edits were preserved).");
    }

    public function storeTrigger(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'event_key' => 'required|string|max:80|regex:/^[a-z0-9_]+$/|unique:notification_triggers,event_key',
            'name' => 'required|string|max:140',
            'description' => 'nullable|string|max:400',
            'email_subject' => 'required|string|max:255',
            'email_body' => 'required|string|max:6000',
            'sms_body' => 'required|string|max:1000',
            'whatsapp_body' => 'required|string|max:2000',
            'available_placeholders' => 'nullable|string|max:500',
        ]);

        NotificationTrigger::query()->create([
            'event_key' => strtolower(trim($data['event_key'])),
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'is_active' => $request->boolean('is_active', true),
            'send_email' => $request->boolean('send_email', true),
            'send_sms' => $request->boolean('send_sms', true),
            'send_whatsapp' => $request->boolean('send_whatsapp', true),
            'send_push' => $request->boolean('send_push', false),
            'email_subject' => $data['email_subject'],
            'email_body' => $data['email_body'],
            'sms_body' => $data['sms_body'],
            'whatsapp_body' => $data['whatsapp_body'],
            'available_placeholders' => ! empty($data['available_placeholders']) ? $data['available_placeholders'] : '{name}, {email}, {url}, {site_name}',
        ]);

        $this->audit->logCustom('triggers', 'trigger.'.$data['event_key'], 'created', null, 'active', false);

        return back()->with('success', "Created notification trigger \"{$data['name']}\".");
    }

    public function bulkToggleTriggers(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel' => 'required|in:is_active,send_email,send_sms,send_whatsapp,send_push',
            'enabled' => 'required|boolean',
        ]);

        $count = NotificationTrigger::query()->update([
            $data['channel'] => (bool) $data['enabled'],
        ]);

        $label = match ($data['channel']) {
            'is_active' => 'Master Active status',
            'send_email' => 'Email channel',
            'send_sms' => 'SMS channel',
            'send_whatsapp' => 'WhatsApp channel',
            'send_push' => 'Push channel',
        };
        $state = $data['enabled'] ? 'ENABLED' : 'DISABLED';

        return back()->with('success', "{$label} {$state} across all {$count} triggers.");
    }

    public function testTrigger(Request $request, NotificationTrigger $trigger): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => 'required|email|max:191',
        ]);

        $site = \App\Support\BrandingConfig::site();
        $sampleVars = [
            '{name}' => $request->user()?->name ?? 'Sample Customer',
            '{email}' => $data['test_email'],
            '{site_name}' => $site['trade_name'],
            '{site_phone}' => $site['phone_primary'],
            '{site_email}' => $site['email_primary'],
            '{service_name}' => 'Managed Cloud Hosting',
            '{service_type}' => 'Cloud infrastructure',
            '{project_title}' => 'Secure Cloud Migration',
            '{project_type}' => 'Cloud & infrastructure',
            '{order_number}' => 'ORD-'.strtoupper(substr(md5((string) time()), 0, 8)),
            '{domain}' => 'example.com',
            '{package_name}' => 'Managed Cloud Essentials',
            '{amount}' => 'USD 150.00',
            '{currency}' => 'USD',
            '{status}' => 'in progress',
            '{category}' => 'technical support',
            '{subject}' => 'Cloud access setup',
            '{reference}' => 'RMV-'.strtoupper(substr(md5((string) time()), 0, 8)),
            '{reason}' => 'Please provide the requested account document.',
            '{message}' => 'Please help us plan a secure cloud migration.',
            '{client_name}' => 'Sample Business Client',
            '{client_phone}' => (string) ($site['phone_primary'] ?? ''),
            '{account_type}' => 'business client',
            '{user_type}' => 'business client',
            '{service_details}' => 'Managed cloud hosting and migration support',
            '{project_url}' => \App\Support\SiteUrl::baseUrl().'/portal/projects',
            '{invoice_url}' => \App\Support\SiteUrl::baseUrl().'/portal/billing',
            '{details}' => 'Our IT team will review the request and share the next update in your workspace.',
            '{expires_at}' => now()->addDays(30)->format('d M Y, H:i').' EAT',
            '{expires_on}' => now()->addDays(3)->format('d M Y'),
            '{days_left}' => '3',
            '{time_left}' => '3 days',
            '{otp_code}' => '482916',
            '{expires_minutes}' => '15',
            '{url}' => \App\Support\SiteUrl::baseUrl(),
        ];

        $subject = '[TEST] '.strtr((string) $trigger->email_subject, $sampleVars);
        $body = strtr((string) $trigger->email_body, $sampleVars);

        try {
            Mail::send('emails.trigger-generic', [
                'title' => $subject,
                'banner' => $trigger->name,
                'bodyText' => $body,
                'actionUrl' => \App\Support\SiteUrl::baseUrl(),
                'actionLabel' => 'Open Remitova →',
                'recipientEmail' => $data['test_email'],
            ], static function ($m) use ($data, $subject): void {
                $m->to($data['test_email'])->subject($subject);
            });

            return back()->with('success', "Test email for \"{$trigger->name}\" sent to {$data['test_email']} using the unified master template.");
        } catch (Throwable $e) {
            return back()->with('error', 'Failed to send test trigger email: '.$e->getMessage());
        }
    }

    public function updateTrigger(Request $request, NotificationTrigger $trigger): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:140',
            'description' => 'nullable|string|max:400',
            'email_subject' => 'required|string|max:255',
            'email_body' => 'required|string|max:6000',
            'sms_body' => 'required|string|max:1000',
            'whatsapp_body' => 'required|string|max:2000',
        ]);

        $trigger->update([
            'name' => filled($data['name'] ?? null) ? $data['name'] : $trigger->name,
            'description' => array_key_exists('description', $data) && $data['description'] !== null ? $data['description'] : $trigger->description,
            'is_active' => $request->boolean('is_active'),
            'send_email' => $request->boolean('send_email'),
            'send_sms' => $request->boolean('send_sms'),
            'send_whatsapp' => $request->boolean('send_whatsapp'),
            'send_push' => $request->boolean('send_push'),
            'email_subject' => $data['email_subject'],
            'email_body' => $data['email_body'],
            'sms_body' => $data['sms_body'],
            'whatsapp_body' => $data['whatsapp_body'],
        ]);

        $this->audit->logCustom('triggers', 'trigger.'.$trigger->event_key, 'updated', null, $trigger->is_active ? 'active' : 'paused', false);

        return back()->with('success', "Updated trigger \"{$trigger->name}\" (Active: ".($trigger->is_active ? 'ON' : 'OFF').' · Email: '.($trigger->send_email ? 'ON' : 'OFF').' · SMS: '.($trigger->send_sms ? 'ON' : 'OFF').' · WhatsApp: '.($trigger->send_whatsapp ? 'ON' : 'OFF').').');
    }

    /* ===================== EMAIL OPEN TRACKING LOGS ===================== */
    public function emailTracking(): View
    {
        $logs = EmailTrackingLog::query()->latest('sent_at')->paginate(30);
        $stats = [
            'total_sent' => EmailTrackingLog::query()->count(),
            'total_opened' => EmailTrackingLog::query()->where('open_count', '>', 0)->count(),
            'avg_minutes' => round((float) (EmailTrackingLog::query()->whereNotNull('minutes_to_first_open')->avg('minutes_to_first_open') ?? 0), 1),
        ];

        return view('admin.communications.email-tracking', compact('logs', 'stats'));
    }

    /* ===================== BULK EMAIL & BULK SMS STUDIO ===================== */
    public function bulkIndex(Request $request): View
    {
        $portalTypes = ProfessionalPortalType::query()->orderBy('sort_order')->get();
        $counties = User::query()->whereNotNull('county')->where('county', '!=', '')->distinct()->orderBy('county')->pluck('county');
        $search = trim((string) $request->query('q', ''));
        $usersQuery = User::query()->where('status', 'active')->orderBy('name');
        if ($search !== '') {
            $usersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        $users = $usersQuery->paginate(20)->withQueryString();
        $campaigns = BulkCampaign::query()->latest()->paginate(15, ['*'], 'cpage');

        $counts = [
            'all' => User::query()->where('status', 'active')->count(),
            'buyers' => User::query()->whereIn('role', [...User::CLIENT_ROLE_ALIASES, ...User::ORGANIZATION_ROLE_ALIASES])->where('status', 'active')->count(),
            'providers' => ProfessionalProfile::query()->whereHas('user', fn ($query) => $query->where('status', 'active'))->distinct()->count('user_id'),
            'verified_providers' => ProfessionalProfile::query()->where('kyc_status', 'approved')->whereHas('user', fn ($query) => $query->where('status', 'active'))->distinct()->count('user_id'),
        ];

        return view('admin.communications.bulk', compact('portalTypes', 'counties', 'users', 'campaigns', 'counts', 'search'));
    }

    public function sendBulk(Request $request, EmailTrackingService $tracker, SmsManager $sms): RedirectResponse
    {
        $data = $request->validate([
            'channel' => 'required|in:email,sms,both',
            'audience_type' => 'required|in:all,buyers,providers,verified_providers,pro_category,county,custom_users',
            'pro_category_slug' => 'nullable|string|max:80',
            'county_name' => 'nullable|string|max:80',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer',
            'subject' => 'nullable|string|max:255',
            'email_body' => 'nullable|string|max:12000',
            'sms_body' => 'nullable|string|max:1000',
        ]);

        if (in_array($data['channel'], ['email', 'both'], true) && (empty($data['subject']) || empty($data['email_body']))) {
            return back()->withErrors(['subject' => 'Subject and email message are required for Email campaigns.'])->withInput();
        }
        if (in_array($data['channel'], ['sms', 'both'], true) && empty($data['sms_body'])) {
            return back()->withErrors(['sms_body' => 'SMS text is required for SMS campaigns.'])->withInput();
        }

        $filterLabel = null;
        $q = User::query()->where('status', 'active');
        switch ($data['audience_type']) {
            case 'buyers':
                $q->whereIn('role', [...User::CLIENT_ROLE_ALIASES, ...User::ORGANIZATION_ROLE_ALIASES]);
                break;
            case 'providers':
                $proUserIds = ProfessionalProfile::query()->pluck('user_id')->filter()->unique();
                $q->whereIn('id', $proUserIds);
                break;
            case 'verified_providers':
                $proUserIds = ProfessionalProfile::query()->where('kyc_status', 'approved')->pluck('user_id')->filter()->unique();
                $q->whereIn('id', $proUserIds);
                break;
            case 'pro_category':
                $slug = (string) ($data['pro_category_slug'] ?? '');
                $filterLabel = $slug;
                $type = ProfessionalPortalType::query()->where('slug', $slug)->first();
                $ids = $type ? ProfessionalProfile::query()->where('portal_type_id', $type->id)->pluck('user_id')->filter()->unique() : collect();
                $q->whereIn('id', $ids);
                break;
            case 'county':
                $county = (string) ($data['county_name'] ?? '');
                $filterLabel = $county;
                $q->where('county', $county);
                break;
            case 'custom_users':
                $ids = array_map('intval', $data['user_ids'] ?? []);
                $filterLabel = count($ids).' selected user(s)';
                $q->whereIn('id', $ids);
                break;
        }

        $recipients = $q->limit(1000)->get();
        $sent = 0;
        $failed = 0;
        $siteName = (string) Setting::getValue('brand.trade_name', config('app.name', 'Remitova'));

        foreach ($recipients as $u) {
            $vars = ['{name}' => $u->name, '{email}' => $u->email, '{county}' => $u->county ?? 'Kenya', '{site_name}' => $siteName];
            $okAny = false;

            if (in_array($data['channel'], ['email', 'both'], true) && ! empty($u->email) && empty($u->email_unsubscribed_at)) {
                $subj = strtr((string) $data['subject'], $vars);
                $body = strtr((string) $data['email_body'], $vars);
                $track = $tracker->registerOutbound($u->email, $subj, 'bulk_campaign');
                try {
                    Mail::send('emails.trigger-generic', [
                        'title' => $subj,
                        'banner' => 'Official Update',
                        'bodyText' => $body,
                        'actionUrl' => \App\Support\SiteUrl::baseUrl(),
                        'actionLabel' => 'Visit Marketplace →',
                        'trackingPixelUrl' => $tracker->pixelUrl($track),
                        'recipientEmail' => $u->email,
                        'recipientUser' => $u,
                        'user' => $u,
                    ], static function ($m) use ($u, $subj): void {
                        $m->to($u->email)->subject($subj);
                    });
                    $okAny = true;
                } catch (Throwable) {
                    $failed++;
                }
            }

            if (in_array($data['channel'], ['sms', 'both'], true) && ! empty($u->phone)) {
                $txt = strtr((string) $data['sms_body'], $vars);
                try {
                    if ($sms->hasAvailableBalance()) {
                        $sms->send($u->phone, $txt);
                    }
                    $okAny = true;
                } catch (Throwable) {
                    $failed++;
                }
            }

            if ($okAny) {
                $sent++;
            }
        }

        BulkCampaign::query()->create([
            'created_by' => $request->user()?->id,
            'channel' => $data['channel'],
            'audience_type' => $data['audience_type'],
            'audience_filter' => $filterLabel,
            'subject' => ($data['subject'] ?? '') ?: null,
            'email_body' => ($data['email_body'] ?? '') ?: null,
            'sms_body' => ($data['sms_body'] ?? '') ?: null,
            'total_recipients' => $recipients->count(),
            'sent_count' => $sent,
            'failed_count' => $failed,
            'status' => 'completed',
        ]);

        $this->audit->logCustom('communications', 'bulk.'.$data['channel'], 'dispatched', null, "{$sent}/{$recipients->count()} ({$data['audience_type']})", false);

        return back()->with('success', "Bulk {$data['channel']} campaign completed: {$sent} / {$recipients->count()} recipient(s) processed.");
    }
}
