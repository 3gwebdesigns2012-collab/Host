<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Remitova\CustomerBundleService;
use App\Services\Remitova\ResellerPlanFulfillmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Narrow, authenticated machine interface for the main Remitova application. */
final class InternalRemitovaController extends Controller
{
    public function catalog(): JsonResponse
    {
        $plans = DB::table('platform_plans')->orderBy('sort_order')->orderBy('price_minor')->limit(500)
            ->get(['id', 'code', 'name', 'price_minor', 'currency', 'billing_period', 'summary', 'features', 'limits', 'enabled', 'show_on_website']);
        $storefront = DB::table('resellers')->where('slug', 'remitova-isp')->first(['id', 'name', 'slug', 'status']);
        $packages = $storefront
            ? DB::table('internet_packages')->where('reseller_id', (int) $storefront->id)->orderBy('price_minor')->limit(500)
                ->get(['id', 'name', 'speed_mbps', 'price_minor', 'currency', 'validity_minutes', 'data_cap_mb', 'enabled'])
            : collect();
        return response()->json(['ok' => true, 'data' => [
            'plans' => $plans, 'packages' => $packages, 'storefront' => $storefront,
        ]]);
    }

    public function portalSummary(Request $request): JsonResponse
    {
        $identity = $request->validate([
            'main_user_id' => ['nullable', 'integer', 'min:1'],
            'email' => ['nullable', 'email', 'max:190'],
            'email_verified' => ['sometimes', 'boolean'],
        ]);
        $identity['email_verified'] = (bool) ($identity['email_verified'] ?? false);
        $plans = DB::table('platform_plans')->where('enabled', true)->where('show_on_website', true)
            ->orderBy('sort_order')->orderBy('price_minor')->get();
        $storefront = DB::table('resellers')->where('slug', 'remitova-isp')->first();
        $packages = $storefront && $storefront->status === 'active'
            ? DB::table('internet_packages')->where('reseller_id', (int) $storefront->id)->where('enabled', true)
                ->orderBy('price_minor')->get()
            : collect();

        $activeSessions = collect();
        $workspace = false;
        $subscription = null;
        if ($identity['email_verified'] && $storefront) {
            $linkedId = DB::table('main_user_links')->where('main_user_id', (int) $identity['main_user_id'])->value('isp_user_id');
            $moduleUser = $linkedId
                ? DB::table('users')->where('id', (int) $linkedId)->first()
                : DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower((string) $identity['email'])])->first();
            if ($moduleUser) {
                $membership = DB::table('reseller_members as members')->join('resellers', 'resellers.id', '=', 'members.reseller_id')
                    ->where('members.user_id', (int) $moduleUser->id)->whereIn('resellers.status', ['active', 'trial'])
                    ->where(fn ($query) => $query->whereNull('resellers.subscription_ends_at')->orWhere('resellers.subscription_ends_at', '>', now()))
                    ->orderByRaw("CASE members.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")
                    ->first(['resellers.id as reseller_id', 'members.role']);
                if ($membership) {
                    $workspace = true;
                    $subscription = DB::table('platform_subscriptions as subscriptions')
                        ->join('platform_plans as plans', 'plans.id', '=', 'subscriptions.platform_plan_id')
                        ->where('subscriptions.reseller_id', (int) $membership->reseller_id)
                        ->whereIn('subscriptions.status', ['active', 'trial', 'pending'])->orderByDesc('subscriptions.id')
                        ->first(['subscriptions.status', 'subscriptions.ends_at', 'plans.name as plan_name', 'plans.billing_period', 'plans.price_minor', 'plans.currency']);
                }
            }
            if (Schema::hasTable('main_client_links')) {
                $activeSessions = DB::table('client_sessions as sessions')
                    ->join('isp_clients as clients', 'clients.id', '=', 'sessions.isp_client_id')
                    ->join('main_client_links as links', 'links.isp_client_id', '=', 'clients.id')
                    ->join('billing_payments as payments', 'payments.id', '=', 'sessions.billing_payment_id')
                    ->leftJoin('internet_packages as packages', 'packages.id', '=', 'payments.internet_package_id')
                    ->where('links.main_user_id', (int) $identity['main_user_id'])
                    ->where('sessions.reseller_id', (int) $storefront->id)->where('sessions.status', 'active')
                    ->where('sessions.paid_until', '>', now())->orderByDesc('sessions.paid_until')->limit(10)
                    ->get(['sessions.id', 'sessions.paid_until', 'packages.name as package_name', 'payments.reference as payment_reference', 'payments.amount_minor', 'payments.currency']);
            }
        }

        return response()->json(['ok' => true, 'data' => [
            'plans' => $plans, 'packages' => $packages, 'storefront' => $storefront,
            'active_sessions' => $activeSessions, 'reseller_workspace' => $workspace,
            'reseller_subscription' => $subscription,
        ]]);
    }

    public function health(): JsonResponse
    {
        $required = ['users', 'resellers', 'reseller_members', 'isp_clients', 'internet_packages', 'billing_payments',
            'client_sessions', 'platform_plans', 'platform_subscriptions', 'platform_invoices',
            'main_sso_tickets', 'main_user_links', 'main_client_links', 'main_reseller_orders'];
        $missing = array_values(array_filter($required, fn (string $table): bool => ! Schema::hasTable($table)));
        return response()->json([
            'ok' => $missing === [],
            'data' => ['service' => 'remitova-isp', 'api_version' => 1, 'schema_ready' => $missing === [], 'missing_tables' => $missing],
        ], $missing === [] ? 200 : 503);
    }

    public function savePlan(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price_minor' => ['required', 'integer', 'min:100', 'max:1000000000'],
            'currency' => ['required', 'string', 'in:KES'],
            'billing_period' => ['required', 'in:monthly,annual'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'features' => ['array', 'max:50'],
            'features.*' => ['string', 'max:300'],
            'limits' => ['array', 'max:50'],
            'enabled' => ['required', 'boolean'],
            'show_on_website' => ['required', 'boolean'],
            'main_admin_id' => ['required', 'integer', 'min:1'],
            'main_admin_email' => ['required', 'email', 'max:190'],
        ]);
        $planId = DB::transaction(function () use ($data, $id): int {
            $plan = $id ? DB::table('platform_plans')->where('id', $id)->lockForUpdate()->first() : null;
            abort_if($id !== null && ! $plan, 404, 'ISP reseller plan was not found.');
            $name = trim($data['name']);
            $base = Str::slug($name).($data['billing_period'] === 'annual' ? '-annual' : '');
            $code = $plan?->code ?: Str::limit(str_replace('-', '_', $base), 60, '');
            if (! $plan) abort_if(DB::table('platform_plans')->where('code', $code)->exists(), 422,
                'A plan with this name and billing period already exists.');
            $row = [
                'name' => $name, 'price_minor' => (int) $data['price_minor'], 'currency' => 'KES',
                'billing_period' => $data['billing_period'], 'summary' => trim((string) ($data['summary'] ?? '')) ?: null,
                'headline' => trim((string) ($data['summary'] ?? '')) ?: null,
                'features' => json_encode(array_values($data['features'] ?? []), JSON_THROW_ON_ERROR),
                'limits' => json_encode($data['limits'] ?? [], JSON_THROW_ON_ERROR),
                'enabled' => (bool) $data['enabled'], 'show_on_website' => (bool) $data['show_on_website'],
                'updated_at' => now(),
            ];
            if ($plan) {
                DB::table('platform_plans')->where('id', $id)->update($row);
                $savedId = (int) $id;
            } else {
                $row += [
                    'code' => $code, 'slug' => Str::limit($base, 60, ''), 'icon' => '▣',
                    'featured' => false,
                    'sort_order' => (int) DB::table('platform_plans')->max('sort_order') + 1,
                    'created_at' => now(),
                ];
                $savedId = (int) DB::table('platform_plans')->insertGetId($row);
            }
            if (DB::getSchemaBuilder()->hasTable('audit_events')) {
                DB::table('audit_events')->insert([
                    'reseller_id' => null, 'actor_id' => null,
                    'event' => $plan ? 'platform.remitova_plan_updated' : 'platform.remitova_plan_created',
                    'subject_type' => 'platform_plan', 'subject_id' => (string) $savedId,
                    'metadata' => json_encode(['main_admin_id' => (int) $data['main_admin_id'], 'main_admin_email' => strtolower($data['main_admin_email'])], JSON_THROW_ON_ERROR),
                    'ip_address' => null, 'created_at' => now(),
                ]);
            }
            return $savedId;
        }, 3);
        return response()->json(['ok' => true, 'data' => ['id' => $planId]]);
    }

    public function savePackage(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'speed_mbps' => ['required', 'integer', 'min:1', 'max:100000'],
            'price_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'currency' => ['required', 'string', 'in:KES'],
            'validity_minutes' => ['required', 'integer', 'min:1', 'max:525600'],
            'data_cap_mb' => ['nullable', 'integer', 'min:1', 'max:1000000000'],
            'enabled' => ['required', 'boolean'],
            'main_admin_id' => ['required', 'integer', 'min:1'],
            'main_admin_email' => ['required', 'email', 'max:190'],
        ]);
        $packageId = DB::transaction(function () use ($data, $id): int {
            $central = DB::table('resellers')->where('slug', 'remitova-isp')->lockForUpdate()->first();
            abort_unless($central, 503, 'The central ISP storefront has not been provisioned.');
            $package = $id ? DB::table('internet_packages')->where('id', $id)
                ->where('reseller_id', $central->id)->lockForUpdate()->first() : null;
            abort_if($id !== null && ! $package, 404, 'Central ISP bundle was not found.');
            $row = [
                'name' => trim($data['name']), 'speed_mbps' => (int) $data['speed_mbps'],
                'price_minor' => (int) $data['price_minor'], 'currency' => 'KES',
                'validity_minutes' => (int) $data['validity_minutes'], 'data_cap_mb' => $data['data_cap_mb'] ?? null,
                'enabled' => (bool) $data['enabled'], 'updated_at' => now(),
            ];
            if ($package) {
                DB::table('internet_packages')->where('id', $id)->update($row);
                $savedId = (int) $id;
            } else {
                $row += ['reseller_id' => (int) $central->id, 'created_at' => now()];
                $savedId = (int) DB::table('internet_packages')->insertGetId($row);
            }
            if (DB::getSchemaBuilder()->hasTable('audit_events')) {
                DB::table('audit_events')->insert([
                    'reseller_id' => (int) $central->id, 'actor_id' => null,
                    'event' => $package ? 'catalog.remitova_bundle_updated' : 'catalog.remitova_bundle_created',
                    'subject_type' => 'internet_package', 'subject_id' => (string) $savedId,
                    'metadata' => json_encode(['main_admin_id' => (int) $data['main_admin_id'], 'main_admin_email' => strtolower($data['main_admin_email'])], JSON_THROW_ON_ERROR),
                    'ip_address' => null, 'created_at' => now(),
                ]);
            }
            return $savedId;
        }, 3);
        return response()->json(['ok' => true, 'data' => ['id' => $packageId]]);
    }

    public function createCustomerCheckoutIntent(Request $request, CustomerBundleService $bundles): JsonResponse
    {
        $data = $request->validate([
            'main_user_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['required', 'string', 'max:40'],
            'package_id' => ['required', 'integer', 'min:1'],
        ]);
        return response()->json(['ok' => true, 'data' => $bundles->checkoutIntent($data)]);
    }

    public function fulfillCustomerBundle(Request $request, CustomerBundleService $bundles): JsonResponse
    {
        $data = $request->validate([
            'main_transaction_id' => ['required', 'integer', 'min:1'],
            'main_user_id' => ['required', 'integer', 'min:1'],
            'reseller_id' => ['required', 'integer', 'min:1'],
            'client_id' => ['required', 'integer', 'min:1'],
            'package_id' => ['required', 'integer', 'min:1'],
            'package_name' => ['required', 'string', 'max:120'],
            'validity_minutes' => ['required', 'integer', 'min:1', 'max:525600'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'gateway' => ['required', 'string', 'max:60'],
            'gateway_reference' => ['nullable', 'string', 'max:140'],
            'paid_at' => ['nullable', 'date'],
            'session_token' => ['required', 'string', 'min:32', 'max:128'],
        ]);
        abort_unless(hash_equals('remitova-isp-tx-'.$data['main_transaction_id'],
            (string) $request->header('Idempotency-Key', '')), 422, 'A stable fulfillment idempotency key is required.');
        return response()->json(['ok' => true, 'data' => $bundles->fulfill($data)]);
    }

    public function customerBundleAccess(Request $request, CustomerBundleService $bundles): JsonResponse
    {
        $data = $request->validate([
            'main_transaction_id' => ['required', 'integer', 'min:1'],
            'reseller_id' => ['required', 'integer', 'min:1'],
            'client_id' => ['required', 'integer', 'min:1'],
        ]);
        return response()->json(['ok' => true, 'data' => $bundles->accessStatus($data)]);
    }

    public function fulfillResellerPlan(Request $request, ResellerPlanFulfillmentService $fulfillment): JsonResponse
    {
        $data = $request->validate([
            'main_transaction_id' => ['required', 'integer', 'min:1'],
            'main_user_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'email_verified_at' => ['required', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
            'plan_code' => ['required', 'string', 'max:60'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'gateway' => ['required', 'string', 'max:60'],
            'gateway_reference' => ['nullable', 'string', 'max:140'],
            'paid_at' => ['nullable', 'date'],
        ]);
        $key = (string) $request->header('Idempotency-Key', '');
        abort_unless(hash_equals('remitova-isp-tx-'.$data['main_transaction_id'], $key), 422,
            'A valid stable fulfillment idempotency key is required.');

        return response()->json(['ok' => true, 'data' => $fulfillment->fulfill($data)]);
    }

    public function createSsoTicket(Request $request): JsonResponse
    {
        $data = $request->validate([
            'main_user_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', 'string', 'in:user,admin,main_admin'],
            'email_verified_at' => ['nullable', 'date'],
            'purpose' => ['required', 'string', 'in:admin_console,reseller_console'],
        ]);
        $key = (string) $request->header('Idempotency-Key', '');
        abort_unless(preg_match('/^[A-Za-z0-9:_-]{12,120}$/', $key), 422, 'A stable SSO request idempotency key is required.');
        $data['email'] = strtolower(trim($data['email']));

        if ($data['purpose'] === 'admin_console') {
            abort_unless(in_array($data['role'], ['admin', 'main_admin'], true), 403,
                'Only a verified main-site administrator can open ISP controls.');
        } else {
            abort_unless($data['role'] === 'user' && ! empty($data['email_verified_at']), 403,
                'A verified Remitova account is required for reseller SSO.');
            $moduleUser = DB::table('users')->whereRaw('LOWER(email) = ?', [$data['email']])->first();
            abort_unless($moduleUser && in_array((string) $moduleUser->role, ['reseller', 'reseller_admin', 'owner', 'agent'], true)
                && DB::table('reseller_members')->where('user_id', (int) $moduleUser->id)->exists(), 403,
                'No ISP reseller membership matches this verified Remitova email.');
            abort_unless(DB::table('reseller_members as members')
                ->join('resellers', 'resellers.id', '=', 'members.reseller_id')
                ->where('members.user_id', (int) $moduleUser->id)
                ->whereIn('resellers.status', ['active', 'trial'])
                ->where(fn ($query) => $query->whereNull('resellers.subscription_ends_at')->orWhere('resellers.subscription_ends_at', '>', now()))
                ->exists(), 403, 'The ISP reseller workspace is inactive or its subscription has expired.');
        }

        $ticket = DB::transaction(function () use ($data, $key, $request): string {
            $existing = DB::table('main_sso_tickets')->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing && $existing->consumed_at === null && now()->lt($existing->expires_at) && $existing->ticket_ciphertext) {
                return Crypt::decryptString((string) $existing->ticket_ciphertext);
            }
            if ($existing) {
                // Preserve the consumed/expired record as audit evidence while releasing
                // its idempotency key so a fresh handoff can be issued.
                DB::table('main_sso_tickets')->where('id', $existing->id)->update(['idempotency_key' => null, 'updated_at' => now()]);
            }

            $ticket = Str::random(64);
            DB::table('main_sso_tickets')->insert([
                'ticket_hash' => hash('sha256', $ticket),
                'ticket_ciphertext' => Crypt::encryptString($ticket),
                'idempotency_key' => $key,
                'main_user_id' => (int) $data['main_user_id'],
                'main_name' => trim($data['name']),
                'main_email' => $data['email'],
                'main_phone' => $data['phone'] ?? null,
                'main_role' => $data['role'],
                'main_email_verified_at' => $data['email_verified_at'] ?? null,
                'purpose' => $data['purpose'],
                'ip_address' => $request->ip(),
                'expires_at' => now()->addSeconds(90),
                'consumed_at' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return $ticket;
        });

        return response()->json(['ok' => true, 'data' => [
            'ticket' => $ticket,
            'consume_url' => rtrim((string) config('app.url'), '/').'/sso/consume',
            'expires_in' => 90,
        ]]);
    }
}
