<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\TenantLimitService;
use App\Services\Payments\MpesaDarajaService;
use App\Services\Payments\SnapCashPayClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicCheckoutController extends Controller
{
    /** The reseller behind a portal slug: a sales point's slug (kahawa-mtaani-lfkzz) or the reseller's own. */
    private function reseller(string $slug)
    {
        [$r]=\App\Support\PortalSlug::resolve($slug);
        abort_unless($r && in_array($r->status,['active','trial'],true) && \App\Services\Platform\ResellerSubscription::admits($r->subscription_ends_at),404);
        return $r;
    }
    public function packages(string $slug)
    {
        $r=$this->reseller($slug);
        $now=now();
        $packages=DB::table('internet_packages')->where('reseller_id',$r->id)->where('enabled',true)->where(fn($q)=>$q->whereNull('visible_from')->orWhere('visible_from','<=',$now))->where(fn($q)=>$q->whereNull('visible_until')->orWhere('visible_until','>',$now))->select(['id','name','speed_mbps','price_minor','currency','validity_minutes','data_cap_mb','throttle_speed_mbps','is_trial','badge','promo_note','category','package_type','speed_up_mbps','device_limit','data_cap_mb','cir_mbps','mir_mbps','auto_renew','simultaneous_use','billing_period','validity_days'])->orderBy('price_minor')->get()
            ->map(function($p) use($r) { $p->payment_methods=DB::table('package_payment_methods')->where('reseller_id',$r->id)->where('internet_package_id',$p->id)->where('enabled',true)->orderBy('priority')->pluck('method_code')->values()->all(); return $p; });
        $methods=DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c','c.id','=','a.payment_method_catalog_id')->where('a.reseller_id',$r->id)->where('a.enabled',true)->where('c.globally_enabled',true)->select(['c.code','c.name','c.category','a.priority','a.fee_routing'])->orderBy('a.priority')->orderBy('c.category')->get();
        $branding=\App\Support\PortalSlug::branding($slug);
        // Manual Paybill/Till instructions (public numbers only; never the credentials) so the portal can show them when STK is unavailable.
        $manual=null;
        // Mobile-money channels this reseller can actually collect on (7.06): M-Pesa through its own Daraja STK credentials, Airtel Money / Telkom Money through the aggregator.
        $channels=['mpesa'=>false,'airtel'=>false,'telkom'=>false];
        foreach (DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c','c.id','=','a.payment_method_catalog_id')->where('a.reseller_id',$r->id)->where('a.enabled',true)->where('c.globally_enabled',true)->whereNotNull('a.credentials_encrypted')->get(['c.code','a.credentials_encrypted']) as $method) {
            if ($method->code==='mpesa_daraja' || $method->code==='mpesa_paybill') { $channels['mpesa']=true; }
            if ($method->code==='snapcashpay') {
                // Snap Pay collects on M-Pesa and Airtel Money only; Telkom Money is not one of its networks.
                $stored=json_decode(Crypt::decryptString($method->credentials_encrypted),true) ?: [];
                foreach (($stored['channels'] ?? array_keys(\App\Services\Payments\SnapCashPayClient::NETWORKS)) as $allowed) { if (isset($channels[$allowed]) && isset(\App\Services\Payments\SnapCashPayClient::NETWORKS[$allowed])) { $channels[$allowed]=true; } }
            }
        }
        $manualMethod=DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c','c.id','=','a.payment_method_catalog_id')->where('a.reseller_id',$r->id)->where('a.enabled',true)->where('c.globally_enabled',true)->where('c.code','mpesa_paybill')->select(['a.credentials_encrypted','c.name'])->first();
        if($manualMethod && $manualMethod->credentials_encrypted) {
            $c=json_decode(Crypt::decryptString($manualMethod->credentials_encrypted),true) ?: [];
            $manual=['code'=>'mpesa_paybill','name'=>$manualMethod->name,'account_mode'=>'phone'];
            if(!empty($c['paybill'])) $manual['paybill']=(string)$c['paybill'];
            if(!empty($c['till'])) $manual['till']=(string)$c['till'];
            if(!empty($c['instructions'])) $manual['instructions']=trim((string)$c['instructions']);
        }
        $billingSettings=\App\Services\Billing\InvoiceService::settingsFor($r->id);
        // Per-package gateway switches: the portal lists only the methods enabled for the chosen bundle (empty = every active method).
        $methods=$methods->map(function($m) use($r) { $m->disabled_for_packages=DB::table('package_payment_methods')->where('reseller_id',$r->id)->where('method_code',$m->code)->where('enabled',false)->count(); return $m; });
        return response()->json(['reseller'=>$r->name,'packages'=>$packages,'payment_methods'=>$methods,'branding'=>$branding,'manual_payment'=>$manual,'bank_transfer'=>\App\Services\Billing\BankCatalog::forSettings($billingSettings),'channels'=>$channels,'coupons_enabled'=>DB::table('coupon_codes')->where('reseller_id',$r->id)->where('enabled',true)->exists(),'sandbox'=>(bool)$r->sandbox_mode || \App\Services\Platform\FeatureService::sandboxMode()]);
    }
    private function kenyanPhone(string $raw): string
    {
        $phone=preg_replace('/\D+/','',$raw); if(str_starts_with($phone,'0')) $phone='254'.substr($phone,1);
        return preg_match('/^254\d{9}$/',$phone) ? $phone : '';
    }
    /** Returning or new customer? The portal form drops the sign-up fields for a known number. */
    public function customerLookup(Request $request, string $slug)
    {
        $r=$this->reseller($slug);
        $phone=$this->kenyanPhone((string)$request->input('phone',''));
        abort_unless($phone,422,'Use a valid Kenyan mobile number.');
        $returning=DB::table('isp_clients')->where('reseller_id',$r->id)->where('phone',$phone)->exists();
        return response()->json(['phone'=>$phone,'returning'=>$returning,'otp_required'=>!$returning && \App\Support\RecordCatalog::flagOptIn('portal_customer_otp',(int)$r->id)]);
    }
    /** Send the SMS code to a new customer's number (feature flag portal_customer_otp). */
    public function customerOtp(Request $request, string $slug)
    {
        $r=$this->reseller($slug);
        $phone=$this->kenyanPhone((string)$request->input('phone',''));
        abort_unless($phone,422,'Use a valid Kenyan mobile number.');
        $known=DB::table('isp_clients')->where('reseller_id',$r->id)->where('phone',$phone)->exists();
        if($known || !\App\Support\RecordCatalog::flagOptIn('portal_customer_otp',(int)$r->id)) { return response()->json(['sent'=>false,'reason'=>'not_required']); }
        $brand=\App\Support\PortalSlug::branding($slug); $brandName=(string)($brand['name'] ?? '') ?: (string)$r->name;
        try { app(\App\Services\Auth\CustomerOtpService::class)->send((int)$r->id,$phone,$brandName,app(\App\Services\Sms\ResellerSmsSender::class)); }
        catch (\Throwable $e) {
            $throttled=$e instanceof \RuntimeException && $e->getCode()===429; if(!$throttled) { report($e); }
            return response()->json(['message'=>$throttled?$e->getMessage():'We could not send an SMS right now. Please try again shortly.'],$throttled?429:502);
        }
        return response()->json(['sent'=>true,'message'=>'We sent a 6-digit code to '.$phone.'.'],202);
    }
    /** Verify the code; the signed token lets the checkout create the customer and continue to payment. */
    public function customerVerify(Request $request, string $slug)
    {
        $r=$this->reseller($slug);
        $d=$request->validate(['phone'=>'required|string|min:7|max:32','code'=>'required|digits:6']);
        $phone=$this->kenyanPhone($d['phone']);
        abort_unless($phone,422,'Use a valid Kenyan mobile number.');
        $otp=app(\App\Services\Auth\CustomerOtpService::class);
        if(!$otp->verify((int)$r->id,$phone,$d['code'])) { return response()->json(['message'=>'That code is wrong or has expired. Request a new one.'],422); }
        return response()->json(['verified'=>true,'phone'=>$phone,'token'=>$otp->token((int)$r->id,$phone)]);
    }
    /** Public Kenyan bank Paybill catalogue (7.08) so business customers can find the right settlement number. */
    public function banks()
    {
        return response()->json(['banks' => \App\Services\Billing\BankCatalog::all(), 'note' => 'Lipa na M-Pesa Paybill numbers as published by each bank; confirm with your bank before paying.']);
    }

    public function checkout(Request $request, string $slug, TenantLimitService $limits, MpesaDarajaService $mpesa)
    {
        $r=$this->reseller($slug);
        $request->merge(['idempotency_key'=>$request->header('Idempotency-Key') ?? $request->input('idempotency_key')]);
        $d=$request->validate(['package_id'=>'required|integer','phone'=>'required|string|min:7|max:32','name'=>'nullable|string|max:120','email'=>'nullable|email|max:120','signup_token'=>'nullable|string|max:200','mac_address'=>'nullable|regex:/^[0-9a-fA-F]{2}(:[0-9a-fA-F]{2}){5}$/','device_id'=>'nullable|string|max:80','method'=>['required',\Illuminate\Validation\Rule::in(array_merge(['snapcashpay','mpesa_daraja','mpesa_paybill'], array_keys((array)config('aggregators', []))))],'channel'=>'nullable|in:mpesa,airtel,telkom','referral_code'=>'nullable|string|max:12','idempotency_key'=>'required|string|min:8|max:120','coupon_code'=>'nullable|string|max:40','ref'=>'nullable|string|max:24','ab_visitor'=>'nullable|string|max:64','marketing_opt_in'=>'nullable|boolean']);
        $phone=preg_replace('/\D+/','',$d['phone']); if(str_starts_with($phone,'0')) $phone='254'.substr($phone,1);
        abort_unless(preg_match('/^254\d{9}$/',$phone),422,'Use a valid Kenyan mobile number.');
        // Returning customer (known number) → straight to payment. NEW customer with the admin-enabled portal_customer_otp
        // switch → name once + SMS code; the signed signup_token proves the number, then checkout continues untouched.
        $isNew=!DB::table('isp_clients')->where('reseller_id',$r->id)->where('phone',$phone)->exists();
        if($isNew && \App\Support\RecordCatalog::flagOptIn('portal_customer_otp',(int)$r->id)) {
            abort_if(trim((string)($d['name'] ?? ''))==='',422,'Tell us your name to create your account.');
            $otp=app(\App\Services\Auth\CustomerOtpService::class);
            if(!$otp->tokenValid((int)$r->id,$phone,$d['signup_token'] ?? null)) {
                $brand=\App\Support\PortalSlug::branding($slug); $brandName=(string)($brand['name'] ?? '') ?: (string)$r->name;
                try { $otp->send((int)$r->id,$phone,$brandName,app(\App\Services\Sms\ResellerSmsSender::class)); }
                catch (\Throwable $e) { report($e); return response()->json(['message'=>'We could not send an SMS code right now. Please try again in a minute.','verification_required'=>true,'phone'=>$phone,'sms_unavailable'=>true],428); }
                return response()->json(['message'=>'We sent a 6-digit code to '.$phone.'. Enter it to continue to payment.','verification_required'=>true,'phone'=>$phone],428);
            }
        }
        // Referral code (5.30): only honoured when the programme is on and the code belongs to another customer of this reseller
        $referralSettings=\App\Services\Billing\InvoiceService::settingsFor((int)$r->id)['referral'] ?? [];
        $referralCode=null; $referrer=null;
        if(!empty($d['referral_code']) && !empty($referralSettings['enabled'])) { $referrer=\App\Services\Billing\ReferralService::validateAtCheckout((int)$r->id,$phone,$d['referral_code']); if($referrer) { $referralCode=strtoupper(trim($d['referral_code'])); } }
        $package=DB::table('internet_packages')->where('id',$d['package_id'])->where('reseller_id',$r->id)->where('enabled',true)->first(); abort_unless($package,404);
        // Free trials (4.05/5.11, round 4): a trial package is refused for any phone, device MAC or browser that already claimed one — on checkout as on vouchers.
        if((bool)$package->is_trial) app(\App\Services\Billing\TrialGuard::class)->assertEligible((int)$r->id,$package,$phone,$d['mac_address']??null,$d['device_id']??null);
        // Round 4 (no free internet): a paid bundle with no price cannot be "bought" for nothing — only flagged trials may cost zero.
        abort_if((int)$package->price_minor===0 && !(bool)$package->is_trial,409,'This bundle has no price yet, so it cannot be bought online. Choose another bundle or contact the provider.');
        $trialClaim=static function(int $paymentId,int $clientId,string $source) use($r,$package,$phone,$d): void { if((bool)$package->is_trial) { app(\App\Services\Billing\TrialGuard::class)->claim((int)$r->id,$package,$phone,$d['mac_address']??null,$d['device_id']??null,$source,$paymentId,$clientId); } };
        // Coupons (master feature set): the discounted price flows into the payment record, the provider charge and the receipts.
        $quote=\App\Services\Platform\FeatureService::couponPrice((int)$r->id,$d['coupon_code'] ?? null,$package); $price=(int)$quote['amount_minor'];
        // A/B tests (checkout subject): a checkout counts as a conversion for the visitor's assigned variant.
        if(!empty($d['ab_visitor'])) { try { \App\Services\Platform\FeatureService::abConvert((int)$r->id,(string)$d['ab_visitor']); } catch (\Throwable) {} }
        $catalog=DB::table('payment_method_catalog')->where('code',$d['method'])->where('globally_enabled',true)->first(); abort_unless($catalog,422,'Payment method is unavailable');
        // Per-package gateway switches + ordering (master feature set): a method switched off for this bundle is refused.
        if(DB::table('package_payment_methods')->where('internet_package_id',$package->id)->where('method_code',$d['method'])->where('enabled',false)->exists()) abort(422,'This payment method is not available for the selected bundle.');
        // Sandbox mode (platform or reseller): nothing is collected — the checkout is simulated and recorded.
        if(\App\Services\Platform\FeatureService::sandboxMode() || (bool)$r->sandbox_mode) {
            $reference='SBX-'.Str::upper(Str::random(16)); $sessionToken=Str::random(64);
            $client=DB::table('isp_clients')->where('reseller_id',$r->id)->where('phone',$phone)->first();
            if(!$client) { $limits->assertCan((int)$r->id,'clients'); $cid=DB::table('isp_clients')->insertGetId(['reseller_id'=>$r->id,'name'=>$d['name'] ?? null,'phone'=>$phone,'status'=>'active','marketing_opt_in'=>(bool)($d['marketing_opt_in'] ?? false),'created_at'=>now(),'updated_at'=>now()]); $client=DB::table('isp_clients')->where('id',$cid)->first(); }
            $id=DB::table('billing_payments')->insertGetId(['reseller_id'=>$r->id,'isp_client_id'=>$client->id,'internet_package_id'=>$package->id,'provider'=>'sandbox','reference'=>$reference,'amount_minor'=>$price,'currency'=>$package->currency,'status'=>'succeeded','provider_metadata'=>json_encode(['sandbox'=>true,'coupon'=>$quote['coupon']->code ?? null]),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('client_sessions')->insert(['reseller_id'=>$r->id,'isp_client_id'=>$client->id,'billing_payment_id'=>$id,'session_token_hash'=>hash('sha256',$sessionToken),'mac_address'=>$client->mac_address,'status'=>'active','paid_until'=>now()->addMinutes((int)$package->validity_minutes),'created_at'=>now(),'updated_at'=>now()]);
            $trialClaim((int)$id,(int)$client->id,'sandbox');
            if($quote['coupon']) \App\Services\Platform\FeatureService::consumeCoupon((int)$r->id,(int)$quote['coupon']->id,(int)$client->id,$id,(int)$quote['discount_minor']);
            if(!empty($d['ref'])) \App\Services\Platform\FeatureService::recordReferralAtCheckout((int)$r->id,(string)$d['ref'],(int)$client->id,$id);
            DB::table('sandbox_transactions')->insert(['reseller_id'=>$r->id,'provider'=>'sandbox','reference'=>$reference,'amount_minor'=>$price,'status'=>'succeeded','metadata'=>json_encode(['package'=>$package->name,'payment_id'=>$id]),'created_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$r->id,'event'=>'payment.sandbox_checkout','subject_type'=>'billing_payment','subject_id'=>(string)$id,'metadata'=>json_encode(['amount_minor'=>$price]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return response()->json(['status'=>'active','sandbox'=>true,'reference'=>$reference,'session_token'=>$sessionToken,'paid_until'=>now()->addMinutes((int)$package->validity_minutes)->toIso8601String(),'message'=>'Sandbox checkout: access was simulated and no money moved.'],201);
        }
        $activation=DB::table('reseller_payment_methods')->where('reseller_id',$r->id)->where('payment_method_catalog_id',$catalog->id)->where('enabled',true)->first(); abort_unless($activation && $activation->credentials_encrypted,422,'Reseller has not configured this payment method');
        $credentials=json_decode(Crypt::decryptString($activation->credentials_encrypted),true) ?: [];
        if($d['method']==='snapcashpay') {
            abort_if(empty($credentials['api_key']) || empty($credentials['webhook_secret']),422,'SnapCashPay API key and webhook secret must be configured.');
            // A test key on Live (or a live key on Sandbox) can never push a prompt: say so before any request is made.
            $problem=\App\Services\Payments\SnapCashPayClient::credentialProblem($credentials); abort_if($problem,422,'This network\'s SnapCashPay setup needs attention: '.$problem);
            abort_unless(\App\Services\Payments\SnapCashPayClient::networkFor($d['channel'] ?? 'mpesa')!==null,422,'Telkom Money is not available through SnapCashPay. Choose M-Pesa or Airtel Money.');
        }
        $isAggregator=\App\Services\Payments\AggregatorProfile::exists($d['method']);
        if($isAggregator) {
            $missing=array_values(array_filter(\App\Services\Payments\AggregatorProfile::requiredCredentials($d['method']),static fn(string $k)=>empty($credentials[$k])));
            $signatureScheme=(string)config('aggregators.'.$d['method'].'.webhook.signature.scheme','none'); $callbackSecret=$signatureScheme==='callback_token'?'callback_token':(string)config('aggregators.'.$d['method'].'.webhook.signature.credential','webhook_secret');
            if(empty($credentials[$callbackSecret])) { $missing[]=$callbackSecret; }
            abort_if($missing!==[],422,'The reseller has not finished configuring '.\App\Services\Payments\AggregatorProfile::name($d['method']).' ('.implode(', ',$missing).').');
        }
        // Airtel Money and Telkom Money are collected through an aggregator only (7.06): SnapCashPay, or Paystack (Airtel Money).
        if(($d['channel'] ?? 'mpesa')!=='mpesa' && !$isAggregator && $d['method']!=='snapcashpay') abort(422,'Airtel Money and Telkom Money are only available through the aggregated checkout.');
        if(($d['channel'] ?? 'mpesa')==='airtel' && $isAggregator && $d['method']!=='paystack') abort(422,\App\Services\Payments\AggregatorProfile::name($d['method']).' collects M-Pesa only.');
        if(($d['channel'] ?? '')==='telkom' && $isAggregator) abort(422,\App\Services\Payments\AggregatorProfile::name($d['method']).' collects M-Pesa only.');
        if($d['method']==='snapcashpay') { abort_if(($credentials['channels'] ?? null)!==null && !in_array($d['channel'] ?? 'mpesa',(array)$credentials['channels'],true),422,($d['channel'] ?? 'mpesa')==='mpesa'?'M-Pesa is not enabled on this checkout.':'This mobile money channel is not enabled on this checkout.'); }
        elseif($d['method']==='mpesa_paybill') abort_if(empty($credentials['paybill']) && empty($credentials['till']),422,'Reseller has not configured a Paybill or Till number.');
        elseif(!$isAggregator) abort_if(empty($credentials['consumer_key']) || empty($credentials['consumer_secret']) || empty($credentials['short_code']) || empty($credentials['passkey']),422,'M-Pesa Daraja credentials are incomplete.');
        $provider=['mpesa_daraja'=>'mpesa','mpesa_paybill'=>'mpesa_paybill','snapcashpay'=>'snapcashpay'][$d['method']] ?? $d['method'];
        $idem=hash('sha256',$r->id.':'.$phone.':'.$d['idempotency_key']);
        $prior=DB::table('billing_payments')->where('idempotency_key',$idem)->first();
        if($prior) return $this->duplicate($prior);
        if($d['method']==='mpesa_daraja') abort_if($package->currency!=='KES' || $price%100!==0,422,'M-Pesa checkout requires a whole-KES price after the coupon.');
        if($d['method']==='snapcashpay') abort_unless(\App\Services\Payments\SnapCashPayClient::isWholeShillings($price),422,'Mobile money prompts are for whole shillings; this price has cents after the coupon.');
        $reference=($d['method']==='mpesa_daraja'?'MP-':($d['method']==='mpesa_paybill'?'PB-':'NB-')).Str::upper(Str::random(18)); $sessionToken=Str::random(64); $callbackToken=Str::random(64);
        try {
            $record=DB::transaction(function() use($r,$package,$d,$phone,$idem,$reference,$sessionToken,$callbackToken,$limits,$provider,$referralCode,$referrer,$price,$quote) {
                DB::table('resellers')->where('id',$r->id)->lockForUpdate()->first();
                $client=DB::table('isp_clients')->where('reseller_id',$r->id)->where('phone',$phone)->first();
                if(!$client) { $limits->assertCan((int)$r->id,'clients'); $cid=DB::table('isp_clients')->insertGetId(['reseller_id'=>$r->id,'name'=>$d['name'] ?? null,'phone'=>$phone,'status'=>'pending','marketing_opt_in'=>(bool)($d['marketing_opt_in'] ?? false),'created_at'=>now(),'updated_at'=>now()]); $client=DB::table('isp_clients')->where('id',$cid)->first(); }
                $id=DB::table('billing_payments')->insertGetId(['reseller_id'=>$r->id,'isp_client_id'=>$client->id,'internet_package_id'=>$package->id,'provider'=>$provider,'reference'=>$reference,'idempotency_key'=>$idem,'amount_minor'=>$price,'currency'=>$package->currency,'status'=>'pending','provider_metadata'=>json_encode(['phone'=>$phone,'channel'=>$d['channel'] ?? 'mpesa','referral_code'=>$referralCode,'referrer_id'=>$referrer?->id,'callback_token_hash'=>$d['method']==='mpesa_daraja'?hash('sha256',$callbackToken):null,'session_token_encrypted'=>Crypt::encryptString($sessionToken)]),'created_at'=>now(),'updated_at'=>now()]);
                DB::table('client_sessions')->insert(['reseller_id'=>$r->id,'isp_client_id'=>$client->id,'billing_payment_id'=>$id,'session_token_hash'=>hash('sha256',$sessionToken),'mac_address'=>$client->mac_address,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
                return ['id'=>$id,'client'=>$client];
            });
        } catch(\Illuminate\Database\QueryException $e) { $prior=DB::table('billing_payments')->where('idempotency_key',$idem)->first(); if($prior)return $this->duplicate($prior); throw $e; }
        $trialClaim((int)$record['id'],(int)$record['client']->id,'checkout');
        if($quote['coupon']) { try { \App\Services\Platform\FeatureService::consumeCoupon((int)$r->id,(int)$quote['coupon']->id,(int)$record['client']->id,(int)$record['id'],(int)$quote['discount_minor']); } catch(\Throwable) {} }
        if(!empty($d['ref'])) { try { \App\Services\Platform\FeatureService::recordReferralAtCheckout((int)$r->id,(string)$d['ref'],(int)$record['client']->id,(int)$record['id']); } catch(\Throwable) {} }
        if(array_key_exists('marketing_opt_in',$d)) { DB::table('isp_clients')->where('id',$record['client']->id)->update(['marketing_opt_in'=>(bool)$d['marketing_opt_in'],'updated_at'=>now()]); }
        if($d['method']==='mpesa_paybill') {
            // No provider call: the customer pays from the M-Pesa menu; the reseller confirms via statement import (StatementReconciliationService).
            return response()->json(['reference'=>$reference,'status'=>'awaiting_payment','session_token'=>$sessionToken,'instructions'=>['paybill'=>(string)($credentials['paybill'] ?? ''),'till'=>(string)($credentials['till'] ?? ''),'account_number'=>$phone,'amount_minor'=>$price,'currency'=>$package->currency],'message'=>'Pay with Lipa na M-Pesa (Pay Bill or Buy Goods) using these details. Access starts once the provider confirms your payment.'],202);
        }
        // How long the customer has to approve the prompt: each provider states its own window (Paystack: 180 s).
        $promptSeconds=$isAggregator ? (int)config('aggregators.'.$d['method'].'.collection.prompt_seconds',0) : 0; if($promptSeconds<=0) { $promptSeconds=60; }
        try {
            if($d['method']==='mpesa_daraja') {
                $callback=rtrim((string)env('SITE_URL',config('app.url')),'/').'/api/mpesa/callback?reference='.rawurlencode($reference).'&token='.rawurlencode($callbackToken);
                $response=$mpesa->stkPush($credentials,$phone,(int)($price/100),$reference,$callback);
                $providerRef=(string)($response['CheckoutRequestID'] ?? '');
                if(($response['ResponseCode'] ?? null)!=='0' || $providerRef==='') throw new \RuntimeException('M-Pesa STK request was not accepted');
            } elseif($isAggregator) {
                $callback=\App\Services\Payments\AggregatorProfile::callbackUrl($d['method'],(string)$r->slug,$credentials);
                $response=(new \App\Services\Payments\AggregatorClient())->collect($d['method'],$credentials,$phone,$price,(string)$package->currency,$reference,$callback,$d['email'] ?? null,$d['channel'] ?? null);
                $providerRef=(string)($response['reference'] ?? '');
            } else {
                $notify=rtrim((string)env('SITE_URL',config('app.url')),'/').'/detect.php?provider=snapcashpay&scope='.rawurlencode($r->slug);
                $response=SnapCashPayClient::forCredentials($credentials)->collect(SnapCashPayClient::collectPayload($price,(string)$package->currency,$phone,$d['channel'] ?? 'mpesa',$reference,$notify,(string)$package->name),$idem);
                $providerRef=(string)($response['reference'] ?? $response['transaction_ref'] ?? $response['collection_reference'] ?? $response['id'] ?? '');
            }
            if($providerRef!=='') DB::table('billing_payments')->where('id',$record['id'])->whereNull('provider_reference')->update(['provider_reference'=>$providerRef,'updated_at'=>now()]);
            DB::table('billing_payments')->where('id',$record['id'])->where('status','pending')->update(['status'=>'processing','updated_at'=>now()]);
            return response()->json(['reference'=>$reference,'status'=>'processing','session_token'=>$sessionToken,'expires_in'=>$promptSeconds,'message'=>'Payment requested. Approve the mobile-money prompt on your phone - access activates only after the provider confirms it.'],202);
        } catch(\Throwable $e) {
            // A refusal means no prompt was ever sent, so the customer must not be told to wait for one.
            // A timeout or a 5xx answer is ambiguous: the payment stays open for the callback instead.
            report($e);
            // Only the SnapCashPay client can say whether a failure is final; other providers keep the open-for-callback answer.
            $failure=$d['method']==='snapcashpay' ? SnapCashPayClient::explainFailure($e) : ['definitive'=>false,'reason'=>''];
            $providerName=$d['method']==='snapcashpay' ? 'SnapCashPay' : ($d['method']==='mpesa_daraja' ? 'M-Pesa' : ($isAggregator ? \App\Services\Payments\AggregatorProfile::name($d['method']) : 'the payment provider'));
            if($failure['definitive']) {
                $meta=json_decode((string)DB::table('billing_payments')->where('id',$record['id'])->value('provider_metadata'),true) ?: [];
                $meta['provider_error']=mb_substr($failure['reason'],0,500);
                $failedUpdate=['status'=>'failed','provider_metadata'=>json_encode($meta),'updated_at'=>now()];
                if($e instanceof \App\Services\Payments\SnapCashPayRefused && $e->reference!=='') { $failedUpdate['provider_reference']=$e->reference; }
                DB::table('billing_payments')->where('id',$record['id'])->whereIn('status',['pending','processing'])->update($failedUpdate);
                // Refused credentials are the network's problem, not the customer's: the detail stays in the payment record and the log.
                $refused=$e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(),[401,403],true);
                $message=$refused
                    ? 'This payment method is not accepting payments right now: the provider refused this network\'s '.$providerName.' credentials. Nothing has been charged - choose another payment method or try again later.'
                    : 'No payment prompt was sent and nothing has been charged. '.$failure['reason'].' Try again or choose another payment method.';
                return response()->json(['reference'=>$reference,'status'=>'failed','message'=>$message],502);
            }
            DB::table('billing_payments')->where('id',$record['id'])->where('status','pending')->update(['status'=>'processing','updated_at'=>now()]);
            return response()->json(['reference'=>$reference,'status'=>'processing','session_token'=>$sessionToken,'expires_in'=>$promptSeconds,'message'=>'We could not confirm the request with '.$providerName.', so a prompt may not have been sent. Nothing is active yet - check reference '.$reference.' before retrying, or choose another payment method.'],202);
        }
    }
    private function duplicate(object $payment)
    {
        $meta=json_decode($payment->provider_metadata ?: '{}',true) ?: []; $token=null;
        try { if(!empty($meta['session_token_encrypted'])) $token=Crypt::decryptString($meta['session_token_encrypted']); } catch(\Throwable) {}
        return response()->json(['reference'=>$payment->reference,'status'=>$payment->status,'session_token'=>$token,'duplicate'=>true],200);
    }
}
