<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CsvSanitizer;
use App\Services\Tenancy\ResellerTenantResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ReportController extends Controller
{
    private function tenant(Request $r): int
    {
        return app(ResellerTenantResolver::class)->resolve($r,['reseller','reseller_admin','owner','agent']);
    }
    private function range(Request $r): array
    {
        $d=$r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from=$d['from'] ?? now()->subDays(29)->toDateString(); $to=$d['to'] ?? now()->toDateString();
        abort_if((strtotime($to)-strtotime($from))/86400>365,422,'Report date ranges cannot exceed 366 calendar days.');
        return [$from,$to];
    }
    public function revenue(Request $request)
    {
        $tenant=$this->tenant($request); [$from,$to]=$this->range($request);
        $base=DB::table('billing_payments')->where('reseller_id',$tenant)->whereBetween('created_at',[$from.' 00:00:00',$to.' 23:59:59']);
        $summary=(clone $base)->selectRaw("status, currency, COUNT(*) as count, SUM(amount_minor) as amount_minor")->groupBy('status','currency')->get();
        $daily=(clone $base)->selectRaw("DATE(created_at) as day, currency, SUM(CASE WHEN status='succeeded' THEN amount_minor ELSE 0 END) as collected_minor, COUNT(*) as payment_count")->groupBy('day','currency')->orderBy('day')->get();
        return response()->json(['from'=>$from,'to'=>$to,'summary'=>$summary,'daily'=>$daily]);
    }
    public function usage(Request $request)
    {
        $tenant=$this->tenant($request); [$from,$to]=$this->range($request);
        $stats=DB::table('client_sessions')->where('reseller_id',$tenant)->whereBetween('created_at',[$from.' 00:00:00',$to.' 23:59:59'])->selectRaw('COUNT(*) as sessions, COUNT(DISTINCT isp_client_id) as clients, SUM(bytes_in) as bytes_in, SUM(bytes_out) as bytes_out')->first();
        $byRouter=DB::table('client_sessions as s')->leftJoin('isp_routers as r',function($join){$join->on('r.id','=','s.isp_router_id')->on('r.reseller_id','=','s.reseller_id');})->where('s.reseller_id',$tenant)->whereBetween('s.created_at',[$from.' 00:00:00',$to.' 23:59:59'])->selectRaw("COALESCE(r.name,'Unassigned') as router, COUNT(*) as sessions, SUM(s.bytes_in+s.bytes_out) as bytes_total")->groupBy('r.name')->get();
        return response()->json(['from'=>$from,'to'=>$to,'totals'=>$stats,'routers'=>$byRouter]);
    }
    public function exportUsage(Request $request)
    {
        $tenant=$this->tenant($request); [$from,$to]=$this->range($request);
        $query=DB::table('client_sessions as s')->leftJoin('isp_routers as r',function($join){$join->on('r.id','=','s.isp_router_id')->on('r.reseller_id','=','s.reseller_id');})
            ->where('s.reseller_id',$tenant)->whereBetween('s.created_at',[$from.' 00:00:00',$to.' 23:59:59'])
            ->selectRaw("DATE(s.created_at) as day, COALESCE(r.name,'Unassigned') as router, COUNT(*) as sessions, SUM(s.bytes_in) as bytes_in, SUM(s.bytes_out) as bytes_out")
            ->groupBy('day','r.name')->orderBy('day')->orderBy('router');
        return response()->streamDownload(static function() use($query){
            $out=fopen('php://output','w'); fputcsv($out,['day','router','sessions','bytes_in','bytes_out','bytes_total']);
            foreach($query->cursor() as $row) fputcsv($out,CsvSanitizer::row([$row->day,$row->router,$row->sessions,$row->bytes_in,$row->bytes_out,(int)$row->bytes_in+(int)$row->bytes_out]));
            fclose($out);
        },'usage-report.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public const BREAKDOWNS = ['router' => 'Revenue per router', 'sales_point' => 'Revenue per sales point', 'package' => 'Revenue per package', 'provider' => 'Revenue per payment method', 'hour' => 'Takings by hour of day', 'weekday' => 'Takings by weekday'];

    /** Collected revenue grouped by a dimension (13.06/13.07). Succeeded payments only; sessions/payments are attributed through the payment's session. */
    private function breakdownQuery(Request $request, int $tenant, string $groupBy)
    {
        [$from, $to] = $this->range($request);
        $q = DB::table('billing_payments as p')->where('p.reseller_id', $tenant)->where('p.status', 'succeeded')->whereBetween('p.created_at', [$from.' 00:00:00', $to.' 23:59:59']);
        $sessionJoin = static function ($j) use ($tenant): void { $j->on('s.billing_payment_id', '=', 'p.id')->where('s.reseller_id', $tenant); };
        $routerJoin = static function ($j): void { $j->on('r.id', '=', 's.isp_router_id')->on('r.reseller_id', '=', 's.reseller_id'); };
        $select = match ($groupBy) {
            'router' => $q->leftJoin('client_sessions as s', $sessionJoin)->leftJoin('isp_routers as r', $routerJoin)
                ->groupBy('r.name')->orderByDesc('collected_minor')->selectRaw("COALESCE(r.name, 'Unassigned') as label, COUNT(DISTINCT p.id) as payment_count, SUM(p.amount_minor) as collected_minor"),
            'sales_point' => $q->leftJoin('client_sessions as s', $sessionJoin)->leftJoin('isp_routers as r', $routerJoin)
                ->leftJoin('sales_points as sp', 'sp.id', '=', 'r.sales_point_id')
                ->groupBy('sp.name')->orderByDesc('collected_minor')->selectRaw("COALESCE(sp.name, 'Unassigned') as label, COUNT(DISTINCT p.id) as payment_count, SUM(p.amount_minor) as collected_minor"),
            'package' => $q->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')->groupBy('pk.name')->orderByDesc('collected_minor')->selectRaw("COALESCE(pk.name, 'Removed package') as label, COUNT(*) as payment_count, SUM(p.amount_minor) as collected_minor"),
            'provider' => $q->groupBy('p.provider')->orderByDesc('collected_minor')->selectRaw('p.provider as label, COUNT(*) as payment_count, SUM(p.amount_minor) as collected_minor'),
            'hour' => $q->groupBy('hour')->orderBy('hour')->selectRaw("HOUR(p.created_at) as hour, COUNT(*) as payment_count, SUM(p.amount_minor) as collected_minor"),
            'weekday' => $q->groupByRaw('DAYOFWEEK(p.created_at)')->orderByRaw('DAYOFWEEK(p.created_at)')->selectRaw("DAYOFWEEK(p.created_at) as dow, MAX(DAYNAME(p.created_at)) as label, COUNT(*) as payment_count, SUM(p.amount_minor) as collected_minor"),
            default => abort(422, 'Unknown report dimension.'),
        };
        return $select;
    }

    public function breakdown(Request $request)
    {
        $d = $request->validate(['group_by' => 'required|in:'.implode(',', array_keys(self::BREAKDOWNS))]);
        $tenant = $this->tenant($request); [$from, $to] = $this->range($request);
        $rows = $this->breakdownQuery($request, $tenant, $d['group_by'])->get()->map(static function ($row) use ($d): array {
            return ['label' => $d['group_by'] === 'hour' ? sprintf('%02d:00', (int)$row->hour) : (string)$row->label, 'payment_count' => (int)$row->payment_count, 'collected_minor' => (int)$row->collected_minor];
        })->values();
        return response()->json([
            'from' => $from, 'to' => $to, 'group_by' => $d['group_by'], 'rows' => $rows,
            'totals' => ['collected_minor' => (int)$rows->sum('collected_minor'), 'payment_count' => (int)$rows->sum('payment_count')],
            'dimensions' => self::BREAKDOWNS,
        ]);
    }

    public function exportBreakdown(Request $request)
    {
        $d = $request->validate(['group_by' => 'required|in:'.implode(',', array_keys(self::BREAKDOWNS))]);
        $tenant = $this->tenant($request); [$from, $to] = $this->range($request);
        $rows = $this->breakdownQuery($request, $tenant, $d['group_by'])->get();
        return response()->streamDownload(static function () use ($rows, $d, $from, $to): void {
            $out = fopen('php://output', 'w'); fputcsv($out, ['period_from', 'period_to', 'group_by', 'label', 'payment_count', 'collected_minor']);
            foreach ($rows as $row) { fputcsv($out, CsvSanitizer::row([$from, $to, $d['group_by'], $row->label, $row->payment_count, $row->collected_minor])); }
            fclose($out);
        }, 'revenue-breakdown-'.$d['group_by'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Best-selling bundles, peak hours and top clients/routers for the period (13.06). */
    public function top(Request $request)
    {
        $tenant = $this->tenant($request); [$from, $to] = $this->range($request);
        [$fromTs, $toTs] = [$from.' 00:00:00', $to.' 23:59:59'];
        $paid = static fn() => DB::table('billing_payments as p')->where('p.reseller_id', $tenant)->where('p.status', 'succeeded')->whereBetween('p.created_at', [$fromTs, $toTs]);
        $packages = $paid()->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')->groupBy('pk.id', 'pk.name')->orderByDesc('sold')->limit(10)
            ->selectRaw("COALESCE(pk.name, 'Removed package') as package, COUNT(*) as sold, SUM(p.amount_minor) as collected_minor")->get();
        $hours = $paid()->groupBy('hour')->orderBy('hour')->selectRaw('HOUR(p.created_at) as hour, COUNT(*) as payment_count, SUM(p.amount_minor) as collected_minor')->get();
        $peak = $hours->sortByDesc('payment_count')->first();
        $clients = $paid()->join('isp_clients as c', static function ($j) { $j->on('c.id', '=', 'p.isp_client_id')->on('c.reseller_id', '=', 'p.reseller_id'); })
            ->groupBy('c.id', 'c.name', 'c.phone')->orderByDesc('collected_minor')->limit(10)->selectRaw('COALESCE(c.name, c.phone) as client, c.phone, COUNT(*) as payment_count, SUM(p.amount_minor) as collected_minor')->get();
        $routers = $paid()->leftJoin('client_sessions as s', static function ($j) use ($tenant) { $j->on('s.billing_payment_id', '=', 'p.id')->where('s.reseller_id', $tenant); })
            ->leftJoin('isp_routers as r', static function ($j) { $j->on('r.id', '=', 's.isp_router_id')->on('r.reseller_id', '=', 's.reseller_id'); })
            ->groupBy('r.name')->orderByDesc('collected_minor')->selectRaw("COALESCE(r.name, 'Unassigned') as router, COUNT(DISTINCT p.id) as payment_count, SUM(p.amount_minor) as collected_minor")->get();
        return response()->json(['from' => $from, 'to' => $to, 'best_selling_packages' => $packages, 'hours' => $hours, 'peak_hour' => $peak, 'top_clients' => $clients, 'routers' => $routers]);
    }

    private function reconciliationQuery(Request $request,int $tenant)
    {
        $d=$request->validate(['search'=>'nullable|string|max:120','provider'=>'nullable|string|max:40','status'=>'nullable|in:pending,processing,expired','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','per_page'=>'sometimes|integer|min:1|max:100']);
        if(!empty($d['from']) && !empty($d['to'])) abort_if((strtotime($d['to'])-strtotime($d['from']))/86400>365,422,'Report date ranges cannot exceed 366 calendar days.');
        $q=DB::table('billing_payments as p')->join('isp_clients as c','c.id','=','p.isp_client_id')->whereColumn('c.reseller_id','p.reseller_id')->where('p.reseller_id',$tenant)->whereIn('p.status',['pending','processing','expired']);
        if(!empty($d['search'])) { $term=$d['search']; $q->where(function($x) use($term){$x->where('p.reference','like','%'.$term.'%')->orWhere('p.provider_reference','like','%'.$term.'%')->orWhere('c.phone','like','%'.$term.'%');}); }
        if(!empty($d['provider'])) $q->where('p.provider',$d['provider']); if(!empty($d['status'])) $q->where('p.status',$d['status']);
        if(!empty($d['from'])) $q->whereDate('p.created_at','>=',$d['from']); if(!empty($d['to'])) $q->whereDate('p.created_at','<=',$d['to']);
        return $q;
    }
    public function reconciliation(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->reconciliationQuery($request,$tenant);
        return $query->select(['p.reference','p.provider_reference','p.provider','p.amount_minor','p.currency','p.status','p.created_at','c.phone'])->orderBy('p.created_at')->paginate((int)$request->input('per_page',20))->withQueryString();
    }
    public function exportReconciliation(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->reconciliationQuery($request,$tenant)->select(['p.reference','p.provider_reference','p.provider','p.amount_minor','p.currency','p.status','p.created_at','c.phone'])->orderBy('p.created_at');
        return response()->streamDownload(static function() use($query){$out=fopen('php://output','w');fputcsv($out,['reference','provider_reference','provider','amount_minor','currency','status','created_at','phone']);foreach($query->cursor() as $row)fputcsv($out,CsvSanitizer::row([$row->reference,$row->provider_reference,$row->provider,$row->amount_minor,$row->currency,$row->status,$row->created_at,$row->phone]));fclose($out);},'payment-reconciliation.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    /** Filtered, tenant-scoped payment history with non-sensitive callback correlation only. */
    private function paymentHistoryQuery(Request $request, int $tenant): array
    {
        $d = $request->validate([
            'search' => 'nullable|string|max:120',
            'provider' => 'nullable|string|max:40',
            'status' => 'nullable|string|max:32',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
        $from = $d['from'] ?? now()->subDays(29)->toDateString();
        $to = $d['to'] ?? now()->toDateString();
        abort_if((strtotime($to) - strtotime($from)) / 86400 > 365, 422, 'Payment-history date ranges cannot exceed 366 calendar days.');

        $query = DB::table('billing_payments as p')
            ->leftJoin('isp_clients as c', function ($join): void {
                $join->on('c.id', '=', 'p.isp_client_id')->on('c.reseller_id', '=', 'p.reseller_id');
            })
            ->leftJoin('internet_packages as pk', function ($join): void {
                $join->on('pk.id', '=', 'p.internet_package_id')->on('pk.reseller_id', '=', 'p.reseller_id');
            })
            ->where('p.reseller_id', $tenant)
            ->whereBetween('p.created_at', [$from.' 00:00:00', $to.' 23:59:59']);

        if (! empty($d['search'])) {
            $term = trim($d['search']);
            $query->where(function ($where) use ($term): void {
                $where->where('p.reference', 'like', '%'.$term.'%')
                    ->orWhere('p.provider_reference', 'like', '%'.$term.'%')
                    ->orWhere('c.phone', 'like', '%'.$term.'%');
            });
        }
        if (! empty($d['provider'])) { $query->where('p.provider', $d['provider']); }
        if (! empty($d['status'])) { $query->where('p.status', $d['status']); }

        $related = DB::table('webhook_inbox as w')->whereColumn('w.billing_payment_id', 'p.id');
        $query->select([
            'p.id', 'p.reference', 'p.provider_reference', 'p.provider', 'p.status', 'p.amount_minor', 'p.currency', 'p.created_at',
            'c.phone', 'pk.name as package',
        ])->addSelect([
            'webhook_count' => (clone $related)->selectRaw('COUNT(*)'),
            'latest_webhook_status' => (clone $related)->orderByDesc('w.created_at')->orderByDesc('w.id')->limit(1)->select('w.processing_status'),
            'latest_webhook_at' => (clone $related)->orderByDesc('w.created_at')->orderByDesc('w.id')->limit(1)->select('w.created_at'),
        ]);

        return [$query, $from, $to];
    }

    public function paymentHistory(Request $request)
    {
        $tenant = $this->tenant($request);
        [$query] = $this->paymentHistoryQuery($request, $tenant);
        return $query->orderByDesc('p.created_at')->orderByDesc('p.id')
            ->paginate((int) $request->input('per_page', 20))->withQueryString();
    }

    public function exportPayments(Request $request)
    {
        $tenant = $this->tenant($request);
        [$query] = $this->paymentHistoryQuery($request, $tenant);
        $query->orderByDesc('p.created_at')->orderByDesc('p.id');
        return response()->streamDownload(static function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['reference', 'provider_reference', 'provider', 'status', 'amount_minor', 'currency', 'created_at', 'phone', 'package', 'webhook_count', 'latest_webhook_status', 'latest_webhook_at']);
            foreach ($query->cursor() as $row) {
                fputcsv($out, CsvSanitizer::row([$row->reference, $row->provider_reference, $row->provider, $row->status, $row->amount_minor, $row->currency, $row->created_at, $row->phone, $row->package, $row->webhook_count, $row->latest_webhook_status, $row->latest_webhook_at]));
            }
            fclose($out);
        }, 'billing-payments.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
