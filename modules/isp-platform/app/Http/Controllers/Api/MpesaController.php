<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Routeros\RouterProvisioner;
use App\Services\Payments\MpesaDarajaService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MpesaController extends Controller
{
    private function tenant(Request $r): int { return app(ResellerTenantResolver::class)->resolve($r); }
    public function stk(Request $request, int $clientId, MpesaDarajaService $daraja)
    {
        $tenant=$this->tenant($request); $membershipRole=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$request->user()->id)->value('role');
        abort_unless(ResellerRolePolicy::canOperate((string)$request->user()->role,$membershipRole),403,'Your reseller membership does not permit starting payments.');
        $request->merge(['idempotency_key'=>$request->header('Idempotency-Key') ?? $request->input('idempotency_key')]);
        $d=$request->validate(['package_id'=>'required|integer','phone'=>'required|string|min:7|max:32','idempotency_key'=>'required|string|min:8|max:120']);
        $d['phone']=preg_replace('/\\D+/','',$d['phone']); if(str_starts_with($d['phone'],'0')) $d['phone']='254'.substr($d['phone'],1); elseif(str_starts_with($d['phone'],'+')) $d['phone']=substr($d['phone'],1);
        $client=DB::table('isp_clients')->where('id',$clientId)->where('reseller_id',$tenant)->first(); abort_unless($client,404);
        $package=DB::table('internet_packages')->where('id',$d['package_id'])->where('reseller_id',$tenant)->where('enabled',true)->first(); abort_unless($package,404);
        abort_if($package->currency!=='KES' || $package->price_minor%100!==0,422,'M-Pesa STK requires a whole-KES price');
        $catalog=DB::table('payment_method_catalog')->where('code','mpesa_daraja')->where('globally_enabled',true)->first(); abort_unless($catalog,422,'M-Pesa is currently disabled');
        $activation=DB::table('reseller_payment_methods')->where('reseller_id',$tenant)->where('payment_method_catalog_id',$catalog->id)->where('enabled',true)->first(); abort_unless($activation && $activation->credentials_encrypted,422,'Reseller M-Pesa credentials are not configured');
        $credentials=json_decode(Crypt::decryptString($activation->credentials_encrypted),true) ?: [];
        abort_if(empty($credentials['consumer_key']) || empty($credentials['consumer_secret']) || empty($credentials['short_code']) || empty($credentials['passkey']),422,'M-Pesa Daraja credentials are incomplete');
        $idem=hash('sha256',$tenant.':'.$clientId.':'.$d['idempotency_key']);
        $prior=DB::table('billing_payments')->where('idempotency_key',$idem)->first();
        if($prior) { $meta=json_decode($prior->provider_metadata ?: '{}',true) ?: []; $token=null; try {if(!empty($meta['session_token_encrypted']))$token=Crypt::decryptString($meta['session_token_encrypted']);}catch(\Throwable){} return response()->json(['reference'=>$prior->reference,'status'=>$prior->status,'session_token'=>$token,'duplicate'=>true],200); }
        $reference='MP-'.Str::upper(Str::random(18)); $sessionToken=Str::random(64); $callbackToken=Str::random(64);
        try {
            $paymentId=DB::transaction(function() use($tenant,$clientId,$package,$idem,$reference,$sessionToken,$callbackToken,$d,$client) {
                $id=DB::table('billing_payments')->insertGetId(['reseller_id'=>$tenant,'isp_client_id'=>$clientId,'internet_package_id'=>$package->id,'provider'=>'mpesa','reference'=>$reference,'idempotency_key'=>$idem,'amount_minor'=>$package->price_minor,'currency'=>'KES','status'=>'pending','provider_metadata'=>json_encode(['phone'=>$d['phone'],'callback_token_hash'=>hash('sha256',$callbackToken),'session_token_encrypted'=>Crypt::encryptString($sessionToken)]),'created_at'=>now(),'updated_at'=>now()]);
                DB::table('client_sessions')->insert(['reseller_id'=>$tenant,'isp_client_id'=>$clientId,'billing_payment_id'=>$id,'session_token_hash'=>hash('sha256',$sessionToken),'mac_address'=>$client->mac_address,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]); return $id;
            });
        } catch(\Illuminate\Database\QueryException $e) { $prior=DB::table('billing_payments')->where('idempotency_key',$idem)->first(); if($prior)return response()->json(['reference'=>$prior->reference,'status'=>$prior->status,'duplicate'=>true],200); throw $e; }
        $callback=rtrim((string)env('SITE_URL',config('app.url')),'/').'/api/mpesa/callback?reference='.rawurlencode($reference).'&token='.rawurlencode($callbackToken);
        try {
            $result=$daraja->stkPush($credentials,$d['phone'],(int)($package->price_minor/100),$reference,$callback);
            $checkout=(string)($result['CheckoutRequestID'] ?? '');
            if(($result['ResponseCode'] ?? null)!=='0' || $checkout==='') throw new \RuntimeException('M-Pesa did not accept the STK request');
            DB::table('billing_payments')->where('id',$paymentId)->where('status','pending')->update(['provider_reference'=>$checkout,'status'=>'processing','updated_at'=>now()]);
            return response()->json(['reference'=>$reference,'status'=>'processing','session_token'=>$sessionToken,'checkout_request_id'=>$checkout,'message'=>'STK push requested; access starts only after callback amount and phone validation.'],202);
        } catch(\Throwable $e) {
            DB::table('billing_payments')->where('id',$paymentId)->where('status','pending')->update(['status'=>'processing','updated_at'=>now()]);
            report($e); return response()->json(['reference'=>$reference,'status'=>'processing','session_token'=>$sessionToken,'message'=>'Payment result is unknown; do not retry with a new idempotency key until this reference is checked.'],202);
        }
    }

    public function callback(Request $request)
    {
        $reference=(string)$request->query('reference',''); $token=(string)$request->query('token','');
        $payment=DB::table('billing_payments')->where('provider','mpesa')->where('reference',$reference)->first();
        if(!$payment || $token==='' ) return response()->json(['ResultCode'=>1,'ResultDesc'=>'Rejected'],401);
        $meta=json_decode($payment->provider_metadata ?: '{}',true) ?: [];
        if(empty($meta['callback_token_hash']) || !hash_equals($meta['callback_token_hash'],hash('sha256',$token))) return response()->json(['ResultCode'=>1,'ResultDesc'=>'Rejected'],401);
        $callback=$request->input('Body.stkCallback',[]); $checkout=(string)($callback['CheckoutRequestID'] ?? '');
        if(!$checkout || ($payment->provider_reference && !hash_equals((string)$payment->provider_reference,$checkout))) return response()->json(['ResultCode'=>1,'ResultDesc'=>'Reference mismatch'],422);
        $eventKey=hash('sha256',$reference.':'.$checkout.':'.(string)($callback['ResultCode'] ?? 'unknown'));
        try { DB::table('webhook_inbox')->insert(['provider'=>'mpesa','event_key'=>$eventKey,'scope'=>(string)$payment->reseller_id,'billing_payment_id'=>(int)$payment->id,'raw_body'=>$request->getContent(),'headers'=>json_encode(['content-type'=>$request->header('Content-Type')]),'signature_valid'=>true,'processing_status'=>'received','created_at'=>now(),'updated_at'=>now()]); } catch(\Illuminate\Database\QueryException) { return response()->json(['ResultCode'=>0,'ResultDesc'=>'Duplicate callback accepted']); }
        $success=(int)($callback['ResultCode'] ?? -1)===0;
        if($success) {
            $items=$callback['CallbackMetadata']['Item'] ?? []; $values=[]; foreach($items as $item) if(isset($item['Name'])) $values[$item['Name']]=$item['Value'] ?? null;
            $expectedAmount=(int)($payment->amount_minor/100); $actualAmount=(int)($values['Amount'] ?? -1);
            $phone=preg_replace('/\D+/','',(string)($meta['phone'] ?? '')); $actualPhone=preg_replace('/\D+/','',(string)($values['PhoneNumber'] ?? ''));
            if($actualAmount!==$expectedAmount || !$actualPhone || !hash_equals($phone,$actualPhone) || empty($values['MpesaReceiptNumber'])) { DB::table('webhook_inbox')->where('event_key',$eventKey)->update(['processing_status'=>'rejected','processed_at'=>now(),'updated_at'=>now()]); return response()->json(['ResultCode'=>1,'ResultDesc'=>'Payment data mismatch'],422); }
        }
        DB::transaction(function() use($payment,$success,$eventKey,$callback) {
            $locked=DB::table('billing_payments')->where('id',$payment->id)->lockForUpdate()->first();
            if(!in_array($locked->status,['pending','processing','expired'],true)) return;
            $status=$success?'succeeded':'failed';
            DB::table('billing_payments')->where('id',$locked->id)->update(['provider_reference'=>$locked->provider_reference ?: (string)($callback['CheckoutRequestID'] ?? ''),'status'=>$status,'updated_at'=>now()]);
            if($success) {
                DB::table('isp_clients')->where('id',$locked->isp_client_id)->where('reseller_id',$locked->reseller_id)->update(['status'=>'active','updated_at'=>now()]);
                $minutes=(int)DB::table('internet_packages')->where('id',$locked->internet_package_id)->where('reseller_id',$locked->reseller_id)->value('validity_minutes');
                DB::table('client_sessions')->where('billing_payment_id',$locked->id)->where('reseller_id',$locked->reseller_id)->update(['status'=>'active','paid_until'=>now()->addMinutes($minutes),'updated_at'=>now()]);
            } else DB::table('client_sessions')->where('billing_payment_id',$locked->id)->where('reseller_id',$locked->reseller_id)->update(['status'=>'revoked','paid_until'=>now(),'ended_reason'=>'payment_failed','updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$locked->reseller_id,'event'=>'mpesa.callback_'.$status,'subject_type'=>'billing_payment','subject_id'=>(string)$locked->id,'metadata'=>json_encode(['event_key'=>$eventKey]),'created_at'=>now()]);
        });
        // Push the paid session to the router now (user add on success, remove on failure); the five-minute router:sync pass is the safety net.
        app(RouterProvisioner::class)->syncSessions(DB::table('client_sessions')->where('billing_payment_id',$payment->id)->where('reseller_id',$payment->reseller_id)->pluck('id'));
        DB::table('webhook_inbox')->where('provider','mpesa')->where('event_key',$eventKey)->update(['processing_status'=>'processed','processed_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ResultCode'=>0,'ResultDesc'=>'Accepted']);
    }
}
