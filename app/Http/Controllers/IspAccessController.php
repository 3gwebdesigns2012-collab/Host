<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Remitova\RemitovaIspClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

final class IspAccessController extends Controller
{
    public function __construct(private readonly RemitovaIspClient $isp) {}

    /** Issue a customer's short-lived ISP session credential only for their own active paid package. */
    public function sessionToken(Request $request, string $reference): JsonResponse
    {
        $transaction = Transaction::query()
            ->where('reference', $reference)
            ->where('purpose', 'isp_package')
            ->where('status', 'success')
            ->firstOrFail();

        abort_unless((int) $transaction->user_id === (int) $request->user()->id, 404);
        $metadata = (array) ($transaction->metadata_json ?? []);
        $resellerId = (int) ($metadata['isp_reseller_id'] ?? 0);
        $clientId = (int) ($metadata['isp_client_id'] ?? 0);
        abort_unless($resellerId > 0 && $clientId > 0, 409,
            'The ISP access mapping is not available for this purchase.');

        $input = [
            'main_transaction_id' => (int) $transaction->id,
            'reseller_id' => $resellerId,
            'client_id' => $clientId,
        ];
        try {
            $status = $this->isp->customerBundleAccess($input);
            if (! (bool) data_get($status, 'data.active')) {
                // Retry idempotent fulfillment in case payment confirmation succeeded while the ISP API was offline.
                app(PaymentGatewayManager::class)->fulfillPaidTransaction($transaction);
                $status = $this->isp->customerBundleAccess($input);
            }
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'ISP access is temporarily unavailable. Your confirmed payment is unchanged; retry shortly.');
        }
        abort_unless((bool) data_get($status, 'data.active'), 409,
            'Payment is confirmed, but ISP access activation is still processing. Refresh and try again.');

        $encryptedToken = (string) ($metadata['isp_session_token_encrypted'] ?? '');
        abort_unless($encryptedToken !== '', 410, 'A device-access credential is not available for this purchase.');
        try {
            $token = Crypt::decryptString($encryptedToken);
        } catch (Throwable) {
            abort(410, 'The device-access credential has expired or is no longer available.');
        }

        return response()->json(['session_token' => $token])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
