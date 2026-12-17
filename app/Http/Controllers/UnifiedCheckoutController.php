<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\DocumentVerificationService;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\BrandingConfig;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Shared multi-gateway payment callbacks, transaction status, and branded receipt generation for Remitova invoices.
 */
class UnifiedCheckoutController extends Controller
{
    public function __construct(
        protected PaymentGatewayManager $gatewayManager,
        protected DocumentVerificationService $documentVerification,
    ) {}

    public function initiatePayment(Request $request): JsonResponse|RedirectResponse
    {
        $currency = strtoupper((string) ($request->input('currency') ?: (function_exists('tenant_currency') ? tenant_currency() : 'USD')));
        $allowedSlugs = $this->gatewayManager->allowedCheckoutSlugs($currency);
        if ($allowedSlugs === []) {
            return response()->json([
                'status' => 'error',
                'message' => 'No payment method is currently activated by the administrator.',
            ], 422);
        }

        $data = $request->validate([
            'gateway' => ['required', 'string', 'max:60', \Illuminate\Validation\Rule::in($allowedSlugs)],
            'paystack_channel' => 'nullable|string|in:mpesa,airtel,card',
            'snapcashpay_channel' => 'nullable|string|in:mpesa,airtel',
            'amount' => 'required|numeric|min:10|max:10000000',
            'currency' => 'nullable|string|max:10',
            'purpose' => 'nullable|string|max:60',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:160',
            'name' => 'nullable|string|max:160',
            'description' => 'nullable|string|max:180',
            'idempotency_key' => 'nullable|string|max:100',
        ]);

        $res = $this->gatewayManager->initiate(
            gatewaySlug: $data['gateway'],
            amount: (float) $data['amount'],
            currency: ($data['currency'] ?? '') ?: $currency,
            purpose: ($data['purpose'] ?? '') ?: 'general',
            metadata: [
                'paystack_channel' => $data['gateway'] === 'paystack' ? ($data['paystack_channel'] ?? '') : '',
                'snapcashpay_channel' => $data['gateway'] === 'snapcashpay' ? ($data['snapcashpay_channel'] ?? '') : '',
                'idempotency_key' => ($data['idempotency_key'] ?? '') ?: '',
                'phone' => $data['phone'] ?? auth()->user()?->phone,
                'email' => $data['email'] ?? auth()->user()?->email,
                'name' => $data['name'] ?? auth()->user()?->name,
                'description' => ($data['description'] ?? '') ?: 'Remitova service payment',
            ],
            userId: auth()->id(),
            idempotencyKey: ($data['idempotency_key'] ?? '') ?: null
        );

        /** @var Transaction $tx */
        $tx = $res['transaction'];
        $isEmbedded = $this->gatewayManager->supportsEmbeddedCheckout($tx);
        $payUrl = $isEmbedded ? route('checkout.pay', $tx->reference) : null;

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $res['result']['success'],
                'reference' => $tx->reference,
                'status' => $tx->status,
                'message' => $res['result']['message'],
                'redirect_url' => $payUrl ?? $res['result']['redirect_url'],
                'pay_url' => $payUrl,
                'hosted_fallback_url' => $res['result']['redirect_url'] ?? null,
                'access_code' => $res['result']['access_code'] ?? null,
                'embedded_checkout' => $isEmbedded,
                'fallback_gateway' => $res['fallback']?->slug,
            ], $res['result']['success'] ? 200 : 422);
        }

        if ($payUrl !== null) {
            return redirect()->to($payUrl);
        }

        if (! empty($res['result']['redirect_url'])) {
            return redirect()->away((string) $res['result']['redirect_url']);
        }

        return back()->with($res['result']['success'] ? 'success' : 'error', $res['result']['message']);
    }

    public function webhook(Request $request, string $gateway): JsonResponse
    {
        $out = $this->gatewayManager->handleWebhook($gateway, $request);

        return response()->json($out, (int) ($out['status'] ?? 200));
    }

    /**
     * Safaricom Daraja B2C v3 asynchronous Result callback (filter-safe path: no `mpesa`/`safaricom`).
     */
    public function darajaB2cResult(Request $request): JsonResponse
    {
        $out = app(\App\Services\AgentPayoutDispatcherService::class)->handleDarajaB2cCallback($request, false);

        return response()->json($out, 200);
    }

    /**
     * Safaricom Daraja B2C v3 QueueTimeout callback (filter-safe path: no `mpesa`/`safaricom`).
     */
    public function darajaB2cTimeout(Request $request): JsonResponse
    {
        $out = app(\App\Services\AgentPayoutDispatcherService::class)->handleDarajaB2cCallback($request, true);

        return response()->json($out, 200);
    }

    public function callback(Request $request, string $gateway): RedirectResponse
    {
        $ref = (string) ($request->query('reference') ?? $request->query('order_reference') ?? $request->query('trxref') ?? $request->query('api_ref') ?? '');
        if ($ref !== '') {
            $tx = Transaction::query()->where('reference', $ref)->orWhere('gateway_reference', $ref)->first();
            if ($tx) {
                $verified = $this->gatewayManager->verifyAndFulfill($tx);
                if ($verified['status'] === 'success') {
                    if ($tx->purpose === 'remitova_invoice') {
                        return redirect('/invoices')->with('success', 'Invoice payment confirmed and posted to your account.');
                    }
                    if ($tx->purpose === 'sales_agent_verification_fee') {
                        return redirect()->route('sales-agent.onboarding')
                            ->with('success', "✅ Payment confirmed ({$tx->currency} ".number_format((float) $tx->amount, 2).", Ref: {$tx->reference})! Your account is now auto-verified and 100% of your fee has been redeposited into your wallet. Update your profile below and start working!");
                    }
                    if ($tx->purpose === 'job_application_fee') {
                        return redirect()->route('checkout.status', $tx->reference)
                            ->with('success', "✅ Payment confirmed ({$tx->currency} ".number_format((float) $tx->amount, 2).", Ref: {$tx->reference})! Your application and account are verified.");
                    }
                    if ($tx->purpose === 'agent_wallet_topup') {
                        return redirect()->route('sales-agent.wallet')
                            ->with('success', "✅ Wallet top-up confirmed ({$tx->currency} ".number_format((float) $tx->amount, 2).", Ref: {$tx->reference})!");
                    }

                    return redirect()->route('checkout.status', $tx->reference)
                        ->with('success', "Payment confirmed ({$tx->reference})! Check your Remitova order or invoice for the next step.");
                }

                return redirect()->route('checkout.status', $tx->reference)
                    ->with($verified['status'] === 'failed' ? 'error' : 'info', $verified['message']);
            }
        }

        return redirect('/packages')->with('info', 'Payment callback received. Check your Remitova invoice or service order for the latest status.');
    }

    /**
     * Branded on-site embedded card checkout page (PCI-DSS SAQ-A via Paystack InlineJS v2).
     * Keeps the customer on our domain without redirecting away or flashing a dark popup modal.
     */
    public function pay(string $reference): View|RedirectResponse
    {
        $tx = Transaction::query()->with('user')->where('reference', $reference)->firstOrFail();
        $user = auth()->user();
        if ($tx->user_id && (! $user || (! $user->isAdmin() && (int) $tx->user_id !== (int) $user->id))) {
            abort(403, 'You are not authorized to access this checkout session.');
        }

        if ($tx->status === 'success') {
            if ($tx->purpose === 'sales_agent_verification_fee') {
                return redirect()->route('sales-agent.onboarding')
                    ->with('success', "✅ Payment already confirmed ({$tx->reference})! Your account is verified and your fee has been redeposited into your wallet.");
            }
            if ($tx->purpose === 'agent_wallet_topup') {
                return redirect()->route('sales-agent.wallet')
                    ->with('success', "✅ Wallet top-up already confirmed ({$tx->reference})!");
            }

            return redirect()->route('checkout.status', $tx->reference)
                ->with('success', "Payment already confirmed ({$tx->reference})! Your transaction is complete.");
        }

        if ($tx->status === 'failed') {
            return redirect()->route('checkout.status', $tx->reference)
                ->with('error', 'This payment attempt was declined or expired. Please start a fresh payment.');
        }

        if (! $this->gatewayManager->supportsEmbeddedCheckout($tx)) {
            return redirect()->route('checkout.status', $tx->reference);
        }

        $meta = (array) ($tx->metadata_json ?? []);
        $rawCode = (string) ($meta['paystack_access_code'] ?? '');
        $accessCode = \App\Services\Payments\PaystackGateway::isValidAccessCode($rawCode) ? trim($rawCode) : null;

        $rawFallback = (string) ($meta['authorization_url'] ?? ($meta['redirect_url'] ?? ''));
        $hostedFallbackUrl = \App\Services\Payments\PaystackGateway::isSafeCheckoutUrl($rawFallback) ? trim($rawFallback) : null;

        $gateway = \App\Models\PaymentGateway::query()->where('slug', $tx->gateway)->first();

        return view('checkout.pay', [
            'tx' => $tx,
            'gateway' => $gateway,
            'accessCode' => $accessCode,
            'hostedFallbackUrl' => $hostedFallbackUrl,
            'cardMode' => $this->gatewayManager->paystackCardMode(),
        ]);
    }

    /**
     * Hand off a Paystack card checkout to Paystack's first-party top-level page
     * (https://checkout.paystack.com/{access_code}) when a customer's browser blocks
     * nested 3D Secure bank verification popups or third-party cookies inside the iframe.
     * Always verifies first to prevent duplicate charges, and creates a fresh reference
     * when requested or after a terminal failed card attempt.
     */
    public function hostedPay(Request $request, string $reference): RedirectResponse
    {
        $tx = Transaction::query()->with('user')->where('reference', $reference)->firstOrFail();
        $user = auth()->user();
        if ($tx->user_id && (! $user || (! $user->isAdmin() && (int) $tx->user_id !== (int) $user->id))) {
            abort(403, 'You are not authorized to access this checkout session.');
        }

        $res = $this->gatewayManager->resolveDirectPaystackCheckoutUrl($tx, $request->boolean('fresh'));

        if ($res['status'] === 'success') {
            return redirect()->route('checkout.status', $res['transaction']->reference)
                ->with('success', $res['message']);
        }

        if ($res['ok'] && ! empty($res['url']) && \App\Services\Payments\PaystackGateway::isSafeCheckoutUrl((string) $res['url'])) {
            return redirect()->away((string) $res['url']);
        }

        return redirect()->route('checkout.status', $res['transaction']->reference)
            ->with('error', $res['message']);
    }

    public function status(string $reference): View
    {
        $tx = Transaction::query()->with('user')->where('reference', $reference)->firstOrFail();
        $user = auth()->user();
        if ($tx->user_id && (! $user || (! $user->isAdmin() && (int) $tx->user_id !== (int) $user->id))) {
            abort(403, 'You are not authorized to view this transaction.');
        }

        if ($tx->status === 'success' && $tx->purpose === 'isp_reseller_plan') {
            // Webhook fulfillment may have been transiently interrupted; the idempotent service can safely retry.
            $this->gatewayManager->fulfillPaidTransaction($tx);
            $tx->refresh();
        }

        $gateway = \App\Models\PaymentGateway::query()->where('slug', $tx->gateway)->first();

        return view('checkout.status', compact('tx', 'gateway'));
    }

    public function verifyStatus(string $reference): RedirectResponse|JsonResponse
    {
        $tx = Transaction::query()->where('reference', $reference)->firstOrFail();
        $user = auth()->user();
        if ($tx->user_id && (! $user || (! $user->isAdmin() && (int) $tx->user_id !== (int) $user->id))) {
            abort(403, 'You are not authorized to verify this transaction.');
        }

        $res = $this->gatewayManager->verifyAndFulfill($tx);

        if (request()->expectsJson()) {
            return response()->json([
                'ok' => $res['ok'],
                'status' => $res['status'],
                'message' => $res['message'],
                'reference' => $tx->reference,
                'receipt_url' => $res['status'] === 'success' ? route('checkout.receipt.pdf', $tx->reference) : null,
            ]);
        }

        $flashKey = $res['status'] === 'success' ? 'success' : ($res['status'] === 'failed' ? 'error' : 'info');

        return redirect()->route('checkout.status', $tx->reference)->with($flashKey, $res['message']);
    }

    public function submitOtp(Request $request, string $reference): RedirectResponse
    {
        $tx = Transaction::query()->where('reference', $reference)->firstOrFail();
        $user = auth()->user();
        if ($tx->user_id && (! $user || (! $user->isAdmin() && (int) $tx->user_id !== (int) $user->id))) {
            abort(403, 'You are not authorized to authorize this transaction.');
        }

        $data = $request->validate([
            'otp' => 'required|string|min:4|max:12',
        ]);

        $res = $this->gatewayManager->submitPaystackOtp($tx, $data['otp']);
        $flashKey = $res['status'] === 'success' ? 'success' : ($res['status'] === 'failed' ? 'error' : 'info');

        return redirect()->route('checkout.status', $tx->reference)->with($flashKey, $res['message']);
    }

    public function receiptPdf(string $reference): Response
    {
        $tx = Transaction::query()->with('user')->where('reference', $reference)->firstOrFail();

        $user = auth()->user();
        if ($tx->user_id && $user && ! $user->isAdmin() && (int) $tx->user_id !== (int) $user->id) {
            abort(403, 'You are not authorized to download this payment receipt.');
        }

        $brand = BrandingConfig::pdf();
        $seal = $this->documentVerification->makeSeal([
            'document_type' => 'payment_receipt',
            'title' => 'Official Payment Receipt — '.ucwords(str_replace('_', ' ', $tx->purpose)),
            'reference_number' => $tx->reference,
            'holder_name' => $tx->payer_name ?: ($tx->user?->name ?? 'Customer'),
            'holder_email' => $tx->payer_email ?: $tx->user?->email,
            'holder_phone' => $tx->payer_phone ?: $tx->user?->phone,
            'amount_kes' => (float) $tx->amount,
            'currency' => $tx->currency,
            'subject_type' => Transaction::class,
            'subject_id' => $tx->id,
            'metadata_json' => [
                'gateway' => strtoupper($tx->gateway),
                'gateway_reference' => $tx->gateway_reference,
                'status' => $tx->status,
                'etims_invoice_no' => $tx->etims_invoice_no,
            ],
        ]);

        if (! $tx->verification_code && $seal['code']) {
            $tx->update(['verification_code' => $seal['code']]);
        }

        $docLang = \App\Services\DocumentTranslationService::resolve(request()->query('lang', 'en'));
        $docLabels = \App\Services\DocumentTranslationService::labels($docLang);
        $html = view('pdf.payment-receipt', compact('tx', 'brand', 'seal', 'docLabels', 'docLang'))->render();

        if (class_exists(Pdf::class)) {
            $pdf = Pdf::loadHTML($html)->setPaper('a4', 'portrait');

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="receipt-'.$tx->reference.'.pdf"',
            ]);
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

}
