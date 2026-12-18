<?php

namespace App\Jobs;

use App\Services\Remitova\DataForSeoClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

class FulfillPaidSeoOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public readonly int $seoOrderId)
    {
    }

    public function handle(DataForSeoClient $provider): void
    {
        $order = DB::table('remitova_seo_orders')->where('id', $this->seoOrderId)->first();
        if (! $order || $order->status === 'completed') return;
        $invoice = $order->invoice_id ? DB::table('remitova_invoices')->where('id', $order->invoice_id)
            ->where('user_id', $order->user_id)->where('tenant_id', $order->tenant_id)->first() : null;
        if (! $invoice || $invoice->status !== 'paid' || (float) $invoice->amount_paid + 0.01 < (float) $invoice->total) return;

        $claimed = DB::table('remitova_seo_orders')->where('id', $order->id)
            ->whereIn('status', ['awaiting_payment', 'queued', 'failed'])
            ->update(['status' => 'processing', 'failure_reason' => null, 'updated_at' => now()]);
        if (! $claimed) return;
        if ($order->report_type === 'manual_link_campaign') {
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('status', 'processing')->update([
                'status' => 'awaiting_provider', 'updated_at' => now(),
            ]);
            return;
        }

        try {
            $projectQuery = DB::table('remitova_seo_projects')->where('id', $order->seo_project_id)->where('user_id', $order->user_id);
            $order->tenant_id ? $projectQuery->where('tenant_id', $order->tenant_id) : $projectQuery->whereNull('tenant_id');
            $domain = (string) $projectQuery->value('domain');
            if ($domain === '') throw new \RuntimeException('SEO project was not found in the order tenant.');
            $tenantId = $order->tenant_id ? (int) $order->tenant_id : null;
            $result = match ((string) $order->report_type) {
                'google_serp' => $provider->liveSerpReport($tenantId, $domain, (string) $order->keyword, (string) $order->location),
                'backlink_summary' => $provider->liveBacklinkSummary($tenantId, $domain),
                default => throw new \RuntimeException('Unsupported paid SEO report type.'),
            };
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('status', 'processing')->update([
                'status' => 'completed',
                'result' => json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'failure_reason' => null,
                'fulfilled_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            DB::table('remitova_seo_orders')->where('id', $order->id)->where('status', 'processing')->update([
                'status' => 'failed',
                'failure_reason' => 'Provider report could not be retrieved. The payment is recorded; contact support or ask an administrator to retry.',
                'updated_at' => now(),
            ]);
        }
    }
}
