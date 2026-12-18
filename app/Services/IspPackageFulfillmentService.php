<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Transaction;
use App\Services\Remitova\RemitovaIspClient;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Relay a confirmed main-site customer bundle payment to the ISP app's own database. */
final class IspPackageFulfillmentService
{
    public function __construct(private readonly RemitovaIspClient $isp) {}

    public function fulfill(Transaction $transaction): void
    {
        abort_unless($transaction->purpose === 'isp_package' && $transaction->user_id, 422,
            'This payment is not an ISP customer bundle purchase.');

        $payload = DB::transaction(function () use ($transaction): array {
            $locked = Transaction::withoutGlobalScopes()->whereKey((int) $transaction->id)->lockForUpdate()->first();
            abort_unless($locked && $locked->purpose === 'isp_package' && $locked->user_id
                && $locked->status === 'success', 409,
                'Only a currently confirmed ISP bundle payment can create access.');
            $meta = (array) ($locked->metadata_json ?? []);
            $required = ['isp_reseller_id', 'isp_client_id', 'isp_package_id', 'isp_package_validity_minutes', 'isp_session_token_encrypted'];
            foreach ($required as $field) {
                abort_unless(isset($meta[$field]), 409, 'The confirmed ISP purchase is missing required fulfillment data.');
            }
            try {
                $sessionToken = Crypt::decryptString((string) $meta['isp_session_token_encrypted']);
            } catch (Throwable $exception) {
                report($exception);
                throw new RuntimeException('The ISP access credential could not be recovered for fulfillment.');
            }

            return [
                'main_transaction_id' => (int) $locked->id,
                'main_user_id' => (int) $locked->user_id,
                'reseller_id' => (int) $meta['isp_reseller_id'],
                'client_id' => (int) $meta['isp_client_id'],
                'package_id' => (int) $meta['isp_package_id'],
                'package_name' => (string) ($meta['isp_package_name'] ?? 'Internet access'),
                'validity_minutes' => (int) $meta['isp_package_validity_minutes'],
                'amount_minor' => (int) round((float) $locked->amount * 100),
                'currency' => strtoupper((string) $locked->currency),
                'gateway' => (string) $locked->gateway,
                'gateway_reference' => (string) ($locked->gateway_reference ?: $locked->reference),
                'paid_at' => $locked->paid_at?->toIso8601String(),
                'session_token' => $sessionToken,
            ];
        });

        $response = $this->isp->fulfillCustomerBundle(
            $payload,
            'remitova-isp-tx-'.$payload['main_transaction_id']
        );
        if (! is_array($response['data'] ?? null)
            || (int) ($response['data']['main_transaction_id'] ?? 0) !== $payload['main_transaction_id']
            || ! (bool) ($response['data']['active'] ?? false)) {
            throw new RuntimeException('The ISP service did not confirm active bundle fulfillment.');
        }
    }
}
