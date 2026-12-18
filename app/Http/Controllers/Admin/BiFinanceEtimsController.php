<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountingEntry;
use App\Models\AiAgent;
use App\Models\AiProvider;
use App\Models\AlertRule;
use App\Models\AutomationRule;
use App\Models\EtimsInvoice;
use App\Models\JourneyTemplate;
use App\Models\KpiThreshold;
use App\Models\ReportDefinition;
use App\Services\AdminSettingsAuditService;
use App\Services\DocumentTranslationService;
use App\Services\FinanceAndBiService;
use App\Services\KraEtimsService;
use App\Support\BrandingConfig;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class BiFinanceEtimsController extends Controller
{
    public function index(Request $request, FinanceAndBiService $bi, KraEtimsService $etims): View
    {
        $tab = (string) $request->query('tab', 'overview');
        $growthPct = (float) $request->query('growth', 7.5);
        $baseMrr = $request->filled('base_mrr') ? (float) $request->query('base_mrr') : null;

        $metrics = $bi->executiveMetrics();
        $forecast = $bi->revenueForecast(12, $baseMrr, $growthPct);
        $accounting = $bi->accountingSummary('platform');
        $entries = AccountingEntry::query()->where('scope', 'platform')->latest('entry_date')->latest('id')->paginate(15)->withQueryString();
        $reports = ReportDefinition::query()->orderBy('module')->orderBy('name')->get();
        $kpis = KpiThreshold::query()->orderBy('id')->get();
        $alerts = AlertRule::query()->orderBy('id')->get();
        $etimsConfig = $etims->getPlatformConfig();
        $etimsInvoices = EtimsInvoice::query()
            ->where('etims_config_id', $etimsConfig->id)
            ->latest()
            ->paginate(12, ['*'], 'inv_page')
            ->withQueryString();

        $taxCalcResult = null;
        if ($request->filled('tax_type') && $request->filled('tax_amount')) {
            $taxCalcResult = $bi->calculateKraTax(
                (string) $request->query('tax_type'),
                (float) $request->query('tax_amount'),
                [
                    'vat_mode' => (string) $request->query('vat_mode', 'exclusive'),
                    'rate' => (float) $request->query('tax_rate', 16),
                    'expenses_kes' => (float) $request->query('tax_expenses', 0),
                ]
            );
        }

        return view('admin.bi.index', compact(
            'tab', 'metrics', 'forecast', 'accounting', 'entries',
            'reports', 'kpis', 'alerts', 'etimsConfig', 'etimsInvoices', 'taxCalcResult'
        ));
    }

    public function storeLedgerEntry(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'entry_type' => 'required|in:income,expense,tax_remittance,asset,liability',
            'category' => 'required|string|max:80',
            'reference' => 'nullable|string|max:80',
            'description' => 'required|string|max:255',
            'amount_kes' => 'required|numeric|min:0.01|max:999999999',
            'vat_kes' => 'nullable|numeric|min:0',
            'wht_kes' => 'nullable|numeric|min:0',
            'tax_treatment' => 'required|in:standard_16,zero,exempt,tot_3,non_taxable',
            'entry_date' => 'required|date',
        ]);

        $vat = isset($data['vat_kes']) && $data['vat_kes'] !== null && $data['vat_kes'] !== ''
            ? (float) $data['vat_kes']
            : ($data['tax_treatment'] === 'standard_16' ? round(((float) $data['amount_kes']) * 0.16, 2) : 0.0);

        AccountingEntry::query()->create([
            'user_id' => $request->user()?->id,
            'scope' => 'platform',
            'entry_type' => $data['entry_type'],
            'category' => trim($data['category']),
            'reference' => $data['reference'] ?? null,
            'description' => trim($data['description']),
            'amount_kes' => (float) $data['amount_kes'],
            'vat_kes' => $vat,
            'wht_kes' => (float) ($data['wht_kes'] ?? 0),
            'tax_treatment' => $data['tax_treatment'],
            'entry_date' => $data['entry_date'],
            'is_reconciled' => false,
        ]);

        return redirect()->route('admin.bi.index', ['tab' => 'accounting'])
            ->with('success', 'Accounting ledger entry recorded.');
    }

    public function savePlatformEtims(Request $request, KraEtimsService $etims, AdminSettingsAuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => 'nullable|boolean',
            'environment' => 'required|in:sandbox,production',
            'kra_pin' => 'nullable|string|max:32',
            'taxpayer_name' => 'nullable|string|max:160',
            'branch_id' => 'nullable|string|max:16',
            'device_serial' => 'nullable|string|max:80',
            'cmc_key' => 'nullable|string|max:255',
            'api_base_url' => 'nullable|url|max:191',
            'vat_registered' => 'nullable|boolean',
            'default_tax_code' => 'required|in:A,B,C,D,E',
        ]);

        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['vat_registered'] = $request->boolean('vat_registered');

        $cfg = $etims->getPlatformConfig();
        $etims->saveConfig($cfg, $data);
        $audit->logCustom('etims', 'platform.config', 'update', null, $data['is_enabled'] ? 'enabled' : 'disabled', false);

        return redirect()->route('admin.bi.index', ['tab' => 'etims'])
            ->with('success', 'Platform KRA eTIMS settings saved (strictly optional).');
    }

    public function createPlatformInvoice(Request $request, KraEtimsService $etims): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:160',
            'customer_pin' => 'nullable|string|max:32',
            'customer_email' => 'nullable|email|max:160',
            'item_description' => 'required|string|max:200',
            'qty' => 'nullable|numeric|min:1',
            'amount_kes' => 'required|numeric|min:1',
            'tax_code' => 'required|in:A,B,C,D,E',
            'submit_now' => 'nullable|boolean',
        ]);

        $cfg = $etims->getPlatformConfig();
        $inv = $etims->createAndOptionallySubmitInvoice($cfg, $request->user(), $data, $request->boolean('submit_now'));

        return redirect()->route('admin.bi.index', ['tab' => 'etims'])
            ->with('success', "eTIMS Invoice {$inv->invoice_no} saved with status: ".strtoupper($inv->status).'.');
    }

    public function submitInvoice(EtimsInvoice $invoice, KraEtimsService $etims): RedirectResponse
    {
        $user = auth()->user();
        if (! $user->isAdmin() && (int) $invoice->user_id !== (int) $user->id) {
            abort(403);
        }
        $inv = $etims->submitInvoice($invoice);

        return back()->with('success', "Invoice {$inv->invoice_no} transmission status: ".strtoupper($inv->status).'.');
    }

    public function invoicePdf(Request $request, EtimsInvoice $invoice): Response
    {
        $user = $request->user();
        if (! $user || (! $user->isAdmin() && (int) $invoice->user_id !== (int) $user->id)) {
            abort(403);
        }

        $docLang = DocumentTranslationService::resolve((string) $request->query('lang', 'en'));
        $docLabels = DocumentTranslationService::labels($docLang);
        $brand = BrandingConfig::pdf();
        $config = $invoice->config;
        $html = view('pdf.etims-invoice', compact('invoice', 'config', 'brand', 'docLang', 'docLabels'))->render();

        if (class_exists(Pdf::class)) {
            $pdf = Pdf::loadHTML($html)->setPaper('a4', 'portrait');

            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="etims-'.$invoice->invoice_no.'-'.$docLang.'.pdf"',
            ]);
        }

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function runReport(ReportDefinition $report, FinanceAndBiService $bi): Response
    {
        $report->increment('run_count');
        $report->forceFill(['last_run_at' => now()])->save();

        $metrics = $bi->executiveMetrics();
        $lines = [
            ['Report', $report->name],
            ['Module', $report->module],
            ['Generated At', now()->toIso8601String()],
            ['MRR (KES)', $metrics['mrr_kes']],
            ['ARR (KES)', $metrics['arr_kes']],
            ['Active Service Orders', $metrics['active_orders']],
            ['Total Users', $metrics['total_users']],
            ['Business Organizations', $metrics['total_organizations']],
            ['Churn Rate (%)', $metrics['churn_rate_pct']],
            ['LTV (KES)', $metrics['ltv_kes']],
            ['CAC (KES)', $metrics['cac_kes']],
        ];

        $csv = '';
        foreach ($lines as $row) {
            $csv .= implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $row))."\n";
        }

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$report->slug.'-'.date('Ymd').'.csv"',
        ]);
    }

    public function aiAutomation(): View
    {
        $agents = AiAgent::query()->orderBy('department')->orderBy('name')->get();
        $providers = AiProvider::query()->orderBy('priority')->orderBy('name')->get();
        $rules = AutomationRule::query()->orderBy('priority')->get();
        $journeys = JourneyTemplate::query()->orderBy('id')->get();
        $triggerCount = $journeys->flatMap(fn ($j) => (array) $j->supported_triggers_json)->unique()->count();

        return view('admin.bi.ai-automation', compact('agents', 'providers', 'rules', 'journeys', 'triggerCount'));
    }

    public function toggleAgent(Request $request, AiAgent $agent): RedirectResponse
    {
        $agent->update([
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : ! $agent->is_active,
            'provider_slug' => $request->filled('provider_slug') ? (string) $request->input('provider_slug') : $agent->provider_slug,
        ]);

        return back()->with('success', "AI Agent \"{$agent->name}\" updated.");
    }

    public function toggleAutomationRule(AutomationRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => ! $rule->is_active]);

        return back()->with('success', "Automation rule \"{$rule->name}\" is now ".($rule->is_active ? 'active' : 'paused').'.');
    }

    public function toggleJourney(JourneyTemplate $journey): RedirectResponse
    {
        $journey->update(['is_active' => ! $journey->is_active]);

        return back()->with('success', "Customer journey \"{$journey->name}\" is now ".($journey->is_active ? 'active' : 'paused').'.');
    }
}
