<?php

declare(strict_types=1);

namespace App\Services\Remitova;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Central hotspot bundle intent and entitlement lifecycle controlled by Remitova's payment confirmation. */
final class CustomerBundleService
{
    public function checkoutIntent(array $input): array
    {
        $mainUserId = (int) ($input['main_user_id'] ?? 0);
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $packageId = (int) ($input['package_id'] ?? 0);
        abort_unless($mainUserId > 0 && filter_var($email, FILTER_VALIDATE_EMAIL) && $packageId > 0, 422,
            'The Remitova customer identity or ISP package is invalid.');

        return DB::transaction(function () use ($input, $mainUserId, $email, $packageId): array {
            $reseller = DB::table('resellers')->where('slug', 'remitova-isp')->where('status', 'active')->first();
            abort_unless($reseller, 503, 'The Remitova ISP bundle storefront is not active.');
            $package = DB::table('internet_packages')->where('id', $packageId)
                ->where('reseller_id', (int) $reseller->id)->where('enabled', true)->first();
            abort_unless($package, 404, 'This internet package is no longer available.');

            $link = DB::table('main_client_links')->where('main_user_id', $mainUserId)->lockForUpdate()->first();
            $client = $link
                ? DB::table('isp_clients')->where('id', (int) $link->isp_client_id)->where('reseller_id', (int) $reseller->id)->first()
                : null;
            if ($link && ! $client) {
                abort(409, 'The linked ISP client account is unavailable; contact support before purchasing.');
            }
            if ($client && strtolower((string) $client->email) !== $email) {
                abort(409, 'The Remitova identity no longer matches the linked ISP client account.');
            }
            if (! $client) {
                $client = DB::table('isp_clients')->where('reseller_id', (int) $reseller->id)
                    ->whereRaw('LOWER(email) = ?', [$email])->first();
                if (! $client) {
                    $clientId = DB::table('isp_clients')->insertGetId([
                        'reseller_id' => (int) $reseller->id,
                        'name' => trim((string) ($input['name'] ?? 'ISP Customer')),
                        'phone' => (string) ($input['phone'] ?? ''),
                        'email' => $email, 'status' => 'active',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $clientId = (int) $client->id;
                }
                DB::table('main_client_links')->insert([
                    'main_user_id' => $mainUserId, 'isp_client_id' => $clientId,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $clientId = (int) $client->id;
            }

            return [
                'reseller_id' => (int) $reseller->id,
                'client_id' => $clientId,
                'package_id' => (int) $package->id,
                'package_name' => (string) $package->name,
                'amount_minor' => (int) $package->price_minor,
                'currency' => strtoupper((string) $package->currency),
                'validity_minutes' => (int) $package->validity_minutes,
            ];
        }, 3);
    }

    public function fulfill(array $input): array
    {
        $transactionId = (int) ($input['main_transaction_id'] ?? 0);
        $resellerId = (int) ($input['reseller_id'] ?? 0);
        $clientId = (int) ($input['client_id'] ?? 0);
        $packageId = (int) ($input['package_id'] ?? 0);
        $validity = (int) ($input['validity_minutes'] ?? 0);
        $sessionToken = (string) ($input['session_token'] ?? '');
        abort_unless($transactionId > 0 && $resellerId > 0 && $clientId > 0 && $packageId > 0
            && $validity >= 1 && $validity <= 525600 && strlen($sessionToken) >= 32 && strlen($sessionToken) <= 128, 422,
            'The confirmed ISP purchase is missing required service details.');

        return DB::transaction(function () use ($input, $transactionId, $resellerId, $clientId, $packageId, $validity, $sessionToken): array {
            $reseller = DB::table('resellers')->where('id', $resellerId)->where('slug', 'remitova-isp')->first();
            $client = DB::table('isp_clients')->where('id', $clientId)->where('reseller_id', $resellerId)->first();
            $package = DB::table('internet_packages')->where('id', $packageId)->where('reseller_id', $resellerId)->first();
            abort_unless($reseller && $client && $package, 409,
                'The ISP bundle, client, or central workspace no longer exists.');

            $idempotency = 'remitova-transaction-'.$transactionId;
            $payment = DB::table('billing_payments')->where('idempotency_key', $idempotency)->lockForUpdate()->first();
            if (! $payment) {
                $amountMinor = (int) ($input['amount_minor'] ?? 0);
                $currency = strtoupper(trim((string) ($input['currency'] ?? '')));
                abort_unless($amountMinor > 0 && $currency === strtoupper((string) ($input['currency'] ?? ''))
                    && preg_match('/^[A-Z]{3}$/', $currency), 422, 'The confirmed ISP payment amount or currency is invalid.');
                $paymentId = DB::table('billing_payments')->insertGetId([
                    'reseller_id' => $resellerId, 'isp_client_id' => $clientId,
                    'internet_package_id' => $packageId,
                    'provider' => 'remitova_'.Str::limit((string) ($input['gateway'] ?? 'payment'), 50, ''),
                    'reference' => 'RMV-ISP-TX-'.$transactionId,
                    'provider_reference' => trim((string) ($input['gateway_reference'] ?? '')) ?: null,
                    'idempotency_key' => $idempotency,
                    'amount_minor' => $amountMinor, 'currency' => $currency, 'status' => 'succeeded',
                    'provider_metadata' => json_encode([
                        'source' => 'remitova_service_api', 'main_transaction_id' => $transactionId,
                        'main_user_id' => (int) ($input['main_user_id'] ?? 0),
                        'package_name' => (string) ($input['package_name'] ?? $package->name),
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => $input['paid_at'] ?? now(), 'updated_at' => now(),
                ]);
            } else {
                abort_unless((int) $payment->reseller_id === $resellerId
                    && (int) $payment->isp_client_id === $clientId
                    && (int) $payment->internet_package_id === $packageId, 409,
                    'This Remitova transaction is already linked to a different ISP purchase.');
                $paymentId = (int) $payment->id;
                if ($payment->status !== 'succeeded') {
                    DB::table('billing_payments')->where('id', $paymentId)->update([
                        'status' => 'succeeded',
                        'provider_reference' => trim((string) ($input['gateway_reference'] ?? '')) ?: $payment->provider_reference,
                        'updated_at' => now(),
                    ]);
                }
            }

            $session = DB::table('client_sessions')->where('billing_payment_id', $paymentId)->lockForUpdate()->first();
            if (! $session) {
                DB::table('client_sessions')->insert([
                    'reseller_id' => $resellerId, 'isp_client_id' => $clientId,
                    'billing_payment_id' => $paymentId,
                    'session_token_hash' => hash('sha256', $sessionToken),
                    'status' => 'active', 'paid_until' => now()->addMinutes($validity),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $active = ! $session || ($session->status === 'active' && $session->paid_until && \Illuminate\Support\Carbon::parse($session->paid_until)->isFuture());
            return ['main_transaction_id' => $transactionId, 'payment_id' => $paymentId, 'active' => $active, 'replayed' => (bool) $session];
        }, 3);
    }

    public function accessStatus(array $input): array
    {
        $transactionId = (int) ($input['main_transaction_id'] ?? 0);
        $resellerId = (int) ($input['reseller_id'] ?? 0);
        $clientId = (int) ($input['client_id'] ?? 0);
        abort_unless($transactionId > 0 && $resellerId > 0 && $clientId > 0, 422, 'Invalid ISP purchase reference.');
        $payment = DB::table('billing_payments')->where('idempotency_key', 'remitova-transaction-'.$transactionId)
            ->where('reseller_id', $resellerId)->where('isp_client_id', $clientId)->first();
        $active = $payment && $payment->status === 'succeeded'
            && DB::table('client_sessions')->where('billing_payment_id', $payment->id)
                ->where('reseller_id', $resellerId)->where('isp_client_id', $clientId)
                ->where('status', 'active')->where('paid_until', '>', now())->exists();
        return ['active' => (bool) $active];
    }
}
