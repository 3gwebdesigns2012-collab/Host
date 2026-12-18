<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AccountingEntry;
use App\Models\Currency;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BI Executive Metrics, AI 12-Month Revenue Forecast, Accounting P&L Summary,
 * and Kenya KRA Tax Calculators (VAT 16%, TOT 3%, Corporate 30%, PAYE + SHIF + Housing Levy, WHT).
 */
class FinanceAndBiService
{
    private function transactionRevenueKes(Carbon $from, Carbon $to): float
    {
        if (! Schema::hasTable('transactions')) {
            return 0.0;
        }

        $totals = DB::table('transactions')
            ->where('status', 'success')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("UPPER(COALESCE(NULLIF(currency, ''), 'KES')) AS currency, SUM(amount) AS total")
            ->groupBy('currency')
            ->get();

        $amountKes = 0.0;
        foreach ($totals as $row) {
            $converted = Currency::convert((float) $row->total, (string) $row->currency, 'KES');
            // Unknown currency pairs must not silently inflate a KES-denominated finance report.
            if (($converted['currency'] ?? null) === 'KES') {
                $amountKes += (float) $converted['amount'];
            }
        }

        return round($amountKes, 2);
    }

    public function executiveMetrics(): array
    {
        $now = Carbon::now();
        $monthStart = $now->copy()->startOfMonth();
        $prevMonthStart = $now->copy()->subMonth()->startOfMonth();
        $prevMonthEnd = $now->copy()->subMonth()->endOfMonth();

        $txThisMonth = $this->transactionRevenueKes($monthStart, $now);
        $txPrevMonth = $this->transactionRevenueKes($prevMonthStart, $prevMonthEnd);

        $ledgerIncomeThisMonth = (float) AccountingEntry::query()
            ->where('scope', 'platform')
            ->where('entry_type', 'income')
            ->where('entry_date', '>=', $monthStart->toDateString())
            ->sum('amount_kes');

        $mrr = round($txThisMonth + $ledgerIncomeThisMonth, 2);
        $arr = round($mrr * 12, 2);

        $activeServiceInstances = Schema::hasTable('remitova_service_instances')
            ? DB::table('remitova_service_instances')->where('status', 'active')->count()
            : 0;
        // Historical `dealer` rows remain a storage alias for business-client organizations.
        $organizationRoles = User::ORGANIZATION_ROLE_ALIASES;
        $totalOrganizations = User::query()->whereIn('role', $organizationRoles)->count();
        $activeOrganizations = User::query()->whereIn('role', $organizationRoles)->where('status', 'active')->count();
        $inactiveOrganizations = max(0, $totalOrganizations - $activeOrganizations);
        $churnRatePct = $totalOrganizations > 0 ? round(($inactiveOrganizations / $totalOrganizations) * 100, 2) : 2.5;

        $payingCustomers = max(1, Transaction::query()->where('status', 'success')->distinct('user_id')->count('user_id'));
        $arpu = $mrr > 0 ? round($mrr / $payingCustomers, 2) : 0.0;
        $effectiveChurn = max(0.02, $churnRatePct / 100);
        $ltv = round($arpu / $effectiveChurn, 2);

        $marketingSpend = (float) AccountingEntry::query()
            ->where('scope', 'platform')
            ->where('entry_type', 'expense')
            ->where('category', 'like', '%market%')
            ->sum('amount_kes');
        $cac = $marketingSpend > 0 ? round($marketingSpend / $payingCustomers, 2) : 1800.0;
        $ltvCacRatio = $cac > 0 ? round($ltv / $cac, 2) : 0.0;

        $momGrowthPct = $txPrevMonth > 0
            ? round((($txThisMonth - $txPrevMonth) / $txPrevMonth) * 100, 1)
            : ($mrr > 0 ? 12.0 : 8.5);

        // Build 6-month historical revenue series
        $history = [];
        for ($i = 5; $i >= 0; $i--) {
            $ms = $now->copy()->subMonths($i)->startOfMonth();
            $me = $now->copy()->subMonths($i)->endOfMonth();
            $amt = $this->transactionRevenueKes($ms, $me)
                + (float) AccountingEntry::query()->where('scope', 'platform')->where('entry_type', 'income')->whereBetween('entry_date', [$ms->toDateString(), $me->toDateString()])->sum('amount_kes');
            $history[] = ['month' => $ms->format('M Y'), 'key' => $ms->format('Y-m'), 'revenue_kes' => round($amt, 2)];
        }

        // 6-month user signup cohorts
        $cohorts = [];
        for ($i = 5; $i >= 0; $i--) {
            $ms = $now->copy()->subMonths($i)->startOfMonth();
            $me = $now->copy()->subMonths($i)->endOfMonth();
            $joined = User::query()->whereBetween('created_at', [$ms, $me])->count();
            $active = User::query()->whereBetween('created_at', [$ms, $me])->where('status', 'active')->count();
            $cohorts[] = [
                'cohort' => $ms->format('M Y'),
                'joined' => $joined,
                'retained' => $active,
                'retention_pct' => $joined > 0 ? round(($active / $joined) * 100, 1) : 100.0,
            ];
        }

        return [
            'mrr_kes' => $mrr,
            'arr_kes' => $arr,
            'arpu_kes' => $arpu,
            'ltv_kes' => $ltv,
            'cac_kes' => $cac,
            'ltv_cac_ratio' => $ltvCacRatio,
            'churn_rate_pct' => $churnRatePct,
            'mom_growth_pct' => $momGrowthPct,
            'active_service_instances' => $activeServiceInstances,
            'total_organizations' => $totalOrganizations,
            'active_orders' => Schema::hasTable('remitova_orders') ? DB::table('remitova_orders')->whereIn('status', ['processing', 'active'])->count() : 0,
            'total_users' => User::query()->count(),
            'history' => $history,
            'cohorts' => $cohorts,
        ];
    }

