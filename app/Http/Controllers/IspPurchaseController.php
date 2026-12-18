<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Main-site storefront and admin summary for ISP reseller subscriptions (not end-customer Wi-Fi bundles). */
final class IspPurchaseController extends Controller
{
    public function __construct(private readonly PaymentGatewayManager $gateways) {}

    public function adminIndex(): View
    {
        $ready = false;
        $plans = collect();
        $packages = collect();
        $errorMessage = null;
        $client = app(\App\Services\Remitova\RemitovaIspClient::class);
        try {
            $catalog = $client->catalog();
            $remote = (array) ($catalog['data'] ?? []);
            $plans = collect($remote['plans'] ?? [])->map(fn ($row) => (object) $row);
            $packages = collect($remote['packages'] ?? [])->map(fn ($row) => (object) $row);
            $ready = true;
        } catch (\Throwable $exception) {
            report($exception);
            $errorMessage = $exception instanceof \RuntimeException
                ? $exception->getMessage()
                : 'The ISP service is temporarily unavailable. Retry safely; payment state has not been changed.';
        }

        return view('admin.remitova.isp', [
            'plans' => $plans,
            'packages' => $packages,
            'paymentMethods' => $this->gateways->activeGateways('KES'),
            'centralWorkspaceReady' => $ready,
            'customerPackagesReady' => $ready,
            'ispBaseUrl' => $client->baseUrl(),
            'ispConfigured' => $client->isConfigured(),
            'ispErrorMessage' => $errorMessage,
        ]);
    }

