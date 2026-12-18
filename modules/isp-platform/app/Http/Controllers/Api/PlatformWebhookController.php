<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\PlatformPaymentGateways;
use Illuminate\Http\Request;

/** Signed payment callbacks from the platform's gateways (Paystack, PayPal, SnapCashPay) for reseller package invoices. */
final class PlatformWebhookController extends Controller
{
    public function handle(Request $request, string $provider, PlatformPaymentGateways $gateways)
    {
        $result = $gateways->webhook($request, $provider);
        if (in_array($result['status'], ['invalid_signature', 'webhook_id_missing'], true)) {
            return response()->json(['received' => false, 'status' => $result['status']], 401);
        }
        return response()->json(['received' => true, 'status' => $result['status']], 200);
    }
}
