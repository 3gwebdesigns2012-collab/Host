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

class RefreshSeoCampaignIndexing implements ShouldQueue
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
            || $order->indexer_status !== 'checking' || ! $order->indexer_provider) {
            return;
        }
        try {
            $report = $indexers->refresh((string) $order->indexer_provider,
                $order->tenant_id ? (int) $order->tenant_id : null,
                (int) $order->id, $order->indexer_task_id ? (string) $order->indexer_task_id : null);
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('indexer_status', 'checking')->update([
                'indexer_status' => ($report['state'] ?? '') === 'completed' ? 'completed' : 'submitted',
                'indexer_task_id' => $report['task_id'] ?? $report['batch_id'] ?? $order->indexer_task_id,
                'indexer_result' => json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'indexer_checked_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('indexer_status', 'checking')->update([
                'indexer_status' => 'submitted',
                'indexer_result' => json_encode([
                    'provider' => $order->indexer_provider,
                    'state' => 'check_unavailable',
                    'message' => 'The indexer report could not be refreshed. Remitova has not resubmitted the URLs.',
                ]),
                'indexer_checked_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
