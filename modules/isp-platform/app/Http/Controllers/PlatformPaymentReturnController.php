<?php
namespace App\Http\Controllers;

use App\Services\Billing\PlatformPaymentGateways;
use Illuminate\Http\Request;

/** The browser comes back from a hosted checkout (Paystack / PayPal): confirm with the provider, then back to the console. */
final class PlatformPaymentReturnController extends Controller
{
    public function show(Request $request, string $provider, PlatformPaymentGateways $gateways)
    {
        $reference = (string)($request->query('reference') ?? $request->query('trxref') ?? $request->query('token') ?? '');
        $status = $reference === '' ? 'unknown' : $gateways->verifyReturn($provider, $reference);
        $invoice = \Illuminate\Support\Facades\DB::table('platform_invoices')->where('gateway_reference', $reference)->orWhere('reference', $reference)->orderByDesc('id')->first();
        $query = array_filter(['platform_payment' => $status, 'invoice' => $invoice->reference ?? null, 'provider' => $provider]);
        return redirect()->to('/reseller/billing?'.http_build_query($query));
    }
}
