<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Services\Platform\RouterHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reseller overview (13.03): analytics (revenue, sessions, clients, top packages, sites) plus the
 * system-health picture (router status tiles, payment methods, SMS sender, platform subscription).
 * Nothing here is management — every list stays on its dedicated section page.
 */
final class ResellerOverviewController extends Controller
{
    public function __construct(private readonly ResellerTenantResolver $tenants) {}

    public function show(Request $request, RouterHealthService $routerHealth): JsonResponse
    {
        $tenant = $this->tenants->resolve($request, ['reseller', 'reseller_admin', 'owner', 'agent']);
        $reseller = DB::table('resellers')->where('id', $tenant)->first();
        $now = now();
        $today = $now->toDateString();
        $from30 = $now->copy()->subDays(29)->toDateString().' 00:00:00';
        $from60 = $now->copy()->subDays(59)->toDateString().' 00:00:00';
        $from14 = $now->copy()->subDays(13)->toDateString().' 00:00:00';
        $prev30Start = $now->copy()->subDays(59)->toDateString().' 00:00:00';
        $prev30End = $now->copy()->subDays(30)->toDateString().' 23:59:59';

        $payments = DB::table('billing_payments')->where('reseller_id', $tenant)->where('created_at', '>=', $from60)->get(['status', 'provider', 'amount_minor', 'currency', 'internet_package_id', 'isp_client_id', 'created_at']);
        $succeeded = $payments->where('status', 'succeeded')->values();
        $inRange = static fn ($ts, $from, $to) => $ts >= $from && $ts <= $to;
        $last30 = $succeeded->filter(static fn ($p) => $p->created_at >= $from30);
        $prev30 = $succeeded->filter(static fn ($p) => $inRange($p->created_at, $prev30Start, $prev30End));
        $todaySum = (int) $last30->where('created_at', '>=', $today.' 00:00:00')->sum('amount_minor');
        $yesterday = $now->copy()->subDay()->toDateString();
        $yesterdaySum = (int) $succeeded->filter(static fn ($p) => str_starts_with((string) $p->created_at, $yesterday))->sum('amount_minor');

        $byDay = [];
        for ($i = 29; $i >= 0; $i--) { $day = $now->copy()->subDays($i)->toDateString(); $byDay[$day] = ['date' => $day, 'minor' => 0, 'payments' => 0]; }
        foreach ($last30 as $p) { $d = substr((string) $p->created_at, 0, 10); if (isset($byDay[$d])) { $byDay[$d]['minor'] += (int) $p->amount_minor; $byDay[$d]['payments']++; } }

        $sessions = DB::table('client_sessions')->where('reseller_id', $tenant)->where('created_at', '>=', $from14)->get(['id', 'isp_client_id', 'isp_router_id', 'status', 'paid_until', 'bytes_in', 'bytes_out', 'created_at']);
        $activeNow = (int) DB::table('client_sessions')->where('reseller_id', $tenant)->where('status', 'active')->where('paid_until', '>', $now)->count();
        $expiring48h = (int) DB::table('client_sessions')->where('reseller_id', $tenant)->where('status', 'active')->whereBetween('paid_until', [$now, $now->copy()->addHours(48)])->count();
        $sessionsByDay = [];
        for ($i = 13; $i >= 0; $i--) { $day = $now->copy()->subDays($i)->toDateString(); $sessionsByDay[$day] = ['date' => $day, 'sessions' => 0]; }
        foreach ($sessions as $s) { $d = substr((string) $s->created_at, 0, 10); if (isset($sessionsByDay[$d])) { $sessionsByDay[$d]['sessions']++; } }
        $started7 = $sessions->filter(static fn ($s) => $s->created_at >= $now->copy()->subDays(6)->toDateString().' 00:00:00')->count();
        $startedPrev7 = $sessions->filter(static fn ($s) => $inRange((string) $s->created_at, $now->copy()->subDays(13)->toDateString().' 00:00:00', $now->copy()->subDays(7)->toDateString().' 23:59:59'))->count();

        $clientsTotal = (int) DB::table('isp_clients')->where('reseller_id', $tenant)->count();
        $newClients7 = (int) DB::table('isp_clients')->where('reseller_id', $tenant)->where('created_at', '>=', $now->copy()->subDays(6)->toDateString().' 00:00:00')->count();
        $newClientsPrev7 = (int) DB::table('isp_clients')->where('reseller_id', $tenant)->whereBetween('created_at', [$now->copy()->subDays(13)->toDateString().' 00:00:00', $now->copy()->subDays(7)->toDateString().' 23:59:59'])->count();
        $payingClients = $last30->pluck('isp_client_id')->filter()->unique()->count();

        $topPackages = [];
        if ($last30->isNotEmpty()) {
            $names = DB::table('internet_packages')->whereIn('id', $last30->pluck('internet_package_id')->filter()->unique()->all())->pluck('name', 'id');
            foreach ($last30->groupBy('internet_package_id') as $packageId => $rows) {
                $topPackages[] = ['id' => $packageId ? (int) $packageId : null, 'name' => (string) ($names[$packageId] ?? 'Voucher / manual'), 'sales' => count($rows), 'minor' => (int) $rows->sum('amount_minor')];
            }
            usort($topPackages, static fn ($a, $b) => $b['minor'] <=> $a['minor']);
            $topPackages = array_slice($topPackages, 0, 5);
        }

        $routers = DB::table('isp_routers')->where('reseller_id', $tenant)->get(['id', 'name', 'sales_point_id'])->keyBy('id');
        $points = DB::table('sales_points')->where('reseller_id', $tenant)->pluck('name', 'id');
        $bySite = [];
        foreach ($sessions->filter(static fn ($s) => $s->isp_router_id !== null)->groupBy('isp_router_id') as $routerId => $rows) {
            $pointId = $routers[$routerId]?->sales_point_id;
            $label = $pointId ? ($points[$pointId] ?? 'Site #'.$pointId) : 'Routers without a site';
            $bySite[$label] = ($bySite[$label] ?? 0) + count($rows);
        }
        arsort($bySite);

        // Charts (round 4): what customers paid with, when they connect, and how the client base splits by status.
        $byProvider = [];
        foreach ($last30 as $p) { $key = (string) ($p->provider ?: 'other'); $byProvider[$key] = ($byProvider[$key] ?? 0) + (int) $p->amount_minor; }
        arsort($byProvider);
        $byProvider = array_map(static fn ($label, $minor) => ['label' => $label, 'minor' => $minor], array_keys($byProvider), $byProvider);
        $byHour = array_fill(0, 24, 0);
        foreach ($sessions as $s) { $byHour[max(0, min(23, (int) substr((string) $s->created_at, 11, 2)))]++; }
        $clientsByStatus = DB::table('isp_clients')->where('reseller_id', $tenant)->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status')
            ->map(static fn ($n, $status) => ['label' => (string) $status, 'count' => (int) $n])->values()->all();

        $routersHealth = $routerHealth->rows($tenant);
        $summary = $routerHealth->summary($routersHealth);

        // Payment methods this reseller has switched on for its customers (globally enabled catalogue rows only).
        $methods = DB::table('payment_method_catalog as c')->leftJoin('reseller_payment_methods as a', static function ($j) use ($tenant) { $j->on('a.payment_method_catalog_id', '=', 'c.id')->where('a.reseller_id', '=', $tenant); })
            ->where('c.globally_enabled', true)->where('a.enabled', true)->orderBy('c.category')->orderBy('c.name')->get(['c.code', 'c.name', 'c.category'])
            ->map(static fn ($m) => ['code' => (string) $m->code, 'label' => (string) $m->name, 'category' => (string) $m->category])->values()->all();
        $providerLabels = ['vertext' => 'Vertext', 'africas_talking' => "Africa's Talking"];
        $resellerSmsProvider = DB::table('sms_provider_settings')->where('scope_key', 'reseller:'.$tenant)->where('enabled', true)->where('is_active', true)->value('provider');
        if ($resellerSmsProvider !== null) {
            $smsProvider = $providerLabels[$resellerSmsProvider] ?? (string) $resellerSmsProvider;
        } else {
            $platformSmsProviders = DB::table('sms_provider_settings')->where('scope_key', 'platform')->where('enabled', true)->where('is_active', true)
                ->whereIn('provider', array_keys($providerLabels))->orderBy('provider')->pluck('provider')->all();
            $platformLabels = array_map(static fn ($provider) => $providerLabels[$provider] ?? (string) $provider, $platformSmsProviders);
            $smsProvider = count($platformLabels) > 1 ? 'Random · '.implode(' / ', $platformLabels) : ($platformLabels[0] ?? null);
        }

        return response()->json([
            'generated_at' => $now->toIso8601String(),
            'currency' => 'KES',
            'analytics' => [
                'revenue' => [
                    'today_minor' => $todaySum, 'yesterday_minor' => $yesterdaySum,
                    'last_30_days_minor' => (int) $last30->sum('amount_minor'), 'previous_30_days_minor' => (int) $prev30->sum('amount_minor'),
                    'trend_percent' => $prev30->sum('amount_minor') > 0 ? (int) round(100 * ((int) $last30->sum('amount_minor') - (int) $prev30->sum('amount_minor')) / (int) $prev30->sum('amount_minor')) : null,
                    'average_payment_minor' => $last30->count() ? (int) round($last30->sum('amount_minor') / $last30->count()) : 0,
                    'by_day' => array_values($byDay),
                    'by_provider' => $byProvider,
                ],
                'payments' => [
                    'succeeded_30d' => $last30->count(), 'failed_30d' => $payments->filter(static fn ($p) => $p->created_at >= $from30 && $p->status === 'failed')->count(),
                    'pending_30d' => $payments->filter(static fn ($p) => $p->created_at >= $from30 && $p->status === 'pending')->count(),
                    'paying_clients_30d' => $payingClients,
                    'arpu_minor' => $payingClients > 0 ? (int) round($last30->sum('amount_minor') / $payingClients) : 0,
                ],
                'sessions' => [
                    'active_now' => $activeNow, 'expiring_48h' => $expiring48h, 'started_7d' => $started7, 'started_previous_7d' => $startedPrev7,
                    'by_day' => array_values($sessionsByDay),
                    'by_hour' => array_values($byHour),
                    'traffic_14d_bytes' => (int) $sessions->sum(static fn ($s) => (int) $s->bytes_in + (int) $s->bytes_out),
                ],
                'clients' => ['total' => $clientsTotal, 'new_7d' => $newClients7, 'new_previous_7d' => $newClientsPrev7, 'by_status' => $clientsByStatus],
                'top_packages' => $topPackages,
                'by_site' => array_map(static fn ($label, $n) => ['label' => (string) $label, 'sessions_14d' => $n], array_keys($bySite), $bySite),
                'packages_live' => (int) DB::table('internet_packages')->where('reseller_id', $tenant)->where('enabled', true)->count(),
            ],
            'health' => [
                'routers' => ['summary' => $summary, 'rows' => $routersHealth],
                'payments' => ['methods' => $methods],
                'messaging' => ['sms_provider' => $smsProvider ?: null],
                'platform' => [
                    'status' => (string) ($reseller->status ?? 'unknown'), 'ends_at' => $reseller->subscription_ends_at ?? null,
                    'days_left' => $reseller->subscription_ends_at ? (int) floor((strtotime((string) $reseller->subscription_ends_at) - $now->getTimestamp()) / 86400) : null,
                    'pending_invoices' => (int) DB::table('platform_invoices')->where('reseller_id', $tenant)->where('status', 'pending')->count(),
                ],
                'snapshots' => ['count' => (int) DB::table('router_config_snapshots')->where('reseller_id', $tenant)->count(), 'last_at' => DB::table('router_config_snapshots')->where('reseller_id', $tenant)->max('created_at')],
            ],
        ]);
    }
}
