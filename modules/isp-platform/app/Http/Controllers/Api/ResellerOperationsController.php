<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\TenantLimitService;
use App\Services\Notifications\WhatsAppService;
use App\Services\Payments\MpesaDarajaService;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\FeatureService;
use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\CsvSanitizer;
use App\Support\CustomDomain;
use App\Support\HotspotTemplates;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reseller feature pages (41–130): account & security, API keys, notifications/digests, onboarding checklist,
 * package types + clone/bulk, per-package payment methods, connection tests, retries, refunds, router types /
 * remote commands / autodetect / profile sync / failover, RADIUS SQL + reconciliation, theme versions,
 * portal analytics, A/B tests, speed tests, guest passes, referrals, custom domains, sandbox, KPIs,
 * comparisons, real-time site map, reports, alerts, SLA desk, e-mail previews, bulk operations.
 */
final class ResellerOperationsController extends Controller
{
    private int $tenant = 0;
    private int $actor = 0;
    private string $role = 'operator';

    private function init(Request $request, bool $manager = false): void
    {
        $user = $request->user(); abort_unless($user, 401);
        $this->tenant = app(ResellerTenantResolver::class)->resolve($request, ['reseller', 'reseller_admin', 'owner', 'agent']);
        $this->actor = (int)$user->id;
        $membershipRole = DB::table('reseller_members')->where('user_id', $user->id)->where('reseller_id', $this->tenant)->value('role');
        $this->role = ResellerRolePolicy::canManage((string)$user->role, $membershipRole) ? 'manager' : (ResellerRolePolicy::canOperate((string)$user->role, $membershipRole) ? 'operator' : 'none');
        abort_if($this->role === 'none' || ($manager && $this->role !== 'manager'), 403, 'Your account and reseller membership do not permit this operation.');
    }

    private function audit(Request $request, string $event, string $subjectType, $subjectId, array $meta = []): void
    {
        AuditHashChain::record(['reseller_id' => $this->tenant, 'actor_id' => $this->actor, 'event' => $event, 'subject_type' => $subjectType, 'subject_id' => (string)$subjectId, 'metadata' => json_encode($meta), 'ip_address' => $request->ip()]);
    }

    // ------------------------------------------------------------------------------ account, security, sessions, login events, API keys
    public function account(Request $request)
    {
        $this->init($request);
        $r = DB::table('resellers')->where('id', $this->tenant)->first(['id', 'name', 'slug', 'status', 'contact_person', 'id_number', 'business_name', 'kyc_status', 'kyc_submitted_at', 'kyc_reviewed_at', 'kyc_note', 'kyc_documents', 'commission_rate_bps', 'subscription_ends_at', 'settings']);
        $settings = json_decode((string)($r->settings ?? 'null'), true) ?: [];
        return response()->json(['reseller' => ['id' => (int)$r->id, 'name' => $r->name, 'slug' => $r->slug, 'status' => $r->status, 'contact_person' => $r->contact_person, 'id_number' => $r->id_number, 'business_name' => $r->business_name, 'kyc_status' => $r->kyc_status, 'kyc_submitted_at' => $r->kyc_submitted_at, 'kyc_reviewed_at' => $r->kyc_reviewed_at, 'kyc_note' => $r->kyc_note, 'documents' => json_decode((string)($r->kyc_documents ?? 'null'), true) ?: [], 'commission_rate_bps' => $r->commission_rate_bps, 'subscription_ends_at' => $r->subscription_ends_at, 'sla_hours' => (int)($settings['sla_hours'] ?? 24), 'auto_renew_subscription' => (bool)($settings['auto_renew_subscription'] ?? false)],
            'security' => FeatureService::resellerSecurity($this->tenant), 'onboarding' => FeatureService::onboarding($this->tenant), 'flags' => DB::table('feature_flags')->where('enabled', true)->get(['key', 'label'])->map(static fn($f) => ['key' => $f->key, 'label' => $f->label, 'on' => FeatureService::flag($f->key, 0)])->all()]);
    }