    /**
     * Persist runtime ISP integration settings (DB-backed, secret encrypted) so the
     * control centre can be connected from the admin UI without editing .env.
     */
    public function saveIntegration(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'base_url' => 'required|url|max:300',
            'shared_secret' => 'required|string|min:32|max:500',
        ]);
        $base = rtrim($data['base_url'], '/');
        if (! str_starts_with($base, 'https://') && ! app()->environment(['local', 'testing'])) {
            return back()->withInput()->withErrors(['base_url' => 'The ISP integration endpoint must use HTTPS.']);
        }

        \App\Models\Setting::setValue('isp.base_url', $base, 'integration', 'string', false,
            'ISP base URL', 'Base URL of the independently deployed ISP platform (usually https://your-domain/isp).');
        \App\Models\Setting::setValue('isp.shared_secret', $data['shared_secret'], 'integration', 'string', true,
            'ISP shared secret', 'Must exactly match REMITOVA_ISP_SHARED_SECRET in the ISP app .env.');

        return redirect()->route('admin.remitova.isp')->with('success',
            'ISP integration saved. The control centre reconnected using the new settings.');
    }

    /** Preserve the existing ISP end-customer internet package catalogue. */
    public function savePackage(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'speed_mbps' => 'required|integer|min:1|max:100000',
            'price' => 'required|numeric|min:0.01|max:10000000',
            'currency' => 'required|string|in:KES',
            'validity_minutes' => 'required|integer|min:1|max:525600',
            'data_cap_mb' => 'nullable|integer|min:1|max:1000000000',
            'enabled' => 'nullable|boolean',
        ]);
        try {
            app(\App\Services\Remitova\RemitovaIspClient::class)->saveCatalogItem('packages', $id, [
                'name' => trim($data['name']),
                'speed_mbps' => (int) $data['speed_mbps'],
                'price_minor' => (int) round((float) $data['price'] * 100),
                'currency' => 'KES',
                'validity_minutes' => (int) $data['validity_minutes'],
                'data_cap_mb' => $data['data_cap_mb'] ?? null,
                'enabled' => $request->boolean('enabled'),
                'main_admin_id' => (int) $request->user()->id,
                'main_admin_email' => (string) $request->user()->email,
            ], 'isp-admin-package-'.($id ?? 'new').'-'.Str::uuid());
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withInput()->withErrors(['package' => 'The ISP package service is unavailable or rejected this change.']);
        }
        return redirect()->route('admin.remitova.isp')->with('success', 'Customer internet package saved.');
    }

    /** Manage reseller SaaS packages through the authenticated ISP service boundary. */
    public function saveResellerPlan(Request $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'price' => 'required|integer|min:1|max:10000000',
            'currency' => 'required|string|in:KES',
            'billing_period' => 'required|in:monthly,annual',
            'summary' => 'nullable|string|max:2000',
            'features' => 'nullable|string|max:5000',
            'limits' => 'nullable|string|max:2000',
            'enabled' => 'nullable|boolean',
            'show_on_website' => 'nullable|boolean',
        ]);
        $limits = [];
        if (trim((string) ($data['limits'] ?? '')) !== '') {
            $limits = json_decode((string) $data['limits'], true);
            if (! is_array($limits)) {
                throw ValidationException::withMessages(['limits' => 'Enter valid JSON for package limits.']);
            }
        }
        $features = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($data['features'] ?? '')) ?: [])));
        try {
            app(\App\Services\Remitova\RemitovaIspClient::class)->saveCatalogItem('plans', $id, [
                'name' => trim($data['name']),
                'price_minor' => (int) $data['price'] * 100,
                'currency' => 'KES',
                'billing_period' => $data['billing_period'],
                'summary' => trim((string) ($data['summary'] ?? '')) ?: null,
                'features' => $features,
                'limits' => $limits,
                'enabled' => $request->boolean('enabled'),
                'show_on_website' => $request->boolean('show_on_website'),
                'main_admin_id' => (int) $request->user()->id,
                'main_admin_email' => (string) $request->user()->email,
            ], 'isp-admin-plan-'.($id ?? 'new').'-'.Str::uuid());
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withInput()->withErrors(['plan' => 'The ISP subscription service is unavailable or rejected this change.']);
        }
        return redirect()->route('admin.remitova.isp')->with('success', 'ISP reseller subscription package saved.');
    }

    /** Main Remitova account selects and pays for the reseller software package using an admin-enabled gateway. */
    public function checkout(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_unless($user->email_verified_at !== null, 403, 'Verify your Remitova email before purchasing an ISP reseller package.');

        $data = $request->validate([
            'plan_id' => 'required|integer|min:1',
            'gateway' => 'required|string|max:60',
            'phone' => 'required|string|min:7|max:32',
            'paystack_channel' => 'nullable|string|in:mpesa,airtel,card',
            'snapcashpay_channel' => 'nullable|string|in:mpesa,airtel',
            'idempotency_key' => 'required|string|min:8|max:100',
        ]);
        try {
            $catalog = app(\App\Services\Remitova\RemitovaIspClient::class)->catalog();
        } catch (\Throwable $exception) {
            report($exception);
            abort(503, 'ISP subscription checkout is temporarily unavailable. Please retry shortly.');
        }
        $plans = collect((array) data_get($catalog, 'data.plans', []));
        $planData = $plans->first(fn ($row) => (int) data_get($row, 'id') === (int) $data['plan_id']);
        $plan = is_array($planData) ? (object) $planData : null;
        abort_unless($plan && (bool) $plan->enabled && (bool) $plan->show_on_website, 404,
            'This ISP reseller package is no longer available.');
        abort_if((int) $plan->price_minor < 100 || (int) $plan->price_minor % 100 !== 0, 422,
            'Reseller package prices must be whole KES amounts for the enabled payment methods.');

        $currency = strtoupper((string) $plan->currency);
        if (! in_array($data['gateway'], $this->gateways->allowedCheckoutSlugs($currency), true)) {
            throw ValidationException::withMessages(['payment' => 'This payment method is not currently enabled by the Remitova administrator.']);
        }

        $phone = preg_replace('/\D+/', '', (string) $data['phone']) ?: '';
        if (str_starts_with($phone, '0')) $phone = '254'.substr($phone, 1);
        if (! preg_match('/^254\d{9}$/', $phone)) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid Kenyan mobile number, for example 0712345678.']);
        }

        $result = $this->gateways->initiate(
            gatewaySlug: $data['gateway'],
            amount: (float) $plan->price_minor / 100,
            currency: $currency,
            purpose: 'isp_reseller_plan',
            metadata: [
                'isp_reseller_plan_id' => (int) $plan->id,
                'isp_reseller_plan_code' => (string) $plan->code,
                'isp_reseller_plan_name' => (string) $plan->name,
                'package_name' => (string) $plan->name,
                'isp_reseller_plan_period' => (string) $plan->billing_period,
                'phone' => $phone,
                'email' => (string) $user->email,
                'name' => (string) $user->name,
                'paystack_channel' => $data['paystack_channel'] ?? null,
                'snapcashpay_channel' => $data['snapcashpay_channel'] ?? null,
                'description' => 'ISP reseller package: '.$plan->name,
            ],
            userId: (int) $user->id,
            idempotencyKey: hash('sha256', 'isp-reseller:'.$user->id.':'.$plan->id.':'.$data['idempotency_key']),
        );

        /** @var Transaction $transaction */
        $transaction = $result['transaction'];
        if (! $result['result']['success']) {
            return back()->withInput()->withErrors(['payment' => $result['result']['message'] ?? 'Payment could not be started.']);
        }
        if ($this->gateways->supportsEmbeddedCheckout($transaction)) {
            return redirect()->route('checkout.pay', $transaction->reference);
        }
        if (! empty($result['result']['redirect_url'])) {
            return redirect()->away((string) $result['result']['redirect_url']);
        }

        return redirect()->route('checkout.status', $transaction->reference)
            ->with('info', $result['result']['message'] ?? 'Payment is being processed.');
    }

}
