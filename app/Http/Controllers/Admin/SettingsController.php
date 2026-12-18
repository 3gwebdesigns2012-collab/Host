<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\DocumentRequirementRule;
use App\Models\NotificationTemplate;
use App\Models\PaymentGateway;
use App\Models\Setting;
use App\Models\WorkflowStage;
use App\Services\AdminSettingsAuditService;
use App\Services\AiAssistantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Unified Database-Backed Settings & Enterprise Configuration Manager (Part 15).
 * Every write is persisted in MySQL `settings` / dedicated tables AND audit-logged
 * in `admin_audit_logs` (who, what, old_value, new_value, IP, timestamp, masked secrets).
 */
class SettingsController extends Controller
{
    public function __construct(
        protected AdminSettingsAuditService $auditService,
    ) {}

    protected array $groups = [
        'general' => 'Platform & Brand',
        'fee_schedules' => 'IT Service Rate References',
        'commission_rates' => 'Referral Partner Commissions',
        'feature_toggles' => 'Digital Service Feature Flags',
        'document_requirements' => 'Business Verification Rules',
        'notification_templates' => 'Notification Preferences',
        'api_credentials' => 'API Credentials Vault',
        'smtp' => 'Email Delivery',
        'sms' => 'SMS Delivery',
        'social_login' => 'Social Login Providers',
        'ai_providers' => 'AI Providers',
        'payments' => 'Payment Providers',
        'seo' => 'SEO & Tracking',
        'security' => 'Security & Privacy',
        'integrations' => 'Service Integrations',
    ];

    public function index(Request $request): View
    {
        $activeGroup = (string) $request->query('group', 'general');
        if (! array_key_exists($activeGroup, $this->groups)) {
            $activeGroup = 'general';
        }
        $settings = Setting::query()->where('group', $activeGroup)->orderBy('id')->get();

        $consoleMeta = [
            'gateways' => \Illuminate\Support\Facades\Schema::hasTable('payment_gateways') ? \Illuminate\Support\Facades\DB::table('payment_gateways')->count() : 0,
            'has_snapcashpay' => \Illuminate\Support\Facades\Schema::hasTable('payment_gateways') && \Illuminate\Support\Facades\DB::table('payment_gateways')->where('slug', 'snapcashpay')->exists(),
            'ai_total' => \Illuminate\Support\Facades\Schema::hasTable('ai_providers') ? \Illuminate\Support\Facades\DB::table('ai_providers')->count() : 0,
            'ai_core' => \Illuminate\Support\Facades\Schema::hasTable('ai_providers') ? \Illuminate\Support\Facades\DB::table('ai_providers')->where('slug', 'not like', 'p7-%')->count() : 0,
            'integrations' => \Illuminate\Support\Facades\Schema::hasTable('integration_clients') ? \Illuminate\Support\Facades\DB::table('integration_clients')->count() : 0,
            'feature_flags' => \Illuminate\Support\Facades\Schema::hasTable('feature_flags') ? \Illuminate\Support\Facades\DB::table('feature_flags')->count() : 0,
            'api_scopes' => \Illuminate\Support\Facades\Schema::hasTable('api_scopes') ? \Illuminate\Support\Facades\DB::table('api_scopes')->count() : 0,
        ];

        return view('admin.settings.index', [
            'groups' => $this->groups,
            'activeGroup' => $activeGroup,
            'settings' => $settings,
            'consoleMeta' => $consoleMeta,
        ]);
    }

    public function payments(Request $request): View
    {
        $request->query->set('group', 'payments');

        return $this->index($request);
    }

