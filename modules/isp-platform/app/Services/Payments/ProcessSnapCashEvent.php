<?php
namespace App\Services\Payments;

use Illuminate\Support\Facades\DB;
use App\Services\Routeros\RouterProvisioner;
use Illuminate\Support\Facades\Log;

final class ProcessSnapCashEvent
{
    /** SnapCashPay webhook entry point (unchanged contract). */
    public function handle(string $body, string $eventKey, string $scope = ''): void
    {
        $this->process('snapcashpay', $body, $eventKey, $scope);
    }

    /** Any config-described aggregator (7.13): `$body` must already be in the canonical {type, merchant_reference, amount, currency} shape produced by AggregatorWebhook. */
    public function handleFor(string $provider, string $body, string $eventKey, string $scope = ''): void
    {
        $this->process($provider, $body, $eventKey, $scope);
    }

    private function process(string $provider, string $body, string $eventKey, string $scope = ''): void
    {
        $payload=json_decode($body,true);
        if(!is_array($payload)) return;
        $type=strtolower((string)($payload['type'] ?? $payload['event'] ?? $payload['event_type'] ?? ''));
        $state=self::stateOf($type,$payload);
        if(!$state) { Log::notice('SnapCashPay event without a known state',['event'=>$eventKey,'type'=>$type,'state'=>$payload['state'] ?? null]); return; }
        $data=is_array($payload['data'] ?? null)?$payload['data']:$payload;
        $refs=self::referencesOf($payload,$data); if(!$refs) return;
        $details=is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $amountMinor=$details['amount_minor'] ?? $payload['amount_minor'] ?? null;
        $amount=$details['amount'] ?? $payload['amount'] ?? null;
        $currency=$details['currency'] ?? $payload['currency'] ?? null;
        // A success event that carries no amount is verified against the provider's own transaction record before anything is credited.
        $verified=($state==='succeeded' && $amountMinor===null && $amount===null) ? $this->verifyWithProvider($provider,$refs,$scope) : null;
        $payment=null;
        DB::transaction(function() use($refs,$state,$eventKey,$payload,$scope,$provider,$amountMinor,$amount,$currency,$verified,&$payment) {
            $query=DB::table('billing_payments')->where('provider',$provider)->where(function($q) use($refs){$q->whereIn('reference',$refs)->orWhereIn('provider_reference',$refs);});
            if($scope!=='' && $scope!=='main') $query->whereIn('reseller_id',DB::table('resellers')->select('id')->where('slug',$scope));
            if($scope==='main') return;
            $payment=$query->lockForUpdate()->first();
            if(!$payment) { Log::notice('SnapCashPay event has no matching payment',['event'=>$eventKey]); return; }
            DB::table('webhook_inbox')->where('provider',$provider)->where('event_key',$eventKey)->whereNull('billing_payment_id')->update(['billing_payment_id'=>(int)$payment->id,'updated_at'=>now()]);
            if($state==='succeeded') {
                if($verified!==null) { $amountMinor=$verified['amount_minor']; $currency=$currency ?? $verified['currency']; }
                if($currency && strtoupper((string)$currency)!==$payment->currency) { Log::warning('SnapCashPay currency mismatch',['payment'=>$payment->id]); return; }
                if($amountMinor!==null && is_numeric($amountMinor)) {
                    if((int)$amountMinor!==(int)$payment->amount_minor) { Log::warning('SnapCashPay amount mismatch',['payment'=>$payment->id,'amount_minor'=>(int)$amountMinor,'expected'=>(int)$payment->amount_minor]); return; }
                } elseif($amount!==null) {
                    $value=(string)$amount;
                    if(!preg_match('/^(\\d+)(?:\\.(\\d{1,2}))?$/',$value,$m)) { Log::warning('SnapCashPay invalid amount format',['payment'=>$payment->id]); return; }
                    $minor=((int)$m[1])*100+(int)str_pad($m[2] ?? '0',2,'0');
                    // A bare integer may be minor units (the platform's own unit). It is accepted only when it equals the expected
                    // minor amount, so a payment smaller than the one requested can never be credited.
                    if($minor!==(int)$payment->amount_minor && !isset($m[2]) && (int)$m[1]===(int)$payment->amount_minor) $minor=(int)$m[1];
                    if($minor!==(int)$payment->amount_minor) { Log::warning('SnapCashPay amount mismatch',['payment'=>$payment->id,'amount'=>$value,'expected_minor'=>(int)$payment->amount_minor]); return; }
                } else { Log::warning('SnapCashPay success event without a verifiable amount',['payment'=>$payment->id,'event'=>$eventKey]); return; }
            }
            $current=$payment->status;
            $allowed=match($state){
                'succeeded'=>in_array($current,['pending','processing','expired'],true),
                'reversed'=>$current==='succeeded',
                'processing'=>in_array($current,['pending'],true),
                // Snap Pay: a late answer can fail an already expired prompt (payment.failed after payment.expired).
                'expired','failed'=>in_array($current,['pending','processing','expired'],true),
                'pending'=>$current==='pending',
                default=>false,
            };
            if(!$allowed) return;
            DB::table('billing_payments')->where('id',$payment->id)->where('reseller_id',$payment->reseller_id)->update(['status'=>$state,'updated_at'=>now()]);
            if($state==='succeeded') {
                $minutes=(int)(DB::table('internet_packages')->where('id',$payment->internet_package_id)->where('reseller_id',$payment->reseller_id)->value('validity_minutes') ?: 0);
                if($minutes<1) { DB::table('billing_payments')->where('id',$payment->id)->where('reseller_id',$payment->reseller_id)->update(['status'=>'failed','updated_at'=>now()]); return; }
                DB::table('isp_clients')->where('id',$payment->isp_client_id)->where('reseller_id',$payment->reseller_id)->update(['status'=>'active','updated_at'=>now()]);
                foreach(DB::table('client_sessions')->where('billing_payment_id',$payment->id)->where('reseller_id',$payment->reseller_id)->get() as $session) {
                    $start=$session->paid_until && strtotime($session->paid_until)>time() ? $session->paid_until : now();
                    DB::table('client_sessions')->where('id',$session->id)->where('reseller_id',$payment->reseller_id)->update(['status'=>'active','paid_until'=>\Illuminate\Support\Carbon::parse($start)->addMinutes($minutes),'updated_at'=>now()]);
                }
            } elseif(in_array($state,['expired','failed','reversed'],true)) {
                DB::table('client_sessions')->where('billing_payment_id',$payment->id)->where('reseller_id',$payment->reseller_id)->update(['status'=>'revoked','paid_until'=>null,'ended_reason'=>'payment_failed','updated_at'=>now()]);
            }
            DB::table('audit_events')->insert(['reseller_id'=>$payment->reseller_id,'event'=>'payment.webhook_'.$state,'subject_type'=>'billing_payment','subject_id'=>(string)$payment->id,'metadata'=>json_encode(['event_key'=>$eventKey,'type'=>$payload['type'] ?? $payload['event'] ?? null]),'created_at'=>now()]);
        });
        // The matched payment leaves the transaction by reference; nothing to sync on the router when no payment matched.
        if($payment) { app(RouterProvisioner::class)->syncSessions(DB::table('client_sessions')->where('billing_payment_id',$payment->id)->where('reseller_id',$payment->reseller_id)->pluck('id')); }
        DB::table('webhook_inbox')->where('provider',$provider)->where('event_key',$eventKey)->update(['processing_status'=>'processed','processed_at'=>now(),'updated_at'=>now()]);
    }

