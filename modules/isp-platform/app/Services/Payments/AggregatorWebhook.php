<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Inbound callbacks from the config-described aggregators (7.13): authenticate per profile, normalise the
 * provider's payload into one canonical event (state, reference, amount, receipt, phone), then hand it to
 * the same state machine SnapCashPay uses (ProcessSnapCashEvent::handleFor). Durable inbox + idempotency via
 * webhook_inbox; an unsigned or unverifiable callback is 401 and never recorded as valid.
 */
final class AggregatorWebhook
{
    /** @return array{event_key:string,provider:string,scope:string,state:?string,reference:?string,amount_minor:?int,receipt:?string,phone:?string,payload:array} */
    public function handle(string $provider, string $scope, string $rawBody, array $headers, array $query, ?object $activation): array
    {
        if (! AggregatorProfile::exists($provider)) { throw new RuntimeException('Unknown payment provider.', 404); }
        $credentials = AggregatorProfile::credentialsFor($provider, $activation?->credentials_encrypted ?? null);
        if (! AggregatorProfile::verifyCallback($provider, $rawBody, $headers, $query, $credentials)) {
            Log::warning('Rejected unsigned or mis-signed aggregator callback', ['provider' => $provider, 'scope' => $scope]);
            throw new RuntimeException('invalid signature', 401);
        }
        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) { throw new RuntimeException('invalid payload', 400); }
        $eventKey = (string)(AggregatorProfile::first($payload, ['id', 'event.id', 'data.id', 'event_id']) ?? hash('sha256', $rawBody));
        $statusValue = AggregatorProfile::first($payload, (array) config('aggregators.'.$provider.'.webhook.status_path', []));
        $state = AggregatorProfile::state($provider, $statusValue);
        $reference = AggregatorProfile::first($payload, (array) config('aggregators.'.$provider.'.webhook.reference_path', []));
        $amount = AggregatorProfile::first($payload, (array) config('aggregators.'.$provider.'.webhook.amount_path', []));
        $amountMinor = self::amountToMinor($amount, (string) config('aggregators.'.$provider.'.webhook.amount_units', 'major') === 'minor');
        $receipt = AggregatorProfile::first($payload, (array) config('aggregators.'.$provider.'.webhook.receipt_path', []));
        $phone = AggregatorProfile::first($payload, (array) config('aggregators.'.$provider.'.webhook.phone_path', []));
        return ['event_key' => substr($provider.':'.$eventKey, 0, 180), 'provider' => $provider, 'scope' => $scope, 'state' => $state, 'reference' => $reference === null ? null : (string)$reference,
            'amount_minor' => $amountMinor, 'receipt' => $receipt === null ? null : (string)$receipt, 'phone' => $phone === null ? null : preg_replace('/\D+/', '', (string)$phone), 'payload' => $payload];
    }

    /** Provider amounts arrive as "100.0", 10000 (minor) or 100 (major, IntaSend) - only the first two are unambiguous; major-unit amounts are flagged by the profile's amount_minor flag. */
    public static function amountToMinor($amount, bool $alreadyMinor = false): ?int
    {
        if ($amount === null || $amount === '') { return null; }
        if (is_int($amount) || (is_string($amount) && ctype_digit($amount))) { return $alreadyMinor ? (int)$amount : (int)$amount * 100; }
        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', (string)$amount, $m) === 1) { return $alreadyMinor ? ((int)$m[1]) : ((int)$m[1]) * 100 + (int)str_pad($m[2] ?? '0', 2, '0'); }
        return null;
    }

    /** Durable inbox + idempotency (same table the SnapCashPay bridge uses). @return bool accepted for processing */
    public function accept(array $event, string $rawBody, array $headers): bool
    {
        try {
            DB::table('webhook_inbox')->insert(['provider' => $event['provider'], 'event_key' => $event['event_key'], 'scope' => $event['scope'] ?: null, 'raw_body' => $rawBody, 'headers' => json_encode($headers), 'signature_valid' => true, 'processing_status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
            return true;
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique')) { return false; }
            throw $e;
        }
    }

    /** @param array<string,mixed> $event */
    public function apply(array $event): ?string
    {
        if ($event['state'] === null) { Log::notice('Aggregator callback without a mapped state', ['provider' => $event['provider'], 'event_key' => $event['event_key']]); return null; }
        $canonical=['type'=>'payment.'.$event['state'],'event_id'=>$event['event_key'],'merchant_reference'=>$event['reference'],'amount'=>$event['amount_minor']===null?null:number_format($event['amount_minor']/100,2,'.',''),'currency'=>null,'provider_receipt'=>$event['receipt'],'phone'=>$event['phone'],'raw'=>$event['payload']];
        app(ProcessSnapCashEvent::class)->handleFor($event['provider'], json_encode($canonical, JSON_THROW_ON_ERROR), $event['event_key'], $event['scope']);
        DB::table('webhook_inbox')->where('provider', $event['provider'])->where('event_key', $event['event_key'])->update(['processing_status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);
        return $event['state'];
    }

    /** Canonical reference for a provider event: our reference when the provider echoes it, otherwise the provider's own. */
    public static function referenceCandidates(array $event): array
    {
        return array_values(array_unique(array_filter([$event['reference'] ?? null])));
    }
}
