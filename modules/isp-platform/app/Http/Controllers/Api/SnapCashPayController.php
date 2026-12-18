<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\SnapCashPayClient;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class SnapCashPayController extends Controller
{
    private function client(Request $request): array
    {
        $tenant=app(ResellerTenantResolver::class)->resolve($request);
        $user=$request->user(); $membershipRole=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role');
        abort_unless(ResellerRolePolicy::canManage((string)$user->role,$membershipRole),403,'Only reseller managers can access payment-wallet operations.');
        $catalog=DB::table('payment_method_catalog')->where('code','snapcashpay')->where('globally_enabled',true)->first(); abort_unless($catalog,422,'SnapCashPay is globally disabled');
        $activation=DB::table('reseller_payment_methods')->where('reseller_id',$tenant)->where('payment_method_catalog_id',$catalog->id)->where('enabled',true)->first(); abort_unless($activation && $activation->credentials_encrypted,422,'SnapCashPay is not configured for this reseller');
        $credentials=json_decode(Crypt::decryptString($activation->credentials_encrypted),true) ?: [];
        abort_if(empty($credentials['api_key']),422,'SnapCashPay API key is missing');
        $problem=SnapCashPayClient::credentialProblem($credentials); abort_if($problem,422,$problem);
        return [SnapCashPayClient::forCredentials($credentials),(int)$tenant,$credentials];
    }
    /** One provider call with the provider's own words on failure, instead of a bare "Server Error". */
    private function call(Request $request, \Closure $call)
    {
        [$client, $tenant, $credentials] = $this->client($request);
        try { return response()->json($call($client)); }
        catch (\Throwable $e) {
            $failure = SnapCashPayClient::explainFailure($e); report($e);
            return response()->json(['error' => 'snapcashpay_unavailable', 'message' => $failure['reason'], 'environment' => SnapCashPayClient::environment($credentials), 'host' => SnapCashPayClient::baseUrl($credentials)], $failure['definitive'] ? 502 : 503);
        }
    }

    /** GET /balance — the business balance plus one row per wallet (KES, UGX). */
    public function balance(Request $request)
    {
        return $this->call($request, static fn (SnapCashPayClient $client) => $client->balance());
    }
    public function rates(Request $request)
    {
        $d=$request->validate(['from'=>'required|in:KES,UGX','to'=>'required|in:KES,UGX','amount'=>'required|numeric|min:0.01']);
        return $this->call($request, static fn (SnapCashPayClient $client) => $client->rates($d));
    }
    public function lookup(Request $request)
    {
        $d=$request->validate(['account'=>'required|string|max:80','country'=>'sometimes|in:KE,UG']);
        return $this->call($request, static fn (SnapCashPayClient $client) => $client->lookup($d));
    }
    public function transactions(Request $request)
    {
        $d=$request->validate(['from'=>'nullable|date','to'=>'nullable|date|after_or_equal:from','page'=>'nullable|integer|min:1','limit'=>'nullable|integer|min:1|max:100']);
        return $this->call($request, static fn (SnapCashPayClient $client) => $client->transactions($d));
    }
}
