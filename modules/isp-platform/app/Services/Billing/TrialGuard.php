<?php
namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One free trial per customer and per device (4.05 / 5.11, round 4 hardening).
 *
 * Two independent checks run before a trial package is granted:
 *  1. live history — the phone number or the device MAC already held a session backed by a trial package;
 *  2. permanent claims — `trial_device_claims` rows (reseller × phone, × MAC, × browser device id) written the
 *     moment a trial is granted through ANY path (checkout, sandbox checkout, voucher). Claims are never pruned,
 *     so a device cannot get a second trial after sessions or clients are deleted, months or decades later.
 * The device MAC comes from the router's own login link (?mac=), which the portal forwards with the checkout;
 * the browser device id is a random id stored in localStorage — both are only ever compared, never displayed.
 */
final class TrialGuard
{
    /** Digits only; a leading 0 becomes the 254 country code — the same shape checkout stores on isp_clients. */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) { $digits = '254'.substr($digits, 1); }
        return $digits;
    }

    public static function normalizeMac(?string $mac): ?string
    {
        $mac = strtoupper(trim((string)$mac));
        return preg_match('/^[0-9A-F]{2}(:[0-9A-F]{2}){5}$/', $mac) ? $mac : null;
    }

    public static function normalizeDeviceId(?string $deviceId): ?string
    {
        $id = trim((string)$deviceId);
        return $id !== '' && preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $id) ? $id : null;
    }

    /** @throws \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface 409 when this number or device already had a trial */
    public function assertEligible(int $resellerId, object $package, string $phone, ?string $macAddress, ?string $deviceId = null): void
    {
        if (! ($package->is_trial ?? false)) { return; }
        $phone = self::normalizePhone($phone);
        $mac = self::normalizeMac($macAddress); $device = self::normalizeDeviceId($deviceId);
        $claimed = DB::table('trial_device_claims')->where('reseller_id', $resellerId)->where(static function ($q) use ($phone, $mac, $device) {
            $q->where('phone', $phone);
            if ($mac !== null) { $q->orWhere('mac_address', $mac); }
            if ($device !== null) { $q->orWhere('device_id', $device); }
        })->exists();
        if ($claimed) { abort(409, 'This device or number has already used a free trial. Trials are given once per device.'); }
        $used = DB::table('client_sessions as s')
            ->join('billing_payments as p', 'p.id', '=', 's.billing_payment_id')
            ->join('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')
            ->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')
            ->where('s.reseller_id', $resellerId)->where('pk.is_trial', true)
            ->where(static function ($q) use ($phone, $mac) {
                $q->where('c.phone', $phone);
                if ($mac !== null) { $q->orWhere('s.mac_address', $mac)->orWhere('c.mac_address', $mac); }
            })
            ->exists();
        abort_if($used, 409, 'This number or device has already used a free trial.');
    }

    /** Records the permanent claim(s) for a trial that was just granted. Idempotent on the unique keys. */
    public function claim(int $resellerId, object $package, string $phone, ?string $macAddress, ?string $deviceId = null, string $source = 'checkout', ?int $paymentId = null, ?int $clientId = null, string $reference = ''): void
    {
        if (! ($package->is_trial ?? false)) { return; }
        $phone = self::normalizePhone($phone);
        $mac = self::normalizeMac($macAddress); $device = self::normalizeDeviceId($deviceId);
        $now = now();
        $base = ['reseller_id' => $resellerId, 'package_id' => (int)$package->id, 'isp_client_id' => $clientId, 'source' => mb_substr($source, 0, 20), 'reference' => mb_substr($reference, 0, 60) ?: null, 'created_at' => $now, 'updated_at' => $now];
        $rows = [['phone' => $phone, 'mac_address' => null, 'device_id' => null]];
        if ($mac !== null) { $rows[] = ['phone' => null, 'mac_address' => $mac, 'device_id' => null]; }
        if ($device !== null) { $rows[] = ['phone' => null, 'mac_address' => null, 'device_id' => $device]; }
        foreach ($rows as $row) {
            $keys = array_filter($row, static fn($v) => $v !== null);
            $existing = DB::table('trial_device_claims')->where('reseller_id', $resellerId)->where($keys)->first();
            if ($existing) { continue; }
            try { DB::table('trial_device_claims')->insert($row + $base); }
            catch (\Illuminate\Database\QueryException $e) {
                if (! preg_match('/Duplicate entry|1062|23000/', $e->getMessage())) { throw $e; }   // a concurrent request claimed it first
            }
        }
        DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'event' => 'trial.claimed', 'subject_type' => 'internet_package', 'subject_id' => (string)$package->id,
            'metadata' => json_encode(['source' => $source, 'payment_id' => $paymentId, 'client_id' => $clientId, 'mac' => $mac !== null ? Str::mask($mac, 'XX:XX:XX', 11) : null, 'phone' => $phone !== '' ? Str::mask($phone, 'XXXXXXX', 6) : null]),
            'created_at' => $now]);
    }
}
