<?php

namespace App\Services\Billing;

use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Referral codes for hotspot customers (5.30). Every client of a reseller gets a short shareable code; when a
 * customer who has never bought before checks out with a code, the purchase is stamped with it and the reconcile
 * pass credits the referrer (and optionally the new customer) with bonus minutes on their active bundles.
 * Idempotent per payment through the audit event `client.referral_redeemed` (subject = billing payment).
 */
final class ReferralService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I
    private const LOOKBACK_DAYS = 7;

    public function __construct(private readonly Notifier $notifier) {}

    /** Lazy code assignment: a client gets its code the first time it is shown one. */
    public static function codeFor(object $client): string
    {
        return self::codeForId((int)$client->id, isset($client->referral_code) ? (string)$client->referral_code : null);
    }

    public static function codeForId(int $clientId, ?string $existing = null): string
    {
        if (! empty($existing)) { return (string)$existing; }
        $client = (object)['id' => $clientId];
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $code = ''; for ($i = 0; $i < 7; $i++) { $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)]; }
            try {
                DB::table('isp_clients')->where('id', $client->id)->whereNull('referral_code')->update(['referral_code' => $code, 'updated_at' => now()]);
                return $code;
            } catch (\Illuminate\Database\QueryException $e) {
                if (str_contains(strtolower($e->getMessage()), 'unique')) { continue; }
                throw $e;
            }
        }
        return '';
    }

    /** Looks up a code for a reseller; codes are case-insensitive. */
    public static function referrerFor(int $resellerId, string $code): ?object
    {
        $code = strtoupper(trim($code));
        if ($code === '' || strlen($code) > 12) { return null; }
        return DB::table('isp_clients')->where('reseller_id', $resellerId)->whereRaw('UPPER(referral_code) = ?', [$code])->first() ?: null;
    }

    /** True when this customer has not bought anything from the reseller before this payment (the referral only counts for a first purchase). */
    public static function isFirstPurchase(object $payment): bool
    {
        return DB::table('billing_payments')->where('reseller_id', $payment->reseller_id)->where('isp_client_id', $payment->isp_client_id)->where('status', 'succeeded')->where('id', '<', $payment->id)->doesntExist();
    }

    /** Validates a code at checkout time (before the payment exists): same reseller, exists, not the buyer's own phone. */
    public static function validateAtCheckout(int $resellerId, string $phone, string $code): ?object
    {
        $referrer = self::referrerFor($resellerId, $code);
        if (! $referrer || str_replace('+', '', (string)$referrer->phone) === str_replace('+', '', $phone)) { return null; }
        return $referrer;
    }

    /** Reconcile pass: credit every succeeded payment that carried a valid code and has not been redeemed yet. @return int */
    public function applyCredits(int $withinDays = self::LOOKBACK_DAYS): int
    {
        $granted = 0;
        $payments = DB::table('billing_payments as p')->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')
            ->where('p.status', 'succeeded')->where('p.created_at', '>=', now()->subDays(max(1, $withinDays)))
            ->where('p.provider_metadata', 'like', '%referral_code%')
            ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('audit_events as a')->where('a.event', 'client.referral_redeemed')->where('a.subject_type', 'billing_payment')->whereRaw('a.subject_id = CAST(p.id AS CHAR)'))
            ->orderBy('p.id')->limit(500)->get(['p.id', 'p.reseller_id', 'p.isp_client_id', 'p.provider_metadata', 'c.name', 'c.phone']);
        foreach ($payments as $payment) {
            $meta = json_decode((string)$payment->provider_metadata, true) ?: [];
            $code = (string)($meta['referral_code'] ?? '');
            if ($code === '') { continue; }
            $settings = \App\Services\Billing\InvoiceService::settingsFor((int)$payment->reseller_id)['referral'] ?? [];
            if (empty($settings['enabled'])) { continue; }
            $referrer = self::referrerFor((int)$payment->reseller_id, $code);
            $reason = null;
            if (! $referrer) { $reason = 'unknown_code'; }
            elseif ((int)$referrer->id === (int)$payment->isp_client_id || str_replace('+', '', (string)$referrer->phone) === str_replace('+', '', (string)$payment->phone)) { $reason = 'self_referral'; }
            elseif (! self::isFirstPurchase($payment)) { $reason = 'not_first_purchase'; }
            DB::table('audit_events')->insert(['reseller_id' => (int)$payment->reseller_id, 'event' => 'client.referral_redeemed', 'subject_type' => 'billing_payment', 'subject_id' => (string)$payment->id,
                'metadata' => json_encode(['code' => $code, 'referrer_id' => $referrer?->id, 'applied' => $reason === null, 'reason' => $reason]), 'created_at' => now()]);
            if ($reason !== null) { continue; }
            DB::table('isp_clients')->where('id', $payment->isp_client_id)->whereNull('referred_by')->update(['referred_by' => $referrer->id, 'referred_at' => now(), 'updated_at' => now()]);
            $referrerMinutes = (int)($settings['referrer_minutes'] ?? 0);
            $refereeMinutes = (int)($settings['referee_minutes'] ?? 0);
            $granted += $this->extend($payment, (int)$referrer->id, 'referrer', $referrerMinutes, (string)$referrer->name, (string)$referrer->phone);
            $granted += $this->extend($payment, (int)$payment->isp_client_id, 'referee', $refereeMinutes, (string)$payment->name, (string)$payment->phone);
        }
        return $granted;
    }

    private function extend(object $payment, int $clientId, string $role, int $minutes, string $name, string $phone): int
    {
        if ($minutes < 1) { return 0; }
        $session = DB::table('client_sessions')->where('reseller_id', $payment->reseller_id)->where('isp_client_id', $clientId)->where('status', 'active')->whereNotNull('paid_until')->where('paid_until', '>', now())->orderByDesc('paid_until')->first();
        if (! $session) { Log::info('referral.no_active_bundle', ['payment_id' => $payment->id, 'client_id' => $clientId, 'role' => $role]); return 0; }
        DB::table('client_sessions')->where('id', $session->id)->update(['paid_until' => DB::raw('DATE_ADD(paid_until, INTERVAL '.$minutes.' MINUTE)'), 'updated_at' => now()]);
        DB::table('audit_events')->insert(['reseller_id' => (int)$payment->reseller_id, 'event' => 'session.referral_bonus', 'subject_type' => 'client_session', 'subject_id' => (string)$session->id,
            'metadata' => json_encode(['payment_id' => (int)$payment->id, 'role' => $role, 'bonus_minutes' => $minutes]), 'created_at' => now()]);
        try {
            $this->notifier->send((int)$payment->reseller_id, $role === 'referrer' ? 'referral_bonus' : 'referral_welcome', [
                'name' => $name, 'bonus_minutes' => (string)$minutes, 'expires_at' => Carbon::parse($session->paid_until)->addMinutes($minutes)->format('d M Y H:i'),
            ], [$phone], 'referral');
        } catch (Throwable $e) {
            Log::warning('referral.notification_failed', ['payment_id' => $payment->id, 'role' => $role, 'error' => $e->getMessage()]);
        }
        return 1;
    }
}
