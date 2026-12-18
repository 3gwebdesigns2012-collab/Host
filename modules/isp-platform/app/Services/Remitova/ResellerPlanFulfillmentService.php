<?php

declare(strict_types=1);

namespace App\Services\Remitova;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Apply a confirmed Remitova reseller subscription inside the ISP app's own database. */
final class ResellerPlanFulfillmentService
{
    public function fulfill(array $payload): array
    {
        $transactionId = (int) ($payload['main_transaction_id'] ?? 0);
        $mainUserId = (int) ($payload['main_user_id'] ?? 0);
        $planCode = trim((string) ($payload['plan_code'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $emailVerifiedAt = trim((string) ($payload['email_verified_at'] ?? ''));
        abort_unless($transactionId > 0 && $mainUserId > 0 && $planCode !== ''
            && filter_var($email, FILTER_VALIDATE_EMAIL) && $emailVerifiedAt !== '', 422,
            'The Remitova payment confirmation is missing verified account or order details.');

        return DB::transaction(function () use ($payload, $transactionId, $mainUserId, $planCode, $email): array {
            $existingOrder = DB::table('main_reseller_orders')
                ->where('main_transaction_id', $transactionId)->lockForUpdate()->first();
            if ($existingOrder) {
                return [
                    'main_transaction_id' => $transactionId,
                    'reseller_id' => (int) $existingOrder->isp_reseller_id,
                    'subscription_id' => (int) $existingOrder->platform_subscription_id,
                    'invoice_id' => (int) $existingOrder->platform_invoice_id,
                    'replayed' => true,
                ];
            }

            $plan = DB::table('platform_plans')->where('code', $planCode)->first();
            abort_unless($plan, 404, 'The selected ISP reseller plan no longer exists.');
            $amountMinor = (int) ($payload['amount_minor'] ?? 0);
            $currency = strtoupper(trim((string) ($payload['currency'] ?? '')));
            abort_unless($amountMinor > 0 && (int) $plan->price_minor === $amountMinor
                && strtoupper((string) $plan->currency) === $currency, 409,
                'The confirmed Remitova payment does not match the ISP plan price and currency.');

            $moduleUserId = $this->resolveModuleUser($payload, $email);
            $reseller = DB::table('reseller_members as members')
                ->join('resellers', 'resellers.id', '=', 'members.reseller_id')
                ->where('members.user_id', $moduleUserId)->where('members.role', 'owner')
                ->orderBy('resellers.id')
                ->first(['resellers.id', 'resellers.status', 'resellers.subscription_ends_at']);

            if (! $reseller) {
                $resellerId = DB::table('resellers')->insertGetId([
                    'name' => trim((string) ($payload['name'] ?? 'ISP Reseller')).' ISP',
                    'slug' => $this->uniqueSlug((string) ($payload['name'] ?? 'isp-reseller')),
                    'status' => 'active', 'subscription_ends_at' => null,
                    'settings' => json_encode(['currency' => $currency], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('reseller_members')->insert([
                    'reseller_id' => $resellerId, 'user_id' => $moduleUserId, 'role' => 'owner',
                    'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $reseller = (object) ['id' => $resellerId, 'status' => 'active', 'subscription_ends_at' => null];
            }

            $this->linkIdentity($mainUserId, $moduleUserId);
            $subscription = $this->activatePlan((int) $reseller->id, $moduleUserId, $plan, $payload, $amountMinor, $currency, $transactionId);
            DB::table('main_reseller_orders')->insert([
                'main_transaction_id' => $transactionId,
                'main_user_id' => $mainUserId,
                'plan_code' => $planCode,
                'amount_minor' => $amountMinor,
                'currency' => $currency,
                'isp_reseller_id' => (int) $reseller->id,
                'platform_subscription_id' => $subscription['subscription_id'],
                'platform_invoice_id' => $subscription['invoice_id'],
                'created_at' => now(), 'updated_at' => now(),
            ]);

            if (DB::getSchemaBuilder()->hasTable('audit_events')) {
                DB::table('audit_events')->insert([
                    'reseller_id' => (int) $reseller->id, 'actor_id' => $moduleUserId,
                    'event' => 'platform.main_site_plan_purchase_fulfilled',
                    'subject_type' => 'main_transaction', 'subject_id' => (string) $transactionId,
                    'metadata' => json_encode(['plan' => $planCode], JSON_THROW_ON_ERROR),
                    'ip_address' => null, 'created_at' => now(),
                ]);
            }

            return [
                'main_transaction_id' => $transactionId,
                'reseller_id' => (int) $reseller->id,
                'subscription_id' => $subscription['subscription_id'],
                'invoice_id' => $subscription['invoice_id'],
                'replayed' => false,
            ];
        }, 3);
    }

    private function resolveModuleUser(array $payload, string $email): int
    {
        $existingLink = DB::table('main_user_links')->where('main_user_id', (int) $payload['main_user_id'])->first();
        if ($existingLink) {
            $linked = DB::table('users')->where('id', (int) $existingLink->isp_user_id)->first();
            if ($linked) {
                abort_unless(strtolower((string) $linked->email) === $email, 409,
                    'The linked ISP identity no longer matches the verified Remitova email.');
                return (int) $linked->id;
            }
            DB::table('main_user_links')->where('id', $existingLink->id)->delete();
        }

        $moduleUser = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
        if (! $moduleUser) {
            return (int) DB::table('users')->insertGetId([
                'name' => trim((string) ($payload['name'] ?? 'ISP User')),
                'email' => $email,
                'email_verified_at' => $payload['email_verified_at'],
                'verified_at' => $payload['email_verified_at'],
                'phone' => $payload['phone'] ?? null,
                'role' => 'reseller',
                'password' => Hash::make(Str::random(96)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        abort_unless(in_array((string) $moduleUser->role, ['reseller', 'reseller_admin', 'owner', 'agent'], true), 403,
            'The matching ISP account is not a reseller identity. Contact support before linking it.');
        return (int) $moduleUser->id;
    }

    private function linkIdentity(int $mainUserId, int $ispUserId): void
    {
        $byMain = DB::table('main_user_links')->where('main_user_id', $mainUserId)->first();
        abort_unless(! $byMain || (int) $byMain->isp_user_id === $ispUserId, 409,
            'This Remitova account is already linked to another ISP user.');
        $byIsp = DB::table('main_user_links')->where('isp_user_id', $ispUserId)->first();
        abort_unless(! $byIsp || (int) $byIsp->main_user_id === $mainUserId, 409,
            'This ISP user is already linked to another Remitova account.');
        DB::table('main_user_links')->updateOrInsert(
            ['main_user_id' => $mainUserId],
            ['isp_user_id' => $ispUserId, 'created_at' => $byMain->created_at ?? now(), 'updated_at' => now()]
        );
    }

    private function activatePlan(int $resellerId, int $moduleUserId, object $plan, array $payload, int $amountMinor, string $currency, int $transactionId): array
    {
        $current = DB::table('platform_subscriptions')->where('reseller_id', $resellerId)
            ->whereIn('status', ['trial', 'active', 'pending'])->orderByDesc('id')->lockForUpdate()->first();
        $period = (string) $plan->billing_period === 'annual' ? 'annual' : 'monthly';
        $start = now();
        if ($current && (int) $current->platform_plan_id === (int) $plan->id
            && $current->ends_at && \Illuminate\Support\Carbon::parse($current->ends_at)->isFuture()) {
            $start = \Illuminate\Support\Carbon::parse($current->ends_at);
        } else {
            DB::table('platform_subscriptions')->where('reseller_id', $resellerId)
                ->whereIn('status', ['trial', 'active', 'pending'])->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('platform_invoices')->where('reseller_id', $resellerId)
                ->whereIn('status', ['pending', 'processing', 'pending_verification'])
                ->update(['status' => 'void', 'payment_note' => 'Closed by package purchase on Remitova', 'updated_at' => now()]);
        }
        $end = $period === 'annual' ? $start->copy()->addYear() : $start->copy()->addMonth();
        $subscriptionId = DB::table('platform_subscriptions')->insertGetId([
            'reseller_id' => $resellerId, 'platform_plan_id' => (int) $plan->id, 'status' => 'active',
            'starts_at' => $start, 'ends_at' => $end, 'trial_ends_at' => null,
            'created_by' => $moduleUserId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = 'RMV-ISP-'.$transactionId;
        $gateway = trim((string) ($payload['gateway'] ?? 'remitova'));
        $gatewayReference = trim((string) ($payload['gateway_reference'] ?? ''));
        $invoiceId = DB::table('platform_invoices')->insertGetId([
            'reseller_id' => $resellerId, 'platform_subscription_id' => $subscriptionId,
            'reference' => $reference, 'amount_minor' => $amountMinor, 'currency' => $currency,
            'status' => 'paid', 'due_at' => $start, 'paid_at' => $payload['paid_at'] ?? now(),
            'payment_method' => 'remitova_'.$gateway,
            'payment_reference' => $gatewayReference !== '' ? $gatewayReference : $reference,
            'gateway' => $gateway,
            'gateway_reference' => $gatewayReference !== '' ? $gatewayReference : $reference,
            'payment_note' => 'Paid through the Remitova account checkout.',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('resellers')->where('id', $resellerId)->update([
            'status' => 'active', 'subscription_ends_at' => $end, 'updated_at' => now(),
        ]);
        return ['subscription_id' => $subscriptionId, 'invoice_id' => $invoiceId];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'isp-reseller';
        do {
            $slug = Str::limit($base, 45, '').'-'.Str::lower(Str::random(7));
        } while (DB::table('resellers')->where('slug', $slug)->exists());
        return $slug;
    }
}
