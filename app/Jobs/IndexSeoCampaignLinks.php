<?php

namespace App\Jobs;

use App\Services\Remitova\SeoIndexerManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class IndexSeoCampaignLinks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public readonly int $seoOrderId)
    {
    }

    public function handle(SeoIndexerManager $indexers): void
    {
        $order = DB::table('remitova_seo_orders')->where('id', $this->seoOrderId)->first();
        if (! $order || $order->report_type !== 'manual_link_campaign' || $order->status !== 'completed'
            || ! $order->indexer_provider || $order->indexer_status !== 'queued') {
            return;
        }

        $invoice = $order->invoice_id ? DB::table('remitova_invoices')->where('id', $order->invoice_id)
            ->where('user_id', $order->user_id)->where('tenant_id', $order->tenant_id)->first() : null;
        if (! $invoice || $invoice->status !== 'paid' || (float) $invoice->amount_paid + 0.01 < (float) $invoice->total) {
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('indexer_status', 'queued')
                ->update(['indexer_status' => 'failed', 'indexer_result' => json_encode([
                    'message' => 'The linked invoice is not fully paid; indexing was not submitted.',
                ]), 'updated_at' => now()]);
            return;
        }

        $claimed = DB::table('remitova_seo_orders')->where('id', $order->id)
            ->where('indexer_status', 'queued')->update(['indexer_status' => 'submitting', 'updated_at' => now()]);
        if (! $claimed) return;

        try {
            $report = json_decode((string) $order->result, true) ?: [];
            $urls = array_values(array_filter((array) ($report['delivered_links'] ?? []), 'is_string'));
            $result = $indexers->submit((string) $order->indexer_provider,
                $order->tenant_id ? (int) $order->tenant_id : null, (int) $order->id, $urls);
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('indexer_status', 'submitting')->update([
                'indexer_status' => 'submitted',
                'indexer_task_id' => $result['task_id'] ?? null,
                'indexer_result' => json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'indexer_submitted_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('indexer_status', 'submitting')->update([
                'indexer_status' => 'failed',
                'indexer_result' => json_encode([
                    'message' => 'The indexer did not confirm acceptance. Check the configured provider account before any manual resubmission.',
                ]),
                'updated_at' => now(),
            ]);
        }
    }
}
