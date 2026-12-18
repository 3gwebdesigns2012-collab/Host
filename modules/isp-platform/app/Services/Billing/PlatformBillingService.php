<?php
namespace App\Services\Billing;

use App\Services\Payments\MpesaDarajaService;
use App\Support\BillingPackageCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Reseller self-service payment of platform subscription invoices (feature 5.38): STK push with the platform's own
 * M-Pesa credentials, Daraja callback handling, Paybill claims that an admin confirms, and the subscription
 * extension that follows a paid invoice. All state changes are audited.
 */
final class PlatformBillingService
{
    public const PAYABLE = ['pending', 'processing', 'pending_verification'];
    /** How a platform invoice can be settled: gateways (automatic) and manual methods (admin records the payment). */
    public const METHODS = ['mpesa_stk', 'mpesa_paybill', 'paystack', 'paypal', 'snapcashpay', 'bank_transfer', 'cash', 'manual'];

    public function __construct(private readonly MpesaDarajaService $mpesa) {}

    /** @return array<string,mixed>|null */
    public function credentials(): ?array
    {
        $row = DB::table('platform_payment_credentials')->where('scope_key', 'platform')->where('provider', 'mpesa_daraja')->where('enabled', true)->first();
        if (! $row) { return null; }
        $credentials = json_decode(Crypt::decryptString((string)$row->credentials_encrypted), true) ?: [];
        foreach (['consumer_key', 'consumer_secret', 'short_code', 'passkey'] as $key) { if (empty($credentials[$key])) { return null; } }
        return $credentials;
    }

    /** @return array<string,mixed> */
    public function credentialsSummary(): array
    {
        $c = $this->credentials();
        return ['configured' => $c !== null, 'environment' => (string)($c['environment'] ?? 'sandbox'), 'short_code' => (string)($c['short_code'] ?? ''), 'transaction_type' => (string)($c['transaction_type'] ?? 'CustomerPayBillOnline'), 'paybill_number' => (string)($c['paybill_number'] ?? ''), 'secrets_returned' => false];
    }