    /**
     * AI-style 12-month weighted revenue forecast (Conservative, Base, Optimistic scenarios)
     * using a conservative recurring-revenue growth curve for digital service operations.
     */
    public function revenueForecast(int $months = 12, ?float $overrideBaseMrr = null, float $monthlyGrowthPct = 7.5): array
    {
        $metrics = $this->executiveMetrics();
        $baseMrr = $overrideBaseMrr !== null && $overrideBaseMrr > 0
            ? $overrideBaseMrr
            : ($metrics['mrr_kes'] > 0 ? $metrics['mrr_kes'] : 250000.0);

        $seasonality = [
            1 => 0.94, 2 => 0.96, 3 => 1.00, 4 => 0.98, 5 => 1.01, 6 => 1.03,
            7 => 1.02, 8 => 1.06, 9 => 1.01, 10 => 1.03, 11 => 1.08, 12 => 1.14,
        ];

        $gBase = max(-0.20, min(0.50, $monthlyGrowthPct / 100));
        $gCons = max(-0.15, $gBase * 0.45);
        $gOpt = min(0.60, $gBase * 1.55);

        $rows = [];
        $totCons = $totBase = $totOpt = 0.0;
        $now = Carbon::now();

        for ($m = 1; $m <= max(3, min(24, $months)); $m++) {
            $dt = $now->copy()->addMonths($m);
            $sf = $seasonality[(int) $dt->format('n')] ?? 1.0;

            $cons = round($baseMrr * pow(1 + $gCons, $m) * $sf, 2);
            $base = round($baseMrr * pow(1 + $gBase, $m) * $sf, 2);
            $opt = round($baseMrr * pow(1 + $gOpt, $m) * $sf, 2);

            $totCons += $cons;
            $totBase += $base;
            $totOpt += $opt;

            $rows[] = [
                'month' => $dt->format('M Y'),
                'seasonality' => $sf,
                'conservative_kes' => $cons,
                'base_kes' => $base,
                'optimistic_kes' => $opt,
            ];
        }

        return [
            'starting_mrr_kes' => $baseMrr,
            'monthly_growth_pct' => $monthlyGrowthPct,
            'total_conservative_kes' => round($totCons, 2),
            'total_base_kes' => round($totBase, 2),
            'total_optimistic_kes' => round($totOpt, 2),
            'rows' => $rows,
        ];
    }

    public function accountingSummary(string $scope = 'platform', ?int $userId = null): array
    {
        $q = AccountingEntry::query()->where('scope', $scope);
        if ($userId !== null) {
            $q->where('user_id', $userId);
        }

        $income = (float) (clone $q)->where('entry_type', 'income')->sum('amount_kes');
        $expenses = (float) (clone $q)->where('entry_type', 'expense')->sum('amount_kes');
        $taxRemitted = (float) (clone $q)->where('entry_type', 'tax_remittance')->sum('amount_kes');
        $outputVat = (float) (clone $q)->where('entry_type', 'income')->sum('vat_kes');
        $inputVat = (float) (clone $q)->where('entry_type', 'expense')->sum('vat_kes');
        $whtAccrued = (float) (clone $q)->sum('wht_kes');

        return [
            'total_income_kes' => round($income, 2),
            'total_expenses_kes' => round($expenses, 2),
            'net_profit_kes' => round($income - $expenses, 2),
            'output_vat_kes' => round($outputVat, 2),
            'input_vat_kes' => round($inputVat, 2),
            'net_vat_payable_kes' => round($outputVat - $inputVat, 2),
            'wht_accrued_kes' => round($whtAccrued, 2),
            'tax_remitted_kes' => round($taxRemitted, 2),
        ];
    }

