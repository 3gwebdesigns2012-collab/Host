<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Transaction;
use App\Services\IspResellerProvisioningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Retry remote ISP fulfillment without ever changing the confirmed payment state. */
final class FulfillIspResellerPlan implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;
    public int $timeout = 30;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $transactionId) {}

    public function uniqueId(): string
    {
        return 'remitova-isp-reseller-plan-'.$this->transactionId;
    }

    public function backoff(): array
    {
        return [30, 120, 300, 900, 1800, 3600];
    }

    public function handle(IspResellerProvisioningService $fulfillment): void
    {
        $transaction = Transaction::withoutGlobalScopes()->whereKey($this->transactionId)->first();
        if (! $transaction || $transaction->purpose !== 'isp_reseller_plan' || $transaction->status !== 'success') {
            return;
        }
        $metadata = (array) ($transaction->metadata_json ?? []);
        if (! empty($metadata['fulfilled_at'])) {
            return;
        }

        $fulfillment->fulfill($transaction);
        DB::transaction(function (): void {
            $locked = Transaction::withoutGlobalScopes()->whereKey($this->transactionId)->lockForUpdate()->first();
            if (! $locked || $locked->purpose !== 'isp_reseller_plan' || $locked->status !== 'success') {
                return;
            }
            $metadata = (array) ($locked->metadata_json ?? []);
            $metadata['fulfilled_at'] = now()->toIso8601String();
            $locked->forceFill(['metadata_json' => $metadata])->save();
        });
    }

    public function failed(Throwable $exception): void
    {
        report($exception);
    }
}
