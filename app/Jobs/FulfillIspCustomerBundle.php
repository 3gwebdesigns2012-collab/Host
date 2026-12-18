<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Transaction;
use App\Services\IspPackageFulfillmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Retry a confirmed hotspot purchase against the ISP service boundary. */
final class FulfillIspCustomerBundle implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;
    public int $timeout = 30;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $transactionId) {}

    public function uniqueId(): string
    {
        return 'remitova-isp-customer-bundle-'.$this->transactionId;
    }

    public function backoff(): array
    {
        return [30, 120, 300, 900, 1800, 3600];
    }

    public function handle(IspPackageFulfillmentService $fulfillment): void
    {
        $transaction = Transaction::withoutGlobalScopes()->whereKey($this->transactionId)->first();
        if (! $transaction || $transaction->purpose !== 'isp_package' || $transaction->status !== 'success') return;
        if (! empty(((array) ($transaction->metadata_json ?? []))['fulfilled_at'])) return;

        $fulfillment->fulfill($transaction);
        DB::transaction(function (): void {
            $locked = Transaction::withoutGlobalScopes()->whereKey($this->transactionId)->lockForUpdate()->first();
            if (! $locked || $locked->purpose !== 'isp_package' || $locked->status !== 'success') return;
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