    /**
     * Kenya KRA Tax Calculator Suite:
     * - vat (16% standard, exclusive or inclusive)
     * - tot (Turnover Tax 3% for KES 1M–25M annual turnover)
     * - corporate (30% resident corporate income tax)
     * - withholding (3% / 5% / 10% / 15% / 20%)
     * - paye (Monthly Kenya PAYE bands + SHIF 2.75% + Housing Levy 1.5% + NSSF KES 2,160 - Personal Relief KES 2,400)
     */
    public function calculateKraTax(string $type, float $amountKes, array $opts = []): array
    {
        $amountKes = max(0, $amountKes);

        if ($type === 'vat') {
            $mode = $opts['vat_mode'] ?? 'exclusive';
            $rate = (float) ($opts['rate'] ?? 16) / 100;
            if ($mode === 'inclusive') {
                $net = round($amountKes / (1 + $rate), 2);
                $vat = round($amountKes - $net, 2);
                $gross = round($amountKes, 2);
            } else {
                $net = round($amountKes, 2);
                $vat = round($amountKes * $rate, 2);
                $gross = round($net + $vat, 2);
            }

            return ['type' => 'VAT ('.($rate * 100).'%)', 'mode' => $mode, 'net_kes' => $net, 'tax_kes' => $vat, 'gross_kes' => $gross];
        }

        if ($type === 'tot') {
            $tax = round($amountKes * 0.03, 2);

            return ['type' => 'Turnover Tax (TOT 3%)', 'turnover_kes' => round($amountKes, 2), 'tax_kes' => $tax, 'net_after_tax_kes' => round($amountKes - $tax, 2)];
        }

        if ($type === 'corporate') {
            $expenses = max(0, (float) ($opts['expenses_kes'] ?? 0));
            $taxable = max(0, $amountKes - $expenses);
            $rate = ((float) ($opts['rate'] ?? 30)) / 100;
            $tax = round($taxable * $rate, 2);

            return [
                'type' => 'Corporate Income Tax ('.($rate * 100).'%)',
                'gross_revenue_kes' => round($amountKes, 2),
                'deductible_expenses_kes' => round($expenses, 2),
                'taxable_profit_kes' => round($taxable, 2),
                'tax_kes' => $tax,
                'net_after_tax_kes' => round($taxable - $tax, 2),
            ];
        }

        if ($type === 'withholding') {
            $ratePct = (float) ($opts['rate'] ?? 5);
            $tax = round($amountKes * ($ratePct / 100), 2);

            return ['type' => "Withholding Tax ({$ratePct}%)", 'gross_kes' => round($amountKes, 2), 'tax_kes' => $tax, 'net_payable_to_vendor_kes' => round($amountKes - $tax, 2)];
        }

        // Monthly Kenya Resident Individual PAYE (Finance Act 2023/2024 bands)
        $nssf = min(2160.0, round($amountKes * 0.06, 2));
        $shif = max(300.0, round($amountKes * 0.0275, 2));
        $housingLevy = round($amountKes * 0.015, 2);
        $taxable = max(0.0, $amountKes - $nssf - $shif - $housingLevy);

        $grossTax = 0.0;
        $rem = $taxable;
        $bands = [
            [24000, 0.10],
            [8333, 0.25],
            [467667, 0.30],
            [300000, 0.325],
            [PHP_FLOAT_MAX, 0.35],
        ];
        foreach ($bands as [$cap, $r]) {
            if ($rem <= 0) {
                break;
            }
            $slice = min($rem, $cap);
            $grossTax += $slice * $r;
            $rem -= $slice;
        }
        $personalRelief = 2400.0;
        $paye = max(0.0, round($grossTax - $personalRelief, 2));
        $netPay = round($amountKes - $paye - $nssf - $shif - $housingLevy, 2);

        return [
            'type' => 'Monthly PAYE (Kenya Resident)',
            'gross_salary_kes' => round($amountKes, 2),
            'nssf_kes' => $nssf,
            'shif_kes' => $shif,
            'housing_levy_kes' => $housingLevy,
            'taxable_pay_kes' => round($taxable, 2),
            'personal_relief_kes' => $personalRelief,
            'tax_kes' => $paye,
            'net_take_home_kes' => $netPay,
        ];
    }
}
