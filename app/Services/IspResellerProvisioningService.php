<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Transaction;
use App\Services\Remitova\RemitovaIspClient;
use Illuminate\Support\Facades\DB;

/** Relay a locked, confirmed main-site payment to the independently deployed ISP service. */
final class IspResellerProvisioningService
{
    public function __construct(private readonly RemitovaIspClient $isp) {}

    public function fulfill(Transaction $transaction): void
    {
        abort_unless($transaction->purpose === 'isp_reseller_plan' && $transaction->user_id, 422,
            'This payment is not an ISP reseller subscription order.');

        $payload = DB::transaction(function () use ($transaction): array {
            $locked = Transaction::withoutGlobalScopes()->whereKey((int) $transaction->id)->lockForUpdate()->first();
            abort_unless($locked && $locked->purpose === 'isp_reseller_plan'
                && $locked->user_id && $locked->status === 'success', 409,
                'Only a currently confirmed ISP reseller-plan payment can be fulfilled.');
            $meta = (array) ($locked->metadata_json ?? []);
            $planCode = trim((string) ($meta['isp_reseller_plan_code'] ?? ''));
            abort_unless($planCode !== '', 409, 'The ISP subscription payment is missing its plan code.');

            $user = DB::table('users')->where('id', (int) $locked->user_id)->first();
            abort_unless($user && ! empty($user->email_verified_at), 403,
                'Verify the Remitova account email before activating an ISP reseller workspace.');

            return [
                'main_transaction_id' => (int) $locked->id,
                'main_user_id' => (int) $user->id,
                'name' => trim((string) $user->name),
                'email' => strtolower(trim((string) $user->email)),
                'email_verified_at' => (string) $user->email_verified_at,
                'phone' => $user->phone ? (string) $user->phone : null,
                'plan_code' => $planCode,
                'amount_minor' => (int) round((float) $locked->amount * 100),
                'currency' => strtoupper((string) $locked->currency),
                'gateway' => (string) $locked->gateway,
                'gateway_reference' => (string) ($locked->gateway_reference ?: $locked->reference),
                'paid_at' => $locked->paid_at?->toIso8601String(),
            ];
        });

        $response = $this->isp->fulfillResellerPlan(
            $payload,
            'remitova-isp-tx-'.$payload['main_transaction_id']
        );
        if (! is_array($response['data'] ?? null)
            || (int) ($response['data']['main_transaction_id'] ?? 0) !== $payload['main_transaction_id']) {
            throw new \RuntimeException('The ISP service returned an invalid fulfillment confirmation.');
        }
    }
}
