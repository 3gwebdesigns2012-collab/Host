<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\SnapCashPayClient;
use App\Services\Payments\SnapCashPayRefused;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CheckoutController extends Controller
{
    private function duplicateResponse(object $payment)
    {
        $meta=json_decode($payment->provider_metadata ?: '{}',true) ?: [];
        $token=null; try { if(!empty($meta['session_token_encrypted'])) $token=Crypt::decryptString($meta['session_token_encrypted']); } catch (\Throwable) {}
        return response()->json(['payment_reference'=>$payment->reference,'status'=>$payment->status,'session_token'=>$token,'duplicate'=>true],200);
    }

    public function status(Request $request, string $reference)
    {
        $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
        $payment=DB::table('billing_payments')->where('reseller_id',$tenant)->where('reference',$reference)->first();
        abort_unless($payment,404);
        return response()->json(['reference'=>$payment->reference,'provider'=>$payment->provider,'status'=>$payment->status,'amount_minor'=>$payment->amount_minor,'currency'=>$payment->currency,'created_at'=>$payment->created_at,'updated_at'=>$payment->updated_at]);
    }

    public function start(Request $request, int $clientId)
    {
        $user=$request->user();
        $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
        $membershipRole=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role');
        abort_unless(ResellerRolePolicy::canOperate((string)$user->role,$membershipRole),403,'Your reseller membership does not permit starting payments.');
        $request->merge(['idempotency_key'=>$request->header('Idempotency-Key') ?? $request->input('idempotency_key')]);
        $data=$request->validate(['package_id'=>'required|integer','method'=>'required|in:snapcashpay','channel'=>'required|in:mpesa,airtel','phone'=>'nullable|string|min:7|max:32','idempotency_key'=>'required|string|min:8|max:120']);
        $client=DB::table('isp_clients')->where('id',$clientId)->where('reseller_id',$tenant)->first(); abort_unless($client,404);
        $resellerSlug=DB::table('resellers')->where('id',$tenant)->value('slug'); abort_unless($resellerSlug,404);
        $package=DB::table('internet_packages')->where('id',$data['package_id'])->where('reseller_id',$tenant)->where('enabled',true)->first(); abort_unless($package,404);
        $catalog=DB::table('payment_method_catalog')->where('code',$data['method'])->where('globally_enabled',true)->first(); abort_unless($catalog,422,'Payment method is unavailable');
        $activation=DB::table('reseller_payment_methods')->where('reseller_id',$tenant)->where('payment_method_catalog_id',$catalog->id)->where('enabled',true)->first(); abort_unless($activation,422,'This reseller has not activated that payment method');
        abort_if(!$activation->credentials_encrypted,422,'Payment credentials are incomplete');
        $credentials=json_decode(Crypt::decryptString($activation->credentials_encrypted),true) ?: [];
        $apiKey=(string)($credentials['api_key'] ?? ''); abort_if($apiKey==='' || empty($credentials['webhook_secret']),422,'SnapCashPay API key and webhook secret are required');
        $problem=SnapCashPayClient::credentialProblem($credentials); abort_if($problem,422,$problem);
        abort_unless(SnapCashPayClient::networkFor((string)$data['channel'])!==null,422,'Telkom Money is not available through SnapCashPay. Choose M-Pesa or Airtel Money.');
        abort_unless(SnapCashPayClient::isWholeShillings((int)$package->price_minor),422,'Mobile money prompts are for whole shillings; this package price has cents.');
        $idempotency=hash('sha256',$tenant.':'.$clientId.':'.$data['idempotency_key']);
        $existing=DB::table('billing_payments')->where('idempotency_key',$idempotency)->first();
        if($existing) return $this->duplicateResponse($existing);
        $reference='NB-'.Str::upper(Str::random(20)); $sessionToken=Str::random(64);
        try {
            $paymentId=DB::transaction(function() use($tenant,$clientId,$package,$reference,$idempotency,$data,$sessionToken,$client) {
                $id=DB::table('billing_payments')->insertGetId(['reseller_id'=>$tenant,'isp_client_id'=>$clientId,'internet_package_id'=>$package->id,'provider'=>'snapcashpay','reference'=>$reference,'idempotency_key'=>$idempotency,'amount_minor'=>$package->price_minor,'currency'=>$package->currency,'status'=>'pending','provider_metadata'=>json_encode(['channel'=>$data['channel'],'session_token_encrypted'=>Crypt::encryptString($sessionToken)]),'created_at'=>now(),'updated_at'=>now()]);
                DB::table('client_sessions')->insert(['reseller_id'=>$tenant,'isp_client_id'=>$clientId,'billing_payment_id'=>$id,'session_token_hash'=>hash('sha256',$sessionToken),'mac_address'=>$client->mac_address,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
                return $id;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $duplicate=DB::table('billing_payments')->where('idempotency_key',$idempotency)->first();
            if($duplicate) return $this->duplicateResponse($duplicate);
            throw $e;
        }
        try {
            $notify=rtrim((string)env('SITE_URL',config('app.url')),'/').'/detect.php?provider=snapcashpay&scope='.rawurlencode($resellerSlug);
            $payload=SnapCashPayClient::collectPayload((int)$package->price_minor,(string)$package->currency,$data['phone'] ?: $client->phone,(string)$data['channel'],$reference,$notify,(string)$package->name);
            $response=SnapCashPayClient::forCredentials($credentials)->collect($payload,$idempotency);
            $providerRef=(string)($response['reference'] ?? $response['transaction_ref'] ?? $response['collection_reference'] ?? $response['id'] ?? '');
            if($providerRef!=='') DB::table('billing_payments')->where('id',$paymentId)->whereNull('provider_reference')->update(['provider_reference'=>$providerRef,'updated_at'=>now()]);
            DB::table('billing_payments')->where('id',$paymentId)->whereIn('status',['pending'])->update(['status'=>'processing','updated_at'=>now()]);
            return response()->json(['payment_reference'=>$reference,'status'=>'processing','session_token'=>$sessionToken,'message'=>'Payment prompt requested. The customer approves it on their phone; access is enabled only after a verified success callback.'],202);
        } catch (\Throwable $e) {
            // A refusal means no prompt was ever sent: say so instead of reporting a pending payment.
            $failure=SnapCashPayClient::explainFailure($e); report($e);
            if($failure['definitive']) {
                $meta=json_decode((string)DB::table('billing_payments')->where('id',$paymentId)->value('provider_metadata'),true) ?: [];
                $meta['provider_error']=mb_substr($failure['reason'],0,500);
                $failedUpdate=['status'=>'failed','provider_metadata'=>json_encode($meta),'updated_at'=>now()];
                if($e instanceof SnapCashPayRefused && $e->reference!=='') { $failedUpdate['provider_reference']=$e->reference; }
                DB::table('billing_payments')->where('id',$paymentId)->whereIn('status',['pending','processing'])->update($failedUpdate);
                return response()->json(['payment_reference'=>$reference,'status'=>'failed','message'=>'No payment prompt was sent and nothing has been charged. '.$failure['reason']],502);
            }
            DB::table('billing_payments')->where('id',$paymentId)->whereIn('status',['pending'])->update(['status'=>'processing','updated_at'=>now()]);
            return response()->json(['payment_reference'=>$reference,'status'=>'processing','session_token'=>$sessionToken,'message'=>'We could not confirm the request with SnapCashPay, so a prompt may not have been sent. Do not retry with a new idempotency key; check this payment reference.'],202);
        }
    }
}
