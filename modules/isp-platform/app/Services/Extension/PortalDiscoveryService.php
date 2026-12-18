<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;

/**
 * Portal discovery (AJ.01 browsing, AJ.71 usage insights): what to show a client first and why.
 * Pure reads over the reseller's packages and the client's own sessions; every recommendation carries a reason a
 * person can check. No external model, no tracking beyond what the portal already records.
 */
final class PortalDiscoveryService
{
    /**
     * Rank packages for a client (or for a visitor with no history).
     *
     * @param array<int, object|array> $packages the reseller's enabled packages (id, name, price_minor, currency, data_cap_mb, validity_minutes, speed_mbps, stock_limit, stock_sold, category)
     * @param array{client_id?: int, phone?: string}|null $client
     * @return array{items: array<int, array{package_id:int, reason:string, score:int, name:string, price_minor:int, currency:string, validity_minutes:int}>, best:?int, because:string}
     */
    public static function recommend(int $resellerId, array $packages, ?array $client = null): array
    {
        // callers may pass rows as arrays (query builder ->get()->all() mapped) or as objects - normalise once here
        $packages = array_values(array_map(static fn ($p): object => (object) $p, $packages));
        if ($packages === []) { return ['items' => [], 'best' => null, 'because' => 'No package is available right now.']; }
        $clientId = (int) ($client['client_id'] ?? 0);
        $history = $clientId ? DB::table('billing_payments')->where('reseller_id', $resellerId)->where('isp_client_id', $clientId)->where('status', 'succeeded')->whereNotNull('internet_package_id')
            ->selectRaw('internet_package_id, COUNT(*) n, MAX(created_at) last_at')->groupBy('internet_package_id')->orderByDesc('n')->get() : collect();
        $bestSellers = DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->whereNotNull('internet_package_id')->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('internet_package_id, COUNT(*) n')->groupBy('internet_package_id')->orderByDesc('n')->get()->keyBy('internet_package_id');
        $items = [];
        foreach ($packages as $p) {
            $id = (int) $p->id; $score = 0; $reasons = [];
            $limit = (int) ($p->stock_limit ?? 0); $sold = (int) ($p->stock_sold ?? 0);
            if ($limit > 0 && $sold >= $limit) { continue; }
            $h = $history->firstWhere('internet_package_id', $id);
            if ($h) { $score += 40 + min(20, (int) $h->n * 2); $reasons[] = 'you bought this '.((int) $h->n === 1 ? 'once' : (int) $h->n.' times'); }
            if ($clientId && ! $h) {
                $last = $history->first();
                if ($last) {
                    $lastP = collect($packages)->firstWhere('id', (int) $last->internet_package_id);
                    if ($lastP && (int) $p->data_cap_mb > (int) $lastP->data_cap_mb && (int) $p->price_minor >= (int) $lastP->price_minor && (int) $p->price_minor <= (int) $lastP->price_minor * 2) { $score += 25; $reasons[] = 'the next size up from the one you usually buy'; }
                }
            }
            $bs = $bestSellers->get($id);
            if ($bs && (int) $bs->n >= 3) { $score += 15; $reasons[] = 'bought '.$bs->n.' times this month by other clients'; }
            if ($reasons === []) { $score += 10; $reasons[] = 'available now'; }
            $items[] = ['package_id' => $id, 'reason' => implode(', ', $reasons), 'score' => $score, 'name' => (string) ($p->name ?? ''), 'price_minor' => (int) ($p->price_minor ?? 0), 'currency' => (string) ($p->currency ?? 'KES'), 'validity_minutes' => (int) ($p->validity_minutes ?? 0)];
        }
        if ($items === []) { return ['items' => [], 'best' => null, 'because' => 'Every package is sold out right now.']; }
        usort($items, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $top = $items[0];
        return ['items' => $items, 'best' => $top['package_id'], 'because' => 'Recommended because '.$top['reason'].'.'];
    }

    /**
     * Usage facts for a client over the last N days, in plain numbers and one sentence.
     * @return array{sessions:int, data_mb:int, avg_mb_per_day:float, peak_hour:?int, days_active:int, last_package:?string, remaining_mb:?int, paid_until:?string, summary:string}
     */
    public static function usageInsights(int $resellerId, ?int $clientId, int $days = 30): array
    {
        $out = ['sessions' => 0, 'data_mb' => 0, 'avg_mb_per_day' => 0.0, 'peak_hour' => null, 'days_active' => 0, 'last_package' => null, 'remaining_mb' => null, 'paid_until' => null, 'summary' => 'No session recorded yet.'];
        if (! $clientId) { return $out; }
        $sessions = DB::table('client_sessions')->where('reseller_id', $resellerId)->where('isp_client_id', $clientId)->where('created_at', '>=', now()->subDays(max(1, min(90, $days))))->get();
        if ($sessions->isEmpty()) { return $out; }
        $out['sessions'] = $sessions->count();
        $out['data_mb'] = (int) round($sessions->sum(static fn ($s) => ((int) $s->bytes_in + (int) $s->bytes_out) / 1048576));
        $out['avg_mb_per_day'] = round($out['data_mb'] / max(1, $days), 1);
        $hours = []; $activeDays = [];
        foreach ($sessions as $s) { $d = \Illuminate\Support\Carbon::parse($s->created_at); $hours[$d->format('H')] = ($hours[$d->format('H')] ?? 0) + 1; $activeDays[$d->format('Y-m-d')] = true; }
        arsort($hours); $out['peak_hour'] = array_key_first($hours) !== null ? (int) array_key_first($hours) : null;
        $out['days_active'] = count($activeDays);
        $last = $sessions->sortByDesc('created_at')->first();
        $out['paid_until'] = $last->paid_until ?? null;
        if ($last->billing_payment_id) {
            $p = DB::table('billing_payments')->where('id', $last->billing_payment_id)->first();
            if ($p?->internet_package_id) { $out['last_package'] = (string) (DB::table('internet_packages')->where('id', $p->internet_package_id)->value('name') ?? null); }
        }
        $out['remaining_mb'] = $last->paid_until && \Illuminate\Support\Carbon::parse($last->paid_until)->isFuture() && $out['last_package'] ? null : null;
        $out['summary'] = $out['sessions'].' session(s) using '.$out['data_mb'].' MB in '.$days.' days ('.$out['avg_mb_per_day'].' MB a day), mostly around '.($out['peak_hour'] !== null ? str_pad((string) $out['peak_hour'], 2, '0', STR_PAD_LEFT).':00' : 'no fixed hour').($out['last_package'] ? '; last package '.$out['last_package'] : '').'.';
        return $out;
    }
}