    /** Update a platform payment provider while retaining omitted or blank secret credentials. */
    public function updatePaymentGateway(Request $request, int $gateway): RedirectResponse
    {
        $record = PaymentGateway::query()->findOrFail($gateway);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', 'in:sandbox,production,test,live'],
            'supported_currencies' => ['required', 'string', 'max:500'],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['required', 'numeric', 'gte:min_amount'],
            'fee_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'fee_fixed_kes' => ['required', 'numeric', 'min:0'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'creds' => ['sometimes', 'array'],
            'creds.*' => ['nullable', 'string', 'max:2000'],
            'paystack_card_mode' => ['sometimes', 'nullable', 'in:redirect,popup,embedded'],
        ]);

        $currencyCodes = collect(explode(',', $data['supported_currencies']))
            ->map(static fn (string $code): string => strtoupper(trim($code)))
            ->filter(static fn (string $code): bool => preg_match('/^[A-Z]{3}$/', $code) === 1)
            ->unique()->values()->all();
        if ($currencyCodes === []) {
            return back()->withErrors(['supported_currencies' => 'Enter at least one valid three-letter currency code.']);
        }

        $oldValues = implode('|', [
            $record->environment, (int) $record->is_active, implode(',', (array) $record->supported_currencies),
            (string) $record->min_amount, (string) $record->max_amount,
        ]);
        $record->fill([
            'name' => $data['name'],
            'environment' => $data['environment'],
            'supported_currencies' => $currencyCodes,
            'min_amount' => $data['min_amount'],
            'max_amount' => $data['max_amount'],
            'fee_percent' => $data['fee_percent'],
            'fee_fixed_kes' => $data['fee_fixed_kes'],
            'sort_order' => $data['sort_order'],
            'is_active' => $request->boolean('is_active'),
        ]);

        $credentials = $record->getDecryptedCredentials();
        foreach ((array) ($data['creds'] ?? []) as $key => $value) {
            $key = (string) $key;
            $value = trim((string) $value);
            $isSecret = preg_match('/key|secret|token|password|passphrase|credential/i', $key) === 1;
            if ($value !== '' || ! $isSecret) {
                $credentials[$key] = $value;
            }
        }
        if (array_key_exists('creds', $data)) {
            $record->setEncryptedCredentials($credentials);
        }
        $record->save();
        if (! empty($data['paystack_card_mode']) && $record->slug === 'paystack') {
            Setting::setValue('payments.paystack_card_mode', $data['paystack_card_mode'], 'payments', 'string');
        }

        $newValues = implode('|', [
            $record->environment, (int) $record->is_active, implode(',', (array) $record->supported_currencies),
            (string) $record->min_amount, (string) $record->max_amount,
        ]);
        if ($oldValues !== $newValues) {
            AdminAuditLog::recordChange('payment_gateways', $record->slug, $oldValues, $newValues);
        }

        return redirect()->route('admin.settings.index', ['group' => 'payments'])
            ->with('success', $record->name.' payment settings saved.');
    }

    public function socialLogins(): View
    {
        $settings = Setting::query()->where('group', 'social_login')->orderBy('id')->get();

        return view('admin.settings.index', [
            'groups' => $this->groups,
            'activeGroup' => 'social_login',
            'settings' => $settings,
            'pageTitle' => 'Social Login Providers (Google, Facebook, Apple)',
        ]);
    }

    public function aiProviders(): RedirectResponse
    {
        return redirect()->route('admin.settings.ai.hub');
    }

    public function integrations(): View
    {
        return view('admin.settings.integrations');
    }

    /** Part 15: /admin/settings/documents */
    public function documents(): View
    {
        $rules = DocumentRequirementRule::query()->orderBy('scope')->orderBy('sort_order')->get()->groupBy('scope');
        $docSettings = Setting::query()->where('group', 'document_requirements')->orderBy('id')->get();

        return view('admin.settings.documents', [
            'rulesByScope' => $rules,
            'docSettings' => $docSettings,
        ]);
    }

    public function saveDocuments(Request $request): RedirectResponse
    {
        $submitted = (array) $request->input('rules', []);
        $count = 0;
        foreach (DocumentRequirementRule::query()->get() as $rule) {
            if (! isset($submitted[$rule->id])) {
                continue;
            }
            $r = $submitted[$rule->id];
            $old = "req=".(int) $rule->is_required.",active=".(int) $rule->is_active.",mb={$rule->max_size_mb},ret={$rule->retention_years}y";
            $rule->update([
                'is_required' => ! empty($r['is_required']),
                'is_active' => ! empty($r['is_active']),
                'max_size_mb' => max(1, min(100, (int) ($r['max_size_mb'] ?? $rule->max_size_mb))),
                'allowed_formats' => trim((string) ($r['allowed_formats'] ?? $rule->allowed_formats)),
                'retention_years' => max(1, min(25, (int) ($r['retention_years'] ?? $rule->retention_years))),
            ]);
            $new = "req=".(int) $rule->is_required.",active=".(int) $rule->is_active.",mb={$rule->max_size_mb},ret={$rule->retention_years}y";
            if ($old !== $new) {
                AdminAuditLog::recordChange('document_requirements', "{$rule->scope}.{$rule->document_key}", $old, $new);
                $count++;
            }
        }

        return back()->with('success', "Document requirements matrix saved ({$count} rules updated & audit-logged).");
    }

    public function storeDocumentRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'in:individual,company,technology_partner,diplomatic,diaspora'],
            'label' => ['required', 'string', 'max:150'],
            'max_size_mb' => ['required', 'integer', 'min:1', 'max:100'],
            'allowed_formats' => ['required', 'string', 'max:120'],
            'retention_years' => ['required', 'integer', 'min:1', 'max:25'],
        ]);

        $key = Str::slug($data['label'], '_');
        $rule = DocumentRequirementRule::query()->firstOrCreate(
            ['scope' => $data['scope'], 'document_key' => $key],
            [
                'label' => $data['label'],
                'is_required' => $request->boolean('is_required', true),
                'is_active' => true,
                'max_size_mb' => (int) $data['max_size_mb'],
                'allowed_formats' => $data['allowed_formats'],
                'retention_years' => (int) $data['retention_years'],
                'sort_order' => 50,
            ]
        );
        AdminAuditLog::recordChange('document_requirements', "{$rule->scope}.{$rule->document_key}", null, $rule->label, 'created');

        return back()->with('success', "Added document rule '{$rule->label}'.");
    }

    /** Part 15: /admin/settings/workflows */
    public function workflows(): View
    {
        $workflows = WorkflowStage::query()->orderBy('workflow_type')->orderBy('step_number')->get()->groupBy('workflow_type');

        return view('admin.settings.workflows', ['workflows' => $workflows]);
    }

    public function saveWorkflows(Request $request): RedirectResponse
    {
        $submitted = (array) $request->input('stages', []);
        $count = 0;
        foreach (WorkflowStage::query()->get() as $stage) {
            if (! isset($submitted[$stage->id])) {
                continue;
            }
            $s = $submitted[$stage->id];
            $old = "{$stage->name} ({$stage->expected_days}d, notify=".(int) $stage->auto_notify.')';
            $stage->update([
                'name' => trim((string) ($s['name'] ?? $stage->name)),
                'expected_days' => max(1, min(180, (int) ($s['expected_days'] ?? $stage->expected_days))),
                'auto_notify' => ! empty($s['auto_notify']),
                'is_active' => ! empty($s['is_active']),
            ]);
            $new = "{$stage->name} ({$stage->expected_days}d, notify=".(int) $stage->auto_notify.')';
            if ($old !== $new) {
                AdminAuditLog::recordChange('workflows', "{$stage->workflow_type}.step_{$stage->step_number}", $old, $new);
                $count++;
            }
        }

        return back()->with('success', "Workflow stages saved ({$count} stages updated & audit-logged).");
    }

    /** Part 15: /admin/settings/api-keys */
    public function apiKeys(): View
    {
        $credentials = Setting::query()
            ->where('group', 'api_credentials')
            ->where('key', 'not like', 'api.thecarapi_%')
            ->where('key', 'not like', 'api.peleza_%')
            ->orderBy('id')
            ->get();

        return view('admin.settings.api-keys', ['credentials' => $credentials]);
    }

    public function saveApiKeys(Request $request): RedirectResponse
    {
        $submitted = (array) $request->input('settings', []);
        $changed = 0;
        foreach (Setting::query()->where('group', 'api_credentials')->get() as $item) {
            $fieldKey = str_replace('.', '__', $item->key);
            if (! array_key_exists($fieldKey, $submitted)) {
                continue;
            }
            if ($this->auditService->updateSetting($item->key, $submitted[$fieldKey], 'api_credentials', $item->type, $item->is_encrypted)) {
                $changed++;
            }
        }
        Setting::clearCache();

        return back()->with('success', "API credentials vault updated ({$changed} keys stored encrypted & audit-logged with masked values).");
    }

    public function testApiCredential(Request $request, string $provider): RedirectResponse
    {
        $msg = match ($provider) {
            'mpesa' => Setting::getValue('api.mpesa_consumer_key', '') !== ''
                ? 'M-Pesa Daraja ('.Setting::getValue('api.mpesa_env', 'sandbox').') credentials are present. This check does not perform a live transaction.'
                : 'M-Pesa credentials are not configured.',
            'stripe' => Setting::getValue('api.stripe_secret_key', '') !== ''
                ? 'Stripe credentials are present. This check does not perform a live transaction.'
                : 'Stripe credentials are not configured.',
            'postmark' => Setting::getValue('api.postmark_server_token', '') !== ''
                ? 'Transactional email credentials are present. Send a provider-approved test before production use.'
                : 'No Postmark token is configured; the deployment may use SMTP instead.',
            default => 'This provider is not part of the Remitova API credentials vault. Configure supported integrations in Remitova Operations.',
        };

        AdminAuditLog::recordChange('api_credentials', "test.{$provider}", null, $msg, 'tested');

        return back()->with('success', "Connection test [{$provider}]: {$msg}");
    }

    /** Part 15: /admin/settings/features */
    public function features(): View
    {
        $toggles = Setting::query()
            ->where('group', 'feature_toggles')
            ->where('label', '<>', 'Archived marketplace setting')
            ->orderBy('id')
            ->get();

        return view('admin.settings.features', ['toggles' => $toggles]);
    }

    public function saveFeatures(Request $request): RedirectResponse
    {
        $submitted = (array) $request->input('settings', []);
        $changed = 0;
        foreach (Setting::query()->where('group', 'feature_toggles')->get() as $item) {
            $fieldKey = str_replace('.', '__', $item->key);
            $val = isset($submitted[$fieldKey]) && filter_var($submitted[$fieldKey], FILTER_VALIDATE_BOOLEAN);
            if ($this->auditService->updateSetting($item->key, $val, 'feature_toggles', 'boolean', false)) {
                $changed++;
            }
        }
        Setting::clearCache();

        return back()->with('success', "Feature flags & maintenance switches updated ({$changed} toggled & audit-logged).");
    }

    /** Part 15: /admin/settings/notifications */
    public function notifications(): View
    {
        $templates = NotificationTemplate::query()->orderBy('module')->orderBy('event_key')->orderBy('channel')->get();
        $prefs = Setting::query()->where('group', 'notification_templates')->orderBy('id')->get();

        return view('admin.settings.notifications', [
            'templates' => $templates,
            'prefs' => $prefs,
        ]);
    }

    public function saveNotificationTemplate(Request $request, NotificationTemplate $template): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:4000'],
            'digest_mode' => ['required', 'in:instant,daily,weekly,monthly'],
        ]);

        $old = "active=".(int) $template->is_active.",digest={$template->digest_mode}";
        $template->update([
            'subject' => ($data['subject'] ?? '') ?: null,
            'body' => $data['body'],
            'digest_mode' => $data['digest_mode'],
            'is_active' => $request->boolean('is_active'),
        ]);
        AdminAuditLog::recordChange('notification_templates', "{$template->event_key}.{$template->channel}", $old, "active=".(int) $template->is_active.",digest={$template->digest_mode}");

        return back()->with('success', "Template '{$template->name}' saved & audit-logged.");
    }

    /** Part 15: /admin/settings/currencies */
    public function currencies(): View
    {
        $currencies = Currency::query()->orderByDesc('is_base')->orderBy('code')->get();

        return view('admin.settings.currencies', ['currencies' => $currencies]);
    }

    public function saveCurrencies(Request $request): RedirectResponse
    {
        $submitted = (array) $request->input('currencies', []);
        $changed = 0;
        foreach (Currency::query()->get() as $curr) {
            if (! isset($submitted[$curr->id])) {
                continue;
            }
            $row = $submitted[$curr->id];
            $oldRate = (string) $curr->rate_to_kes;
            $newRate = $curr->is_base ? 1.0 : max(0.0001, (float) ($row['rate_to_kes'] ?? $curr->rate_to_kes));
            $curr->update([
                'rate_to_kes' => $newRate,
                'rate_source' => in_array($row['rate_source'] ?? 'manual', ['manual', 'api'], true) ? $row['rate_source'] : 'manual',
                'is_active' => $curr->is_base || ! empty($row['is_active']),
                'show_to_buyers' => ! empty($row['show_to_buyers']),
                'decimal_places' => max(0, min(4, (int) ($row['decimal_places'] ?? 0))),
                'last_synced_at' => now(),
            ]);
            if ((float) $oldRate !== (float) $newRate) {
                AdminAuditLog::recordChange('currencies', "fx.{$curr->code}_to_kes", $oldRate, (string) $newRate);
                $changed++;
            }
        }
        Currency::clearCache();

        return back()->with('success', "Currency exchange rates saved ({$changed} rates updated & cached).");
    }

    public function syncCurrencies(): RedirectResponse
    {
        $endpoint = trim((string) Setting::getValue('api.fx_api_endpoint', ''));
        if ($endpoint === '') {
            return back()->with('warning', 'No FX API endpoint configured in API Keys Vault — manual rates remain active.');
        }
        if (! \App\Support\SsrfGuard::isSafeExternalUrl($endpoint, false, true)) {
            return back()->with('error', 'FX API endpoint rejected by SSRF security guard. Use a valid public HTTPS URL.');
        }
        try {
            $res = Http::timeout(8)->withoutRedirecting()->get($endpoint);
            if ($res->successful() && is_array($res->json('rates'))) {
                $rates = $res->json('rates');
                foreach (Currency::query()->where('is_base', false)->where('rate_source', 'api')->get() as $curr) {
                    if (isset($rates[$curr->code]) && (float) $rates[$curr->code] > 0) {
                        $old = (string) $curr->rate_to_kes;
                        $new = round(1 / (float) $rates[$curr->code], 6);
                        $curr->update(['rate_to_kes' => $new, 'last_synced_at' => now()]);
                        AdminAuditLog::recordChange('currencies', "fx.{$curr->code}_to_kes", $old, (string) $new, 'synced');
                    }
                }
                Currency::clearCache();

                return back()->with('success', 'Exchange rates synced from FX API.');
            }
        } catch (Throwable $e) {
            return back()->with('warning', 'FX API sync failed (manual rates preserved): '.$e->getMessage());
        }

        return back()->with('warning', 'FX API did not return recognizable `rates` JSON — manual rates preserved.');
    }

    /** Part 15: /admin/audit-log + CSV export */
    public function auditLog(Request $request): View
    {
        $q = AdminAuditLog::query()->latest('id');
        if ($request->filled('group')) {
            $q->where('group', (string) $request->input('group'));
        }
        if ($request->filled('action')) {
            $q->where('action', (string) $request->input('action'));
        }
        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $q->where(function ($sub) use ($term): void {
                $sub->where('setting_key', 'like', "%{$term}%")
                    ->orWhere('user_name', 'like', "%{$term}%")
                    ->orWhere('user_email', 'like', "%{$term}%")
                    ->orWhere('old_value', 'like', "%{$term}%")
                    ->orWhere('new_value', 'like', "%{$term}%");
            });
        }
        if ($request->filled('from')) {
            $q->whereDate('created_at', '>=', (string) $request->input('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('created_at', '<=', (string) $request->input('to'));
        }

        $logs = $q->paginate(30)->withQueryString();
        $logGroups = AdminAuditLog::query()->distinct()->orderBy('group')->pluck('group');

        return view('admin.audit-log.index', [
            'logs' => $logs,
            'logGroups' => $logGroups,
        ]);
    }

    public function exportAuditLogCsv(Request $request): Response
    {
        $rows = AdminAuditLog::query()->latest('id')->limit(2000)->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['ID', 'Timestamp', 'Admin', 'Email', 'Group', 'Setting Key', 'Action', 'Old Value', 'New Value', 'IP Address']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r->id,
                $r->created_at?->toDateTimeString(),
                $r->user_name,
                $r->user_email,
                $r->group,
                $r->setting_key,
                $r->action,
                $r->old_value,
                $r->new_value,
                $r->ip_address,
            ]);
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="admin-audit-log-'.date('Y-m-d').'.csv"',
        ]);
    }

    public function saveGroup(Request $request, string $group): RedirectResponse
    {
        if (! array_key_exists($group, $this->groups)) {
            abort(404);
        }

        $items = Setting::query()->where('group', $group)->get();
        $submitted = (array) $request->input('settings', []);
        $changed = 0;
        $prevSeoTitle = $group === 'seo' ? trim((string) Setting::getValue('seo.default_title', '')) : '';
        $prevSeoDesc = $group === 'seo' ? trim((string) Setting::getValue('seo.default_description', '')) : '';

        foreach ($items as $item) {
            $fieldKey = str_replace('.', '__', $item->key);
            $lookupKey = array_key_exists($fieldKey, $submitted) ? $fieldKey : (array_key_exists($item->key, $submitted) ? $item->key : $fieldKey);

            if ($item->type === 'boolean') {
                $val = isset($submitted[$lookupKey]) && filter_var($submitted[$lookupKey], FILTER_VALIDATE_BOOLEAN);
                if ($this->auditService->updateSetting($item->key, $val, $group, 'boolean', false)) {
                    $changed++;
                }
                continue;
            }

            if (! array_key_exists($lookupKey, $submitted)) {
                continue;
            }

            if ($this->auditService->updateSetting($item->key, $submitted[$lookupKey], $group, $item->type, $item->is_encrypted)) {
                $changed++;
            }
        }

        // Keep primary business address/phone/email synced with Brand & Document settings
        if ($group === 'general') {
            if (array_key_exists('general__address', $submitted)) {
                $addr = trim((string) $submitted['general__address']);
                Setting::setValue('brand.physical_address', $addr, 'brand', 'string');
                Setting::setValue('email_branding.office_address', $addr, 'email_branding', 'string');
                Setting::setValue('pdf_branding.office_address', $addr, 'pdf_branding', 'string');
            }
            if (array_key_exists('general__phone', $submitted)) {
                Setting::setValue('brand.phone_primary', trim((string) $submitted['general__phone']), 'brand', 'string');
            }
            if (array_key_exists('general__email', $submitted)) {
                Setting::setValue('brand.email_primary', trim((string) $submitted['general__email']), 'brand', 'string');
            }
        }

        if ($group === 'seo') {
            $rawT = $submitted['seo__default_title'] ?? ($submitted['seo.default_title'] ?? null);
            $rawD = $submitted['seo__default_description'] ?? ($submitted['seo.default_description'] ?? null);
            $newT = $rawT !== null ? trim((string) $rawT) : '';
            $newD = $rawD !== null ? trim((string) $rawD) : '';
            \App\Support\SeoMetaResolver::syncSavedMeta(
                ($newT !== '' && ($newT !== $prevSeoTitle || ! \App\Support\SeoMetaResolver::isFactoryDefaultTitle($newT))) ? $newT : null,
                ($newD !== '' && ($newD !== $prevSeoDesc || ! \App\Support\SeoMetaResolver::isFactoryDefaultDescription($newD))) ? $newD : null,
                null,
                true,
                $request->user()?->id
            );
        }

        Setting::clearCache();
        AuditLog::record('settings.updated', "Admin updated '{$group}' settings ({$changed} changed)");

        return back()->with('success', $this->groups[$group]." settings saved to MySQL ({$changed} changed & audit-logged) and applied immediately!");
    }

    public function testSmtp(Request $request): RedirectResponse
    {
        $data = $request->validate(['test_email' => 'required|email']);
        try {
            $tradeName = \App\Support\BrandingConfig::site()['trade_name'] ?? \App\Support\SiteUrl::host();
            $testSubject = "{$tradeName} — SMTP Test Passed";
            Mail::send('emails.trigger-generic', [
                'title' => $testSubject,
                'banner' => 'SMTP Delivery Verification',
                'bodyText' => "This is a test email from {$tradeName} confirming your database-stored SMTP settings and unified master email template work properly!",
                'highlights' => [
                    'Mailer' => (string) config('mail.default'),
                    'SMTP Host' => (string) config('mail.mailers.smtp.host'),
                    'SMTP Port' => (string) config('mail.mailers.smtp.port'),
                    'From Address' => (string) config('mail.from.address'),
                ],
                'actionUrl' => \App\Support\SiteUrl::baseUrl().'/admin/settings?group=smtp',
                'actionLabel' => 'Open SMTP Settings →',
                'recipientEmail' => $data['test_email'],
            ], static function ($m) use ($data, $testSubject): void {
                $m->to($data['test_email'])->subject($testSubject);
            });

            return back()->with('success', 'Test email dispatched to '.$data['test_email'].'!');
        } catch (Throwable $e) {
            return back()->with('error', 'SMTP Test failed: '.$e->getMessage());
        }
    }

    public function testAi(AiAssistantService $ai): RedirectResponse
    {
        $res = $ai->complete('Write one concise 15-word tagline for Remitova IT services, such as software, cloud, cybersecurity or managed support.', null, 80);

        return back()->with(
            $res['success'] ? 'success' : 'warning',
            'AI Test ('.$res['provider'].'): '.$res['text']
        );
    }
}
