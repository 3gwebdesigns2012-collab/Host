<?php
namespace App\Services\Auth;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * One-time SMS codes for NEW hotspot customers at the captive portal (feature flag `portal_customer_otp`, off until
 * the platform admin switches it on). Codes live in verification_codes with a NULL user_id and the reseller scope,
 * are delivered through the reseller's own SMS sender and never in clear text; a verified number receives a
 * short-lived signed token that the checkout accepts once so the customer continues straight to payment.
 */
final class CustomerOtpService
{
    private function digest(string $code): string { return hash_hmac('sha256', $code, (string) config('app.key')); }

    /** @throws RuntimeException when throttled or the SMS could not be handed to the provider */
    public function send(int $resellerId, string $phone, string $brand, \App\Services\Sms\ResellerSmsSender $sms): int
    {
        $recent = DB::table('verification_codes')->whereNull('user_id')->where('reseller_id', $resellerId)->where('destination', $phone);
        // Code 429 marks a throttle (shown to the customer); anything else is a delivery problem the admin must see.
        if ((clone $recent)->where('created_at', '>', now()->subMinute())->exists()) { throw new RuntimeException('Please wait a minute before requesting another code.', 429); }
        if ((clone $recent)->where('created_at', '>=', now()->subHour())->count() >= 5) { throw new RuntimeException('Too many codes were requested for this number. Try again in an hour.', 429); }
        $code = (string) random_int(100000, 999999);
        $id = DB::table('verification_codes')->insertGetId(['user_id' => null, 'reseller_id' => $resellerId, 'destination' => $phone, 'code_hash' => $this->digest($code), 'attempts' => 0, 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
        try {
            $sms->send($resellerId, [$phone], 'Your '.$brand.' code is '.$code.'. It expires in 10 minutes. Never share it.', 'otp');
        } catch (\Throwable $e) {
            // A failed delivery must not burn the per-minute throttle: drop the attempt so the customer can retry at once.
            DB::table('verification_codes')->where('id', $id)->delete();
            throw $e;
        }
        return (int) $id;
    }

    public function verify(int $resellerId, string $phone, string $code): bool
    {
        $row = DB::table('verification_codes')->whereNull('user_id')->where('reseller_id', $resellerId)->where('destination', $phone)->whereNull('verified_at')->orderByDesc('id')->first();
        if (! $row || $row->attempts >= 5 || strtotime((string) $row->expires_at) <= time()) { return false; }
        if (! hash_equals((string) $row->code_hash, $this->digest($code))) { DB::table('verification_codes')->where('id', $row->id)->increment('attempts'); return false; }
        DB::table('verification_codes')->where('id', $row->id)->update(['verified_at' => now(), 'updated_at' => now()]);
        DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'actor_id' => null, 'event' => 'portal.customer_verified', 'subject_type' => 'isp_client_phone', 'subject_id' => $phone, 'metadata' => json_encode(['method' => 'sms_otp']), 'ip_address' => request()->ip(), 'created_at' => now()]);
        return true;
    }

    /** Signed proof (30 min) that this number was verified at this reseller's portal. */
    public function token(int $resellerId, string $phone): string
    {
        $exp = now()->addMinutes(30)->getTimestamp();
        return $exp.'.'.$this->sign($resellerId, $phone, $exp);
    }

    public function tokenValid(int $resellerId, string $phone, ?string $token): bool
    {
        if (! $token || substr_count($token, '.') !== 1) { return false; }
        [$exp, $sig] = explode('.', $token, 2);
        return ctype_digit($exp) && (int) $exp > time() && hash_equals($this->sign($resellerId, $phone, (int) $exp), $sig);
    }

    private function sign(int $resellerId, string $phone, int $exp): string
    {
        return hash_hmac('sha256', $resellerId.'|'.$phone.'|'.$exp, (string) config('app.key'));
    }
}
