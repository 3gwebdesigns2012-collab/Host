<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\EtimsService;
use App\Services\Billing\InvoiceService;
use App\Services\Tenancy\ResellerTenantResolver;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Reseller-side tax invoices: VAT profile, listing, manual invoices, settlement, voiding, VAT summary. */
final class InvoicingController extends Controller
{
    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request, ['reseller', 'reseller_admin', 'owner', 'agent']);
    }

    public function settings(Request $request, InvoiceService $invoices)
    {
        return response()->json(['settings' => $invoices->settings($this->tenant($request))]);
    }

    public function updateSettings(Request $request, InvoiceService $invoices)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'business_name' => 'nullable|string|max:120', 'support_phone' => 'nullable|string|max:32', 'address' => 'nullable|string|max:200', 'postal_code' => 'nullable|string|max:20', 'town' => 'nullable|string|max:80',
            'vat_registered' => 'sometimes|boolean', 'vat_number' => 'nullable|string|max:20', 'vat_rate_bp' => 'sometimes|integer|min:0|max:10000',
            'tax_inclusive' => 'sometimes|boolean', 'invoice_prefix' => 'nullable|string|max:8', 'auto_invoice' => 'sometimes|boolean', 'due_days' => 'sometimes|integer|min:0|max:120',
            'bank_name' => 'nullable|string|max:120', 'bank_paybill' => 'nullable|string|max:12', 'bank_account' => 'nullable|string|max:40', 'bank_instructions' => 'nullable|string|max:400',
            'dunning.enabled' => 'sometimes|boolean', 'dunning.sms' => 'sometimes|boolean',
            'dunning.remind_before_days' => 'sometimes|array|max:5', 'dunning.remind_before_days.*' => 'integer|min:0|max:60',
            'dunning.remind_after_days' => 'sometimes|array|max:5', 'dunning.remind_after_days.*' => 'integer|min:1|max:120',
            'referral' => 'sometimes|array', 'referral.enabled' => 'sometimes|boolean', 'referral.referrer_minutes' => 'sometimes|integer|min:0|max:10080', 'referral.referee_minutes' => 'sometimes|integer|min:0|max:10080',
        ]);
        try { $settings = $invoices->updateSettings($tenant, $data); }
        catch (InvalidArgumentException $e) { return response()->json(['message' => $e->getMessage()], 422); }
        return response()->json(['settings' => $settings]);
    }

    public function index(Request $request, InvoiceService $invoices)
    {
        $filters = $request->validate([
            'status' => 'nullable|in:issued,paid,void', 'isp_client_id' => 'nullable|integer', 'month' => 'nullable|date_format:Y-m',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        return $invoices->list($this->tenant($request), $filters);
    }

    public function store(Request $request, InvoiceService $invoices)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'isp_client_id' => 'required|integer', 'lines' => 'required|array|min:1|max:50',
            'lines.*.description' => 'required|string|max:160', 'lines.*.quantity' => 'nullable|integer|min:1|max:1000', 'lines.*.unit_minor' => 'required|integer|min:0',
            'due_days' => 'nullable|integer|min:0|max:120', 'notes' => 'nullable|string|max:500', 'tax_inclusive' => 'nullable|boolean', 'currency' => 'nullable|string|size:3',
        ]);
        try { return response()->json(['invoice' => $invoices->create($tenant, $data)], 201); }
        catch (InvalidArgumentException $e) { return response()->json(['message' => $e->getMessage()], 422); }
        catch (DomainException $e) { return response()->json(['message' => $e->getMessage()], $e->getCode() >= 400 ? $e->getCode() : 422); }
    }

    public function vatSummary(Request $request, InvoiceService $invoices)
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m']);
        try { return response()->json(['summary' => $invoices->vatSummary($this->tenant($request), $data['month'])]); }
        catch (InvalidArgumentException $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }

    public function show(Request $request, InvoiceService $invoices, int $id)
    {
        $row = DB::table('billing_invoices')->where('id', $id)->where('reseller_id', $this->tenant($request))->first();
        abort_unless($row, 404);
        return response()->json(['invoice' => $invoices->present($row)]);
    }

    public function markPaid(Request $request, InvoiceService $invoices, int $id)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['reference' => 'nullable|string|max:60', 'received_minor' => 'nullable|integer|min:0']);
        try { return response()->json(['invoice' => $invoices->markPaid($tenant, $id, $data['reference'] ?? null, isset($data['received_minor']) ? (int)$data['received_minor'] : null)]); }
        catch (InvalidArgumentException $e) { return response()->json(['message' => $e->getMessage()], 422); }
        catch (DomainException $e) { return response()->json(['message' => $e->getMessage()], $e->getCode() >= 400 ? $e->getCode() : 422); }
    }

    public function etimsSettings(Request $request, EtimsService $etims)
    {
        $tenant = $this->tenant($request);
        $counts = DB::table('billing_invoices')->where('reseller_id', $tenant)->selectRaw('etims_status, count(*) as count')->groupBy('etims_status')->pluck('count', 'etims_status');
        return response()->json(['settings' => $etims->settings($tenant), 'counts' => $counts]);
    }

    public function updateEtimsSettings(Request $request, EtimsService $etims)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'enabled' => 'sometimes|boolean', 'auto_submit' => 'sometimes|boolean', 'env' => 'sometimes|in:sandbox,production',
            'sdc_id' => 'nullable|string|max:40', 'sdc_name' => 'nullable|string|max:120', 'item_code' => 'nullable|string|max:40', 'item_name' => 'nullable|string|max:120',
            'invoice_category' => 'nullable|string|max:40', 'customer_pin_default' => 'nullable|string|max:20', 'tax_code' => 'nullable|string|size:1',
            'client_id' => 'nullable|string|max:120', 'client_secret' => 'nullable|string|max:200',
        ]);
        return response()->json(['settings' => $etims->updateSettings($tenant, $data)]);
    }

    public function submitEtims(Request $request, EtimsService $etims, int $id)
    {
        $tenant = $this->tenant($request);
        try { $result = $etims->submitInvoice($tenant, $id); }
        catch (DomainException $e) { return response()->json(['message' => $e->getMessage()], $e->getCode() >= 400 ? $e->getCode() : 422); }
        return response()->json(['submission' => $result] + ($result['status'] === 'submitted' ? [] : ['message' => (string)$result['message']]), $result['status'] === 'submitted' ? 200 : 502);
    }

    public function void(Request $request, InvoiceService $invoices, int $id)
    {
        $tenant = $this->tenant($request);
        $data = $request->validate(['reason' => 'nullable|string|max:200']);
        try { return response()->json(['invoice' => $invoices->void($tenant, $id, $data['reason'] ?? null)]); }
        catch (DomainException $e) { return response()->json(['message' => $e->getMessage()], $e->getCode() >= 400 ? $e->getCode() : 422); }
    }
}
