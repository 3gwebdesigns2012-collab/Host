<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\FulfillPaidSeoOrder;
use App\Jobs\IndexSeoCampaignLinks;
use App\Jobs\RefreshSeoCampaignIndexing;
use App\Services\Remitova\DataForSeoClient;
use App\Services\Remitova\SeoIndexerManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SeoResaleController extends Controller
{
    public function index(): View
    {
        $tenantId = $this->tenantId();
        $products = DB::table('remitova_seo_products')->where(function ($query) use ($tenantId) {
            $tenantId ? $query->where('tenant_id', $tenantId)->orWhereNull('tenant_id') : $query->whereNull('tenant_id');
        })->orderByDesc('is_active')->orderBy('name')->get();
        $orders = DB::table('remitova_seo_orders')
            ->join('users', 'users.id', '=', 'remitova_seo_orders.user_id')
            ->join('remitova_seo_projects', 'remitova_seo_projects.id', '=', 'remitova_seo_orders.seo_project_id')
            ->leftJoin('remitova_seo_products', 'remitova_seo_products.id', '=', 'remitova_seo_orders.product_id')
            ->leftJoin('remitova_invoices', 'remitova_invoices.id', '=', 'remitova_seo_orders.invoice_id')
            ->where(function ($query) use ($tenantId) {
                $tenantId ? $query->where('remitova_seo_orders.tenant_id', $tenantId) : $query->whereNull('remitova_seo_orders.tenant_id');
            })
            ->orderByDesc('remitova_seo_orders.created_at')->limit(100)
            ->get([
                'remitova_seo_orders.*', 'users.name as customer_name', 'users.email as customer_email',
                'remitova_seo_projects.domain', 'remitova_seo_products.name as product_name',
                'remitova_invoices.number as invoice_number', 'remitova_invoices.status as invoice_status',
            ]);
        foreach ($orders as $order) {
            $order->report = json_decode((string) $order->result, true) ?: null;
            $order->campaign = json_decode((string) ($order->campaign_request ?? ''), true) ?: null;
            $order->indexerReport = json_decode((string) ($order->indexer_result ?? ''), true) ?: null;
        }

        return view('admin.remitova.seo-resale', [
            'products' => $products,
            'orders' => $orders,
            'providerEnabled' => app(DataForSeoClient::class)->configuration($tenantId) !== null,
            'indexerProviders' => collect(app(SeoIndexerManager::class)->providers())->mapWithKeys(
                fn (string $provider) => [$provider => app(SeoIndexerManager::class)->enabled($provider, $tenantId)]
            )->all(),
        ]);
    }

    public function saveProduct(Request $request, ?int $id = null): RedirectResponse
    {
        $request->merge(['currency' => strtoupper(trim((string) $request->input('currency')))]);
        $data = $request->validate([
            'name' => 'required|string|min:3|max:140',
            'report_type' => 'required|in:google_serp,backlink_summary,manual_link_campaign',
            'indexer_provider' => 'nullable|in:speedyindex,seolinkindexer',
            'description' => 'nullable|string|max:1500',
            'provider_cost_estimate' => 'required|numeric|min:0|max:99999999',
            'markup_percent' => 'required|numeric|min:0|max:1000',
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);
        $tenantId = $this->tenantId();
        $providerEnabled = app(DataForSeoClient::class)->configuration($tenantId) !== null;
        $indexerProvider = trim((string) ($data['indexer_provider'] ?? '')) ?: null;
        $isActive = $request->boolean('is_active');
        if ($indexerProvider) {
            abort_if($data['report_type'] !== 'manual_link_campaign', 422, 'Automatic link indexing is currently available for manual link-building campaign products.');
            if ($isActive) {
                abort_unless(app(SeoIndexerManager::class)->enabled($indexerProvider, $tenantId), 422,
                    'Verify and enable the selected indexing provider before publishing a campaign package with automatic indexing.');
            }
        }
        abort_if($isActive && $data['report_type'] !== 'manual_link_campaign' && ! $providerEnabled, 422,
            'Verify and enable the SEO data connection before activating provider-reported services.');
        abort_if($isActive && app(\App\Services\Payments\PaymentGatewayManager::class)->activeGateways($data['currency'])->isEmpty(), 422,
            'Enable at least one Remitova payment method for this currency before publishing the SEO service.');
        $cost = round((float) $data['provider_cost_estimate'], 4);
        $markup = round((float) $data['markup_percent'], 2);
        $retail = round($cost * (1 + $markup / 100), 2);
        abort_if($retail < 0.01, 422, 'The calculated retail price must be at least 0.01.');
        $payload = [
            'name' => trim($data['name']),
            'report_type' => $data['report_type'],
            'indexer_provider' => $indexerProvider,
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'provider_cost_estimate' => $cost,
            'markup_percent' => $markup,
            'retail_price' => $retail,
            'currency' => $data['currency'],
            'is_active' => $isActive,
            'updated_at' => now(),
        ];

        if ($id) {
            $query = DB::table('remitova_seo_products')->where('id', $id);
            $tenantId ? $query->where('tenant_id', $tenantId) : $query->whereNull('tenant_id');
            abort_unless($query->exists(), 404);
            DB::table('remitova_seo_products')->where('id', $id)->update($payload);
        } else {
            DB::table('remitova_seo_products')->insert($payload + ['tenant_id' => $tenantId, 'created_at' => now()]);
        }

        return back()->with('success', 'SEO service price saved. Retail price is '.$data['currency'].' '.number_format($retail, 2).'.');
    }

    public function retry(int $id): RedirectResponse
    {
        $tenantId = $this->tenantId();
        $query = DB::table('remitova_seo_orders')->where('id', $id)->whereIn('status', ['failed', 'queued'])
            ->whereIn('report_type', ['google_serp', 'backlink_summary']);
        $tenantId ? $query->where('tenant_id', $tenantId) : $query->whereNull('tenant_id');
        $order = $query->first();
        abort_unless($order, 404);
        $paid = DB::table('remitova_invoices')->where('id', $order->invoice_id)->where('user_id', $order->user_id)
            ->where('tenant_id', $order->tenant_id)->where('status', 'paid')->whereRaw('amount_paid + 0.01 >= total')->exists();
        abort_unless($paid, 422, 'Only a fully paid SEO report can be retried.');
        abort_unless(app(DataForSeoClient::class)->configuration($tenantId), 422, 'Verify and enable the SEO provider before retrying.');
        DB::table('remitova_seo_orders')->where('id', $id)->whereIn('status', ['failed', 'queued'])
            ->update(['status' => 'queued', 'failure_reason' => null, 'updated_at' => now()]);
        FulfillPaidSeoOrder::dispatch($id)->afterCommit();

        return back()->with('success', 'Paid SEO report queued for provider retry.');
    }

    public function updateCampaign(Request $request, int $id): RedirectResponse
    {
        $tenantId = $this->tenantId();
        $query = DB::table('remitova_seo_orders')->where('id', $id)->where('report_type', 'manual_link_campaign');
        $tenantId ? $query->where('tenant_id', $tenantId) : $query->whereNull('tenant_id');
        $order = $query->first();
        abort_unless($order, 404);
        $paid = DB::table('remitova_invoices')->where('id', $order->invoice_id)->where('user_id', $order->user_id)
            ->where('tenant_id', $order->tenant_id)->where('status', 'paid')->whereRaw('amount_paid + 0.01 >= total')->exists();
        abort_unless($paid, 422, 'Campaign work can only be updated after the order is fully paid.');
        abort_if($order->status === 'completed', 409, 'Completed campaign orders are read-only.');
        $data = $request->validate([
            'status' => 'required|in:awaiting_provider,in_progress,completed,failed',
            'provider_reference' => 'nullable|string|max:120',
            'delivery_urls_text' => 'nullable|string|max:20000',
            'customer_update' => 'nullable|string|max:1000',
        ]);
        $allowedTransitions = [
            'awaiting_provider' => ['in_progress', 'failed'],
            'in_progress' => ['awaiting_provider', 'completed', 'failed'],
            'failed' => ['awaiting_provider'],
        ];
        abort_unless(in_array($data['status'], $allowedTransitions[$order->status] ?? [], true), 409,
            'That campaign status transition is not allowed.');
        $urls = array_values(array_unique(array_filter(array_map('trim', preg_split('/\\R+/', (string) ($data['delivery_urls_text'] ?? '')) ?: []))));
        if (count($urls) > 100) {
            throw ValidationException::withMessages(['delivery_urls_text' => 'A campaign report can contain at most 100 placement URLs.']);
        }
        foreach ($urls as $url) {
            $parts = parse_url($url);
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
                || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || empty($parts['host'])) {
                throw ValidationException::withMessages(['delivery_urls_text' => 'Every delivery URL must be a valid HTTP(S) URL.']);
            }
        }
        if ($data['status'] === 'completed' && $urls === []) {
            throw ValidationException::withMessages(['delivery_urls_text' => 'Add at least one placement URL before marking the campaign complete.']);
        }
        $requestData = json_decode((string) $order->campaign_request, true) ?: [];
        $report = [
            'type' => 'manual_link_campaign',
            'target_page' => $requestData['target_page'] ?? null,
            'delivered_links' => $urls,
            'customer_update' => trim((string) ($data['customer_update'] ?? '')) ?: null,
            'updated_at' => now()->toIso8601String(),
            'source' => 'Remitova campaign delivery record',
        ];
        DB::transaction(function () use ($id, $data, $order, $report, $urls, $tenantId, $request): void {
            DB::table('remitova_seo_orders')->where('id', $id)->update([
                'status' => $data['status'],
                'provider_reference' => trim((string) ($data['provider_reference'] ?? '')) ?: $order->provider_reference,
                'result' => json_encode($report, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'failure_reason' => $data['status'] === 'failed'
                    ? (trim((string) ($data['customer_update'] ?? '')) ?: 'This campaign could not be completed as recorded. Contact support.')
                    : null,
                'fulfilled_at' => $data['status'] === 'completed' ? now() : null,
                'indexer_status' => $data['status'] === 'completed' && $order->indexer_provider ? 'queued' : $order->indexer_status,
                'updated_at' => now(),
            ]);
            DB::table('remitova_audit_logs')->insert([
                'user_id' => auth()->id(), 'tenant_id' => $tenantId, 'action' => 'seo_campaign.updated',
                'subject_type' => 'seo_order', 'subject_id' => $id, 'ip_address' => $request->ip(),
                'metadata' => json_encode(['status' => $data['status'], 'placement_count' => count($urls)]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        if ($data['status'] === 'completed' && $order->indexer_provider) {
            IndexSeoCampaignLinks::dispatch($id)->afterCommit();
        }

        return back()->with('success', $order->indexer_provider && $data['status'] === 'completed'
            ? 'Campaign delivery recorded and the automatic indexing submission is queued.'
            : 'Paid link-building campaign status and operator-provided delivery details saved.');
    }

    public function refreshCampaignIndexing(int $id): RedirectResponse
    {
        $tenantId = $this->tenantId();
        $query = DB::table('remitova_seo_orders')->where('id', $id)
            ->where('report_type', 'manual_link_campaign')->where('status', 'completed')
            ->where('indexer_status', 'submitted')->whereNotNull('indexer_provider');
        $tenantId ? $query->where('tenant_id', $tenantId) : $query->whereNull('tenant_id');
        $order = $query->first();
        abort_unless($order, 404);
        $paid = DB::table('remitova_invoices')->where('id', $order->invoice_id)->where('user_id', $order->user_id)
            ->where('tenant_id', $order->tenant_id)->where('status', 'paid')->whereRaw('amount_paid + 0.01 >= total')->exists();
        abort_unless($paid, 422, 'Only fully paid campaign indexing reports can be refreshed.');
        abort_unless(app(SeoIndexerManager::class)->enabled((string) $order->indexer_provider, $tenantId), 422,
            'Verify and enable the campaign indexing provider before refreshing its status.');
        $claimed = DB::table('remitova_seo_orders')->where('id', $id)->where('indexer_status', 'submitted')
            ->update(['indexer_status' => 'checking', 'indexer_checked_at' => now(), 'updated_at' => now()]);
        abort_unless($claimed, 409, 'The indexing report is already being refreshed.');
        RefreshSeoCampaignIndexing::dispatch($id)->afterCommit();

        return back()->with('success', 'Indexer status/report refresh queued. No campaign URLs were resubmitted.');
    }

    private function tenantId(): ?int
    {
        $id = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 0) : 0;
        return $id > 0 ? $id : null;
    }
}