    /**
     * Ask the provider for the transaction (GET merchant/transactions/{ref}) when a success callback omits the amount,
     * using the reseller's own saved SnapCashPay credentials. Nothing is credited on an answer that carries no amount.
     *
     * @return null|array{amount_minor:int,currency:?string}
     */
    private function verifyWithProvider(string $provider, array $refs, string $scope): ?array
    {
        if($provider!=='snapcashpay') return null;
        $resellerId=DB::table('resellers')->where('slug',$scope)->value('id'); if(!$resellerId) return null;
        $catalogId=DB::table('payment_method_catalog')->where('code','snapcashpay')->value('id'); if(!$catalogId) return null;
        $encrypted=DB::table('reseller_payment_methods')->where('reseller_id',$resellerId)->where('payment_method_catalog_id',$catalogId)->where('enabled',true)->value('credentials_encrypted'); if(!$encrypted) return null;
        try { $credentials=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($encrypted),true) ?: []; } catch(\Throwable) { return null; }
        $client=SnapCashPayClient::forCredentials($credentials);
        foreach(array_slice($refs,0,3) as $ref) {
            try { $tx=$client->transaction((string)$ref); } catch(\Throwable) { $tx=null; }
            if(!is_array($tx)) continue;
            $row=!isset($tx['amount_minor'],$tx['amount']) && is_array($tx['data'] ?? null) ? $tx['data'] : $tx;
            $minor=$row['amount_minor'] ?? null; $amount=$row['amount'] ?? null; $currency=$row['currency'] ?? null;
            if($minor!==null && is_numeric($minor)) return ['amount_minor'=>(int)$minor,'currency'=>$currency!==null?(string)$currency:null];
            if($amount!==null && preg_match('/^(\\d+)(?:\\.(\\d{1,2}))?$/',(string)$amount,$m)) return ['amount_minor'=>((int)$m[1])*100+(int)str_pad($m[2] ?? '0',2,'0'),'currency'=>$currency!==null?(string)$currency:null];
        }
        Log::warning('SnapCashPay success callback carried no amount and the transaction lookup returned none',['scope'=>$scope,'refs'=>array_slice($refs,0,3)]);
        return null;
    }

    /** Snap Pay's merchant API emits transaction.* events with a `state` field; the first integration used payment.*. Both are honoured. */
    public static function stateOf(string $type, array $payload): ?string
    {
        $mapped=match($type){
            'payment.pending'=>'pending','payment.processing'=>'processing','payment.expired'=>'expired','payment.cancelled'=>'expired','payment.failed'=>'failed','payment.succeeded'=>'succeeded','payment.reversed'=>'reversed',
            'transaction.requested'=>'processing','transaction.pending'=>'pending','transaction.processing'=>'processing','transaction.succeeded'=>'succeeded','transaction.settled'=>'succeeded','transaction.completed'=>'succeeded',
            'transaction.failed'=>'failed','transaction.cancelled'=>'expired','transaction.expired'=>'expired','transaction.voided'=>'reversed','transaction.reversed'=>'reversed','transaction.refunded'=>'reversed',
            default=>null};
        if($mapped) return $mapped;
        // Snap Pay's collection.* events (Paybill payments, refunds) carry the status on data.status / data.event_status.
        $raw=$payload['state'] ?? $payload['status'] ?? ($payload['data']['state'] ?? null);
        if ($raw === null && str_starts_with($type,'collection.') && is_array($payload['data'] ?? null)) { $raw=$payload['data']['status'] ?? $payload['data']['event_status'] ?? null; }
        return match(strtolower((string)(is_scalar($raw)?$raw:''))){
            'pending'=>'pending','requested','queued','initiated','processing'=>'processing',
            'succeeded','completed','success','paid','settled'=>'succeeded','failed','failure'=>'failed',
            'expired','cancelled','canceled'=>'expired','reversed','refunded','voided'=>'reversed',default=>null};
    }

    /** Every key Snap Pay has been seen to use for the merchant's own reference, top-level and one level deep. @return list<string> */
    public static function referencesOf(array $payload, array $data): array
    {
        // `client_reference` is the merchant's own id on Snap Pay's Merchant API (POST /collections); `reference` is Snap Pay's.
        $keys=['merchant_reference','client_reference','transaction_ref','external_reference','payment_reference','collection_reference','reference','order_id','order_key','merchant_reference_no','txn_ref'];
        $refs=[];
        foreach([$data,$payload] as $src) foreach($keys as $key) if(!empty($src[$key]) && is_scalar($src[$key])) $refs[]=(string)$src[$key];
        foreach(['payment','transaction','data'] as $nested) if(isset($payload[$nested]) && is_array($payload[$nested])) foreach($keys as $key) if(!empty($payload[$nested][$key]) && is_scalar($payload[$nested][$key])) $refs[]=(string)$payload[$nested][$key];
        return array_values(array_unique($refs));
    }
}
