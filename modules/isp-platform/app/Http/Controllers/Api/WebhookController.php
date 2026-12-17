<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\SnapCashWebhook;
use App\Jobs\ProcessSnapCashWebhookJob;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class WebhookController extends Controller
{
    public function snapcashpay(Request $request, SnapCashWebhook $handler)
    {
        $gate=\App\Services\Platform\FeatureService::gatewayCallbackGate($request->ip(),'snapcashpay'); abort_unless($gate['allowed'],403,'Callback IP is not allow-listed.');
        $body = $request->getContent();
        $headers = array_change_key_case($request->headers->all(), CASE_LOWER);
        $normalized = [];
        foreach ($headers as $key => $value) $normalized[$key] = is_array($value) ? (string)($value[0] ?? '') : (string)$value;
        $scope=(string)$request->query('scope');
        abort_if($scope==='' || $scope==='main',501,'Only reseller-scoped SnapCashPay webhooks are implemented');
        $secret=(string)config('services.snapcashpay.webhook_secret');
        if($scope!=='' && $scope!=='main') {
            $reseller=DB::table('resellers')->where('slug',$scope)->first();
            $catalog=DB::table('payment_method_catalog')->where('code','snapcashpay')->first();
            $activation=$reseller && $catalog ? DB::table('reseller_payment_methods')->where('reseller_id',$reseller->id)->where('payment_method_catalog_id',$catalog->id)->first() : null;
            if($activation && $activation->credentials_encrypted) { try { $credentials=json_decode(Crypt::decryptString($activation->credentials_encrypted),true) ?: []; $secret=(string)($credentials['webhook_secret'] ?? ''); } catch (\Throwable) { $secret=''; } }
            else $secret='';
        }
        $valid = $handler->verify($body, $normalized, $secret);
        $payload = json_decode($body, true);
        $eventId = trim((string)($normalized['x-snap-event-id'] ?? ''));
        if ($eventId === '' && is_array($payload)) $eventId = (string)($payload['event_id'] ?? $payload['id'] ?? '');
        if ($eventId === '') $eventId = hash('sha256', $body);
        if (!$handler->accept('snapcashpay', (string)$request->query('scope'), $body, $normalized, $eventId, $valid)) return response()->json(['error'=>'invalid signature'], 401);
        dispatch(new ProcessSnapCashWebhookJob($eventId,$scope));
        return response()->json(['received'=>true], 202);
    }

    /** Callbacks from the config-described aggregators (7.13): authenticated per profile, normalised, then the shared payment state machine. */
    public function aggregator(Request $request, string $provider, \App\Services\Payments\AggregatorWebhook $webhook)
    {
        abort_unless(preg_match('/^[a-z0-9_]{1,40}$/', $provider), 404);
        abort_unless(\App\Services\Payments\AggregatorProfile::exists($provider), 404, 'Unknown payment provider.');
        $gate=\App\Services\Platform\FeatureService::gatewayCallbackGate($request->ip(),$provider); abort_unless($gate['allowed'],403,'Callback IP is not allow-listed.');
        $scope=(string)$request->query('scope','');
        abort_if($scope==='' || $scope==='main', 501, 'Only reseller-scoped aggregator callbacks are implemented');
        $reseller=DB::table('resellers')->where('slug',$scope)->first(['id']);
        $catalog=DB::table('payment_method_catalog')->where('code',$provider)->first(['id']);
        $activation=$reseller && $catalog ? DB::table('reseller_payment_methods')->where('reseller_id',$reseller->id)->where('payment_method_catalog_id',$catalog->id)->first() : null;
        abort_unless($activation && $activation->credentials_encrypted, 401, 'Reseller has not configured this payment method');
        $body=$request->getContent();
        $headers=[]; foreach ($request->headers->all() as $key=>$value) { $headers[strtolower($key)]=is_array($value)?(string)($value[0] ?? ''):(string)$value; }
        try { $event=$webhook->handle($provider,$scope,$body,$headers,$request->query(),$activation); }
        catch (\RuntimeException $e) { return response()->json(['error'=>$e->getMessage()], $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 400); }
        if ($webhook->accept($event,$body,$headers)) { $webhook->apply($event); }
        return response()->json(['received'=>true], 202);
    }

    public function unsupported(string $provider)
    {
        abort_unless(preg_match('/^[a-z0-9_-]{1,40}$/i', $provider), 404);
        return response()->json(['error'=>'Provider webhook is not configured'], 501);
    }
}
