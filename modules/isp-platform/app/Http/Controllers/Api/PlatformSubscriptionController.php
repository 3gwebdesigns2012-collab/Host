<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlatformBillingService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Reseller-facing view and payment of the platform subscription invoices (5.38). */
class PlatformSubscriptionController extends Controller
{
    public function overview(Request $request, PlatformBillingService $billing, \App\Services\Billing\PlatformPaymentGateways $gateways)
    {
        $tenant = $this->tenant($request);
        $overview = $billing->overview($tenant);
        $overview['payment']['methods'] = $gateways->paymentOptions();
        return response()->json($overview);
    }

    /** Pay an invoice: M-Pesa STK push (default), Paystack / PayPal hosted checkout (returns redirect_url) or SnapCashPay push. */
    public function pay(Request $request, int $invoiceId, PlatformBillingService $billing, \App\Services\Billing\PlatformPaymentGateways $gateways)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        $d = $request->validate(['method' => 'nullable|in:mpesa_stk,paystack,paypal,snapcashpay', 'phone' => 'required_unless:method,paystack,paypal|string|min:7|max:32', 'email' => 'nullable|email|max:190']);
        $invoice = DB::table('platform_invoices')->where('id', $invoiceId)->where('reseller_id', $tenant)->first(); abort_unless($invoice, 404, 'Invoice not found.');
        $method = (string)($d['method'] ?? 'mpesa_stk');
        if ($method === 'mpesa_stk') {
            $result = $billing->requestPayment($invoice, (string)($d['phone'] ?? ''), url('/api/platform/mpesa/callback'));
            return response()->json($result, 202);
        }
        $result = $gateways->start($method, $invoice, $d['phone'] ?? null, $d['email'] ?? ($request->user()?->email));
        return response()->json($result, 202);
    }

    public function claimPaybill(Request $request, int $invoiceId, PlatformBillingService $billing)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        $d = $request->validate(['mpesa_reference' => 'required|string|min:6|max:40', 'phone' => 'required|string|min:7|max:32']);
        $invoice = DB::table('platform_invoices')->where('id', $invoiceId)->where('reseller_id', $tenant)->first(); abort_unless($invoice, 404, 'Invoice not found.');
        return response()->json(['invoice' => $billing->recordPaybillClaim($invoice, strtoupper(trim($d['mpesa_reference'])), $d['phone']), 'message' => 'Thanks - the platform team will confirm your M-Pesa payment and the subscription will extend automatically.']);
    }

    /** Reseller chose a package in the public store: open its subscription + invoice and land on the billing page. */
    public function choosePlan(Request $request, PlatformBillingService $billing)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        $d = $request->validate(['plan' => 'required|string|max:80']);
        $plan = DB::table('platform_plans')->where(static fn($q) => $q->where('slug', $d['plan'])->orWhere('code', $d['plan']))->where('enabled', true)->first();
        abort_unless($plan, 404, 'That package is not available.');
        $result = $billing->choosePlan($tenant, (int)$plan->id, $request->user()?->id);
        return response()->json($result + ['plan' => ['id' => (int)$plan->id, 'name' => $plan->name, 'code' => $plan->code, 'price_minor' => (int)$plan->price_minor, 'currency' => $plan->currency]], $result['created'] ? 201 : 200);
    }

    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request, ['reseller', 'reseller_admin', 'owner', 'agent']);
    }

    private function assertManager(Request $request, int $tenant): void
    {
        $user = $request->user(); $membershipRole = $user ? DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canManage((string)$user->role, $membershipRole), 403, 'Your account and reseller membership do not permit subscription payments.');
    }
}