    public function updateAccount(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['name' => 'sometimes|required|string|max:160', 'contact_person' => 'nullable|string|max:120', 'id_number' => 'nullable|string|max:40', 'business_name' => 'nullable|string|max:160', 'sla_hours' => 'nullable|integer|min:1|max:720', 'auto_renew_subscription' => 'nullable|boolean']);
        $values = array_intersect_key($d, array_flip(['name', 'contact_person', 'id_number', 'business_name']));
        $settings = json_decode((string)(DB::table('resellers')->where('id', $this->tenant)->value('settings') ?? 'null'), true) ?: [];
        if (array_key_exists('sla_hours', $d)) { $settings['sla_hours'] = (int)$d['sla_hours']; }
        if (array_key_exists('auto_renew_subscription', $d)) { $settings['auto_renew_subscription'] = (bool)$d['auto_renew_subscription']; }
        $values['settings'] = json_encode($settings); $values['updated_at'] = now();
        DB::table('resellers')->where('id', $this->tenant)->update($values);
        $this->audit($request, 'reseller.account_updated', 'reseller', $this->tenant, ['fields' => array_keys($values)]);
        return $this->account($request);
    }

    /** Access & security page: the workspace's 2FA policy, IP whitelist, login alerts, auto-pay, sandbox, SMS sender and low-balance threshold. */
    public function security(Request $request)
    {
        $this->init($request);
        return response()->json(['security' => FeatureService::resellerSecurity($this->tenant)]);
    }

    public function updateSecurity(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['require_2fa' => 'nullable|boolean', 'ip_whitelist' => 'nullable|string|max:2000', 'login_alerts' => 'nullable|boolean', 'auto_pay_enabled' => 'nullable|boolean', 'auto_pay_method' => 'nullable|string|max:40', 'sandbox_mode' => 'nullable|boolean', 'sms_sender_id' => 'nullable|string|max:20', 'low_balance_threshold' => 'nullable|integer|min:0|max:100000']);
        return response()->json(['security' => FeatureService::updateResellerSecurity($this->tenant, $d, $this->actor)]);
    }

    public function submitKyc(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['contact_person' => 'required|string|max:120', 'id_number' => 'required|string|max:40', 'business_name' => 'required|string|max:160', 'documents' => 'nullable|string|max:2000']);
        $docs = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($d['documents'] ?? '')) ?: []), static fn($l) => $l !== ''));
        DB::table('resellers')->where('id', $this->tenant)->update(['contact_person' => $d['contact_person'], 'id_number' => $d['id_number'], 'business_name' => $d['business_name'], 'kyc_documents' => json_encode($docs), 'kyc_status' => 'submitted', 'kyc_submitted_at' => now(), 'kyc_note' => null, 'updated_at' => now()]);
        $this->audit($request, 'reseller.kyc_submitted', 'reseller', $this->tenant, ['documents' => count($docs)]);
        return response()->json(['kyc_status' => 'submitted']);
    }

    public function sessions(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('user_sessions')->where('user_id', $this->actor)->whereNull('revoked_at')->orderByDesc('last_active_at')->get()->map(static fn($r) => ['id' => (int)$r->id, 'kind' => $r->kind, 'ip_address' => $r->ip_address, 'user_agent' => $r->user_agent, 'last_active_at' => $r->last_active_at, 'created_at' => $r->created_at])->all()]);
    }

    public function revokeSession(Request $request, int $id)
    {
        $this->init($request);
        $row = DB::table('user_sessions')->where('id', $id)->where('user_id', $this->actor)->first(); abort_unless($row, 404);
        DB::table('user_sessions')->where('id', $id)->update(['revoked_at' => now()]);
        if ($row->token_id) { DB::table('personal_access_tokens')->where('id', $row->token_id)->delete(); }
        $this->audit($request, 'auth.session_revoked', 'user_session', $id, []);
        return response()->json(['revoked' => $id]);
    }

    public function loginEvents(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('login_events')->where('user_id', $this->actor)->orderByDesc('id')->limit(100)->get(['id', 'event', 'ip_address', 'user_agent', 'alert_sent', 'created_at'])->all()]);
    }

    public function apiKeys(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('api_keys')->where('reseller_id', $this->tenant)->orderByDesc('id')->get()->map(static fn($r) => ['id' => (int)$r->id, 'name' => $r->name, 'prefix' => $r->prefix, 'abilities' => json_decode((string)($r->abilities ?? 'null'), true) ?: [], 'rate_limit' => (int)$r->rate_limit, 'last_used_at' => $r->last_used_at, 'expires_at' => $r->expires_at, 'revoked_at' => $r->revoked_at, 'created_at' => $r->created_at])->all(),
            'abilities' => ['records.read', 'records.write', 'clients.read', 'clients.write', 'payments.read', 'reports.read', 'webhooks.manage']]);
    }

    public function createApiKey(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['name' => 'required|string|max:80', 'abilities' => 'nullable|array|max:12', 'abilities.*' => 'string|max:40', 'rate_limit' => 'nullable|integer|min:10|max:10000', 'expires_in_days' => 'nullable|integer|min:1|max:3650']);
        $secret = 'rva_'.Str::random(40);
        $id = DB::table('api_keys')->insertGetId(['reseller_id' => $this->tenant, 'user_id' => $this->actor, 'name' => $d['name'], 'prefix' => substr($secret, 0, 12), 'token_hash' => hash('sha256', $secret), 'abilities' => json_encode(array_values(array_unique(array_map('strval', $d['abilities'] ?? ['records.read'])))), 'rate_limit' => (int)($d['rate_limit'] ?? 120), 'expires_at' => ! empty($d['expires_in_days']) ? now()->addDays((int)$d['expires_in_days']) : null, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'api_key.created', 'api_key', $id, ['name' => $d['name']]);
        return response()->json(['id' => $id, 'secret' => $secret, 'note' => 'Copy the secret now; only its hash is stored. Send it as a Bearer token to the API.'], 201);
    }

    public function revokeApiKey(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('api_keys')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        DB::table('api_keys')->where('id', $id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'api_key.revoked', 'api_key', $id, []);
        return response()->json(['revoked' => $id]);
    }

    // ------------------------------------------------------------------------------ notifications, digests, onboarding
    public function notifications(Request $request)
    {
        $this->init($request);
        $rows = DB::table('notifications')->where(fn($q) => $q->where('user_id', $this->actor)->orWhere(fn($w) => $w->whereNull('user_id')->where('reseller_id', $this->tenant)))->orderByDesc('id')->limit(100)->get();
        return response()->json(['rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'level' => $r->level, 'title' => $r->title, 'body' => $r->body, 'link' => $r->link, 'read_at' => $r->read_at, 'created_at' => $r->created_at])->all(), 'unread' => $rows->whereNull('read_at')->count()]);
    }

    public function markNotificationRead(Request $request, int $id)
    {
        $this->init($request);
        DB::table('notifications')->where('id', $id)->where(fn($q) => $q->where('user_id', $this->actor)->orWhere('reseller_id', $this->tenant))->update(['read_at' => now()]);
        return response()->json(['read' => $id]);
    }

    public function markAllNotificationsRead(Request $request)
    {
        $this->init($request);
        $n = DB::table('notifications')->whereNull('read_at')->where(fn($q) => $q->where('user_id', $this->actor)->orWhere('reseller_id', $this->tenant))->update(['read_at' => now()]);
        return response()->json(['read' => $n]);
    }

    public function digest(Request $request)
    {
        $this->init($request);
        $row = DB::table('digest_settings')->where('user_id', $this->actor)->first();
        return response()->json(['digest' => $row ? ['frequency' => $row->frequency, 'channel' => $row->channel, 'enabled' => (bool)$row->enabled, 'last_sent_at' => $row->last_sent_at] : ['frequency' => 'daily', 'channel' => 'email', 'enabled' => false, 'last_sent_at' => null]]);
    }

    public function updateDigest(Request $request)
    {
        $this->init($request);
        $d = $request->validate(['frequency' => 'required|in:daily,weekly', 'channel' => 'required|in:email,in_app,whatsapp', 'enabled' => 'required|boolean']);
        DB::table('digest_settings')->updateOrInsert(['user_id' => $this->actor], ['frequency' => $d['frequency'], 'channel' => $d['channel'], 'enabled' => (bool)$d['enabled'], 'created_at' => now()]);
        $this->audit($request, 'reseller.digest_updated', 'digest_settings', $this->actor, $d);
        return $this->digest($request);
    }

    public function onboarding(Request $request)
    {
        $this->init($request);
        return response()->json(FeatureService::onboarding($this->tenant));
    }

    public function completeOnboardingStep(Request $request, string $step)
    {
        $this->init($request);
        return response()->json(FeatureService::completeOnboardingStep($this->tenant, $step, $this->actor));
    }

    // ------------------------------------------------------------------------------ packages: clone, bulk, per-package payment methods
    public function clonePackage(Request $request, int $id)
    {
        $this->init($request, true);
        $d = $request->validate(['name' => 'nullable|string|max:120', 'price_minor' => 'nullable|integer|min:0', 'suffix' => 'nullable|string|max:20']);
        $pkg = DB::table('internet_packages')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($pkg, 404);
        $row = (array)$pkg; unset($row['id'], $row['created_at'], $row['updated_at']);
        $row['name'] = $d['name'] ?? ($pkg->name.($d['suffix'] ?? ' (copy)'));
        if (isset($d['price_minor'])) { $row['price_minor'] = (int)$d['price_minor']; }
        $row['created_at'] = now(); $row['updated_at'] = now();
        $new = DB::table('internet_packages')->insertGetId($row);
        foreach (DB::table('package_payment_methods')->where('internet_package_id', $id)->get() as $m) { DB::table('package_payment_methods')->insert(['reseller_id' => $this->tenant, 'internet_package_id' => $new, 'method_code' => $m->method_code, 'enabled' => (bool)$m->enabled, 'priority' => (int)$m->priority, 'currency' => $m->currency, 'created_at' => now(), 'updated_at' => now()]); }
        $this->audit($request, 'package.cloned', 'internet_package', $new, ['from' => $id]);
        return response()->json(DB::table('internet_packages')->where('id', $new)->first(), 201);
    }

    public function bulkPackages(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['action' => 'required|in:enable,disable,delete,set_category,set_badge,price_percent,set_device_limit,set_type', 'ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'value' => 'nullable|string|max:120', 'percent' => 'nullable|numeric|min:-90|max:500']);
        $ok = 0; $failed = 0;
        foreach (array_unique(array_map('intval', $d['ids'])) as $id) {
            $pkg = DB::table('internet_packages')->where('id', $id)->where('reseller_id', $this->tenant)->first(); if (! $pkg) { $failed++; continue; }
            switch ($d['action']) {
                case 'enable': DB::table('internet_packages')->where('id', $id)->update(['enabled' => true, 'updated_at' => now()]); break;
                case 'disable': DB::table('internet_packages')->where('id', $id)->update(['enabled' => false, 'updated_at' => now()]); break;
                case 'delete': DB::table('internet_packages')->where('id', $id)->delete(); break;
                case 'set_category': DB::table('internet_packages')->where('id', $id)->update(['category' => $d['value'] ?: null, 'updated_at' => now()]); break;
                case 'set_badge': DB::table('internet_packages')->where('id', $id)->update(['badge' => $d['value'] ?: null, 'updated_at' => now()]); break;
                case 'set_device_limit': DB::table('internet_packages')->where('id', $id)->update(['device_limit' => $d['value'] ? (int)$d['value'] : null, 'updated_at' => now()]); break;
                case 'set_type': DB::table('internet_packages')->where('id', $id)->update(['package_type' => $d['value'] ?: 'time', 'updated_at' => now()]); break;
                case 'price_percent': $p = (float)($d['percent'] ?? 0); $price = max(0, (int)round((int)$pkg->price_minor * (1 + $p / 100))); DB::table('internet_packages')->where('id', $id)->update(['price_minor' => $price, 'updated_at' => now()]); break;
            }
            $ok++;
        }
        $bulkId = DB::table('bulk_operations')->insertGetId(['reseller_id' => $this->tenant, 'actor_id' => $this->actor, 'action' => 'packages.'.$d['action'], 'target_type' => 'internet_package', 'target_count' => count($d['ids']), 'succeeded' => $ok, 'failed' => $failed, 'summary' => json_encode(['value' => $d['value'] ?? null, 'percent' => $d['percent'] ?? null]), 'created_at' => now()]);
        $this->audit($request, 'package.bulk_'.$d['action'], 'bulk_operation', $bulkId, ['ok' => $ok, 'failed' => $failed]);
        return response()->json(['succeeded' => $ok, 'failed' => $failed]);
    }

    public function bulkLog(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('bulk_operations')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'action' => $r->action, 'target_type' => $r->target_type, 'target_count' => (int)$r->target_count, 'succeeded' => (int)$r->succeeded, 'failed' => (int)$r->failed, 'summary' => json_decode((string)$r->summary, true) ?: [], 'created_at' => $r->created_at])->all()]);
    }

    public function packagePaymentMethods(Request $request, TenantLimitService $limits)
    {
        $this->init($request);
        $packageId = (int)$request->query('package_id', 0);
        $packages = DB::table('internet_packages')->where('reseller_id', $this->tenant)->where('enabled', true)->orderBy('price_minor')->get(['id', 'name']);
        $methods = DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c', 'c.id', '=', 'a.payment_method_catalog_id')->where('a.reseller_id', $this->tenant)->where('a.enabled', true)->where('c.globally_enabled', true)->orderBy('a.priority')->get(['c.code', 'c.name', 'a.priority', 'a.fee_routing']);
        $rows = DB::table('package_payment_methods')->where('reseller_id', $this->tenant)->when($packageId, static fn($q) => $q->where('internet_package_id', $packageId))->get();
        return response()->json(['packages' => $packages->all(), 'methods' => $methods->all(), 'rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'internet_package_id' => (int)$r->internet_package_id, 'method_code' => $r->method_code, 'enabled' => (bool)$r->enabled, 'priority' => (int)$r->priority, 'currency' => $r->currency])->all()]);
    }

    public function setPackagePaymentMethod(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['internet_package_id' => 'required|integer', 'method_code' => 'required|string|max:40', 'enabled' => 'nullable|boolean', 'priority' => 'nullable|integer|min:1|max:9999', 'currency' => 'nullable|string|size:3', 'remove' => 'nullable|boolean']);
        abort_unless(DB::table('internet_packages')->where('id', $d['internet_package_id'])->where('reseller_id', $this->tenant)->exists(), 404);
        if (! empty($d['remove'])) { DB::table('package_payment_methods')->where('reseller_id', $this->tenant)->where('internet_package_id', $d['internet_package_id'])->where('method_code', $d['method_code'])->delete(); return response()->json(['removed' => true]); }
        $row = DB::table('package_payment_methods')->where('internet_package_id', $d['internet_package_id'])->where('method_code', $d['method_code'])->first();
        $values = ['enabled' => (bool)($d['enabled'] ?? true), 'priority' => (int)($d['priority'] ?? ($row->priority ?? 100)), 'currency' => $d['currency'] ?? ($row->currency ?? null), 'updated_at' => now()];
        $row ? DB::table('package_payment_methods')->where('id', $row->id)->update($values) : DB::table('package_payment_methods')->insert($values + ['reseller_id' => $this->tenant, 'internet_package_id' => $d['internet_package_id'], 'method_code' => $d['method_code'], 'created_at' => now()]);
        $this->audit($request, 'package.payment_method_set', 'internet_package', $d['internet_package_id'], $d);
        return response()->json(['saved' => true]);
    }

    // ------------------------------------------------------------------------------ payments: test connection, retries, refunds, reconciliation summary
    public function testPaymentMethod(Request $request, string $code)
    {
        $this->init($request, true);
        $activation = DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c', 'c.id', '=', 'a.payment_method_catalog_id')->where('a.reseller_id', $this->tenant)->where('c.code', $code)->first(['a.credentials_encrypted', 'c.name', 'c.configuration_schema']);
        abort_unless($activation, 404, 'Activate the method first.');
        $credentials = $activation->credentials_encrypted ? (json_decode(Crypt::decryptString($activation->credentials_encrypted), true) ?: []) : [];
        $schemaFields = json_decode((string)($activation->configuration_schema ?? 'null'), true) ?: [];
        $required = array_keys(array_filter(is_array($schemaFields) ? $schemaFields : [], static fn($f) => is_array($f) && ! empty($f['required'])));
        $missing = array_values(array_filter(array_merge($required, \App\Services\Payments\AggregatorProfile::exists($code) ? \App\Services\Payments\AggregatorProfile::requiredCredentials($code) : []), static fn($k) => empty($credentials[$k])));
        // SnapCashPay is checked against the real merchant API (GET merchant/wallet is the documented
        // connection check), so a wrong key, a test key on the live environment or a blocked host is
        // reported with the provider's own reason instead of a bare "unreachable".
        $hosts = ['snapcashpay' => null, 'paystack' => 'https://api.paystack.co', 'paypal' => 'https://api-m.sandbox.paypal.com', 'mpesa_daraja' => 'https://sandbox.safaricom.co.ke', 'mpesa_paybill' => null, 'payhero' => 'https://app.payhero.co.ke', 'kopokopo' => 'https://api.kopokopo.com', 'pesapal' => 'https://cybqa.pesapal.com', 'stripe' => 'https://api.stripe.com'];
        $host = $hosts[$code] ?? null; $reachable = null; $latency = null; $authenticated = null; $reason = null; $environment = null;
        if ($code === 'snapcashpay') {
            $environment = \App\Services\Payments\SnapCashPayClient::environment($credentials);
            $host = \App\Services\Payments\SnapCashPayClient::baseUrl($credentials);
            $problem = \App\Services\Payments\SnapCashPayClient::credentialProblem($credentials);
            if ($problem !== null) { $authenticated = false; $reason = $problem; }
            else {
                $start = microtime(true);
                try { \App\Services\Payments\SnapCashPayClient::forCredentials($credentials)->wallet(); $reachable = true; $authenticated = true; }
                catch (Throwable $e) { $failure = \App\Services\Payments\SnapCashPayClient::explainFailure($e); $reachable = $failure['definitive']; $authenticated = false; $reason = $failure['reason']; }
                $latency = (int)round((microtime(true) - $start) * 1000);
            }
        } elseif ($host) {
            $start = microtime(true);
            try { $client = new \GuzzleHttp\Client(['timeout' => 8, 'http_errors' => false]); $client->get($host); $reachable = true; } catch (Throwable $e) { $reachable = false; }
            $latency = (int)round((microtime(true) - $start) * 1000);
        }
        $ok = $missing === [] && ($reachable === null || $reachable) && $authenticated !== false;
        $this->audit($request, 'payment_method.tested', 'reseller_payment_method', $code, ['ok' => $ok, 'latency_ms' => $latency, 'authenticated' => $authenticated]);
        $message = $ok
            ? 'Credentials accepted: SnapCashPay answered the wallet check on the '.$environment.' API.'
            : ($missing ? 'Fill in: '.implode(', ', $missing) : ($reason ?: 'The provider endpoint did not answer; check outbound connectivity.'));
        return response()->json(['method' => $code, 'name' => $activation->name, 'ok' => $ok, 'configured' => $activation->credentials_encrypted !== null, 'missing_fields' => $missing, 'reachable' => $reachable, 'authenticated' => $authenticated, 'environment' => $environment, 'host' => $code === 'snapcashpay' ? $host : null, 'latency_ms' => $latency, 'reason' => $reason, 'message' => $message]);
    }

    public function retryPayment(Request $request, int $id)
    {
        $this->init($request);
        $d = $request->validate(['note' => 'nullable|string|max:500']);
        $p = DB::table('billing_payments')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($p, 404);
        abort_unless(in_array($p->status, ['failed', 'pending', 'processing'], true), 422, 'Only failed or unconfirmed payments can be retried.');
        $attempt = (int)DB::table('payment_retries')->where('billing_payment_id', $id)->count() + 1;
        abort_if($attempt > 5, 422, 'This payment has reached the retry limit; start a new checkout instead.');
        $message = 'Retry #'.$attempt.' recorded. The customer must confirm the STK prompt or complete the checkout again.'; $status = 'queued';
        if ($p->provider === 'mpesa') {
            try {
                $activation = DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c', 'c.id', '=', 'a.payment_method_catalog_id')->where('a.reseller_id', $this->tenant)->where('c.code', 'mpesa_daraja')->where('a.enabled', true)->value('a.credentials_encrypted');
                $credentials = $activation ? (json_decode(Crypt::decryptString($activation), true) ?: []) : [];
                $client = DB::table('isp_clients')->where('id', $p->isp_client_id)->value('phone');
                $callback = FeatureService::siteUrl().'/api/mpesa/callback?reference='.rawurlencode((string)$p->reference).'&token='.rawurlencode(Str::random(16));
                $response = app(MpesaDarajaService::class)->stkPush($credentials, (string)$client, (int)round(((int)$p->amount_minor) / 100), (string)$p->reference, $callback);
                $status = ($response['ResponseCode'] ?? null) === '0' ? 'sent' : 'failed'; $message = $status === 'sent' ? 'A fresh STK push was sent to the customer.' : 'Safaricom rejected the retry: '.($response['errorMessage'] ?? ($response['ResponseDescription'] ?? 'unknown error'));
            } catch (Throwable $e) { $status = 'failed'; $message = 'Retry failed: '.$e->getMessage(); }
        }
        DB::table('payment_retries')->insert(['reseller_id' => $this->tenant, 'billing_payment_id' => $id, 'attempt' => $attempt, 'status' => $status, 'next_attempt_at' => now()->addMinutes(30 * $attempt), 'last_error' => $status === 'failed' ? mb_substr($message, 0, 500) : null, 'created_at' => now()]);
        $this->audit($request, 'payment.retry', 'billing_payment', $id, ['attempt' => $attempt, 'status' => $status]);
        return response()->json(['attempt' => $attempt, 'status' => $status, 'message' => $message]);
    }

    public function paymentRetries(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('payment_retries')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'billing_payment_id' => (int)$r->billing_payment_id, 'attempt' => (int)$r->attempt, 'status' => $r->status, 'next_attempt_at' => $r->next_attempt_at, 'last_error' => $r->last_error, 'created_at' => $r->created_at])->all()]);
    }

    public function refunds(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('refunds')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(200)->get()->map(static fn($r) => ['id' => (int)$r->id, 'billing_payment_id' => (int)$r->billing_payment_id, 'amount_minor' => (int)$r->amount_minor, 'reason' => $r->reason, 'status' => $r->status, 'processed_at' => $r->processed_at, 'created_at' => $r->created_at])->all(),
            'payments' => DB::table('billing_payments as p')->leftJoin('isp_clients as c', 'c.id', '=', 'p.isp_client_id')->where('p.reseller_id', $this->tenant)->where('p.status', 'succeeded')->orderByDesc('p.id')->limit(50)->get(['p.id', 'p.reference', 'p.amount_minor', 'p.currency', 'p.provider', 'p.created_at', 'c.phone'])->all()]);
    }

    public function requestRefund(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['billing_payment_id' => 'required|integer', 'amount_minor' => 'required|integer|min:1', 'reason' => 'nullable|string|max:500', 'full' => 'nullable|boolean']);
        $amount = ! empty($d['full']) ? (int)DB::table('billing_payments')->where('id', $d['billing_payment_id'])->where('reseller_id', $this->tenant)->value('amount_minor') : (int)$d['amount_minor'];
        return response()->json(FeatureService::requestRefund($this->tenant, (int)$d['billing_payment_id'], $amount, $d['reason'] ?? null, $this->actor, true), 201);
    }

    public function reconciliation(Request $request)
    {
        $this->init($request);
        $since = now()->subDays(30);
        $paybill = DB::table('billing_payments')->where('reseller_id', $this->tenant)->where('provider', 'mpesa_paybill')->where('created_at', '>=', $since);
        $meta = static fn($p) => json_decode((string)($p->provider_metadata ?? 'null'), true) ?: [];
        $rows = (clone $paybill)->orderByDesc('id')->limit(200)->get();
        $matched = $rows->filter(static fn($p) => $p->status === 'succeeded' || ! empty($meta($p)['statement_reference']))->count();
        return response()->json(['rows' => $rows->map(static fn($p) => ['id' => (int)$p->id, 'reference' => $p->reference, 'amount_minor' => (int)$p->amount_minor, 'currency' => $p->currency, 'status' => $p->status, 'phone' => DB::table('isp_clients')->where('id', $p->isp_client_id)->value('phone'), 'statement_reference' => $meta($p)['statement_reference'] ?? null, 'created_at' => $p->created_at])->all(),
            'summary' => ['total' => $rows->count(), 'matched' => $matched, 'unmatched' => $rows->count() - $matched, 'collected_minor' => (int)$rows->where('status', 'succeeded')->sum('amount_minor')]]);
    }

    // ------------------------------------------------------------------------------ routers: remote commands, detect, profile sync, failover, RADIUS SQL
    private function router(int $id): object
    {
        $r = DB::table('isp_routers')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($r, 404, 'Router not found.');
        return $r;
    }

    private function runCommand(object $router, string $command, Request $request): array
    {
        $start = microtime(true);
        try {
            $gateway = app(RouterGatewayFactory::class)->forRouter($router);
            $trimmed = trim($command);
            // RouterOS "print" sentences are read-only: route them through print() so the replies (not the !done trap) come back.
            $output = preg_match('#^/[a-z0-9/_-]+/print$#i', $trimmed) === 1 ? $gateway->print((string)preg_replace('#/print$#i', '', $trimmed)) : $gateway->comm($trimmed);
            $text = is_array($output) ? json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : (string)$output;
            $status = 'ok';
        } catch (Throwable $e) { $text = $e->getMessage(); $status = 'failed'; }
        $id = DB::table('router_remote_commands')->insertGetId(['reseller_id' => $this->tenant, 'isp_router_id' => (int)$router->id, 'command' => mb_substr($command, 0, 500), 'status' => $status, 'output' => mb_substr((string)$text, 0, 20000), 'requested_by' => $this->actor, 'created_at' => now()]);
        $this->audit($request, 'router.remote_command', 'isp_router', $router->id, ['command' => mb_substr($command, 0, 200), 'status' => $status, 'ms' => (int)round((microtime(true) - $start) * 1000)]);
        return ['id' => $id, 'status' => $status, 'output' => $text, 'duration_ms' => (int)round((microtime(true) - $start) * 1000)];
    }

    public function remoteCommand(Request $request, int $id)
    {
        $this->init($request);
        $d = $request->validate(['command' => 'required|string|max:500']);
        return response()->json($this->runCommand($this->router($id), $d['command'], $request));
    }

    public function detectRouter(Request $request, int $id)
    {
        $this->init($request);
        $router = $this->router($id);
        $result = $this->runCommand($router, '/system/resource/print', $request);
        $payload = []; $version = null; $type = $router->router_type ?: 'mikrotik';
        if ($result['status'] === 'ok') {
            $decoded = json_decode((string)$result['output'], true);
            $first = is_array($decoded) ? ($decoded[0] ?? $decoded) : [];
            $payload = is_array($first) ? array_intersect_key($first, array_flip(['board-name', 'version', 'architecture-name', 'cpu', 'cpu-count', 'total-memory-size', 'uptime', 'factory-software', 'routeros', 'platform'])) : [];
            $version = $payload['version'] ?? null;
            $type = ! empty($payload['board-name']) ? 'mikrotik' : $type;
        }
        DB::table('isp_routers')->where('id', $router->id)->update(['router_type' => $type, 'routeros_version' => $version ?? $router->routeros_version, 'firmware_version' => $payload['factory-software'] ?? $router->firmware_version, 'autodetect_payload' => json_encode($payload), 'updated_at' => now()]);
        $this->audit($request, 'router.detected', 'isp_router', $router->id, ['type' => $type, 'version' => $version]);
        return response()->json(['detected' => $result['status'] === 'ok', 'router_type' => $type, 'routeros_version' => $version, 'payload' => $payload, 'raw' => $result]);
    }

    public function setRouterType(Request $request, int $id)
    {
        $this->init($request, true);
        $d = $request->validate(['router_type' => 'required|in:mikrotik,ubiquiti,openwrt,generic', 'access_mode' => 'nullable|in:api,ssh,ssh_api,snmp', 'firmware_version' => 'nullable|string|max:40', 'shaping_profile' => 'nullable|string|max:60', 'failover_router_id' => 'nullable|integer']);
        $router = $this->router($id);
        if (! empty($d['failover_router_id'])) { abort_unless(DB::table('isp_routers')->where('id', $d['failover_router_id'])->where('reseller_id', $this->tenant)->exists(), 404, 'Failover router not found.'); }
        DB::table('isp_routers')->where('id', $id)->update(array_filter($d, static fn($v) => $v !== null) + ['updated_at' => now()]);
        $this->audit($request, 'router.type_updated', 'isp_router', $id, $d);
        return response()->json(DB::table('isp_routers')->where('id', $id)->first(['id', 'name', 'router_type', 'access_mode', 'firmware_version', 'shaping_profile', 'failover_router_id']));
    }

    /** Enabled hotspot/PPPoE shaping profiles a package can be linked to. */
    public function shapingProfiles(Request $request)
    {
        $this->init($request);
        $rows = DB::table('shaping_profiles')->where('reseller_id', $this->tenant)->where('enabled', true)
            ->whereIn('kind', ['hotspot_profile', 'pppoe_profile'])->orderBy('name')
            ->get(['id', 'name', 'kind', 'download_kbps', 'upload_kbps', 'burst_download_kbps', 'burst_upload_kbps']);
        return response()->json(['rows' => $rows]);
    }

    public function syncProfiles(Request $request, int $id)
    {
        $this->init($request, true);
        $router = $this->router($id);
        $profiles = DB::table('shaping_profiles')->where('reseller_id', $this->tenant)->where('enabled', true)->get();
        $results = [];
        try {
            $gateway = app(RouterGatewayFactory::class)->forRouter($router);
            foreach ($profiles as $p) {
                // The profile stores kilobits per second: the words keep the "k" suffix and go to the table of the profile's kind.
                $rate = \App\Services\Routeros\RouterUserCredentials::shapingRate((int) $p->download_kbps, (int) $p->upload_kbps, $p->burst_download_kbps ? (int) $p->burst_download_kbps : null, $p->burst_upload_kbps ? (int) $p->burst_upload_kbps : null);
                // The RouterOS API path of a hotspot user profile is /ip/hotspot/user/profile (a dash is not a path separator).
                $path = match ((string) $p->kind) { 'pppoe_profile' => '/ppp/profile', 'hotspot_profile' => '/ip/hotspot/user/profile', default => null };
                if ($path === null) { $results[] = ['profile' => $p->name, 'rate_limit' => $rate, 'status' => 'skipped', 'detail' => 'A simple queue needs a target address: create it on the router.']; continue; }
                $words = ['name' => 'rva-'.$p->name, 'rate-limit' => $rate];
                $existing = $gateway->print($path, ['name' => 'rva-'.$p->name]);
                $reply = $existing ? $gateway->comm($path.'/set', ['.id' => $existing[0]['.id'] ?? ('rva-'.$p->name)] + $words) : $gateway->comm($path.'/add', $words);
                if (! empty($reply['trap'])) { $results[] = ['profile' => $p->name, 'rate_limit' => $rate, 'status' => 'failed', 'path' => $path, 'detail' => (string) $reply['trap']]; continue; }
                $results[] = ['profile' => $p->name, 'rate_limit' => $rate, 'status' => 'ok', 'path' => $path];
            }
            $pushed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'ok'));
            $failed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'failed'));
            $status = $failed > 0 ? 'failed' : 'done';
            $message = $pushed.' profiles pushed'.($failed > 0 ? ', '.$failed.' failed' : '').(count($results) > $pushed + $failed ? ', '.(count($results) - $pushed - $failed).' skipped' : '');
        } catch (Throwable $e) { $status = 'failed'; $message = $e->getMessage(); }
        $runId = DB::table('router_sync_runs')->insertGetId(['reseller_id' => $this->tenant, 'isp_router_id' => (int)$router->id, 'kind' => 'profiles', 'status' => $status, 'created_count' => count($results), 'message' => $message, 'requested_by' => $this->actor, 'created_at' => now()]);
        $this->audit($request, 'router.profiles_synced', 'isp_router', $router->id, ['status' => $status, 'count' => count($results)]);
        return response()->json(['id' => $runId, 'status' => $status, 'message' => $message, 'profiles' => $results]);
    }

    public function syncRuns(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('router_sync_runs')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'isp_router_id' => $r->isp_router_id, 'kind' => $r->kind, 'status' => $r->status, 'created_count' => (int)$r->created_count, 'updated_count' => (int)$r->updated_count, 'removed_count' => (int)$r->removed_count, 'duration_ms' => (int)$r->duration_ms, 'message' => $r->message, 'created_at' => $r->created_at])->all()]);
    }

    public function failover(Request $request, int $id)
    {
        $this->init($request, true);
        $d = $request->validate(['failover_router_id' => 'required|integer', 'switch_now' => 'nullable|boolean']);
        $router = $this->router($id);
        abort_unless(DB::table('isp_routers')->where('id', $d['failover_router_id'])->where('reseller_id', $this->tenant)->where('id', '<>', $id)->exists(), 404, 'Choose another router of this reseller as the failover target.');
        $moved = 0;
        if (($d['switch_now'] ?? false) && $router->health !== 'online') {
            $moved = DB::table('client_sessions')->where('reseller_id', $this->tenant)->where('isp_router_id', $id)->where('status', 'active')->update(['isp_router_id' => (int)$d['failover_router_id'], 'updated_at' => now()]);
        }
        DB::table('isp_routers')->where('id', $id)->update(['failover_router_id' => (int)$d['failover_router_id'], 'updated_at' => now()]);
        $this->audit($request, 'router.failover_set', 'isp_router', $id, ['failover_router_id' => (int)$d['failover_router_id'], 'moved_sessions' => $moved]);
        return response()->json(['failover_router_id' => (int)$d['failover_router_id'], 'moved_sessions' => $moved]);
    }

    public function radiusOverview(Request $request)
    {
        $this->init($request);
        $sessions = DB::table('client_sessions as s')->leftJoin('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.reseller_id', $this->tenant)->where('s.status', 'active')->orderByDesc('s.id')->limit(200)->get(['s.id', 's.paid_until', 's.bytes_in', 's.bytes_out', 's.mac_address', 's.ip_address', 's.last_interim_at', 's.last_accounting_at', 's.interim_interval', 'c.phone', 'c.name']);
        return response()->json([
            'sessions' => $sessions->map(static fn($s) => ['session_id' => (int)$s->id, 'username' => \App\Services\Routeros\RouterUserCredentials::username((int)$s->id), 'client' => $s->name ?: $s->phone, 'phone' => $s->phone, 'paid_until' => $s->paid_until, 'bytes_in' => (int)$s->bytes_in, 'bytes_out' => (int)$s->bytes_out, 'mac_address' => $s->mac_address, 'ip_address' => $s->ip_address, 'interim_interval' => $s->interim_interval, 'last_interim_at' => $s->last_interim_at, 'last_accounting_at' => $s->last_accounting_at, 'sql_rows' => DB::table('radcheck')->where('username', 'nb-s'.$s->id)->count()])->all(),
            'counts' => ['radcheck' => DB::table('radcheck')->count(), 'radreply' => DB::table('radreply')->count(), 'radusergroup' => DB::table('radusergroup')->count(), 'mac_allowlist' => DB::table('mac_allowlist')->where('reseller_id', $this->tenant)->where('enabled', true)->count()],
            'runs' => DB::table('radius_sync_runs')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(20)->get()->all(),
            'bridge' => ['token_set' => config('services.access_control_token') !== null && config('services.access_control_token') !== '', 'endpoints' => ['/api/radius/authorize', '/api/radius/post-auth', '/api/radius/acct', '/api/radius/accounting']],
        ]);
    }

    public function radiusSync(Request $request)
    {
        $this->init($request, true);
        $result = FeatureService::radiusSqlSync($this->tenant, true);
        $this->audit($request, 'radius.sql_sync_requested', 'radius', $this->tenant, $result);
        return response()->json($result);
    }

    public function radiusReconcile(Request $request, int $routerId)
    {
        $this->init($request);
        $router = $this->router($routerId);
        $users = [];
        try { $users = app(RouterGatewayFactory::class)->forRouter($router)->print('/ip/hotspot/active', []); } catch (Throwable $e) { try { $users = app(RouterGatewayFactory::class)->forRouter($router)->print('/ppp/active', []); } catch (Throwable) {} }
        $result = FeatureService::radiusReconcile($this->tenant, is_array($users) ? $users : []);
        DB::table('radius_sync_runs')->insert(['reseller_id' => $this->tenant, 'kind' => 'reconcile', 'status' => 'done', 'created_count' => 0, 'updated_count' => 0, 'removed_count' => count($result['orphans']), 'message' => json_encode(['orphans' => array_slice($result['orphans'], 0, 50)]), 'created_at' => now()]);
        $this->audit($request, 'radius.reconciled', 'isp_router', $routerId, ['orphans' => count($result['orphans'])]);
        return response()->json($result);
    }

    public function radiusCleanup(Request $request)
    {
        $this->init($request, true);
        $result = FeatureService::radiusCleanup($this->tenant);
        $this->audit($request, 'radius.cleanup_requested', 'radius', $this->tenant, $result);
        return response()->json($result);
    }

    public function radiusExport(Request $request)
    {
        $this->init($request);
        $usernames = DB::table('client_sessions')->where('reseller_id', $this->tenant)->whereIn('status', ['active', 'pending'])->get()->map(static fn($s) => \App\Services\Routeros\RouterUserCredentials::username((int)$s->id))->all();
        return response()->streamDownload(static function () use ($usernames) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['table', 'username', 'attribute', 'op', 'value']);
            foreach (['radcheck', 'radreply'] as $table) { foreach (DB::table($table)->whereIn('username', $usernames ?: ['__none__'])->orderBy('username')->get() as $r) { fputcsv($out, CsvSanitizer::row([$table, $r->username, $r->attribute, $r->op, $r->value])); } }
            foreach (DB::table('radusergroup')->whereIn('username', $usernames ?: ['__none__'])->get() as $r) { fputcsv($out, CsvSanitizer::row(['radusergroup', $r->username, 'Group-Name', ':=', $r->groupname])); }
            fclose($out);
        }, 'radius-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------------------------ themes: versions, rollback, marketplace, QR
    public function themeVersions(Request $request)
    {
        $this->init($request);
        $sites = DB::table('sales_points')->where('reseller_id', $this->tenant)->get(['id', 'name', 'slug', 'branding']);
        return response()->json(['versions' => DB::table('theme_versions')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(50)->get()->map(static fn($v) => ['id' => (int)$v->id, 'sales_point_id' => $v->sales_point_id, 'version' => (int)$v->version, 'layout' => $v->layout, 'skin' => $v->skin, 'custom_css' => $v->custom_css, 'strings' => json_decode((string)($v->strings ?? 'null'), true) ?: [], 'note' => $v->note, 'active' => (bool)$v->active, 'created_at' => $v->created_at])->all(),
            'sites' => $sites->map(static fn($s) => ['id' => (int)$s->id, 'name' => $s->name, 'slug' => $s->slug, 'branding' => json_decode((string)($s->branding ?? 'null'), true) ?: []])->all(),
            'marketplace' => array_values(array_filter(array_map(static fn($t) => ['id' => $t['id'], 'name' => $t['name'], 'layout' => $t['layout'], 'skin' => $t['skin'], 'description' => $t['description'] ?? ''], HotspotTemplates::all()), static fn($t) => true))]);
    }

    public function publishThemeVersion(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['sales_point_id' => 'required|integer', 'layout' => 'nullable|string|max:40', 'skin' => 'nullable|string|max:40', 'custom_css' => 'nullable|string|max:20000', 'strings' => 'nullable|string|max:20000', 'note' => 'nullable|string|max:190']);
        $site = DB::table('sales_points')->where('id', $d['sales_point_id'])->where('reseller_id', $this->tenant)->first(); abort_unless($site, 404);
        $branding = json_decode((string)($site->branding ?? 'null'), true) ?: [];
        $template = HotspotTemplates::find((string)($branding['template'] ?? '')) ?? HotspotTemplates::find(HotspotTemplates::DEFAULT_ID);
        $strings = [];
        foreach (preg_split('/\r\n|\r|\n/', (string)($d['strings'] ?? '')) ?: [] as $line) { if (preg_match('/^\s*([a-z]{2}(?:-[a-z]{2})?)\s*[:=]\s*(.+)$/i', $line, $m) === 1) { $strings[strtolower($m[1])][] = trim($m[2]); } }
        $existing = DB::table('theme_versions')->where('reseller_id', $this->tenant)->where('sales_point_id', $site->id)->count() + 1;
        $id = DB::table('theme_versions')->insertGetId(['reseller_id' => $this->tenant, 'sales_point_id' => (int)$site->id, 'version' => $existing, 'layout' => $d['layout'] ?? $template['layout'], 'skin' => $d['skin'] ?? $template['skin'], 'custom_css' => $d['custom_css'] ?? null, 'strings' => $strings ? json_encode($strings) : null, 'snapshot' => json_encode($branding), 'note' => $d['note'] ?? null, 'active' => true, 'created_by' => $this->actor, 'created_at' => now()]);
        DB::table('theme_versions')->where('reseller_id', $this->tenant)->where('sales_point_id', $site->id)->where('id', '<>', $id)->update(['active' => false]);
        $branding['custom_css'] = $d['custom_css'] ?? ($branding['custom_css'] ?? null);
        DB::table('sales_points')->where('id', $site->id)->update(['branding' => json_encode(array_filter($branding, static fn($v) => $v !== null)), 'updated_at' => now()]);
        $this->audit($request, 'theme.version_published', 'theme_version', $id, ['site' => $site->slug, 'version' => $existing]);
        return response()->json(['id' => $id, 'version' => $existing], 201);
    }

    public function activateThemeVersion(Request $request, int $id)
    {
        $this->init($request, true);
        $v = DB::table('theme_versions')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($v, 404);
        $branding = json_decode((string)($v->snapshot ?? 'null'), true) ?: [];
        $branding['template'] = $v->layout.'-'.$v->skin; $branding['custom_css'] = $v->custom_css;
        DB::transaction(static function () use ($v, $branding) {
            DB::table('theme_versions')->where('reseller_id', $v->reseller_id)->where('sales_point_id', $v->sales_point_id)->update(['active' => false]);
            DB::table('theme_versions')->where('id', $v->id)->update(['active' => true]);
            if ($v->sales_point_id) { DB::table('sales_points')->where('id', $v->sales_point_id)->update(['branding' => json_encode($branding), 'updated_at' => now()]); }
        });
        $this->audit($request, 'theme.version_activated', 'theme_version', $id, ['version' => (int)$v->version]);
        return response()->json(['active' => $id]);
    }

    /** QR code (SVG) for a portal URL — fetched server-side so the console CSP stays 'self' only. */
    public function qr(Request $request)
    {
        $this->init($request);
        $slug = (string)$request->query('slug', '');
        abort_unless($slug !== '' && DB::table('sales_points')->where('slug', $slug)->where('reseller_id', $this->tenant)->exists(), 404);
        $pointId = (int) DB::table('sales_points')->where('slug', $slug)->where('reseller_id', $this->tenant)->value('id');
        // The poster points at the reseller's own domain when it has one that is already serving.
        $text = \App\Support\CustomDomain::portalUrl($pointId, $slug, $request->query('ref') ? 'ref='.rawurlencode((string)$request->query('ref')) : '');
        // Dependency-free SVG encoder (App\Support\QrCode, zxing-verified v1-10); poster and on-screen QR share the same bytes.
        $svg = \App\Support\QrCode::svg($text, 220);
        return response()->json(['url' => $text, 'svg' => $svg, 'image' => $svg === null ? null : 'data:image/svg+xml;base64,'.base64_encode($svg)]);
    }

    // ------------------------------------------------------------------------------ analytics: portal views, A/B results, speed tests, KPIs, comparisons, real-time map
    public function portalAnalytics(Request $request)
    {
        $this->init($request);
        $days = max(1, min(90, (int)$request->query('days', 14))); $since = now()->subDays($days);
        $q = DB::table('portal_page_views')->where('reseller_id', $this->tenant)->where('created_at', '>=', $since);
        return response()->json(['days' => $days, 'total' => (clone $q)->count(),
            'by_day' => (clone $q)->selectRaw('DATE(created_at) as day, COUNT(*) as views')->groupByRaw('DATE(created_at)')->orderBy('day')->get()->all(),
            'by_device' => (clone $q)->selectRaw('device, COUNT(*) as views')->groupBy('device')->get()->all(),
            'by_language' => (clone $q)->selectRaw('language, COUNT(*) as views')->groupBy('language')->get()->all(),
            'by_path' => (clone $q)->selectRaw('path, COUNT(*) as views')->groupBy('path')->orderByDesc('views')->limit(10)->get()->all(),
            'by_site' => DB::table('portal_page_views as v')->where('v.reseller_id', $this->tenant)->where('v.created_at', '>=', $since)->leftJoin('sales_points as sp', 'sp.id', '=', 'v.sales_point_id')->selectRaw('COALESCE(sp.name, "(direct)") as site, COUNT(*) as views')->groupBy('site')->get()->all(),
            'by_variant' => (clone $q)->whereNotNull('variant')->selectRaw('variant, COUNT(*) as views')->groupBy('variant')->get()->all(),
            'ab_tests' => FeatureService::abResults($this->tenant)]);
    }

    public function concludeAbTest(Request $request, int $id)
    {
        $this->init($request, true);
        $d = $request->validate(['winner_variant' => 'required|string|max:40']);
        $t = DB::table('ab_tests')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($t, 404);
        DB::table('ab_tests')->where('id', $id)->update(['status' => 'concluded', 'winner_variant' => $d['winner_variant'], 'results' => json_encode(FeatureService::abResults($this->tenant, $id)[0] ?? []), 'ended_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'ab_test.concluded', 'ab_test', $id, $d);
        return response()->json(['id' => $id, 'status' => 'concluded']);
    }

    public function speedTests(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('speed_tests')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'download_kbps' => (int)$r->download_kbps, 'upload_kbps' => (int)$r->upload_kbps, 'latency_ms' => $r->latency_ms, 'jitter_ms' => $r->jitter_ms, 'device' => $r->device, 'created_at' => $r->created_at])->all()]);
    }

    public function guestPasses(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('guest_passes')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(200)->get()->map(static fn($r) => ['id' => (int)$r->id, 'code_suffix' => $r->code_suffix, 'minutes' => (int)$r->minutes, 'max_uses' => (int)$r->max_uses, 'used_count' => (int)$r->used_count, 'guest_name' => $r->guest_name, 'sales_point_id' => $r->sales_point_id, 'expires_at' => $r->expires_at, 'created_at' => $r->created_at])->all()]);
    }

    public function createGuestPasses(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['sales_point_id' => 'nullable|integer', 'minutes' => 'required|integer|min:5|max:43200', 'count' => 'required|integer|min:1|max:200', 'max_uses' => 'nullable|integer|min:1|max:100', 'guest_name' => 'nullable|string|max:120', 'expires_at' => 'nullable|date']);
        return response()->json(FeatureService::createGuestPasses($this->tenant, $d['sales_point_id'] ?? null, (int)$d['minutes'], (int)$d['count'], (int)($d['max_uses'] ?? 1), $d['guest_name'] ?? null, isset($d['expires_at']) ? \Illuminate\Support\Carbon::parse($d['expires_at'])->format('Y-m-d H:i:s') : null, $this->actor), 201);
    }

    public function referralLinks(Request $request)
    {
        $this->init($request);
        $clients = DB::table('isp_clients')->where('reseller_id', $this->tenant)->orderBy('name')->limit(300)->get(['id', 'name', 'phone', 'referral_code', 'account_credit_minor']);
        return response()->json(['links' => DB::table('referral_links')->where('reseller_id', $this->tenant)->orderByDesc('id')->get()->map(static fn($l) => ['id' => (int)$l->id, 'code' => $l->code, 'referrer_client_id' => $l->referrer_client_id, 'reward_minor' => (int)$l->reward_minor, 'reward_minutes' => $l->reward_minutes, 'status' => $l->status, 'uses' => (int)$l->uses, 'created_at' => $l->created_at])->all(),
            'rewards' => DB::table('referral_rewards')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'referral_link_id' => (int)$r->referral_link_id, 'referee_client_id' => (int)$r->referee_client_id, 'reward_minor' => (int)$r->reward_minor, 'reward_minutes' => $r->reward_minutes, 'status' => $r->status, 'created_at' => $r->created_at])->all(),
            'clients' => $clients->map(static fn($c) => ['id' => (int)$c->id, 'name' => $c->name, 'phone' => $c->phone, 'referral_code' => $c->referral_code, 'credit_minor' => (int)$c->account_credit_minor])->all()]);
    }

    public function createReferralLink(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['referrer_client_id' => 'nullable|integer', 'reward_minor' => 'nullable|integer|min:0|max:1000000', 'reward_minutes' => 'nullable|integer|min:1|max:43200']);
        if (! empty($d['referrer_client_id'])) { abort_unless(DB::table('isp_clients')->where('id', $d['referrer_client_id'])->where('reseller_id', $this->tenant)->exists(), 404); }
        return response()->json(FeatureService::createReferralLink($this->tenant, $d['referrer_client_id'] ?? null, (int)($d['reward_minor'] ?? 0), isset($d['reward_minutes']) ? (int)$d['reward_minutes'] : null, $this->actor), 201);
    }

    /**
     * Add-on domains: the reseller's own domains, the CNAME they must point at, the portals a domain may serve and
     * whether the current plan includes the feature.
     */
    public function customDomains(Request $request)
    {
        $this->init($request);
        $rows = DB::table('custom_domains')->where('reseller_id', $this->tenant)->orderByDesc('primary')->orderByDesc('id')->get()
            ->map(static fn ($r) => CustomDomain::present($r))->all();
        return response()->json([
            'rows' => $rows,
            'cname_target' => CustomDomain::cnameTarget(),
            'portal_options' => CustomDomain::portalOptions($this->tenant),
            'access' => CustomDomain::access($this->tenant),
            'max' => (int) config('custom_domains.max_per_reseller', 5),
        ]);
    }

    public function addCustomDomain(Request $request)
    {
        $this->init($request, true);
        $access = CustomDomain::access($this->tenant);
        abort_unless($access['allowed'], 403, $access['reason']);
        $d = $request->validate([
            'domain' => ['required', 'string', 'max:190', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i'],
            'sales_point_id' => ['nullable', 'integer'],
        ]);
        $domain = CustomDomain::normalizeHost($d['domain']);
        foreach (CustomDomain::platformHosts() as $platform) {
            abort_if($domain === $platform || str_ends_with($domain, '.'.$platform), 422, 'That domain belongs to the platform.');
        }
        abort_if(DB::table('custom_domains')->where('domain', $domain)->exists(), 422, 'That domain is already registered on the platform.');
        $max = (int) config('custom_domains.max_per_reseller', 5);
        abort_if(DB::table('custom_domains')->where('reseller_id', $this->tenant)->count() >= $max, 422, 'You can attach up to '.$max.' domains. Remove one to add another.');
        $pointId = null;
        if (! empty($d['sales_point_id'])) {
            $pointId = DB::table('sales_points')->where('id', $d['sales_point_id'])->where('reseller_id', $this->tenant)->where('status', 'active')->value('id');
            abort_unless($pointId, 422, 'Choose one of your active portals for this domain.');
        }
        $token = 'remitova-verification='.Str::random(24);
        $primary = ! DB::table('custom_domains')->where('reseller_id', $this->tenant)->exists();
        $id = DB::table('custom_domains')->insertGetId([
            'reseller_id' => $this->tenant, 'sales_point_id' => $pointId, 'domain' => $domain, 'verification_token' => $token,
            'primary' => $primary, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit($request, 'custom_domain.added', 'custom_domain', $id, ['domain' => $domain]);
        return response()->json([
            'id' => $id, 'domain' => $domain, 'verification_token' => $token, 'primary' => $primary, 'cname_target' => CustomDomain::cnameTarget(),
            'instructions' => 'Add a TXT record for the domain (or for _remitova.'.$domain.') with the value shown, then press Verify. After that, point a CNAME for '.$domain.' at '.CustomDomain::cnameTarget().'.',
        ], 201);
    }

    /** Ownership (DNS TXT) and, once proven, whether the domain already points at the platform and answers over HTTPS. */
    public function verifyCustomDomain(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('custom_domains')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        $txt = CustomDomain::txtMatches((string) $row->domain, (string) $row->verification_token);
        $probe = null;
        if ($txt['verified']) {
            DB::table('custom_domains')->where('id', $id)->update(['verified_at' => $row->verified_at ?? now(), 'updated_at' => now()]);
            $probe = CustomDomain::probe((string) $row->domain);
            CustomDomain::applyProbe($id, $probe);
        } elseif ($row->verified_at === null) {
            DB::table('custom_domains')->where('id', $id)->update(['verified_at' => null, 'updated_at' => now()]);
        }
        CustomDomain::forget((string) $row->domain);
        $this->audit($request, 'custom_domain.verified', 'custom_domain', $id, ['verified' => $txt['verified'], 'dns_status' => $probe['dns_status'] ?? null, 'live' => $probe['live'] ?? false]);
        if (! $txt['verified']) { $message = 'No matching TXT record found yet — DNS changes can take a few minutes.'; }
        elseif ($probe['live']) { $message = 'Domain verified and live at https://'.$row->domain.'/.'; }
        elseif ($probe['dns_status'] === 'ok') { $message = 'Domain verified, and it points at the platform. A certificate for '.$row->domain.' still has to be issued by the web server — see “Going live”.'; }
        else { $message = 'Domain verified. Now point a CNAME for '.$row->domain.' at '.CustomDomain::cnameTarget().', then press Check.'; }
        return response()->json(['id' => $id, 'verified' => $txt['verified'], 'txt_records_seen' => $txt['seen'], 'probe' => $probe, 'message' => $message]);
    }

    /** Re-run the DNS and HTTPS check of a verified domain. */
    public function checkCustomDomain(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('custom_domains')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        abort_if($row->verified_at === null, 409, 'Verify the domain first: add the TXT record shown, then press Verify.');
        $probe = CustomDomain::probe((string) $row->domain);
        CustomDomain::applyProbe($id, $probe);
        $this->audit($request, 'custom_domain.checked', 'custom_domain', $id, ['dns_status' => $probe['dns_status'], 'ssl_status' => $probe['ssl_status'], 'live' => $probe['live']]);
        return response()->json(['id' => $id, 'probe' => $probe, 'message' => $probe['detail']]);
    }

    /** Bind a domain to another portal of this reseller (or clear the binding: the first active portal is used). */
    public function updateCustomDomain(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('custom_domains')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        $d = $request->validate(['sales_point_id' => ['present', 'nullable', 'integer']]);
        $pointId = null;
        if (! empty($d['sales_point_id'])) {
            $pointId = DB::table('sales_points')->where('id', $d['sales_point_id'])->where('reseller_id', $this->tenant)->where('status', 'active')->value('id');
            abort_unless($pointId, 422, 'Choose one of your active portals for this domain.');
        }
        DB::table('custom_domains')->where('id', $id)->update(['sales_point_id' => $pointId, 'updated_at' => now()]);
        CustomDomain::forget((string) $row->domain);
        $this->audit($request, 'custom_domain.updated', 'custom_domain', $id, ['sales_point_id' => $pointId]);
        return response()->json(['id' => $id, 'sales_point_id' => $pointId, 'message' => 'Domain updated.']);
    }

    public function primaryCustomDomain(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('custom_domains')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        DB::transaction(function () use ($id): void {
            DB::table('custom_domains')->where('reseller_id', $this->tenant)->update(['primary' => false, 'updated_at' => now()]);
            DB::table('custom_domains')->where('id', $id)->update(['primary' => true, 'updated_at' => now()]);
        });
        CustomDomain::forget((string) $row->domain);
        $this->audit($request, 'custom_domain.primary', 'custom_domain', $id, ['domain' => $row->domain]);
        return response()->json(['id' => $id, 'primary' => true]);
    }

    public function deleteCustomDomain(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('custom_domains')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        DB::table('custom_domains')->where('id', $id)->where('reseller_id', $this->tenant)->delete();
        DB::table('acme_challenges')->where('domain', $row->domain)->delete();
        CustomDomain::forget((string) $row->domain);
        $this->audit($request, 'custom_domain.removed', 'custom_domain', $id, ['domain' => $row->domain]);
        return response()->json(['deleted' => $id]);
    }

    // ------------------------------------------------------------------------------ sandbox, KPIs, comparisons, real-time map, reports, alerts, SLA, e-mail previews, sales point coordinates
    public function sandboxTransactions(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('sandbox_transactions')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'provider' => $r->provider, 'reference' => $r->reference, 'amount_minor' => (int)$r->amount_minor, 'status' => $r->status, 'created_at' => $r->created_at])->all()]);
    }

    public function sandboxTransaction(Request $request)
    {
        $this->init($request, true);
        $d = $request->validate(['provider' => 'required|string|max:40', 'amount_minor' => 'required|integer|min:0', 'status' => 'nullable|in:succeeded,failed,pending', 'note' => 'nullable|string|max:190']);
        $reference = 'SBX-'.strtoupper(Str::random(12));
        $id = DB::table('sandbox_transactions')->insertGetId(['reseller_id' => $this->tenant, 'provider' => $d['provider'], 'reference' => $reference, 'amount_minor' => (int)$d['amount_minor'], 'status' => $d['status'] ?? 'succeeded', 'metadata' => json_encode(['note' => $d['note'] ?? null]), 'created_by' => $this->actor, 'created_at' => now()]);
        $this->audit($request, 'sandbox.transaction', 'sandbox_transaction', $id, $d);
        return response()->json(['id' => $id, 'reference' => $reference], 201);
    }

    public function kpis(Request $request)
    {
        $this->init($request);
        $vars = ['revenue_today' => (int)(DB::table('billing_payments')->where('reseller_id', $this->tenant)->where('status', 'succeeded')->whereDate('created_at', now()->toDateString())->sum('amount_minor') ?? 0),
            'revenue_30d' => (int)(DB::table('billing_payments')->where('reseller_id', $this->tenant)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor') ?? 0),
            'active_sessions' => DB::table('client_sessions')->where('reseller_id', $this->tenant)->where('status', 'active')->count(), 'clients' => DB::table('isp_clients')->where('reseller_id', $this->tenant)->count(),
            'new_clients_7d' => DB::table('isp_clients')->where('reseller_id', $this->tenant)->where('created_at', '>=', now()->subDays(7))->count(), 'payments_30d' => DB::table('billing_payments')->where('reseller_id', $this->tenant)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->count(),
            'failed_payments_24h' => DB::table('billing_payments')->where('reseller_id', $this->tenant)->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(), 'routers_online' => DB::table('isp_routers')->where('reseller_id', $this->tenant)->where('health', 'online')->count(), 'routers' => DB::table('isp_routers')->where('reseller_id', $this->tenant)->count(), 'open_tickets' => DB::table('support_tickets')->where('reseller_id', $this->tenant)->where('status', '!=', 'resolved')->count()];
        $out = [];
        foreach (DB::table('custom_kpis')->where('reseller_id', $this->tenant)->get() as $k) {
            $expr = (string)$k->expression;
            $value = null; $error = null;
            try { $value = \App\Support\Arithmetic::evaluate($expr, $vars); } catch (\InvalidArgumentException $e) { $error = $e->getMessage(); }
            $out[] = ['id' => (int)$k->id, 'name' => $k->name, 'expression' => $expr, 'unit' => $k->unit, 'value' => $value, 'error' => $error];
        }
        return response()->json(['kpis' => $out, 'variables' => array_keys($vars), 'values' => $vars]);
    }

    public function compare(Request $request)
    {
        $this->init($request);
        $d = $request->validate(['metric' => 'required|in:revenue,sessions,clients,payments', 'days' => 'nullable|integer|min:1|max:90']);
        $days = (int)($d['days'] ?? 7);
        $measure = static function (string $metric, int $resellerId, \Illuminate\Support\Carbon $from, \Illuminate\Support\Carbon $to) {
            return match ($metric) {
                'sessions' => DB::table('client_sessions')->where('reseller_id', $resellerId)->whereBetween('created_at', [$from, $to])->count(),
                'clients' => DB::table('isp_clients')->where('reseller_id', $resellerId)->whereBetween('created_at', [$from, $to])->count(),
                'payments' => DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->count(),
                default => (int)(DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->sum('amount_minor') ?? 0),
            };
        };
        $current = $measure($d['metric'], $this->tenant, now()->subDays($days), now()); $previous = $measure($d['metric'], $this->tenant, now()->subDays(2 * $days), now()->subDays($days));
        $series = match ($d['metric']) {
            'sessions' => DB::table('client_sessions')->where('reseller_id', $this->tenant)->where('created_at', '>=', now()->subDays(2 * $days))->selectRaw('DATE(created_at) as day, COUNT(*) as value')->groupByRaw('DATE(created_at)'),
            'clients' => DB::table('isp_clients')->where('reseller_id', $this->tenant)->where('created_at', '>=', now()->subDays(2 * $days))->selectRaw('DATE(created_at) as day, COUNT(*) as value')->groupByRaw('DATE(created_at)'),
            default => DB::table('billing_payments')->where('reseller_id', $this->tenant)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(2 * $days))->selectRaw('DATE(created_at) as day, SUM(amount_minor) as value')->groupByRaw('DATE(created_at)'),
        };
        return response()->json(['metric' => $d['metric'], 'days' => $days, 'current' => $current, 'previous' => $previous, 'change_percent' => $previous ? round(100 * ($current - $previous) / $previous, 1) : null, 'series' => $series->orderBy('day')->get()->all()]);
    }

    public function realtimeMap(Request $request)
    {
        $this->init($request);
        $sites = DB::table('sales_points')->where('reseller_id', $this->tenant)->get(['id', 'name', 'slug', 'address', 'status']);
        $routers = DB::table('isp_routers')->where('reseller_id', $this->tenant)->get(['id', 'name', 'sales_point_id', 'health', 'telemetry']);
        return response()->json(['sites' => $sites->map(fn($s) => ['id' => (int)$s->id, 'name' => $s->name, 'slug' => $s->slug, 'address' => $s->address, 'status' => $s->status, 'active_sessions' => DB::table('client_sessions')->where('reseller_id', $this->tenant)->whereIn('isp_router_id', DB::table('isp_routers')->where('sales_point_id', $s->id)->where('reseller_id', $this->tenant)->select('id'))->where('status', 'active')->count(),
            'routers' => $routers->where('sales_point_id', $s->id)->map(static fn($r) => ['id' => (int)$r->id, 'name' => $r->name, 'health' => $r->health, 'telemetry' => json_decode((string)($r->telemetry ?? 'null'), true) ?: []])->values()->all()])->all(),
            'active_sessions' => DB::table('client_sessions')->where('reseller_id', $this->tenant)->where('status', 'active')->count(), 'checked_at' => now()->toIso8601String()]);
    }

    public function reportRun(Request $request)
    {
        $this->init($request);
        $d = $request->validate(['report' => 'required|in:revenue,payments,sessions,clients,routers', 'days' => 'nullable|integer|min:1|max:365', 'format' => 'nullable|in:json,csv']);
        $result = FeatureService::report($this->tenant, $d['report'], ['days' => (int)($d['days'] ?? 30)]);
        FeatureService::saveReportRun($this->tenant, $d['report'], $d['format'] ?? 'json', $result);
        if (($d['format'] ?? 'json') === 'csv') { return response()->streamDownload(static function () use ($result) { $out = fopen('php://output', 'w'); fputcsv($out, $result['columns']); foreach ($result['rows'] as $r) { fputcsv($out, CsvSanitizer::row(array_map(static fn($c) => $r[$c] ?? '', $result['columns']))); } fclose($out); }, $d['report'].'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']); }
        return response()->json($result + ['runs' => DB::table('report_runs')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(10)->get()->map(static fn($r) => ['id' => (int)$r->id, 'report' => $r->report, 'rows' => (int)$r->rows, 'created_at' => $r->created_at])->all()]);
    }

    public function alertsEvaluate(Request $request)
    {
        $this->init($request);
        $fired = [];
        foreach (DB::table('alert_rules')->where('reseller_id', $this->tenant)->where('enabled', true)->get() as $rule) {
            $value = FeatureService::alertValue($rule->metric, $this->tenant);
            $hit = match ($rule->operator) { '>=' => $value >= (float)$rule->threshold, '>' => $value > (float)$rule->threshold, '<=' => $value <= (float)$rule->threshold, '<' => $value < (float)$rule->threshold, default => false };
            DB::table('alert_rules')->where('id', $rule->id)->update(['last_value' => (string)$value]);
            if ($hit && ! ($rule->last_fired_at && strtotime((string)$rule->last_fired_at) > time() - 600)) { FeatureService::notifyReseller($this->tenant, 'warning', 'Alert: '.$rule->metric.' '.$rule->operator.' '.$rule->threshold, 'Current value '.$value.'. Rule #'.$rule->id, '/reseller/reports'); DB::table('alert_rules')->where('id', $rule->id)->update(['last_fired_at' => now()]); $fired[] = ['id' => (int)$rule->id, 'metric' => $rule->metric, 'value' => $value]; }
        }
        return response()->json(['fired' => $fired, 'rules' => DB::table('alert_rules')->where('reseller_id', $this->tenant)->get()->map(fn($r) => ['id' => (int)$r->id, 'metric' => $r->metric, 'operator' => $r->operator, 'threshold' => (float)$r->threshold, 'current' => FeatureService::alertValue($r->metric, $this->tenant), 'last_fired_at' => $r->last_fired_at])->all()]);
    }

    public function slaDesk(Request $request)
    {
        $this->init($request);
        $rows = DB::table('support_tickets as t')->leftJoin('isp_clients as c', 'c.id', '=', 't.isp_client_id')->where('t.reseller_id', $this->tenant)->where('t.status', '!=', 'resolved')->orderByRaw('ISNULL(t.sla_due_at), t.sla_due_at')->limit(200)->get(['t.id', 't.reference', 't.subject', 't.status', 't.priority', 't.created_at', 't.sla_hours', 't.sla_due_at', 't.first_response_at', 't.sla_breached', 't.responded_at', 'c.name', 'c.phone']);
        $now = time();
        return response()->json(['rows' => $rows->map(static fn($t) => ['id' => (int)$t->id, 'reference' => $t->reference, 'subject' => $t->subject, 'client' => $t->name ?: $t->phone, 'status' => $t->status, 'priority' => $t->priority, 'created_at' => $t->created_at, 'sla_due_at' => $t->sla_due_at, 'first_response_at' => $t->first_response_at, 'breached' => $t->sla_due_at ? (bool)($t->sla_breached || (!$t->first_response_at && strtotime((string)$t->sla_due_at) < $now)) : false, 'minutes_left' => $t->sla_due_at && ! $t->first_response_at ? (int)round((strtotime((string)$t->sla_due_at) - $now) / 60) : null])->all(),
            'summary' => ['open' => $rows->where('status', 'open')->count(), 'in_progress' => $rows->where('status', 'in_progress')->count(), 'breached' => $rows->filter(static fn($t) => $t->sla_due_at && ($t->sla_breached || (!$t->first_response_at && strtotime((string)$t->sla_due_at) < $now)))->count()]]);
    }

    public function emailPreviews(Request $request)
    {
        $this->init($request);
        return response()->json(['rows' => DB::table('email_previews')->where('reseller_id', $this->tenant)->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'recipient' => $r->recipient, 'subject' => $r->subject, 'body' => $r->body, 'provider' => $r->provider, 'status' => $r->status, 'sent_at' => $r->sent_at, 'created_at' => $r->created_at])->all()]);
    }

    public function emailSend(Request $request, int $id)
    {
        $this->init($request, true);
        $row = DB::table('email_previews')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($row, 404);
        abort_unless((bool)filter_var((string)$row->recipient, FILTER_VALIDATE_EMAIL), 422, 'Recipient must be a valid e-mail address.');
        try { \Illuminate\Support\Facades\Mail::raw((string)$row->body, static fn($m) => $m->to($row->recipient)->subject((string)$row->subject)); $status = 'sent'; } catch (Throwable $e) { $status = 'failed'; }
        DB::table('email_previews')->where('id', $id)->update(['status' => $status, 'sent_at' => now()]);
        $this->audit($request, 'email_preview.'.$status, 'email_preview', $id, []);
        return response()->json(['id' => $id, 'status' => $status]);
    }

    public function updateSalesPoint(Request $request, int $id)
    {
        $this->init($request, true);
        $d = $request->validate(['name' => 'nullable|string|max:120', 'address' => 'nullable|string|max:250', 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'status' => 'nullable|in:active,inactive']);
        $site = DB::table('sales_points')->where('id', $id)->where('reseller_id', $this->tenant)->first(); abort_unless($site, 404);
        $values = array_filter($d, static fn($v) => $v !== null) + ['updated_at' => now()];
        DB::table('sales_points')->where('id', $id)->update($values);
        $this->audit($request, 'sales_point.updated', 'sales_point', $id, array_keys($values));
        return response()->json(DB::table('sales_points')->where('id', $id)->first());
    }

    public function whatsappTest(Request $request, WhatsAppService $whatsapp)
    {
        $this->init($request, true);
        $d = $request->validate(['to' => 'required|string|max:32', 'message' => 'nullable|string|max:1000']);
        try { $result = $whatsapp->test($this->tenant, $d['to']); $ok = (bool)($result['ok'] ?? $result['success'] ?? ($result['sent'] ?? true)); $info = $result; } catch (Throwable $e) { $ok = false; $info = ['error' => $e->getMessage()]; }
        $this->audit($request, 'whatsapp.test', 'whatsapp', $d['to'], ['ok' => $ok]);
        return response()->json(['ok' => $ok, 'result' => $info]);
    }
}
