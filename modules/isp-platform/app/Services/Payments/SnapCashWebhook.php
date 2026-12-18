<?php
namespace App\Services\Payments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class SnapCashWebhook
{
    public function verify(string $body, array $headers, string $secret, int $now = 0): bool
    {
        $now = $now ?: time();
        if ($secret === '') return false;
        // Snap Pay's reference client signs with hash_hmac('sha256', rawBody, secret) and sends "sha256=<hex>";
        // the first integration expected the bare hex digest. Both are accepted, over the exact raw bytes.
        // Replay protection is the unique webhook_inbox key (x-snap-event-id, else body hash), so no timestamp window is enforced.
        $plain = strtolower(trim((string)($headers['x-snap-signature'] ?? '')));
        if (preg_match('/^sha256=([a-f0-9]{64})$/', $plain, $m)) $plain = $m[1];
        $plain = preg_replace('/^[a-z0-9]+=(.+)$/', '$1', $plain);
        if ($secret !== '' && preg_match('/^[a-f0-9]{64}$/', $plain) && hash_equals(hash_hmac('sha256', $body, $secret), $plain)) return true;
        // X-Snap-Signature-V2: t=<unix seconds>,v1=<hex HMAC-SHA256 of t + "." + raw body>; a second v1 (newest first)
        // is present while the signing secret is being rolled. Refuse anything older than 5 minutes.
        $v2 = (string)($headers['x-snap-signature-v2'] ?? '');
        $timestamp = null; $signatures = [];
        foreach (explode(',', $v2) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't' && preg_match('/^\d+$/', trim($v))) { $timestamp = (int)trim($v); }
            if ($k === 'v1' && preg_match('/^[a-f0-9]{64}$/i', trim($v))) { $signatures[] = strtolower(trim($v)); }
        }
        if ($timestamp === null || $signatures === [] || abs($now - $timestamp) > 300) return false;
        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);
        foreach ($signatures as $signature) { if (hash_equals($expected, $signature)) return true; }
        return false;
    }

    /** Durable inbox + idempotency. Processing is deliberately deferred to a queue worker. */
    public function accept(string $provider, string $scope, string $body, array $headers, string $eventKey, bool $valid): bool
    {
        if (!$valid) { Log::warning('Rejected unsigned payment webhook', ['provider'=>$provider,'scope'=>$scope]); return false; }
        try {
            DB::table('webhook_inbox')->insert(['provider'=>$provider,'event_key'=>$eventKey,'scope'=>$scope ?: null,'raw_body'=>$body,'headers'=>json_encode($headers),'signature_valid'=>true,'processing_status'=>'received','created_at'=>now(),'updated_at'=>now()]);
            return true;
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique')) return true;
            throw $e;
        }
    }
}