    public function saveCredentials(array $credentials): void
    {
        $clean = array_intersect_key($credentials, array_flip(['consumer_key', 'consumer_secret', 'short_code', 'passkey', 'environment', 'transaction_type', 'paybill_number']));
        DB::table('platform_payment_credentials')->updateOrInsert(['scope_key' => 'platform', 'provider' => 'mpesa_daraja'], ['credentials_encrypted' => Crypt::encryptString(json_encode($clean, JSON_UNESCAPED_SLASHES)), 'enabled' => true, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** What the reseller sees: current subscription, plan, invoices and how they can pay. */
    public function overview(int $resellerId): array
    {
        $subscription = DB::table('platform_subscriptions as s')->join('platform_plans as p', 'p.id', '=', 's.platform_plan_id')->where('s.reseller_id', $resellerId)->whereIn('s.status', ['trial', 'active', 'pending'])->orderByDesc('s.id')->first(['s.id', 's.status', 's.starts_at', 's.ends_at', 's.trial_ends_at', 'p.id as plan_id', 'p.code as plan_code', 'p.name as plan_name', 'p.price_minor', 'p.currency', 'p.billing_period', 'p.limits']);
        $invoices = DB::table('platform_invoices')->where('reseller_id', $resellerId)->orderByDesc('id')->limit(20)->get(['id', 'reference', 'amount_minor', 'currency', 'status', 'due_at', 'paid_at', 'payment_method', 'payment_reference']);
        $summary = $this->credentialsSummary();
        // The packages the platform sells (Starter, Growth, …): shown in the reseller portal so a reseller can choose, switch or renew from there.
        $currentPlanId = (int)($subscription->plan_id ?? 0);
        $plans = DB::table('platform_plans')->where('enabled', true)->orderBy('sort_order')->orderBy('price_minor')->get()
            ->map(static fn (object $p): array => ['current' => (int)$p->id === $currentPlanId] + self::planCard($p))->values()->all();
        return [
            'subscription' => $subscription,
            'plans' => $plans,
            'invoices' => $invoices->values(),
            'payment' => [
                'mpesa_stk_available' => (bool)$summary['configured'],
                'paybill_number' => (string)($summary['paybill_number'] ?? ''),
                'account_reference_hint' => 'Use the invoice reference as the M-Pesa account number, then record the M-Pesa code below for confirmation.',
                'environment' => $summary['environment'],
            ],
            'note' => 'Paying a pending invoice activates or extends the subscription by one billing period from the current end date. Paybill payments are confirmed by the platform team.',
        ];
    }

    /** One platform package as the portal shows it: plain fields, decoded limits/features, price label. @return array<string,mixed> */
    public static function planCard(object $p): array
    {
        $limits = is_array($p->limits ?? null) ? $p->limits : (json_decode((string)($p->limits ?? 'null'), true) ?: []);
        $features = is_array($p->features ?? null) ? $p->features : (json_decode((string)($p->features ?? 'null'), true) ?: []);
        return [
            'id' => (int)$p->id, 'code' => (string)$p->code, 'name' => (string)$p->name, 'icon' => (string)($p->icon ?? ''),
            'headline' => (string)($p->headline ?? ''), 'summary' => (string)($p->summary ?? ''),
            'price_minor' => (int)$p->price_minor, 'currency' => (string)$p->currency, 'billing_period' => (string)$p->billing_period,
            'price_label' => BillingPackageCatalog::money((int)$p->price_minor, (string)$p->currency),
            'period_label' => $p->billing_period === 'annual' ? 'year' : 'month',
            'limits' => $limits, 'features' => array_values(array_filter(array_map('strval', (array)$features))),
            'featured' => (bool)($p->featured ?? false), 'current' => false,
        ];
    }

    /** Start an STK push for an invoice; the invoice waits in `processing` until Daraja calls back. @return array<string,mixed> */
    public function requestPayment(object $invoice, string $phone, string $callbackUrl): array
    {
        $credentials = $this->credentials();
        abort_if($credentials === null, 409, 'Platform M-Pesa collection is not configured yet. Pay with the Paybill number and record the M-Pesa code instead.');
        abort_unless(in_array($invoice->status, ['pending', 'processing', 'failed'], true), 409, 'This invoice is '.$invoice->status.' and cannot be paid again.');
        abort_if((string)$invoice->currency !== 'KES' || (int)$invoice->amount_minor < 100, 422, 'Only whole-KES invoices can be paid by M-Pesa push.');
        $result = $this->mpesa->stkPush($credentials, $phone, intdiv((int)$invoice->amount_minor, 100), (string)$invoice->reference, $callbackUrl);
        $checkout = (string)($result['CheckoutRequestID'] ?? '');
        abort_if($checkout === '', 502, 'M-Pesa did not accept the push request.');
        DB::table('platform_invoices')->where('id', $invoice->id)->update(['status' => 'processing', 'checkout_request_id' => $checkout, 'payment_phone' => $phone, 'payment_method' => 'mpesa_stk', 'updated_at' => now()]);
        $this->audit((int)$invoice->reseller_id, 'platform.invoice_payment_requested', (int)$invoice->id, ['amount_minor' => (int)$invoice->amount_minor, 'phone' => $phone, 'checkout_request_id' => $checkout]);
        return ['invoice' => DB::table('platform_invoices')->where('id', $invoice->id)->first(), 'checkout_request_id' => $checkout, 'message' => 'Check your phone and enter your M-Pesa PIN. The subscription updates automatically once M-Pesa confirms the payment.'];
    }

    /** Daraja STK callback for platform invoices. @return string paid|failed|mismatch|ignored */
    public function handleStkCallback(array $callback): string
    {
        $checkout = (string)($callback['CheckoutRequestID'] ?? '');
        if ($checkout === '') { return 'ignored'; }
        $invoice = DB::table('platform_invoices')->where('checkout_request_id', $checkout)->first();
        if (! $invoice) { return 'ignored'; }
        $code = (int)($callback['ResultCode'] ?? -1);
        return DB::transaction(function () use ($invoice, $code, $callback) {
            $locked = DB::table('platform_invoices')->where('id', $invoice->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'processing') { return 'ignored'; }
            if ($code !== 0) {
                DB::table('platform_invoices')->where('id', $locked->id)->update(['status' => 'pending', 'checkout_request_id' => null, 'updated_at' => now()]);
                $this->audit((int)$locked->reseller_id, 'platform.invoice_payment_failed', (int)$locked->id, ['result_code' => $code, 'result_desc' => (string)($callback['ResultDesc'] ?? '')]);
                return 'failed';
            }
            $values = [];
            foreach (($callback['CallbackMetadata']['Item'] ?? []) as $item) { if (isset($item['Name'])) { $values[$item['Name']] = $item['Value'] ?? null; } }
            $amount = (int)($values['Amount'] ?? -1); $phone = preg_replace('/\D+/', '', (string)($values['PhoneNumber'] ?? ''));
            $expectedPhone = \App\Services\Payments\MpesaDarajaService::normalisePhone((string)($locked->payment_phone ?? ''));
            if ($amount !== intdiv((int)$locked->amount_minor, 100) || ($expectedPhone !== '' && ! hash_equals($expectedPhone, $phone)) || empty($values['MpesaReceiptNumber'])) {
                DB::table('platform_invoices')->where('id', $locked->id)->update(['status' => 'pending', 'checkout_request_id' => null, 'updated_at' => now()]);
                $this->audit((int)$locked->reseller_id, 'platform.invoice_payment_mismatch', (int)$locked->id, ['amount' => $amount, 'phone' => $phone, 'expected_amount' => intdiv((int)$locked->amount_minor, 100)]);
                return 'mismatch';
            }
            $this->markPaidRow($locked, 'mpesa_stk', (string)$values['MpesaReceiptNumber'], null);
            return 'paid';
        });
    }

    /** Reseller says they paid from the M-Pesa menu to the platform Paybill; an admin confirms. */
    public function recordPaybillClaim(object $invoice, string $reference, string $phone): object
    {
        abort_unless(in_array($invoice->status, ['pending', 'failed'], true), 409, 'This invoice is '.$invoice->status.'.');
        DB::table('platform_invoices')->where('id', $invoice->id)->update(['status' => 'pending_verification', 'payment_method' => 'mpesa_paybill', 'payment_reference' => $reference, 'payment_phone' => $phone, 'payment_claim' => json_encode(['reference' => $reference, 'phone' => $phone, 'claimed_at' => now()->toIso8601String()]), 'updated_at' => now()]);
        $this->audit((int)$invoice->reseller_id, 'platform.invoice_paybill_claimed', (int)$invoice->id, ['reference' => $reference, 'phone' => $phone]);
        return DB::table('platform_invoices')->where('id', $invoice->id)->first();
    }

    /** Admin confirmation of a Paybill claim (or a manual settlement: cash, bank transfer, another gateway). */
    public function markPaid(int $invoiceId, string $method, ?string $reference, ?int $actorId, ?string $note = null): object
    {
        abort_unless(in_array($method, self::METHODS, true), 422, 'Unknown payment method.');
        return DB::transaction(function () use ($invoiceId, $method, $reference, $actorId, $note) {
            $locked = DB::table('platform_invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            abort_unless($locked, 404);
            abort_unless(in_array($locked->status, self::PAYABLE, true), 409, 'This invoice is '.$locked->status.'.');
            $this->markPaidRow($locked, $method, (string)($reference ?? $locked->payment_reference ?? ''), $actorId, $note !== null ? ['payment_note' => $note] : []);
            return DB::table('platform_invoices')->where('id', $invoiceId)->first();
        });
    }

    /**
     * A verified gateway payment (Paystack, PayPal, SnapCashPay or M-Pesa) settled for an invoice: marks it paid
     * and activates/extends the subscription. Safe to call again for the same invoice (ignored once paid).
     */
    public function settle(object $invoice, string $method, string $reference, ?string $note = null, ?int $actorId = null, array $extra = []): object
    {
        abort_unless(in_array($method, self::METHODS, true), 422, 'Unknown payment method.');
        return DB::transaction(function () use ($invoice, $method, $reference, $note, $actorId, $extra) {
            $locked = DB::table('platform_invoices')->where('id', $invoice->id)->lockForUpdate()->first();
            abort_unless($locked, 404);
            abort_unless(in_array($locked->status, self::PAYABLE, true), 409, 'This invoice is '.$locked->status.'.');
            $columns = $extra;
            if ($note !== null) { $columns['payment_note'] = $note; }
            $this->markPaidRow($locked, $method, $reference, $actorId, $columns);
            return DB::table('platform_invoices')->where('id', $locked->id)->first();
        });
    }

    /** A gateway checkout started: the invoice waits in `processing` until the provider confirms. */
    public function markProcessing(object $invoice, string $gateway, ?string $gatewayReference = null, array $extra = []): void
    {
        $update = ['status' => 'processing', 'payment_method' => $gateway, 'gateway' => $gateway, 'gateway_reference' => $gatewayReference, 'updated_at' => now()];
        if (isset($extra['phone'])) { $update['payment_phone'] = (string)$extra['phone']; unset($extra['phone']); }
        if ($extra !== []) { $update['payment_claim'] = json_encode($extra); }
        DB::table('platform_invoices')->where('id', $invoice->id)->update($update);
        $this->audit((int)$invoice->reseller_id, 'platform.invoice_checkout_started', (int)$invoice->id, ['gateway' => $gateway, 'gateway_reference' => $gatewayReference]);
    }

    /** The provider reported a failure or the customer abandoned the checkout: back to `pending`. */
    public function resetToPending(object $invoice, string $reason): void
    {
        DB::table('platform_invoices')->where('id', $invoice->id)->where('status', 'processing')->update(['status' => 'pending', 'updated_at' => now()]);
        $this->audit((int)$invoice->reseller_id, 'platform.invoice_payment_failed', (int)$invoice->id, ['reason' => $reason]);
    }

    /**
     * Manual activation by the platform owner: reseller paid cash / bank transfer / outside the system (or a
     * gateway payment was delayed). Creates the subscription period and a settled invoice in one step.
     */
    public function activateManually(int $resellerId, int $planId, string $method, ?string $reference, ?string $note, ?int $actorId): array
    {
        abort_unless(in_array($method, self::METHODS, true), 422, 'Unknown payment method.');
        $plan = DB::table('platform_plans')->where('id', $planId)->where('enabled', true)->first(); abort_unless($plan, 404, 'Package not found.');
        return DB::transaction(function () use ($resellerId, $plan, $method, $reference, $note, $actorId) {
            $reseller = DB::table('resellers')->where('id', $resellerId)->lockForUpdate()->first(); abort_unless($reseller, 404, 'Reseller not found.');
            $current = DB::table('platform_subscriptions')->where('reseller_id', $reseller->id)->whereIn('status', ['trial', 'active'])->orderByDesc('id')->first();
            // Extend from the current end date when the package is still running, otherwise from now.
            $base = $current && $current->ends_at && \Illuminate\Support\Carbon::parse($current->ends_at)->isFuture() ? \Illuminate\Support\Carbon::parse($current->ends_at) : now();
            $endsAt = $plan->billing_period === 'annual' ? $base->copy()->addYear() : $base->copy()->addMonth();
            DB::table('platform_subscriptions')->where('reseller_id', $reseller->id)->whereIn('status', ['trial', 'active'])->update(['status' => 'superseded', 'updated_at' => now()]);
            $subscriptionId = DB::table('platform_subscriptions')->insertGetId(['reseller_id' => $reseller->id, 'platform_plan_id' => $plan->id, 'status' => 'active', 'starts_at' => $base, 'ends_at' => $endsAt, 'trial_ends_at' => $current->trial_ends_at ?? null, 'created_at' => now(), 'updated_at' => now()]);
            $invoiceId = DB::table('platform_invoices')->insertGetId(['reseller_id' => $reseller->id, 'platform_subscription_id' => $subscriptionId, 'reference' => 'PLAT-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(16)), 'amount_minor' => $plan->price_minor, 'currency' => $plan->currency, 'status' => 'paid', 'due_at' => now(), 'paid_at' => now(), 'payment_method' => $method, 'payment_reference' => $reference ?: null, 'payment_note' => $note, 'gateway' => in_array($method, ['paystack', 'paypal', 'snapcashpay'], true) ? $method : null, 'created_at' => now(), 'updated_at' => now()]);
            // Unpaid invoices of the superseded period would otherwise stay open and could be paid twice.
            DB::table('platform_invoices')->where('reseller_id', $reseller->id)->whereIn('status', self::PAYABLE)->update(['status' => 'void', 'payment_note' => 'Closed by manual activation', 'updated_at' => now()]);
            DB::table('resellers')->where('id', $reseller->id)->update(['status' => 'active', 'subscription_ends_at' => $endsAt, 'updated_at' => now()]);
            DB::table('audit_events')->insert(['reseller_id' => $reseller->id, 'actor_id' => $actorId, 'event' => 'platform.subscription_activated_manually', 'subject_type' => 'platform_invoice', 'subject_id' => (string)$invoiceId, 'metadata' => json_encode(['plan' => $plan->code, 'method' => $method, 'reference' => $reference, 'amount_minor' => (int)$plan->price_minor, 'activated_until' => $endsAt->toDateTimeString()] + ($note !== null ? ['note' => $note] : [])), 'created_at' => now()]);
            return ['subscription' => DB::table('platform_subscriptions')->where('id', $subscriptionId)->first(), 'invoice' => DB::table('platform_invoices')->where('id', $invoiceId)->first(), 'ends_at' => $endsAt->toDateTimeString()];
        });
    }

    /**
     * Reseller self-service package choice (public store → register/verify → billing): opens the subscription and its
     * pending invoice for the chosen plan. An unpaid trial keeps its end date; an older open invoice is closed so the
     * same period can never be paid twice. Same bookkeeping as the admin's assignPlan().
     *
     * @return array{subscription: ?object, invoice: ?object, message: string, created: bool}
     */
    public function choosePlan(int $resellerId, int $planId, ?int $actorId): array
    {
        $plan = DB::table('platform_plans')->where('id', $planId)->where('enabled', true)->first(); abort_unless($plan, 404, 'Package not found.');
        return DB::transaction(static function () use ($resellerId, $plan, $actorId): array {
            $reseller = DB::table('resellers')->where('id', $resellerId)->lockForUpdate()->first(); abort_unless($reseller, 404, 'Reseller not found.');
            $current = DB::table('platform_subscriptions')->where('reseller_id', $reseller->id)->whereIn('status', ['trial', 'active', 'pending'])->orderByDesc('id')->first();
            if ($current && (int)$current->platform_plan_id === (int)$plan->id) {
                $open = DB::table('platform_invoices')->where('reseller_id', $reseller->id)->where('platform_subscription_id', $current->id)->whereIn('status', self::PAYABLE)->orderByDesc('id')->first();
                if ($open) { return ['subscription' => $current, 'invoice' => $open, 'created' => false, 'message' => 'You are already on '.$plan->name.'; its open invoice is ready to pay below.']; }
                if ($current->status !== 'pending' && $current->ends_at && Carbon::parse($current->ends_at)->isFuture()) { return ['subscription' => $current, 'invoice' => null, 'created' => false, 'message' => $plan->name.' is already active until '.Carbon::parse($current->ends_at)->toDateString().'.']; }
            }
            $start = now();
            $trialEnds = $current && $current->trial_ends_at && Carbon::parse($current->trial_ends_at)->isFuture() ? Carbon::parse($current->trial_ends_at) : null;
            if ($reseller->status === 'trial' && $reseller->subscription_ends_at && Carbon::parse($reseller->subscription_ends_at)->isFuture()) { $trialEnds ??= Carbon::parse($reseller->subscription_ends_at); }
            $endsAt = $plan->billing_period === 'annual' ? $start->copy()->addYear() : $start->copy()->addMonth();
            DB::table('platform_subscriptions')->where('reseller_id', $reseller->id)->whereIn('status', ['trial', 'active', 'pending'])->update(['status' => 'superseded', 'updated_at' => now()]);
            // Unpaid invoices of the superseded period would otherwise stay open and could be paid twice.
            DB::table('platform_invoices')->where('reseller_id', $reseller->id)->whereIn('status', self::PAYABLE)->update(['status' => 'void', 'payment_note' => 'Closed by package change', 'updated_at' => now()]);
            $subscriptionId = DB::table('platform_subscriptions')->insertGetId(['reseller_id' => $reseller->id, 'platform_plan_id' => $plan->id, 'status' => $trialEnds ? 'trial' : 'pending', 'starts_at' => $start, 'ends_at' => $endsAt, 'trial_ends_at' => $trialEnds, 'created_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
            $invoiceId = DB::table('platform_invoices')->insertGetId(['reseller_id' => $reseller->id, 'platform_subscription_id' => $subscriptionId, 'reference' => 'PLAT-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(16)), 'amount_minor' => $plan->price_minor, 'currency' => $plan->currency, 'status' => 'pending', 'due_at' => $trialEnds ?: $start->copy()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('audit_events')->insert(['reseller_id' => $reseller->id, 'actor_id' => $actorId, 'event' => 'platform.plan_chosen', 'subject_type' => 'platform_invoice', 'subject_id' => (string)$invoiceId, 'metadata' => json_encode(['plan' => $plan->code, 'amount_minor' => (int)$plan->price_minor, 'trial_until' => $trialEnds?->toDateTimeString()]), 'created_at' => now()]);
            return ['subscription' => DB::table('platform_subscriptions')->where('id', $subscriptionId)->first(), 'invoice' => DB::table('platform_invoices')->where('id', $invoiceId)->first(), 'created' => true,
                'message' => $plan->name.' selected. '.($trialEnds ? 'Your trial runs until '.$trialEnds->toDateString().'; ' : '').'Pay invoice PLAT below to activate it.'];
        });
    }

    private function markPaidRow(object $invoice, string $method, string $reference, ?int $actorId, array $extra = []): void
    {
        DB::table('platform_invoices')->where('id', $invoice->id)->update(array_merge(['status' => 'paid', 'paid_at' => now(), 'payment_method' => $method, 'payment_reference' => $reference !== '' ? $reference : null, 'updated_at' => now()], $extra));
        $subscription = DB::table('platform_subscriptions')->where('id', $invoice->platform_subscription_id)->first();
        $plan = $subscription ? DB::table('platform_plans')->where('id', $subscription->platform_plan_id)->first() : null;
        $endsAt = null;
        if ($subscription && $plan && $subscription->status !== 'superseded') {
            $base = $subscription->ends_at && Carbon::parse($subscription->ends_at)->isFuture() ? Carbon::parse($subscription->ends_at) : now();
            $endsAt = $plan->billing_period === 'annual' ? $base->copy()->addYear() : $base->copy()->addMonth();
            DB::table('platform_subscriptions')->where('id', $subscription->id)->update(['status' => 'active', 'starts_at' => $subscription->starts_at ?? now(), 'ends_at' => $endsAt, 'updated_at' => now()]);
            DB::table('resellers')->where('id', $invoice->reseller_id)->update(['status' => 'active', 'subscription_ends_at' => $endsAt, 'updated_at' => now()]);
        }
        $this->audit((int)$invoice->reseller_id, 'platform.invoice_paid', (int)$invoice->id, ['method' => $method, 'reference' => $reference, 'amount_minor' => (int)$invoice->amount_minor, 'currency' => (string)$invoice->currency, 'subscription_extended_to' => $endsAt?->toIso8601String()], $actorId);
    }

    private function audit(int $resellerId, string $event, int $invoiceId, array $metadata, ?int $actorId = null): void
    {
        DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => $event, 'subject_type' => 'platform_invoice', 'subject_id' => (string)$invoiceId, 'metadata' => json_encode($metadata), 'created_at' => now()]);
    }
}
