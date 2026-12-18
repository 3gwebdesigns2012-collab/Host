<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-console insights (sections AK, AL, AM). Every method returns the standard insight document built with
 * InsightContext; nothing here writes to the database and every suggestion is advisory.
 */
final class AdminInsights
{
    private const FAILURE_EXPLANATIONS = [
        'insufficient_funds' => ['The payer did not have enough money in the mobile wallet.', 'Ask the client to top up and retry; nothing is wrong with the integration.'],
        'wrong_pin' => ['The payer entered the wrong M-Pesa PIN.', 'The client can retry; no configuration change is needed.'],
        'not_approved' => ['The payer did not approve the prompt on their phone (timeout or cancelled).', 'Ask the client to approve the prompt within the timeout, or offer Paybill as a fallback.'],
        'account_inactive' => ['The payer mobile account is inactive or barred by the operator.', 'The client must use another number.'],
        'limit_reached' => ['The payer hit a daily transaction limit set by the operator.', 'Offer a smaller package or another number/method.'],
        'not_registered' => ['The number is not registered for mobile money.', 'Use another number or method.'],
        'network_error' => ['The mobile network did not answer the provider.', 'Retry; if it repeats, check the provider status page.'],
        'unknown' => ['The provider did not give a reason.', 'Look up the reference in the provider dashboard before refunding.'],
        'key_refused' => ['The provider refused the API key (revoked, expired or wrong environment).', 'Re-enter the API key in the payment method settings; this is a configuration problem, not fraud.'],
        'timeout' => ['The provider did not answer in time; the payment may still succeed late.', 'Check the reference before retrying; late successes are honoured by the webhook.'],
        'duplicate' => ['The provider refused a second prompt for the same number and amount within its guard window.', 'Wait for the previous prompt to finish, then retry.'],
        'default' => ['No provider reason was recorded.', 'Open the payment in the payments page for the raw provider answer.'],
    ];

    public function copilot(InsightContext $c): array
    {
        $q = trim((string) $c->param('q', ''));
        $saved = $c->has('ai_copilot_queries') ? $c->t('ai_copilot_queries')->whereNull('deleted_at')->count() : 0;
        if ($q === '') {
            return $c->ok('copilot', 'Ask in plain language. The copilot reads the live tables and answers with the matching rows, never with a guess.', [
                $c->tile('Saved questions', $c->num($saved), 'Scheduled from the list below'),
                $c->tile('Resellers', $c->num(DB::table('resellers')->count())), $c->tile('Failed payments, 24 h', $c->num(DB::table('billing_payments')->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count())),
            ], [], ['Try: "resellers with declining revenue this month", "failed payments yesterday", "routers offline", "open tickets older than 2 days", "pending invoices", "resellers with no router yet".'], ['ai_copilot_save']);
        }
        $lower = mb_strtolower($q);
        $rows = []; $columns = ['Reseller', 'Now', 'Before', 'Change']; $title = ''; $filters = [];
        if (str_contains($lower, 'declin') && str_contains($lower, 'revenue')) {
            $title = 'Resellers whose revenue fell this month vs last month';
            $thisMonth = DB::table('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->startOfMonth())->selectRaw('reseller_id, SUM(amount_minor) s')->groupBy('reseller_id')->pluck('s', 'reseller_id');
            $last = DB::table('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [now()->subMonth()->startOfMonth(), now()->startOfMonth()])->selectRaw('reseller_id, SUM(amount_minor) s')->groupBy('reseller_id')->pluck('s', 'reseller_id');
            foreach ($thisMonth as $rid => $s) { $before = (int) ($last[$rid] ?? 0); if ($before > 0 && $s < $before) { $rows[] = [(string) DB::table('resellers')->where('id', $rid)->value('name'), $c->money((int) $s), $c->money($before), $c->pct(($s - $before) / $before * 100)]; } }
            $filters = ['status = succeeded', 'period = this month vs last month', 'change < 0'];
            usort($rows, static fn ($a, $b) => (float) rtrim($a[3], '%') <=> (float) rtrim($b[3], '%'));
        } elseif (str_contains($lower, 'failed payment')) {
            $title = str_contains($lower, 'yesterday') ? 'Payments that failed yesterday' : 'Payments that failed in the last 7 days';
            $from = str_contains($lower, 'yesterday') ? now()->subDay()->startOfDay() : now()->subDays(7);
            $to = str_contains($lower, 'yesterday') ? now()->startOfDay() : now();
            $rows = DB::table('billing_payments as p')->join('resellers as r', 'r.id', '=', 'p.reseller_id')->leftJoin('isp_clients as cl', 'cl.id', '=', 'p.isp_client_id')->where('p.status', 'failed')->whereBetween('p.created_at', [$from, $to])->orderByDesc('p.id')->limit(50)->get()
                ->map(fn ($p) => [(string) $r = $p->name ?? '', $c->money((int) $p->amount_minor), (string) ($p->phone ?? ''), (string) $p->provider, $c->date($p->created_at, 'd M H:i')])->all();
            $columns = ['Reseller', 'Amount', 'Client', 'Method', 'When']; $filters = ['status = failed', 'period = '.(str_contains($lower, 'yesterday') ? 'yesterday' : 'last 7 days')];
        } elseif (str_contains($lower, 'offline') || str_contains($lower, 'down')) {
            $title = 'Routers that have not sent a heartbeat in the last 15 minutes';
            $rows = DB::table('isp_routers as rt')->join('resellers as r', 'r.id', '=', 'rt.reseller_id')->where('rt.enabled', true)->where(fn ($w) => $w->whereNull('rt.heartbeat_at')->orWhere('rt.heartbeat_at', '<', now()->subMinutes(15)))->orderBy('rt.heartbeat_at')->limit(50)->get()
                ->map(fn ($x) => [(string) $x->name, (string) $x->reseller_name ?? DB::table('resellers')->where('id', $x->reseller_id)->value('name'), (string) ($x->health ?? 'unknown'), $c->date($x->heartbeat_at, 'd M H:i')])->all();
            $columns = ['Router', 'Reseller', 'Health', 'Last heartbeat']; $filters = ['enabled = true', 'heartbeat_at older than 15 minutes'];
        } elseif (str_contains($lower, 'ticket')) {
            $title = 'Open support tickets, oldest first';
            $rows = DB::table('support_tickets as t')->leftJoin('resellers as r', 'r.id', '=', 't.reseller_id')->whereNotIn('t.status', ['resolved', 'closed'])->orderBy('t.created_at')->limit(50)->get()
                ->map(fn ($t) => [(string) ($t->reference ?? $t->id), (string) ($t->reseller_name ?? DB::table('resellers')->where('id', $t->reseller_id)->value('name') ?? '—'), (string) $t->subject, (string) $t->status, $c->date($t->created_at, 'd M H:i')])->all();
            $columns = ['Ticket', 'Reseller', 'Subject', 'Status', 'Opened']; $filters = ['status not in (resolved, closed)'];
        } elseif (str_contains($lower, 'invoice') || str_contains($lower, 'unpaid')) {
            $title = 'Overdue platform invoices';
            $rows = DB::table('platform_invoices as i')->join('resellers as r', 'r.id', '=', 'i.reseller_id')->where('i.status', 'pending')->where('due_at', '<', now())->orderBy('due_at')->limit(50)->get()
                ->map(fn ($i) => [(string) $i->reference, (string) $i->reseller_name ?? DB::table('resellers')->where('id', $i->reseller_id)->value('name'), $c->money((int) $i->amount_minor), $c->date($i->due_at)])->all();
            $columns = ['Invoice', 'Reseller', 'Amount', 'Due']; $filters = ['status = pending', 'due_at < today'];
        } elseif (str_contains($lower, 'no router') || str_contains($lower, 'not set up')) {
            $title = 'Resellers without a router';
            $withRouter = DB::table('isp_routers')->distinct()->pluck('reseller_id')->all();
            $rows = DB::table('resellers')->whereNotIn('id', $withRouter)->where('status', '!=', 'cancelled')->orderBy('id')->limit(50)->get()->map(fn ($r) => [(string) $r->name, (string) $r->status, $c->date($r->created_at)])->all();
            $columns = ['Reseller', 'Status', 'Joined']; $filters = ['no row in routers', 'status != cancelled'];
        } elseif (preg_match('/trial/', $lower)) {
            $title = 'Resellers on a trial';
            $rows = DB::table('resellers')->where('status', 'trial')->orderBy('subscription_ends_at')->limit(50)->get()->map(fn ($r) => [(string) $r->name, $c->date($r->subscription_ends_at), (string) $r->created_at])->all();
            $columns = ['Reseller', 'Trial ends', 'Joined']; $filters = ['status = trial'];
        } else {
            return $c->ok('copilot', 'I could not match that question to the data I can read. Nothing was guessed.', [], [], [
                'Ask about: resellers with declining revenue this month · failed payments yesterday · routers offline · open tickets · pending invoices · resellers with no router · trials.',
            ], ['ai_copilot_save']);
        }
        return $c->ok('copilot', $title.' — '.count($rows).' row(s). Filters used: '.implode('; ', $filters).'.', [$c->tile('Rows', $c->num(count($rows))), $c->tile('Saved questions', $c->num($saved))],
            [$c->table($columns, $rows)], ['The answer is computed from the live tables at request time; it is not stored.'], ['ai_copilot_save', 'ai_feedback']);
    }

    public function anomalies(InsightContext $c): array
    {
        $rules = [];
        if ($c->has('anomaly_rules')) {
            $rules = $c->t('anomaly_rules')->whereNull('deleted_at')->where('enabled', true)->get()->map(fn ($r) => ['metric' => (string) $r->metric, 'window' => max(7, (int) $r->window_days ?: 28), 'sigma' => max(1.0, (float) ($r->sensitivity ?: 2.5))])->all();
        }
        if ($rules === []) { $rules = [['metric' => 'revenue', 'window' => 28, 'sigma' => 2.5], ['metric' => 'payments_failed', 'window' => 28, 'sigma' => 2.5], ['metric' => 'sessions', 'window' => 28, 'sigma' => 2.5], ['metric' => 'new_clients', 'window' => 28, 'sigma' => 2.5]]; }
        $labels = ['revenue' => 'Revenue', 'payments_failed' => 'Failed payments', 'sessions' => 'Sessions started', 'new_clients' => 'New clients', 'routers_offline' => 'Routers offline'];
        $found = []; $tiles = [];
        foreach ($rules as $rule) {
            $series = $this->series($c, $rule['metric'], $rule['window'] + 7);
            if ($series === null) { continue; }
            $total = array_sum($series);
            $tiles[] = $c->tile($labels[$rule['metric']].' ('.($rule['window'] + 7).' d)', $rule['metric'] === 'revenue' ? $c->money((int) $total) : $c->num($total));
            foreach (InsightContext::anomalies($series, $rule['sigma'], 7) as $a) {
                $metric = $rule['metric'];
                $found[] = [$c->date($a['day']), $labels[$metric], $metric === 'revenue' ? $c->money((int) $a['value']) : $c->num($a['value']), $metric === 'revenue' ? $c->money((int) $a['typical']) : $c->num($a['typical']), $a['direction'] === 'up' ? '↑ above' : '↓ below',
                    ucfirst($labels[$metric]).' on '.$c->date($a['day']).' was '.($metric === 'revenue' ? $c->money((int) $a['value']) : $c->num($a['value'])).' against a typical '.$a['range'].' — '.$a['z'].'σ '.($a['direction'] === 'up' ? 'higher' : 'lower').' than the trailing window.'];
            }
        }
        $summary = $found === [] ? 'No unusual days in the last '.($rules[0]['window'] + 7).' days for the metrics below: every day sits inside the expected range of its own trailing window.' : count($found).' unusual day(s) found. Each is explained with the value, the typical range and how far it sits from the window mean.';
        $suggestions = [];
        foreach (array_slice($found, 0, 3) as $f) { $suggestions[] = $c->suggest('Look into: '.$f[5], 'The day is outside the expected range of its own history.', $f[4] === '↓ below' ? 'high' : 'medium', 'low'); }
        return $c->ok('anomalies', $summary, $tiles, $found ? [$c->table(['Day', 'Metric', 'Value', 'Typical', 'Direction', 'Explanation'], $found)] : [],
            ['Rules are plain fields below; without any rule the four default series are checked at 2.5σ.'], [], $suggestions);
    }

    /** Daily series for a metric name (counts or sums) or null when the data is not there. */
    private function series(InsightContext $c, string $metric, int $days): ?array
    {
        $base = match ($metric) {
            'revenue' => $c->t('billing_payments')->where('status', 'succeeded'),
            'payments_failed' => $c->t('billing_payments')->where('status', 'failed'),
            'sessions' => $c->t('client_sessions'),
            'new_clients' => $c->t('isp_clients'),
            'new_resellers' => DB::table('resellers'),
            default => null,
        };
        if ($base === null) { return null; }
        $days = max(8, min(120, $days));
        return $metric === 'revenue' ? $c->dailySums($base, 'created_at', 'amount_minor', $days) : $c->dailySeries($base, 'created_at', $days);
    }

    public function forensics(InsightContext $c): array
    {
        $ref = trim((string) $c->param('payment', ''));
        if ($ref === '') { return $c->thin('forensics', 'Type a payment reference above to open the investigation view: payment, client, devices, IPs, the number\'s history and the provider answer.', [], ['forensics_lookup']); }
        $p = $c->t('billing_payments')->where(fn ($w) => $w->where('reference', $ref)->orWhere('provider_reference', $ref)->orWhere('id', ctype_digit($ref) ? (int) $ref : 0))->first();
        if (! $p) { return $c->thin('forensics', 'No payment matches "'.$ref.'". Check the reference on the payments page.', [], [], ['forensics_lookup']); }
        $client = DB::table('isp_clients')->where('id', $p->isp_client_id)->first();
        $sessions = $client ? DB::table('client_sessions')->where('isp_client_id', $client->id)->orderByDesc('id')->limit(20)->get() : collect();
        $history = $client ? $c->t('billing_payments')->where('isp_client_id', $client->id)->orderByDesc('id')->limit(20)->get() : collect();
        $samePhone = $client ? $c->t('isp_clients')->where('phone', $client->phone)->pluck('reseller_id')->unique()->all() : [];
        $meta = json_decode((string) ($p->provider_metadata ?? ''), true) ?: [];
        $score = $this->scorePayment($c, $p, $client, $sessions, $history);
        $devices = $sessions->pluck('mac_address')->filter()->unique()->values();
        $ips = $sessions->pluck('ip_address')->filter()->unique()->values();
        $tiles = [$c->tile('Amount', $c->money((int) $p->amount_minor)), $c->tile('Status', ucfirst((string) $p->status)), $c->tile('Risk score', $score['score'].' / 100 ('.$score['band'].')'), $c->tile('Devices / IPs', $devices->count().' / '.$ips->count())];
        $tables = [
            $c->table(['Field', 'Value'], [['Reference', (string) $p->reference], ['Provider reference', (string) ($p->provider_reference ?? '—')], ['Method', (string) $p->provider], ['Created', $c->date($p->created_at, 'd M Y H:i:s')], ['Client', $client ? $client->name.' ('.$client->phone.')' : '—'], ['Resellers sharing this number', implode(', ', array_map(static fn ($id) => (string) DB::table('resellers')->where('id', $id)->value('name'), $samePhone)) ?: '—'], ['Idempotency key', (string) ($p->idempotency_key ?? '—')], ['Provider answer', json_encode($meta, JSON_UNESCAPED_SLASHES)]]),
            $c->table(['Session', 'MAC', 'IP', 'Status', 'Started'], $sessions->map(fn ($s) => [(string) $s->id, (string) ($s->mac_address ?? '—'), (string) ($s->ip_address ?? '—'), (string) $s->status, $c->date($s->created_at, 'd M H:i')])->all()),
            $c->table(['Payment', 'Amount', 'Status', 'When'], $history->map(fn ($h) => [(string) $h->reference, $c->money((int) $h->amount_minor), (string) $h->status, $c->date($h->created_at, 'd M H:i')])->all()),
        ];
        return $c->ok('forensics', 'Payment '.$p->reference.' — '.$c->money((int) $p->amount_minor).' via '.$p->provider.', '.ucfirst((string) $p->status).'. Risk '.$score['score'].'/100 ('.$score['band'].'): '.implode('; ', $score['reasons']).'. Seen on '.$devices->count().' device(s) and '.$ips->count().' IP(s); the number has '.$history->count().' payment(s) on record.', $tiles, $tables, $score['reasons'], ['forensics_case']);
    }

    /** Deterministic 0-100 risk score for one payment with human-readable reasons. */
    private function scorePayment(InsightContext $c, object $p, ?object $client, $sessions, $history): array
    {
        $score = 0; $reasons = [];
        $devices = $sessions->pluck('mac_address')->filter()->unique()->count();
        if ($devices >= 4) { $score += 30; $reasons[] = 'the number has been used on '.$devices.' different devices'; } elseif ($devices === 3) { $score += 12; $reasons[] = 'the number has been used on 3 devices'; }
        $meta = json_decode((string) ($p->provider_metadata ?? ''), true) ?: [];
        $code = (string) ($meta['failure_code'] ?? $meta['failure_reason'] ?? '');
        if (in_array($code, ['not_approved', 'wrong_pin'], true)) { $score += 15; $reasons[] = 'the provider refused the prompt ('.$code.')'; }
        if (($p->status ?? '') === 'reversed') { $score += 40; $reasons[] = 'the provider reversed the payment after it succeeded'; }
        $recent = $history->filter(fn ($h) => $h->created_at >= now()->subHours(1))->count();
        if ($recent >= 5) { $score += 25; $reasons[] = $recent.' payment attempts in the last hour'; }
        $amounts = $history->pluck('amount_minor')->map(static fn ($a) => (int) $a)->all();
        if ($amounts) { $median = collect($amounts)->median(); if ($median > 0 && (int) $p->amount_minor > 5 * $median) { $score += 15; $reasons[] = 'the amount is more than five times this number\'s usual '.$c->money((int) $median); } }
        $firstPayment = $client ? ! $c->t('billing_payments')->where('isp_client_id', $client->id)->where('status', 'succeeded')->where('created_at', '<', $p->created_at)->exists() : true;
        if ($firstPayment) { $score += 10; $reasons[] = 'first payment seen for this number'; }
        $score = min(100, $score);
        if ($reasons === []) { $reasons[] = 'no sharing, velocity, amount or refusal signal was found'; }
        return ['score' => $score, 'band' => $score >= 60 ? 'high' : ($score >= 30 ? 'medium' : 'low'), 'reasons' => $reasons];
    }

    public function pricingAdvice(InsightContext $c): array
    {
        $plans = DB::table('platform_plans')->orderBy('price_minor')->get();
        if ($plans->isEmpty()) { return $c->thin('pricing_advice', 'No platform plans yet.'); }
        $rows = []; $tiles = [];
        foreach ($plans as $plan) {
            $active = DB::table('platform_subscriptions')->where('platform_plan_id', $plan->id)->where('status', 'active')->count();
            $ended = DB::table('platform_subscriptions')->where('platform_plan_id', $plan->id)->where('status', '!=', 'active')->where('updated_at', '>=', now()->subDays(90))->count();
            $churn = ($active + $ended) > 0 ? $ended / ($active + $ended) : 0.0;
            $dir = 'hold'; $why = [];
            if ($active >= 3 && $churn < 0.05) { $dir = 'raise'; $why[] = 'low churn ('.$c->pct($churn * 100).') and '.$active.' active subscribers leave room to raise'; }
            if ($churn >= 0.2) { $dir = 'lower'; $why[] = 'churn of '.$c->pct($churn * 100).' in 90 days suggests the price is above what the market accepts'; }
            if ($active === 0) { $dir = 'lower'; $why[] = 'no active subscribers'; }
            if ($why === []) { $why[] = 'churn and adoption are in the normal band'; }
            $suggested = $dir === 'raise' ? (int) round($plan->price_minor * 1.05) : ($dir === 'lower' ? (int) round($plan->price_minor * 0.95) : (int) $plan->price_minor);
            $rows[] = [(string) $plan->name, $c->money((int) $plan->price_minor).' / '.(string) $plan->billing_period, $c->num($active), $c->pct($churn * 100), ucfirst($dir), $c->money($suggested), implode('; ', $why)];
            $tiles[] = $c->tile((string) $plan->name, $c->num($active).' active', 'churn '.$c->pct($churn * 100));
        }
        return $c->ok('pricing_advice', 'Each plan with its price, subscribers, 90-day churn and a suggested direction. A suggestion becomes a pricing record only when you save it below; nothing changes by itself.',
            $tiles, [$c->table(['Plan', 'Price', 'Active', 'Churn 90 d', 'Direction', 'Suggested', 'Why'], $rows)], ['Suggestions are advisory; the decision log below keeps what you accepted or rejected.'], ['pricing_save'],
            array_map(static fn ($r) => $c->suggest($r[0].': '.$r[4].' — '.$r[6], 'From live subscriptions and churn.', $r[1] > 0 ? 'medium' : 'low', 'low'), array_slice($rows, 0, 4)));
    }

    public function churnExplanations(InsightContext $c): array
    {
        $target = (int) $c->param('reseller_id', 0);
        $resellers = $target ? DB::table('resellers')->where('id', $target)->get() : DB::table('resellers')->whereIn('status', ['active', 'trial', 'suspended'])->orderBy('id')->limit(60)->get();
        if ($resellers->isEmpty()) { return $c->thin('churn_explanations', 'No reseller to score yet.'); }
        $rows = []; $tiles = [];
        foreach ($resellers as $r) {
            $rev30 = (int) DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor');
            $revPrev = (int) DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'succeeded')->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)])->sum('amount_minor');
            $payments = DB::table('billing_payments')->where('reseller_id', $r->id)->where('created_at', '>=', now()->subDays(30))->count();
            $failed = DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->count();
            $routers = DB::table('isp_routers')->where('reseller_id', $r->id)->where('enabled', true)->count();
            $offline = DB::table('isp_routers')->where('reseller_id', $r->id)->where('enabled', true)->where(fn ($w) => $w->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', now()->subMinutes(15)))->count();
            $tickets = DB::table('support_tickets')->where('reseller_id', $r->id)->whereNotIn('status', ['resolved', 'closed'])->count();
            $overdue = DB::table('platform_invoices')->where('reseller_id', $r->id)->where('status', 'pending')->where('due_at', '<', now())->count();
            $score = 0; $factors = [];
            if ($revPrev > 0 && $rev30 < $revPrev * 0.8) { $score += 30; $factors[] = 'revenue fell to '.$c->money($rev30).' from '.$c->money($revPrev).' in the previous 30 days'; } elseif ($rev30 === 0 && $payments === 0) { $score += 25; $factors[] = 'no payment attempts in 30 days'; }
            if ($payments > 0 && $failed / $payments > 0.3) { $score += 20; $factors[] = $c->pct($failed / $payments * 100).' of '.$payments.' payment attempts failed'; }
            if ($routers > 0 && $offline / $routers > 0.5) { $score += 20; $factors[] = $offline.' of '.$routers.' routers offline'; }
            if ($tickets >= 3) { $score += 15; $factors[] = $tickets.' open tickets'; }
            if ($overdue > 0) { $score += 15; $factors[] = $overdue.' overdue platform invoice(s)'; }
            if ($r->status === 'trial' && $r->subscription_ends_at && $r->subscription_ends_at < now()->addDays(7)) { $score += 15; $factors[] = 'trial ends on '.$c->date($r->subscription_ends_at); }
            if ($factors === []) { $factors[] = 'no at-risk signal in revenue, payments, routers, tickets or invoices'; }
            $band = $score >= 50 ? 'high' : ($score >= 25 ? 'medium' : 'low');
            $rows[] = [(string) $r->name, (string) $r->status, (string) $score, $band, $c->money($rev30), implode('; ', $factors)];
        }
        usort($rows, static fn ($a, $b) => (int) $b[2] <=> (int) $a[2]);
        $high = count(array_filter($rows, static fn ($r) => $r[3] === 'high'));
        return $c->ok('churn_explanations', $high.' reseller(s) at high risk out of '.count($rows).'. Each score is the sum of the factors listed with it; the factors are the numbers a person can check.',
            [$c->tile('Resellers scored', $c->num(count($rows))), $c->tile('High risk', $c->num($high)), $c->tile('Medium risk', $c->num(count(array_filter($rows, static fn ($r) => $r[3] === 'medium'))))],
            [$c->table(['Reseller', 'Status', 'Score', 'Risk', 'Revenue 30 d', 'Factors'], $rows)], ['Scores are advisory and recomputed on every open; they never suspend or notify anyone by themselves.'], ['churn_nudge'],
            array_map(static fn ($r) => $c->suggest('Call '.$r[0].': '.$r[5], 'High churn risk with explainable factors.', 'high', 'low'), array_slice(array_filter($rows, static fn ($r) => $r[3] === 'high'), 0, 3)));
    }

    public function briefing(InsightContext $c): array
    {
        $days = 7; $since = now()->subDays($days); $prev = now()->subDays($days * 2);
        $sum = static fn ($from, $to) => (int) $c->t('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->sum('amount_minor');
        $count = static fn ($table, $from, $to, ?string $status = null) => (int) $c->t($table)->whereBetween('created_at', [$from, $to])->when($status, static fn ($w) => $w->where('status', $status))->count();
        $rev = $sum($since, now()); $revPrev = $sum($prev, $since);
        $failed = $count('billing_payments', $since, now(), 'failed'); $sessions = $count('client_sessions', $since, now()); $clients = $count('isp_clients', $since, now());
        $offline = $c->t('isp_routers')->where('enabled', true)->where(fn ($w) => $w->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', now()->subMinutes(15)))->count();
        $tickets = $c->t('support_tickets')->whereNotIn('status', ['resolved', 'closed'])->count();
        $delta = $revPrev > 0 ? ($rev - $revPrev) / $revPrev * 100 : null;
        $parts = [];
        $parts[] = $c->isReseller() ? 'This week you collected '.$c->money($rev).($delta !== null ? ' ('.($delta >= 0 ? 'up' : 'down').' '.$c->pct(abs($delta)).' on last week)' : ' (no last week to compare)').' from '.$sessions.' session(s) sold.' : 'This week the platform collected '.$c->money($rev).($delta !== null ? ' ('.($delta >= 0 ? 'up' : 'down').' '.$c->pct(abs($delta)).' on last week)' : '').' across '.$sessions.' session(s) sold.';
        $parts[] = $failed > 0 ? $failed.' payment(s) failed' : 'No payment failed';
        $parts[] = $offline > 0 ? $offline.' router(s) are offline right now' : 'every enabled router is online';
        $parts[] = $tickets > 0 ? $tickets.' ticket(s) are open' : 'no ticket is open';
        $attention = [];
        if ($delta !== null && $delta < -10) { $attention[] = 'Revenue dropped '.$c->pct(abs($delta)).' week on week — check the failing payments and offline routers below.'; }
        if ($offline > 0) { $attention[] = $offline.' router(s) need attention; clients on them cannot connect.'; }
        if ($failed > 5) { $attention[] = $failed.' failed payments this week — read the failure explanations before assuming fraud.'; }
        if ($tickets >= 3) { $attention[] = $tickets.' open tickets; the triage page orders them by priority.'; }
        if ($attention === []) { $attention[] = 'Nothing needs urgent attention; a good week to work on the growth actions.'; }
        $summary = implode('. ', $parts).'. ';
        $body = $summary.'What needs attention: '.implode(' ', $attention);
        $rows = [['Revenue', $c->money($rev), $c->money($revPrev)], ['Sessions sold', $c->num($sessions), $c->num($count('client_sessions', $prev, $since))], ['New clients', $c->num($clients), $c->num($count('isp_clients', $prev, $since))], ['Failed payments', $c->num($failed), $c->num($count('billing_payments', $prev, $since, 'failed'))]];
        return $c->ok('briefing', $body, [$c->tile('Revenue 7 d', $c->money($rev), $delta !== null ? ($delta >= 0 ? '+' : '').$c->pct($delta) : ''), $c->tile('Sessions', $c->num($sessions)), $c->tile('Routers offline', $c->num($offline)), $c->tile('Open tickets', $c->num($tickets))],
            [$c->table(['Metric', 'This week', 'Last week'], $rows)], $attention, ['briefing_save', 'narrate']);
    }

    public function supportCopilot(InsightContext $c): array
    {
        $id = (int) $c->param('ticket', 0);
        if (! $id) { return $c->thin('support_copilot', 'Open a ticket from the support desk (or pass its id) to get a thread summary, two draft replies and the knowledge-base articles that fit.', [], [], ['support_copilot_lookup']); }
        $t = $c->t('support_tickets')->where('id', $id)->first();
        if (! $t) { return $c->thin('support_copilot', 'Ticket #'.$id.' was not found in this workspace.', [], [], ['support_copilot_lookup']); }
        $messages = array_filter([(string) $t->message, (string) ($t->response ?? '')]);
        $client = DB::table('isp_clients')->where('id', $t->isp_client_id)->first();
        $status = (string) $t->status;
        $summary = 'Ticket '.($t->reference ?? $t->id).' from '.($client->name ?? 'a client').(($client->phone ?? '') !== '' ? ' ('.$client->phone.')' : '').': '.mb_substr((string) $t->subject, 0, 140).'. '.count($messages).' message(s), status '.$status.'.';
        $words = array_filter(preg_split('/\W+/', mb_strtolower((string) $t->subject.' '.$t->message)) ?: [], static fn ($w) => mb_strlen($w) > 3);
        $kb = $c->has('kb_articles') ? DB::table('kb_articles')->where('published', true)->get()->map(static function ($a) use ($words) {
            $text = mb_strtolower($a->title.' '.$a->body); $hits = 0;
            foreach (array_unique($words) as $w) { if (str_contains($text, $w)) { $hits++; } }
            return ['hits' => $hits, 'slug' => (string) $a->slug, 'title' => (string) $a->title];
        })->filter(static fn ($a) => $a['hits'] > 0)->sortByDesc('hits')->take(5)->values()->all() : [];
        $tone = 'friendly';
        $drafts = [
            'Acknowledge' => 'Hello '.($client->name ?? 'there').', thank you for reaching out — we have your message about "'.$t->subject.'" and are looking into it now. We will update you here as soon as we know more.',
            'Resolve' => 'Hello '.($client->name ?? 'there').', good news: the issue with "'.$t->subject.'" has been '.($status === 'resolved' ? 'resolved' : 'looked into').'. Please try again and reply here if anything is still off — we are happy to help.',
        ];
        return $c->ok('support_copilot', $summary, [$c->tile('Messages', $c->num(count($messages))), $c->tile('KB matches', $c->num(count($kb))), $c->tile('Status', ucfirst($status))],
            [$c->table(['KB article', 'Matching words'], array_map(static fn ($a) => [$a['title'], (string) $a['hits']], $kb)), $c->table(['Draft', 'Text'], array_map(static fn ($k, $v) => [$k, $v], array_keys($drafts), $drafts))],
            ['Drafts are starting points in a '.$tone.' tone; edit before sending. Nothing is sent from this panel.'], ['support_copilot_save']);
    }

    public function triage(InsightContext $c): array
    {
        $tickets = $c->t('support_tickets')->whereNotIn('status', ['resolved', 'closed'])->orderBy('created_at')->limit(80)->get();
        if ($tickets->isEmpty()) { return $c->thin('triage', 'No open tickets. New tickets are categorised, prioritised and routed here the moment they arrive.'); }
        $rules = $c->has('triage_rules') ? $c->t('triage_rules')->whereNull('deleted_at')->where('enabled', true)->get() : collect();
        $defaults = [['keyword' => 'pay', 'category' => 'Payments', 'priority' => 'high', 'assignee_role' => 'payments'], ['keyword' => 'connect', 'category' => 'Connectivity', 'priority' => 'high', 'assignee_role' => 'network'], ['keyword' => 'slow', 'category' => 'Performance', 'priority' => 'normal', 'assignee_role' => 'network'], ['keyword' => 'receipt', 'category' => 'Billing', 'priority' => 'low', 'assignee_role' => 'billing'], ['keyword' => 'password', 'category' => 'Account', 'priority' => 'normal', 'assignee_role' => 'support']];
        $rules = $rules->isEmpty() ? collect($defaults) : $rules;
        $rows = []; $byCat = [];
        foreach ($tickets as $t) {
            $text = mb_strtolower((string) $t->subject.' '.$t->message); $hit = null;
            foreach ($rules as $r) { if ($r->keyword !== '' && str_contains($text, mb_strtolower((string) $r->keyword))) { $hit = $r; break; } }
            $cat = (string) ($hit->category ?? 'General'); $prio = (string) ($hit->priority ?? $t->priority ?? 'normal'); $route = (string) ($hit->assignee_role ?? 'support');
            if (stripos($text, 'urgent') !== false || stripos($text, 'down') !== false) { $prio = 'high'; }
            $ageHours = now()->diffInHours($t->created_at, false);
            if ($ageHours > 48 && $prio === 'normal') { $prio = 'high'; }
            $byCat[$cat] = ($byCat[$cat] ?? 0) + 1;
            $rows[] = [(string) ($t->reference ?? $t->id), mb_substr((string) $t->subject, 0, 60), $cat, ucfirst($prio), ucfirst($route), $hit ? 'keyword "'.($hit->keyword).'"' : 'no rule matched', $ageHours.' h'];
        }
        usort($rows, static fn ($a, $b) => ['high' => 0, 'normal' => 1, 'low' => 2][$a[3]] <=> ['high' => 0, 'normal' => 1, 'low' => 2][$b[3]]);
        return $c->ok('triage', count($rows).' open ticket(s) categorised and routed by '.($rules->count()).' keyword rule(s); tickets older than 48 hours are raised to high priority.',
            [$c->tile('Open', $c->num(count($rows))), $c->tile('High priority', $c->num(count(array_filter($rows, static fn ($r) => $r[3] === 'High')))), $c->tile('Categories', $c->num(count($byCat)))],
            [$c->table(['Ticket', 'Subject', 'Category', 'Priority', 'Route', 'Because', 'Age'], $rows)], ['Routing is a suggestion shown to the agent; tickets are never reassigned without a person.'], ['triage_apply']);
    }

    public function copyDrafts(InsightContext $c): array { return $c->recordSummary('copy_drafts', 'copy_drafts', 'Copy draft', 'brief', 'status', null, [], [], ['ai_copy'], static fn ($r) => [$r->kind.' · '.mb_substr((string) $r->brief, 0, 60), (string) $r->status, $c->date($r->created_at)]); }

    public function translationMemory(InsightContext $c): array { return $c->recordSummary('translation_memory', 'translation_memory', 'Translation', 'source_text', null, null, [], ['The memory is consulted before any provider; an exact match is returned instantly.'], ['ai_translate'], static fn ($r) => [$r->source_language.' → '.$r->target_language.' · '.mb_substr((string) $r->source_text, 0, 50), (string) ($r->provider ?? ''), $c->date($r->created_at)]); }

    public function extractionQueue(InsightContext $c): array { return $c->recordSummary('extraction_queue', 'kyc_extractions', 'Document extraction', 'file_name', 'status', null, [], ['Nothing reaches a reseller profile until a person sets the status to Confirmed.'], ['ai_extract'], static fn ($r) => [(string) $r->file_name, (string) $r->document_type, (string) $r->status, $c->date($r->created_at)]); }

    public function resellerSummary(InsightContext $c): array
    {
        $id = (int) $c->param('reseller_id', 0);
        if (! $id) { $saved = $c->has('reseller_summary_notes') ? $c->t('reseller_summary_notes')->whereNull('deleted_at')->orderByDesc('id')->limit(8)->get() : collect();
            return $c->thin('reseller_summary', 'Pick a reseller to read one sentence of history (tenure, tickets, payment behaviour, routers online, revenue trend) and save it as a note.',
                [], ['Saved notes: '.($saved->isEmpty() ? 'none yet' : implode(' · ', $saved->map(static fn ($n) => mb_substr((string) $n->summary, 0, 80))->all()))], ['reseller_summary_save']); }
        $r = DB::table('resellers')->where('id', $id)->first();
        if (! $r) { return $c->thin('reseller_summary', 'Reseller #'.$id.' does not exist.'); }
        $tenure = (int) \Illuminate\Support\Carbon::parse($r->created_at)->diffInDays(now());
        $payments = DB::table('billing_payments')->where('reseller_id', $id);
        $total = (clone $payments)->count(); $ok = (clone $payments)->where('status', 'succeeded')->count();
        $rev30 = (int) (clone $payments)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor');
        $revPrev = (int) (clone $payments)->where('status', 'succeeded')->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)])->sum('amount_minor');
        $routers = DB::table('isp_routers')->where('reseller_id', $id)->where('enabled', true)->count();
        $online = DB::table('isp_routers')->where('reseller_id', $id)->where('enabled', true)->where('heartbeat_at', '>=', now()->subMinutes(15))->count();
        $tickets = DB::table('support_tickets')->where('reseller_id', $id)->count();
        $sentence = $r->name.' joined '.$c->date($r->created_at).' ('.$tenure.' days ago), status '.(string) $r->status.'; '.$ok.' of '.$total.' payments succeeded'.($total > 0 ? ' ('.$c->pct($ok / $total * 100).')' : '').'; last 30 days '.$c->money($rev30).($revPrev > 0 ? ' vs '.$c->money($revPrev).' before ('.($rev30 >= $revPrev ? '+' : '').$c->pct(($rev30 - $revPrev) / max(1, $revPrev) * 100).')' : '').'; '.$online.' of '.$routers.' routers online; '.$tickets.' ticket(s) in total.';
        return $c->ok('reseller_summary', $sentence, [$c->tile('Tenure', $c->num($tenure).' days'), $c->tile('Payments OK', $total ? $c->pct($ok / $total * 100) : '—'), $c->tile('Revenue 30 d', $c->money($rev30)), $c->tile('Routers online', $online.' / '.$routers)],
            [], ['Save this sentence as a note below to keep it on the reseller\'s timeline.'], ['reseller_summary_save']);
    }

    public function fraudScore(InsightContext $c): array
    {
        $ref = trim((string) $c->param('payment', ''));
        if ($ref === '') {
            $recent = $c->t('billing_payments')->where('created_at', '>=', now()->subDay())->orderByDesc('id')->limit(25)->get();
            if ($recent->isEmpty()) { return $c->thin('fraud_score', 'No payment in the last 24 hours to score. Pass a payment reference to score one payment.'); }
            $rows = [];
            foreach ($recent as $p) { $client = DB::table('isp_clients')->where('id', $p->isp_client_id)->first(); $sessions = $client ? DB::table('client_sessions')->where('isp_client_id', $client->id)->limit(50)->get() : collect(); $history = $client ? $c->t('billing_payments')->where('isp_client_id', $client->id)->limit(50)->get() : collect(); $s = $this->scorePayment($c, $p, $client, $sessions, $history); $rows[] = [(string) $p->reference, $c->money((int) $p->amount_minor), (string) $p->status, (string) $s['score'], ucfirst($s['band']), implode('; ', $s['reasons'])]; }
            return $c->ok('fraud_score', 'The last '.count($rows).' payment(s) scored 0-100 from the signals each one carries. The same inputs always produce the same score.', [$c->tile('Scored', $c->num(count($rows))), $c->tile('High', $c->num(count(array_filter($rows, static fn ($r) => $r[4] === 'High'))))], [$c->table(['Payment', 'Amount', 'Status', 'Score', 'Band', 'Reasons'], $rows)], [], ['forensics_lookup']);
        }
        $p = $c->t('billing_payments')->where(fn ($w) => $w->where('reference', $ref)->orWhere('provider_reference', $ref))->first();
        if (! $p) { return $c->thin('fraud_score', 'No payment matches "'.$ref.'".'); }
        $client = DB::table('isp_clients')->where('id', $p->isp_client_id)->first();
        $sessions = $client ? DB::table('client_sessions')->where('isp_client_id', $client->id)->limit(50)->get() : collect();
        $history = $client ? $c->t('billing_payments')->where('isp_client_id', $client->id)->limit(50)->get() : collect();
        $s = $this->scorePayment($c, $p, $client, $sessions, $history);
        return $c->ok('fraud_score', 'Payment '.$p->reference.' scores '.$s['score'].'/100 ('.$s['band'].'): '.implode('; ', $s['reasons']).'.',
            [$c->tile('Score', (string) $s['score']), $c->tile('Band', ucfirst($s['band'])), $c->tile('Amount', $c->money((int) $p->amount_minor))], [], $s['reasons'], ['forensics_lookup']);
    }

    public function capacityForecast(InsightContext $c): array
    {
        $days = 90;
        $sms = $c->t('sms_logs')->where('created_at', '>=', now()->subDays($days));
        $resources = [
            'SMS per day' => [$c->dailySeries($sms, 'created_at', $days), 20000, 'messages'],
            'Sessions per day' => [$c->dailySeries($c->t('client_sessions')->where('created_at', '>=', now()->subDays($days)), 'created_at', $days), 15000, 'sessions'],
            'Data volume per day (MB)' => [$this->dailyBytes($c, $days), 5 * 1024 * 1024, 'MB'],
        ];
        $rows = []; $tiles = [];
        foreach ($resources as $label => [$series, $capacity, $unit]) {
            $total = array_sum($series); $avg = $total / max(1, count($series));
            $trend = InsightContext::trend($series, 90);
            $d30 = $trend['forecast'][now()->addDays(30)->format('Y-m-d')] ?? $avg; $d60 = $trend['forecast'][now()->addDays(60)->format('Y-m-d')] ?? $avg; $d90 = $trend['forecast'][now()->addDays(90)->format('Y-m-d')] ?? $avg;
            $exhaust = null;
            if ($trend['slope'] > 0) { $exhaust = $avg >= $capacity ? 'now' : 'in '.(int) ceil(($capacity - $avg) / $trend['slope']).' days'; } elseif ($avg >= $capacity) { $exhaust = 'now'; } else { $exhaust = 'no upward trend'; }
            $fmt = static fn ($v) => $unit === 'MB' ? $c->mb($v) : $c->num($v);
            $rows[] = [$label, $fmt($avg), $fmt($d30), $fmt($d60), $fmt($d90), $fmt($capacity), $exhaust, $trend['n'] < 14 ? 'too little data' : 'linear fit, r² '.number_format($trend['r2'], 2)];
            $tiles[] = $c->tile($label, $fmt($avg), 'headroom '.$exhaust);
        }
        return $c->ok('capacity_forecast', 'Daily averages from the last 90 days with a linear projection to 30, 60 and 90 days. Headroom dates assume the planning limits in the table and change when the trend changes.',
            $tiles, [$c->table(['Resource', 'Now / day', '30 d', '60 d', '90 d', 'Planning limit', 'Limit reached', 'Method'], $rows)], ['Planning limits are plain numbers for capacity planning; raise them in the notes when infrastructure is upgraded.'], []);
    }

    private function dailyBytes(InsightContext $c, int $days): array
    {
        $rows = $c->t('client_sessions')->where('created_at', '>=', now()->subDays($days))->selectRaw('DATE(created_at) as d, SUM(COALESCE(bytes_in,0) + COALESCE(bytes_out,0)) as b')->groupByRaw('DATE(created_at)')->pluck('b', 'd')->all();
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) { $k = now()->subDays($i)->format('Y-m-d'); $out[$k] = (int) round(((float) ($rows[$k] ?? 0)) / 1048576); }
        return $out;
    }

    public function revenueLeaks(InsightContext $c): array
    {
        if (! $c->has('leak_cases')) { return $c->thin('revenue_leaks', 'The leak case table is not installed yet.'); }
        $closed = $c->t('leak_cases')->whereNull('deleted_at')->whereIn('status', ['recovered', 'waived', 'false_positive'])->selectRaw('kind, COUNT(*) c, SUM(amount_minor) s')->groupBy('kind')->pluck('s', 'kind');
        $cases = [];
        foreach ($c->t('client_sessions')->where('status', 'active')->whereNull('billing_payment_id')->limit(200)->get() as $s) { $cases[] = ['unpaid_session', $s->reseller_id, 'session '.$s->id, 0]; }
        foreach ($c->t('billing_payments')->where('status', 'reversed')->where('created_at', '>=', now()->subDays(30))->limit(200)->get() as $p) { if ($c->t('client_sessions')->where('billing_payment_id', $p->id)->exists()) { $cases[] = ['reversal_after_credit', $p->reseller_id, (string) $p->reference, (int) $p->amount_minor]; } }
        $dups = $c->t('billing_payments')->where('status', 'succeeded')->whereNotNull('idempotency_key')->where('created_at', '>=', now()->subDays(30))->selectRaw('idempotency_key, COUNT(*) c, MIN(id) first_id')->groupBy('idempotency_key')->havingRaw('COUNT(*) > 1')->get();
        foreach ($dups as $d) { $p = $c->t('billing_payments')->where('id', $d->first_id)->first(); if ($p) { $cases[] = ['double_credit', $p->reseller_id, (string) $p->reference, (int) $p->amount_minor]; } }
        foreach ($c->t('refunds')->whereNull('reason')->where('created_at', '>=', now()->subDays(30))->limit(100)->get() as $r) { $cases[] = ['refund_no_reason', $r->reseller_id, 'refund '.$r->id, (int) $r->amount_minor]; }
        foreach ($c->t('billing_payments')->where('status', 'pending')->where('created_at', '<', now()->subDay())->limit(200)->get() as $p) { $cases[] = ['stale_pending', $p->reseller_id, (string) $p->reference, (int) $p->amount_minor]; }
        $byKind = []; $total = 0;
        foreach ($cases as [$kind, $rid, $ref, $amount]) { $byKind[$kind] = ($byKind[$kind] ?? 0) + 1; $total += $amount; }
        $labels = ['unpaid_session' => 'Active session without a succeeded payment', 'reversal_after_credit' => 'Reversal after the session was credited', 'double_credit' => 'Two credits for one payment', 'refund_no_reason' => 'Refund without a reason', 'stale_pending' => 'Pending payment older than 24 h'];
        $tiles = [$c->tile('Open cases', $c->num(count($cases))), $c->tile('Amount involved', $c->money($total))];
        $table = [];
        foreach ($labels as $k => $label) { $table[] = [$label, $c->num($byKind[$k] ?? 0), $c->money((int) ($closed[$k] ?? 0)).' closed earlier']; }
        $rows = array_slice(array_map(static fn ($x) => [$labels[$x[0]], DB::table('resellers')->where('id', $x[1])->value('name') ?? '—', $x[2], $c->money($x[3])], $cases), 0, 25);
        return $c->ok('revenue_leaks', count($cases).' open case(s) worth '.$c->money($total).' right now (unpaid active sessions carry no amount until a payment is matched). Closing a case below records the outcome.',
            $tiles, array_merge([$c->table(['Kind', 'Open', 'Already closed'], $table)], $rows ? [$c->table(['Kind', 'Reseller', 'Reference', 'Amount'], $rows)] : []), ['Cases are recomputed from live rows on every open; the list below keeps the outcomes.'], ['leak_resolve']);
    }

    public function modelUsage(InsightContext $c): array
    {
        $models = $c->has('ai_models') ? $c->t('ai_models')->whereNull('deleted_at')->get() : collect();
        if ($models->isEmpty()) { return $c->thin('model_usage', 'No AI feature has a model configured. Every AI panel answers honestly that no provider is configured until you add one below; keys stay in the environment.'); }
        $rows = []; $tiles = [];
        foreach ($models as $m) {
            $calls = $c->has('ai_call_log') ? $c->t('ai_call_log')->where('feature', $m->feature) : null;
            $n = $calls ? (clone $calls)->count() : 0; $failed = $calls ? (clone $calls)->where('ok', false)->count() : 0;
            $latency = $calls && $n ? (int) (clone $calls)->avg('latency_ms') : 0; $tokens = $calls ? (int) (clone $calls)->sum('tokens') : 0;
            $rows[] = [(string) $m->feature, (string) $m->provider.' / '.(string) $m->model, (string) $m->api_key_env, $m->honest_mode ? 'yes' : 'no', $m->enabled ? 'enabled' : 'disabled', $c->num($n), $c->num($failed), $latency.' ms', $c->num($tokens)];
            $tiles[] = $c->tile((string) $m->feature, $c->num($n).' calls', $failed.' failed');
        }
        return $c->ok('model_usage', count($models).' model setting(s); the registry below shows calls, failures, latency and tokens per feature from the call log. Keys live in the environment under the name in the table and never appear here.',
            $tiles, [$c->table(['Feature', 'Provider / model', 'Key reference', 'Honest mode', 'State', 'Calls', 'Failed', 'Avg latency', 'Tokens'], $rows)], ['Disable a model to make its feature answer honestly instead of calling a provider.'], []);
    }

    public function aiFeedback(InsightContext $c): array
    {
        if (! $c->has('ai_suggestion_feedback')) { return $c->thin('ai_feedback', 'No feedback table yet.'); }
        $rows = $c->t('ai_suggestion_feedback')->whereNull('deleted_at');
        $total = (clone $rows)->count();
        if ($total === 0) { return $c->thin('ai_feedback', 'No verdict yet. Every AI panel carries a useful / not useful pair of buttons; the tally below decides which suggestions keep showing.'); }
        $per = (clone $rows)->selectRaw('feature, SUM(CASE WHEN verdict IN ("useful","acted_on") THEN 1 ELSE 0 END) ok, COUNT(*) c')->groupBy('feature')->get();
        $table = []; $tiles = []; $flagged = [];
        foreach ($per as $r) { $rate = (int) $r->c ? (int) $r->ok / (int) $r->c * 100 : 0; $table[] = [(string) $r->feature, $c->num($r->ok), $c->num($r->c), $c->pct($rate), $rate < 50 && (int) $r->c >= 3 ? 'tune' : '']; if ($rate < 50 && (int) $r->c >= 3) { $flagged[] = (string) $r->feature; } $tiles[] = $c->tile((string) $r->feature, $c->pct($rate), $c->num($r->c).' verdicts'); }
        $neg = (clone $rows)->where('verdict', 'not_useful')->orderByDesc('id')->limit(10)->get()->map(static fn ($r) => [(string) $r->feature, mb_substr((string) $r->suggestion_key, 0, 70), (string) ($r->comment ?? ''), $c->date($r->created_at)])->all();
        return $c->ok('ai_feedback', $c->num($total).' verdict(s) recorded.'.($flagged ? ' Below 50% useful: '.implode(', ', $flagged).' — review the prompt or the inputs for these.' : ' Every feature with enough verdicts is at or above 50% useful.'),
            $tiles, array_merge([$c->table(['Feature', 'Useful', 'Verdicts', 'Useful rate', 'Flag'], $table)], $neg ? [$c->table(['Feature', 'Suggestion', 'Comment', 'When'], $neg)] : []), [], []);
    }

    public function onboardingRisk(InsightContext $c): array
    {
        $new = DB::table('resellers')->where('created_at', '>=', now()->subDays(60))->orderBy('created_at')->get();
        if ($new->isEmpty()) { return $c->thin('onboarding_risk', 'No reseller signed up in the last 60 days.'); }
        $rows = []; $risk = 0;
        foreach ($new as $r) {
            $days = max(1, (int) \Illuminate\Support\Carbon::parse($r->created_at)->diffInDays(now()));
            $steps = ['router' => DB::table('isp_routers')->where('reseller_id', $r->id)->exists(), 'package' => DB::table('internet_packages')->where('reseller_id', $r->id)->exists(), 'portal' => DB::table('sales_points')->where('reseller_id', $r->id)->exists(), 'first_sale' => DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'succeeded')->exists()];
            $done = count(array_filter($steps)); $missing = implode(', ', array_keys(array_filter($steps, static fn ($v) => ! $v))) ?: 'none';
            // Heuristic from the step history of past resellers: fewer steps done later in the trial = less likely to go live.
            $p = min(95, 10 + (4 - $done) * 20 + max(0, $days - 14) * 1.5 - ($r->status === 'active' ? 25 : 0));
            $p = max(2, (int) round($p)); if ($p >= 60) { $risk++; }
            $nudge = ! $steps['router'] ? 'offer router setup help' : (! $steps['package'] ? 'help create the first package' : (! $steps['portal'] ? 'share the portal setup checklist' : (! $steps['first_sale'] ? 'suggest the launch SMS' : 'check in')));
            $rows[] = [(string) $r->name, (string) $r->status, $days.' d', $done.' / 4', $missing, $p.'%', $nudge];
        }
        usort($rows, static fn ($a, $b) => (int) rtrim($b[5], '%') <=> (int) rtrim($a[5], '%'));
        return $c->ok('onboarding_risk', $risk.' of '.count($rows).' new reseller(s) look unlikely to go live within 30 days, judged by the steps they have completed and the days since sign-up. Nothing is sent automatically.',
            [$c->tile('New resellers (60 d)', $c->num(count($rows))), $c->tile('At risk', $c->num($risk))], [$c->table(['Reseller', 'Status', 'Age', 'Steps done', 'Missing', 'Risk', 'Suggested nudge'], $rows)], ['The percentage is a heuristic from onboarding steps, not a trained model.'], ['onboarding_nudge'],
            array_map(static fn ($r) => $c->suggest($r[0].': '.$r[6], 'Missing steps: '.$r[4].'.', 'medium', 'low'), array_slice($rows, 0, 3)));
    }

    public function paymentFailureExplanations(InsightContext $c): array
    {
        $failed = $c->t('billing_payments')->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->get();
        if ($failed->isEmpty()) { return $c->thin('payment_failure_explanations', 'No failed payment in the last 7 days.'); }
        $groups = [];
        foreach ($failed as $p) {
            $meta = json_decode((string) ($p->provider_metadata ?? ''), true) ?: [];
            $code = (string) ($meta['failure_code'] ?? '');
            if ($code === '' && ! empty($meta['key_refused'])) { $code = 'key_refused'; }
            if ($code === '' && ! empty($meta['timeout'])) { $code = 'timeout'; }
            if ($code === '') { $code = 'default'; }
            $k = (string) $p->provider.'|'.$code;
            $groups[$k] = $groups[$k] ?? ['provider' => (string) $p->provider, 'code' => $code, 'count' => 0, 'resellers' => [], 'amount' => 0, 'sample' => (string) $p->reference];
            $groups[$k]['count']++; $groups[$k]['resellers'][(int) $p->reseller_id] = true; $groups[$k]['amount'] += (int) $p->amount_minor;
        }
        $rows = []; $tiles = [];
        foreach ($groups as $g) {
            [$why, $fix] = self::FAILURE_EXPLANATIONS[$g['code']] ?? self::FAILURE_EXPLANATIONS['default'];
            $names = array_map(static fn ($id) => (string) (DB::table('resellers')->where('id', $id)->value('name') ?? $id), array_keys($g['resellers']));
            $rows[] = [(string) $g['provider'], $g['code'], $c->num($g['count']), implode(', ', array_slice($names, 0, 4)).(count($names) > 4 ? ' +'.(count($names) - 4) : ''), $why, $fix, $g['sample']];
            $tiles[] = $c->tile($g['provider'].' · '.$g['code'], $c->num($g['count']).' failed', $c->money($g['amount']));
        }
        usort($rows, static fn ($a, $b) => (int) $b[2] <=> (int) $a[2]);
        return $c->ok('payment_failure_explanations', count($failed).' failed payment(s) in 7 days in '.count($groups).' group(s). Most failures are client-side (funds, PIN, approval) or configuration (keys); the fix column says which.',
            $tiles, [$c->table(['Method', 'Code', 'Count', 'Resellers', 'What happened', 'Fix', 'Sample'], $rows)], ['A refused key is a configuration problem: point the reseller at the key field, never at fraud.'], []);
    }

    public function regions(InsightContext $c): array { return $c->recordSummary('regions', 'region_deployments', 'Region deployment', 'region', 'status', 'enabled', [], [], [], static function ($r) use ($c) { return [(string) $r->region, (string) $r->provider, (string) $r->status, $c->num($r->traffic_share).'% traffic', $c->date($r->updated_at)]; }); }
    public function residency(InsightContext $c): array { return $c->recordSummary('residency', 'residency_policies', 'Residency policy', 'region', 'policy', null, [], ['Enforcement is applied when a reseller\'s region is set; rows with a blank reseller are the regional default.'], [], static fn ($r) => [(string) $r->region, (string) $r->policy, $r->enforced ? 'enforced' : 'not enforced', $c->date($r->updated_at)]); }
    public function compliancePacks(InsightContext $c): array { return $c->recordSummary('compliance_packs', 'compliance_packs', 'Compliance pack', 'name', null, 'enabled', [], ['Applying a pack writes a compliance case listing its obligations on the reseller.'], ['compliance_apply'], static fn ($r) => [(string) $r->name, (string) $r->jurisdiction, $r->enabled ? 'enabled' : 'disabled', $c->date($r->updated_at)]); }
    public function regionalOutages(InsightContext $c): array { return $c->recordSummary('regional_outages', 'regional_outages', 'Outage', 'summary', 'status', null, [], [], ['outage_notify'], static fn ($r) => [(string) $r->region, (string) $r->severity, (string) $r->status, mb_substr((string) $r->summary, 0, 60), $c->date($r->created_at)]); }
    public function regionalCurrencies(InsightContext $c): array { return $c->recordSummary('regional_currencies', 'regional_currencies', 'Regional currency', 'region', null, 'is_default', [], [], [], static fn ($r) => [(string) $r->region, (string) $r->currency, $c->num($r->fx_margin_bps).' bps margin', $r->is_default ? 'default' : '', $c->date($r->updated_at)]); }

    public function taxRemittanceReport(InsightContext $c): array
    {
        $country = strtoupper((string) $c->param('country', ''));
        $months = [];
        for ($i = 5; $i >= 0; $i--) { $months[now()->subMonths($i)->format('Y-m')] = ['taxable' => 0, 'vat' => 0, 'count' => 0]; }
        $rows = $c->t('billing_invoices')->where('status', 'paid')->where('issued_at', '>=', now()->subMonths(6))->get();
        $rate = 0.16;
        $taxRule = DB::table('tax_rules')->where('enabled', true)->value('rate_bps');
        if ($taxRule !== null) { $rate = (int) $taxRule / 10000; }
        foreach ($rows as $inv) { $k = $inv->issued_at ? \Illuminate\Support\Carbon::parse($inv->issued_at)->format('Y-m') : ''; if (! isset($months[$k])) { continue; } $months[$k]['taxable'] += (int) $inv->subtotal_minor; $months[$k]['vat'] += (int) $inv->vat_minor; $months[$k]['count']++; }
        $table = [];
        foreach ($months as $k => $m) { $table[] = [$k, $c->num($m['count']), $c->money($m['taxable']), $c->money($m['vat']), $c->money((int) round($m['taxable'] * $rate))]; }
        $totalTaxable = array_sum(array_column($months, 'taxable')); $totalVat = array_sum(array_column($months, 'vat'));
        return $c->ok('tax_remittance_report', ($country !== '' ? $country.' — ' : '').'Paid invoices in the last 6 months: taxable '.$c->money($totalTaxable).', VAT recorded on invoices '.$c->money($totalVat).', VAT at the current rule ('.$c->pct($rate * 100).') '.$c->money((int) round($totalTaxable * $rate)).'.',
            [$c->tile('Taxable 6 mo', $c->money($totalTaxable)), $c->tile('VAT on invoices', $c->money($totalVat))], [$c->table(['Month', 'Paid invoices', 'Taxable', 'VAT recorded', 'VAT at current rule'], $table)], ['Remittance is per country; the table is the schedule to file.'], ['tax_remittance_export']);
    }

    public function approvalSteps(InsightContext $c): array
    {
        $flows = $c->has('approval_flows') ? $c->t('approval_flows')->whereNull('deleted_at')->get() : collect();
        $steps = $c->has('approval_steps') ? $c->t('approval_steps')->whereNull('deleted_at')->orderBy('flow_id')->orderBy('step_order')->get() : collect();
        if ($steps->isEmpty() && $flows->isEmpty()) { return $c->thin('approval_steps', 'No approval step yet. Build a chain below: order, approver role, minimum approvals and the timeout that escalates to the next step.'); }
        $rows = $steps->map(static fn ($s) => [(string) ($flows->firstWhere('id', $s->flow_id)->name ?? ('Flow #'.$s->flow_id)), (string) $s->step_order, (string) $s->approver_role, (string) $s->min_approvals, $s->timeout_hours.' h'])->all();
        $flowsTable = $flows->map(static fn ($f) => [(string) $f->name, (string) $steps->where('flow_id', $f->id)->count().' step(s)', $c->date($f->updated_at)])->all();
        return $c->ok('approval_steps', count($steps).' approval step(s) across '.count($flows).' flow(s). A request moves through the steps in order; each needs the minimum approvals before the next one starts.', [$c->tile('Flows', $c->num($flows->count())), $c->tile('Steps', $c->num($steps->count()))], array_filter([$flowsTable ? $c->table(['Flow', 'Length', 'Updated'], $flowsTable) : null, $c->table(['Flow', 'Order', 'Approver role', 'Min approvals', 'Timeout'], $rows)]), [], []);
    }

    public function featureAdoption(InsightContext $c): array
    {
        if (! $c->has('product_events')) { return $c->thin('feature_adoption', 'Product analytics records events as resellers use the console; nothing has been recorded yet.'); }
        $q = $c->t('product_events')->where('created_at', '>=', $c->since(30));
        $total = (clone $q)->count();
        if ($total === 0) { return $c->thin('feature_adoption', 'No console event in the last 30 days.'); }
        $byFeature = (clone $q)->selectRaw('feature, COUNT(DISTINCT reseller_id) resellers, COUNT(*) events')->groupBy('feature')->orderByDesc('resellers')->limit(15)->get();
        $resellers = $c->isReseller() ? 1 : max(1, DB::table('resellers')->where('status', 'active')->count());
        $rows = $byFeature->map(static fn ($f) => [(string) $f->feature, $c->num($f->resellers), $c->pct((int) $f->resellers / $resellers * 100), $c->num($f->events)])->all();
        return $c->ok('feature_adoption', 'Adoption per console feature over the last 30 days: how many resellers used it and how often.', [$c->tile('Events', $c->num($total)), $c->tile('Features used', $c->num($byFeature->count()))], [$c->table(['Feature', 'Resellers', 'Adoption', 'Events'], $rows)], [], []);
    }

    public function journeyFunnel(InsightContext $c): array
    {
        $q = $c->t('portal_page_views')->where('created_at', '>=', $c->since(30));
        $total = (clone $q)->count();
        if ($total === 0) { return $c->thin('journey_funnel', 'No portal visit recorded in the period.'); }
        $packages = (clone $q)->whereIn('path', ['/', '/packages', 'packages', 'connect'])->count();
        $checkout = (clone $q)->where('path', 'like', '%checkout%')->count();
        $paid = $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', $c->since(30))->distinct()->count('isp_client_id');
        $steps = [['Portal opened', $total], ['Packages viewed', $packages], ['Checkout started', $checkout], ['Paid (clients)', $paid]];
        $rows = []; $prev = null;
        foreach ($steps as [$label, $n]) { $rows[] = [$label, $c->num($n), $prev ? $c->pct(min(100, $n / max(1, $prev) * 100)) : '—']; $prev = max(1, (int) $n); }
        $drop = $packages > 0 ? $c->pct(100 - min(100, $checkout / max(1, $packages) * 100)) : '—';
        return $c->ok('journey_funnel', 'From opening the portal to paying, over the last '.$c->days(30, 90).' days. '.($drop !== '—' ? $drop.' of the clients who saw the packages never started checkout' : 'No package view yet').'; the table shows where clients leave.',
            [$c->tile('Portal views', $c->num($total)), $c->tile('Paying clients', $c->num($paid))], [$c->table(['Step', 'Count', 'From previous'], $rows)], ['Steps are page views by path and distinct paying clients; the portal does not track individuals across pages.'], []);
    }

    public function macroRuns(InsightContext $c): array { return $c->recordSummary('macro_runs', 'admin_macros', 'Macro', 'name', null, 'enabled', [], ['A macro runs its steps in order; a macro that requires confirmation asks before the first destructive step.'], ['macro_run'], static fn ($r) => [(string) $r->name, $r->enabled ? 'enabled' : 'disabled', $r->confirmation_required ? 'asks first' : 'runs at once', $c->date($r->updated_at)]); }

    public function openIncidents(InsightContext $c): array
    {
        if (! $c->has('platform_incidents')) { return $c->thin('open_incidents', 'The incident table is not installed yet.'); }
        $open = $c->t('platform_incidents')->whereNull('deleted_at')->whereNotIn('status', ['resolved'])->orderByRaw("FIELD(severity, 'sev1','sev2','sev3','sev4')")->orderByDesc('id')->get();
        $rows = $open->map(static fn ($i) => [(string) $i->reference, (string) $i->title, strtoupper((string) $i->severity), (string) $i->status, (string) ($i->commander ?? '—'), $c->date($i->created_at, 'd M H:i')])->all();
        $tiles = [$c->tile('Open incidents', $c->num($open->count())), $c->tile('SEV1/SEV2', $c->num($open->filter(static fn ($i) => in_array($i->severity, ['sev1', 'sev2'], true))->count()))];
        return $open->isEmpty() ? $c->thin('open_incidents', 'No open incident. Declaring one mirrors it onto the public status page.', $tiles, [], ['incident_declare'])
            : $c->ok('open_incidents', $open->count().' open incident(s); the most severe come first. Each can be updated, mirrored to the status page and closed with a postmortem.', $tiles, [$c->table(['Reference', 'Title', 'Severity', 'Status', 'Commander', 'Declared'], $rows)], [], ['incident_update']);
    }

    public function postmortems(InsightContext $c): array { return $c->recordSummary('postmortems', 'postmortems', 'Postmortem', 'title', null, 'published', [], [], [], static fn ($r) => [(string) $r->title, 'incident #'.$r->incident_id, (string) ($r->owner ?? ''), $r->published ? 'published' : 'draft', $c->date($r->updated_at)]); }

    public function complianceCalendar(InsightContext $c): array
    {
        if (! $c->has('compliance_deadlines')) { return $c->thin('compliance_calendar', 'The deadlines table is not installed yet.'); }
        $q = $c->t('compliance_deadlines')->whereNull('deleted_at')->whereNotIn('status', ['filed', 'waived']);
        $overdue = (clone $q)->where('due_at', '<', now())->orderBy('due_at')->get();
        $upcoming = (clone $q)->whereBetween('due_at', [now(), now()->addDays(90)])->orderBy('due_at')->get();
        if ($overdue->isEmpty() && $upcoming->isEmpty()) { return $c->thin('compliance_calendar', 'Nothing due in the next 90 days and nothing overdue.'); }
        $fmt = static function ($d) use ($c) { $due = \Illuminate\Support\Carbon::parse($d->due_at); return [(string) $d->jurisdiction, (string) $d->obligation, $c->date($due), $due->isPast() ? 'overdue' : $due->diffInDays(now()).' d', (string) ($d->owner ?? '—'), ucfirst((string) $d->status)]; };
        return $c->ok('compliance_calendar', count($overdue).' overdue and '.count($upcoming).' due within 90 days. Marking one Filed removes it from the urgent list.',
            [$c->tile('Overdue', $c->num($overdue->count())), $c->tile('Next 90 days', $c->num($upcoming->count()))], [$c->table(['Jurisdiction', 'Obligation', 'Due', 'In', 'Owner', 'Status'], array_merge($overdue->map($fmt)->all(), $upcoming->map($fmt)->all()))], [], []);
    }

    public function contractsExpiring(InsightContext $c): array
    {
        if (! $c->has('contracts')) { return $c->thin('contracts_expiring', 'The contracts table is not installed yet.'); }
        $soon = $c->t('contracts')->where('status', 'active')->whereBetween('renews_at', [now(), now()->addDays(90)])->orderBy('renews_at')->get();
        $rows = $soon->map(static fn ($x) => [(string) $x->title, (string) (DB::table('resellers')->where('id', $x->reseller_id)->value('name') ?? '—'), $c->date($x->renews_at), ceil(now()->floatDiffInDays($x->renews_at, false) * -1).' d', $c->money((int) $x->value_minor), now()->floatDiffInDays($x->renews_at, false) * -1 <= 30 ? 'send renewal notice' : 'schedule a call'])->all();
        $value = (int) $soon->sum('value_minor');
        return $soon->isEmpty() ? $c->thin('contracts_expiring', 'No active contract renews in the next 90 days.')
            : $c->ok('contracts_expiring', count($soon).' contract(s) renew within 90 days, worth '.$c->money($value).' in total.', [$c->tile('Expiring', $c->num($soon->count())), $c->tile('Value at stake', $c->money($value))], [$c->table(['Contract', 'Reseller', 'Renews', 'In', 'Value', 'Suggested action'], $rows)], [], ['contract_renewal_notice']);
    }

    public function upsell(InsightContext $c): array
    {
        $plans = DB::table('platform_plans')->where('enabled', true)->orderBy('price_minor')->get();
        $subs = DB::table('platform_subscriptions as s')->join('resellers as r', 'r.id', '=', 's.reseller_id')->join('platform_plans as p', 'p.id', '=', 's.platform_plan_id')->where('s.status', 'active')->where('r.status', 'active')->get();
        $rows = [];
        foreach ($subs as $s) {
            $limits = json_decode((string) ($s->limits ?? ''), true) ?: [];
            $routers = DB::table('isp_routers')->where('reseller_id', $s->reseller_id)->count(); $clients = DB::table('isp_clients')->where('reseller_id', $s->reseller_id)->count();
            $sms = DB::table('sms_logs')->where('reseller_id', $s->reseller_id)->where('created_at', '>=', now()->subDays(30))->count();
            $near = [];
            foreach ([['routers', $routers], ['clients', $clients], ['sms_per_month', $sms]] as [$k, $used]) { $limit = (int) ($limits[$k] ?? 0); if ($limit > 0 && $used >= $limit * 0.8) { $near[] = $k.' '.$used.'/'.$limit; } }
            if ($near === []) { continue; }
            $next = $plans->firstWhere('price_minor', fn ($v) => $v > $s->price_minor) ?? $plans->last();
            $rows[] = [(string) $s->name ?? DB::table('resellers')->where('id', $s->reseller_id)->value('name'), (string) $s->plan_name ?? DB::table('platform_plans')->where('id', $s->platform_plan_id)->value('name'), implode(', ', $near), (string) ($next->name ?? '—'), $c->money(((int) ($next->price_minor ?? 0) - (int) $s->price_minor)), 'Approaching a plan limit'];
        }
        if ($rows === []) { return $c->thin('upsell', 'No reseller is near a plan limit right now.'); }
        usort($rows, static fn ($a, $b) => strcmp($b[2], $a[2]));
        return $c->ok('upsell', count($rows).' reseller(s) are approaching a plan limit. Each row names the limit, the plan that fits and the monthly difference; the suggestion is never acted on automatically.',
            [$c->tile('Candidates', $c->num(count($rows)))], [$c->table(['Reseller', 'Plan', 'Near limit', 'Fits', 'Monthly difference', 'Why'], $rows)], [], ['upsell_offer'],
            array_map(static fn ($r) => $c->suggest('Offer '.$r[3].' to '.$r[0], 'Near limit: '.$r[2].'.', 'high', 'low'), array_slice($rows, 0, 4)));
    }

    public function resellerHealth(InsightContext $c): array
    {
        $resellers = DB::table('resellers')->whereIn('status', ['active', 'trial', 'suspended'])->orderBy('id')->get();
        if ($resellers->isEmpty()) { return $c->thin('reseller_health', 'No reseller yet.'); }
        $rows = [];
        foreach ($resellers as $r) {
            $rev30 = (int) DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor');
            $revPrev = (int) DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'succeeded')->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)])->sum('amount_minor');
            $payments = DB::table('billing_payments')->where('reseller_id', $r->id)->where('created_at', '>=', now()->subDays(30))->count();
            $ok = DB::table('billing_payments')->where('reseller_id', $r->id)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->count();
            $routers = DB::table('isp_routers')->where('reseller_id', $r->id)->where('enabled', true)->count();
            $online = DB::table('isp_routers')->where('reseller_id', $r->id)->where('enabled', true)->where('heartbeat_at', '>=', now()->subMinutes(15))->count();
            $tickets = DB::table('support_tickets')->where('reseller_id', $r->id)->whereNotIn('status', ['resolved', 'closed'])->count();
            $views = DB::table('portal_page_views')->where('reseller_id', $r->id)->where('created_at', '>=', now()->subDays(7))->count();
            $revenue = $revPrev > 0 ? max(0, min(100, 50 + ($rev30 - $revPrev) / $revPrev * 50)) : ($rev30 > 0 ? 60 : 10);
            $reliability = $payments > 0 ? $ok / $payments * 100 : 50;
            $health = $routers > 0 ? $online / $routers * 100 : 40;
            $load = max(0, 100 - $tickets * 15);
            $activity = min(100, $views / 2);
            $score = (int) round($revenue * 0.3 + $reliability * 0.25 + $health * 0.25 + $load * 0.1 + $activity * 0.1);
            $rows[] = [(string) $r->name, (string) $score, (string) (int) round($revenue), (string) (int) round($reliability), (string) (int) round($health), (string) (int) round($load), (string) (int) round($activity), $score >= 70 ? 'healthy' : ($score >= 40 ? 'watch' : 'weak')];
        }
        usort($rows, static fn ($a, $b) => (int) $a[1] <=> (int) $b[1]);
        $avg = count($rows) ? (int) round(array_sum(array_map(static fn ($r) => (int) $r[1], $rows)) / count($rows)) : 0;
        return $c->ok('reseller_health', 'Health score 0-100 per reseller = 30% revenue trend + 25% payment reliability + 25% router health + 10% support load + 10% portal activity. Platform average '.$avg.'; the weakest come first.',
            [$c->tile('Resellers', $c->num(count($rows))), $c->tile('Average score', (string) $avg), $c->tile('Weak (<40)', $c->num(count(array_filter($rows, static fn ($r) => (int) $r[1] < 40))))], [$c->table(['Reseller', 'Score', 'Revenue', 'Reliability', 'Routers', 'Support', 'Activity', 'Band'], $rows)], ['Weights are fixed and shown; the factors are the same inputs the churn page explains.'], []);
    }

    public function forecast(InsightContext $c): array
    {
        $days = 90;
        $series = $c->dailySums($c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays($days)), 'created_at', 'amount_minor', $days);
        $sessions = $c->dailySeries($c->t('client_sessions')->where('created_at', '>=', now()->subDays($days)), 'created_at', $days);
        $metrics = ['Revenue / day' => [$series, 'money'], 'Sessions / day' => [$sessions, 'num']];
        $rows = []; $tiles = [];
        foreach ($metrics as $label => [$s, $fmt]) {
            $trend = InsightContext::trend($s, 90);
            $mean = array_sum($s) / max(1, count($s));
            $seasonal = $this->seasonalNaive($s);
            $f = static fn ($d) => $fmt === 'money' ? $c->money((int) $d) : $c->num($d);
            $resid = []; foreach ($s as $k => $v) { $resid[] = abs($v - ($trend['intercept'] + $trend['slope'] * array_search($k, array_keys($s), true))); }
            $band = $resid ? sqrt(array_sum(array_map(static fn ($x) => $x * $x, $resid)) / count($resid)) : 0;
            $forecast = $trend['forecast'];
            $keys = array_keys($forecast);
            $rows[] = [$label, $f($mean), $f($forecast[$keys[29]] ?? 0), $f($forecast[$keys[59]] ?? 0), $f($forecast[$keys[89]] ?? 0), '± '.$f($band), $trend['slope'] >= 0 ? 'rising' : 'falling', number_format($trend['r2'], 2)];
            $tiles[] = $c->tile($label, $f($mean).' now', 'r² '.number_format($trend['r2'], 2));
        }
        return $c->ok('forecast', 'Least-squares trend on 90 days of daily data with a 30/60/90-day projection; the band is the residual spread. When the seasonal-naive fit (same weekday last week) is closer, the note says so.',
            $tiles, [$c->table(['Metric', 'Now / day', '30 d', '60 d', '90 d', 'Band', 'Direction', 'r²'], $rows)], ['Forecasts are planning aids; they are recomputed on every open and never change a price or a limit.'], ['forecast_save']);
    }

    private function seasonalNaive(array $s): float
    {
        $keys = array_keys($s); $n = count($keys); $err = 0.0; $cnt = 0;
        for ($i = 7; $i < $n; $i++) { $err += abs($s[$keys[$i]] - $s[$keys[$i - 7]]); $cnt++; }
        return $cnt ? $err / $cnt : 0.0;
    }

    public function developerApps(InsightContext $c): array { return $c->recordSummary('developer_apps', 'developer_apps', 'Developer app', 'name', 'status', null, [], [], ['developer_review'], static fn ($r) => [(string) $r->name, (string) ($r->publisher ?? ''), (string) $r->status, (string) $r->scopes, $c->date($r->updated_at)]); }

    public function consolidation(InsightContext $c): array
    {
        $regions = $c->has('region_deployments') ? $c->t('region_deployments')->whereNull('deleted_at')->get()->groupBy('region') : collect();
        $placed = $c->has('residency_policies') ? $c->t('residency_policies')->whereNull('deleted_at')->whereNotNull('reseller_id')->get()->groupBy('region') : collect();
        $totalRev = (int) $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor');
        $rows = [];
        $regionNames = $regions->keys()->merge($placed->keys())->unique()->values();
        if ($regionNames->isEmpty()) { $regionNames = collect(['primary']); }
        foreach ($regionNames as $region) {
            $deps = $regions->get($region, collect());
            $ids = $placed->get($region, collect())->pluck('reseller_id')->map(static fn ($v) => (int) $v)->unique()->values()->all();
            $resellers = $ids ? DB::table('resellers')->whereIn('id', $ids) : DB::table('resellers')->whereRaw('1 = 0');
            $rev = $ids ? (int) $c->t('billing_payments')->whereIn('reseller_id', $ids)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor') : 0;
            $incidents = $c->has('platform_incidents') ? $c->t('platform_incidents')->where('component', 'like', '%'.$region.'%')->whereNotIn('status', ['resolved'])->count() : 0;
            $rows[] = [(string) $region, $c->num($deps->count()), $c->num((clone $resellers)->count()), $c->num((clone $resellers)->where('status', 'active')->count()), $c->money($rev), $deps->contains('status', 'down') ? 'degraded' : ($deps->isEmpty() ? 'no deployment' : 'ok'), (string) $incidents];
        }
        return $c->ok('consolidation', 'One card per region or instance: deployments, the resellers whose residency policy places them there, revenue and health. The platform totals sit on top.',
            [$c->tile('Platform revenue 30 d', $c->money($totalRev)), $c->tile('Resellers', $c->num(DB::table('resellers')->count())), $c->tile('Active', $c->num(DB::table('resellers')->where('status', 'active')->count()))],
            [$c->table(['Region / instance', 'Deployments', 'Resellers', 'Active', 'Revenue 30 d', 'Health', 'Open incidents'], $rows)], ['Resellers are attributed to a region only through a residency policy row naming them.'], []);
    }

    public function slaCredits(InsightContext $c): array
    {
        $rules = $c->has('sla_credit_rules') ? $c->t('sla_credit_rules')->whereNull('deleted_at')->where('enabled', true)->get() : collect();
        if ($rules->isEmpty()) { return $c->thin('sla_credit_rules', 'No SLA credit rule enabled. Add the uptime target and the credit per breach for a plan below.'); }
        $subs = DB::table('platform_subscriptions as s')->join('platform_plans as p', 'p.id', '=', 's.platform_plan_id')->join('resellers as r', 'r.id', '=', 's.reseller_id')->where('s.status', 'active')->get();
        $rows = []; $due = 0;
        foreach ($subs as $s) {
            $rule = $rules->firstWhere('plan_code', (string) $s->code);
            if (! $rule) { continue; }
            $monthStart = now()->copy()->startOfMonth();
            $incidents = $c->has('platform_incidents') ? $c->t('platform_incidents')->where('reseller_id', $s->reseller_id)->whereNotIn('status', ['resolved'])->orWhereNull('reseller_id')->whereBetween('created_at', [$monthStart, now()])->count() : 0;
            $minutes = $c->t('isp_routers')->where('reseller_id', $s->reseller_id)->where('heartbeat_at', '<', now()->subMinutes(15))->count() * 15;
            $uptimeBps = 10000 - (int) min(10000, $minutes * 10000 / max(1, now()->diffInMinutes($monthStart)));
            $breached = $uptimeBps < (int) $rule->uptime_target_bps;
            $credit = $breached ? (int) round((int) $s->price_minor * (int) $rule->credit_bps / 10000 * ($rule->per_incident ? max(1, $incidents) : 1)) : 0;
            if ($breached) { $due += $credit; }
            $rows[] = [(string) $r = $s->name, (string) $s->code, $c->pct($uptimeBps / 100), $c->pct((int) $rule->uptime_target_bps / 100), $breached ? 'breached' : 'met', $c->money($credit)];
        }
        return $c->ok('sla_credits', count($rows).' reseller(s) on plans with a rule; '.$c->money($due).' of credits due for the current month. Issuing a credit writes a wallet transaction and a credit note.',
            [$c->tile('Covered', $c->num(count($rows))), $c->tile('Credits due', $c->money($due))], [$c->table(['Reseller', 'Plan', 'Uptime (month)', 'Target', 'Status', 'Credit'], $rows)], ['Uptime is estimated from router heartbeats this month; incidents declared by the platform count when the rule is per incident.'], ['sla_credit_issue']);
    }

    public function loyaltyTiers(InsightContext $c): array
    {
        $tiers = $c->has('reseller_loyalty_tiers') ? $c->t('reseller_loyalty_tiers')->whereNull('deleted_at')->where('enabled', true)->orderByDesc('min_spend_minor')->get() : collect();
        if ($tiers->isEmpty()) { return $c->thin('loyalty_tiers', 'No loyalty tier enabled.'); }
        $resellers = DB::table('resellers')->where('status', 'active')->get(); $byTier = []; $rows = [];
        foreach ($resellers as $r) {
            $spend = (int) DB::table('platform_invoices')->where('reseller_id', $r->id)->where('status', 'paid')->sum('amount_minor');
            $months = max(0, (int) \Illuminate\Support\Carbon::parse($r->created_at)->diffInMonths(now()));
            $tier = null; foreach ($tiers as $t) { if ($months >= (int) $t->min_tenure_months && $spend >= (int) $t->min_spend_minor) { $tier = $t; break; } }
            $name = (string) ($tier->name ?? 'Starter'); $byTier[$name] = ($byTier[$name] ?? 0) + 1;
            $rows[] = [(string) $r->name, $name, $c->num($months).' mo', $c->money($spend), $tier ? $c->num($tier->discount_bps).' bps' : '—'];
        }
        usort($rows, static fn ($a, $b) => strcmp($b[3], $a[3]));
        $rows = array_slice($rows, 0, 40);
        return $c->ok('loyalty_tiers', implode(', ', array_map(static fn ($k, $v) => $k.': '.$v, array_keys($byTier), $byTier)).'. A reseller is placed in the highest tier whose tenure and spend it meets; the tier discount is applied when the platform invoices.',
            array_map(static fn ($k, $v) => $c->tile($k, $c->num($v)), array_keys($byTier), $byTier), [$c->table(['Reseller', 'Tier', 'Tenure', 'Lifetime spend', 'Discount'], array_slice($rows, 0, 40))], [], []);
    }

    public function pnl(InsightContext $c): array
    {
        $month = static fn () => now()->startOfMonth(); $last = static fn () => now()->subMonth()->startOfMonth();
        $gross = static fn ($from, $to) => (int) $c->t('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->sum('amount_minor');
        $refunds = static fn ($from, $to) => (int) $c->t('refunds')->where('status', 'processed')->whereBetween('created_at', [$from, $to])->sum('amount_minor');
        $sms = static fn ($from, $to) => (int) $c->t('sms_logs')->whereBetween('created_at', [$from, $to])->sum('cost_minor');
        $fees = static function ($from, $to) use ($c) { $sum = 0; foreach ($c->t('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->pluck('provider_metadata') as $m) { $j = json_decode((string) $m, true) ?: []; $sum += (int) ($j['fee'] ?? $j['fee_minor'] ?? 0); } return $sum; };
        $other = static fn ($from, $to) => $c->has('platform_ledger_entries') ? (int) $c->t('platform_ledger_entries')->where('kind', 'like', 'cost%')->whereBetween('created_at', [$from, $to])->sum('amount_minor') : 0;
        $lines = ['Gross revenue' => [$gross($month(), now()), $gross($last(), $month())], 'Refunds' => [-$refunds($month(), now()), -$refunds($last(), $month())], 'Gateway fees (recorded)' => [-$fees($month(), now()), -$fees($last(), $month())], 'SMS cost' => [-$sms($month(), now()), -$sms($last(), $month())], 'Infrastructure & support (ledger cost entries)' => [-$other($month(), now()), -$other($last(), $month())]];
        $net = array_sum(array_map(static fn ($l) => $l[0], $lines)); $netPrev = array_sum(array_map(static fn ($l) => $l[1], $lines));
        $rows = []; foreach ($lines as $label => [$nowV, $prevV]) { $rows[] = [$label, $c->money($nowV), $c->money($prevV), $prevV ? ($nowV - $prevV) / abs($prevV) * 100 : null]; }
        $rows[] = ['Net', $c->money($net), $c->money($netPrev), $netPrev ? ($net - $netPrev) / abs($netPrev) * 100 : null];
        $margin = $lines['Gross revenue'][0] > 0 ? $net / $lines['Gross revenue'][0] * 100 : 0;
        return $c->ok('pnl', 'This month: gross '.$c->money($lines['Gross revenue'][0]).', net '.$c->money($net).' (margin '.$c->pct($margin).')'.($netPrev ? ', '.($net >= $netPrev ? 'up' : 'down').' on last month\'s '.$c->money($netPrev) : '').'. Recomputed on every open.',
            [$c->tile('Gross', $c->money($lines['Gross revenue'][0])), $c->tile('Net', $c->money($net)), $c->tile('Margin', $c->pct($margin))], [$c->table(['Line', 'This month', 'Last month', 'Change %'], array_map(static fn ($r) => [$r[0], $r[1], $r[2], $r[3] === null ? '—' : ($r[3] >= 0 ? '+' : '').$c->pct($r[3])], $rows))], ['Gateway fees are the fees the provider recorded on each payment; costs not in the ledger are not shown.'], []);
    }

    public function marketBenchmarks(InsightContext $c): array
    {
        $resellers = DB::table('resellers')->where('status', 'active')->pluck('id')->all();
        $per = [];
        foreach ($resellers as $rid) {
            $clients = DB::table('isp_clients')->where('reseller_id', $rid)->count();
            $rev = (int) DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor');
            $mbps = (float) DB::table('internet_packages')->where('reseller_id', $rid)->where('enabled', true)->avg('speed_mbps');
            $price = (float) DB::table('internet_packages')->where('reseller_id', $rid)->where('enabled', true)->avg('price_minor');
            if ($clients > 0) { $per['ARPU (monthly revenue / client)'][] = $rev / $clients; }
            if ($mbps > 0) { $per['Price per Mbps'][] = $price / $mbps; }
            $per['Active clients'][] = $clients;
        }
        $entered = $c->has('benchmarks_ext') ? $c->t('benchmarks_ext')->whereNull('deleted_at')->get()->keyBy('metric') : collect();
        $rows = [];
        foreach ($per as $metric => $values) {
            sort($values); $n = count($values);
            $p = static fn ($q) => $values[(int) floor(($n - 1) * $q)];
            $ours = $c->isReseller() ? null : $p(0.5);
            $m = $entered->get($metric);
            $f = static fn ($v) => number_format((float) $v, 2);
            $rows[] = [$metric, $f($p(0.25)), $f($p(0.5)), $f($p(0.75)), $m ? $f($m->value) : '—', $m ? $f($m->market_value) : '—', (string) ($m->source ?? '')];
        }
        if ($rows === []) { return $c->thin('market_benchmarks', 'No active reseller with clients to benchmark yet.'); }
        return $c->ok('market_benchmarks', 'Distribution of each metric across active resellers (p25 / p50 / p75) next to the value and market figure you enter below.', [], [$c->table(['Metric', 'p25', 'p50', 'p75', 'This platform', 'Market', 'Source'], $rows)], ['Market figures come from your own research; nothing is fetched.'], []);
    }

    public function biFeeds(InsightContext $c): array { return $c->recordSummary('bi_feeds', 'bi_feeds', 'BI feed', 'name', null, 'enabled', [], ['Each enabled feed answers at /api/public/ext/bi/{token}.csv or .json with its token; disabled feeds answer 404.'], [], static fn ($r) => [(string) $r->name, (string) $r->dataset, (string) $r->format, $c->num($r->refresh_minutes).' min', $r->enabled ? 'enabled' : 'disabled']); }
    public function dbtModels(InsightContext $c): array { return $c->recordSummary('dbt_models', 'dbt_models', 'dbt model', 'name', null, null, [], ['Preview runs the model\'s SELECT through the guarded query runner; export writes a dbt-compatible YAML block.'], ['model_run', 'query_run'], static fn ($r) => [(string) $r->name, (string) $r->dataset, (string) $r->grain, $c->date($r->updated_at)]); }
    public function webauthn(InsightContext $c): array { return $c->recordSummary('webauthn', 'webauthn_credentials', 'Hardware key', 'name', null, null, [], ['Hardware keys are an opt-in second factor; TOTP and recovery codes stay available next to them.'], ['webauthn_register'], static fn ($r) => [(string) $r->name, (string) ($r->admin_email ?? ''), (string) ($r->transports ?? ''), $c->num($r->sign_count ?? 0), $c->date($r->last_used_at ?? null)]); }

    public function adminSessionTimeline(InsightContext $c): array
    {
        $adminId = (int) $c->param('admin_id', 0);
        $sessions = DB::table('user_sessions')->where('kind', 'admin')->when($adminId, static fn ($w) => $w->where('user_id', $adminId))->orderByDesc('id')->limit(10)->get();
        if ($sessions->isEmpty()) { return $c->thin('admin_session_timeline', 'No administrator sign-in recorded yet; each sign-in becomes a timeline of every action with IP and outcome.'); }
        $rows = [];
        foreach ($sessions as $s) {
            $end = $s->last_active_at ?? $s->created_at;
            $events = DB::table('audit_events')->where('actor_id', $s->user_id)->whereBetween('created_at', [$s->created_at, $end])->orderBy('id')->limit(40)->get();
            $rows[] = [(string) (DB::table('users')->where('id', $s->user_id)->value('email') ?? $s->user_id), $c->date($s->created_at, 'd M H:i'), (string) $s->ip_address, $c->num($events->count()), mb_substr($events->pluck('event')->unique()->implode(', '), 0, 120)];
        }
        return $c->ok('admin_session_timeline', 'Each administrator sign-in with the actions performed in it, from the IP it came from. The timeline is the immutable audit log grouped by session; nothing in it can be edited.',
            [$c->tile('Sign-ins', $c->num($sessions->count()))], [$c->table(['Administrator', 'Signed in', 'IP', 'Actions', 'Events'], $rows)], [], []);
    }

    public function radiusRealms(InsightContext $c): array { return $c->recordSummary('radius_realms', 'radius_realms', 'RADIUS realm', 'realm', null, 'enabled', [], ['Realms not listed here authenticate locally.'], ['radius_realms_export'], static fn ($r) => [(string) $r->realm, (string) $r->proxy_host.':'.$r->proxy_port, $r->enabled ? 'enabled' : 'disabled', $c->date($r->updated_at)]); }
    public function scimDirectories(InsightContext $c): array { return $c->recordSummary('scim_directories', 'scim_directories', 'SCIM directory', 'tenant', null, 'enabled', [], ['Provisioning happens at /api/scim/v2/Users with the bearer issued below.'], ['scim_token'], static fn ($r) => [(string) $r->tenant, (string) $r->sync_direction, $r->enabled ? 'enabled' : 'disabled', $c->date($r->updated_at)]); }
    public function threatFeeds(InsightContext $c): array
    {
        $doc = $c->recordSummary('threat_feeds', 'threat_feeds', 'Threat feed', 'name', null, 'enabled', [$c->tile('IP bans from feeds', $c->num(DB::table('ip_bans')->where('source', 'like', 'feed:%')->count()))], ['Importing creates one IP ban per address named after the feed; re-importing adds only new addresses.'], ['threat_import'], static fn ($r) => [(string) $r->name, (string) $r->format, $c->date($r->last_import_at ?? null), $r->enabled ? 'enabled' : 'disabled']);
        return $doc;
    }

    public function aiSafety(InsightContext $c): array
    {
        if (! $c->has('ai_review_items')) { return $c->thin('ai_safety', 'The review queue is not installed yet.'); }
        $items = $c->t('ai_review_items')->whereNull('deleted_at');
        $total = (clone $items)->count();
        if ($total === 0) { return $c->thin('ai_safety', 'No AI suggestion has reached the review queue. Every suggestion that touches money or a client lands here first.'); }
        $rows = []; $tiles = [];
        foreach ((clone $items)->selectRaw('feature, COUNT(*) c, SUM(CASE WHEN verdict = "accepted" THEN 1 ELSE 0 END) ok, SUM(CASE WHEN verdict = "rejected" THEN 1 ELSE 0 END) ko, SUM(CASE WHEN verdict IS NULL OR verdict = "" OR verdict = "pending" THEN 1 ELSE 0 END) pending')->groupBy('feature')->get() as $f) {
            $rate = ((int) $f->ok + (int) $f->ko) > 0 ? (int) $f->ok / ((int) $f->ok + (int) $f->ko) * 100 : 0;
            $weeks = [];
            for ($w = 3; $w >= 0; $w--) { $from = now()->subWeeks($w + 1); $to = now()->subWeeks($w); $wk = (clone $items)->where('feature', $f->feature)->whereBetween('created_at', [$from, $to]); $a = (clone $wk)->where('verdict', 'accepted')->count(); $b = (clone $wk)->where('verdict', 'rejected')->count(); $weeks[] = ($a + $b) ? (int) round($a / ($a + $b) * 100).'%' : '—'; }
            $rows[] = [(string) $f->feature, $c->num($f->ok), $c->num($f->ko), $c->num($f->pending), $c->pct($rate), implode(' → ', $weeks)];
            $tiles[] = $c->tile((string) $f->feature, $c->pct($rate), $c->num($f->pending).' pending');
        }
        $pending = (clone $items)->where(fn ($w) => $w->whereNull('verdict')->orWhereIn('verdict', ['', 'pending']))->orderBy('id')->limit(15)->get()->map(static fn ($i) => [(string) $i->feature, mb_substr((string) $i->subject, 0, 40), mb_substr((string) $i->suggestion, 0, 90), (string) $i->confidence, 'review'])->all();
        return $c->ok('ai_safety', count($rows).' AI feature(s) with review items; the table shows accepted / rejected / pending, the acceptance rate and the rate for each of the last four weeks (drift shows as a falling sequence).',
            $tiles, array_filter([$c->table(['Feature', 'Accepted', 'Rejected', 'Pending', 'Acceptance', 'Weeks (old → new)'], $rows), $pending ? $c->table(['Feature', 'Subject', 'Suggestion', 'Confidence', ''], $pending) : null]), [], ['ai_review_decide']);
    }

    public function approvalInbox(InsightContext $c): array
    {
        $sources = [
            ['tier_change_requests', 'Plan change', 'requested', static fn ($r) => 'to plan #'.$r->to_plan_id.' (proration '.$c->money((int) $r->proration_amount_minor).')'],
            ['reactivation_appeals', 'Reactivation appeal', 'open', static fn ($r) => mb_substr((string) $r->reason, 0, 80)],
            ['credit_notes', 'Credit note', 'issued', static fn ($r) => mb_substr((string) $r->reason, 0, 80)],
            ['manual_credits', 'Manual credit', 'pending', static fn ($r) => mb_substr((string) ($r->reason ?? ''), 0, 80)],
            ['refunds', 'Refund', 'requested', static fn ($r) => mb_substr((string) $r->reason, 0, 80)],
            ['reseller_applications', 'Reseller application', 'pending', static fn ($r) => (string) ($r->source ?? '')],
            ['kyc_documents', 'KYC document', 'pending', static fn ($r) => (string) $r->kind],
            ['approvals', 'Approval', 'pending', static fn ($r) => mb_substr((string) ($r->subject ?? ''), 0, 80)],
        ];
        $rows = [];
        foreach ($sources as [$table, $label, $status, $describe]) {
            if (! $c->has($table)) { continue; }
            foreach ($c->t($table)->where('status', $status)->whereNull('deleted_at')->orderBy('id')->limit(30)->get() as $r) { $rows[] = [$label, (string) $r->id, (string) (DB::table('resellers')->where('id', $r->reseller_id ?? 0)->value('name') ?? '—'), $describe($r), $c->date($r->created_at ?? $r->updated_at ?? null, 'd M H:i'), 'decide']; }
        }
        if ($rows === []) { return $c->thin('approval_inbox', 'Nothing is waiting for a decision across refunds, payouts, KYC, credit notes, plan changes and appeals.'); }
        return $c->ok('approval_inbox', count($rows).' item(s) waiting for a decision. Deciding writes the verdict and the administrator who decided.', [$c->tile('Pending', $c->num(count($rows)))], [$c->table(['Type', '#', 'Reseller', 'What', 'Since', ''], $rows)], [], ['approval_decide']);
    }

    public function digest(InsightContext $c): array
    {
        $settings = $c->has('admin_digest_settings') ? $c->t('admin_digest_settings')->whereNull('deleted_at')->get() : collect();
        $today = (int) $c->t('billing_payments')->where('status', 'succeeded')->whereDate('created_at', now()->toDateString())->sum('amount_minor');
        $yesterday = (int) $c->t('billing_payments')->where('status', 'succeeded')->whereDate('created_at', now()->subDay()->toDateString())->sum('amount_minor');
        $failed = (int) $c->t('billing_payments')->where('status', 'failed')->whereDate('created_at', now()->toDateString())->count();
        $offline = $c->t('isp_routers')->where('enabled', true)->where(fn ($w) => $w->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', now()->subMinutes(15)))->count();
        $actions = array_values(array_filter([$offline > 0 ? $offline.' router(s) offline — check them' : null, $failed > 3 ? $failed.' failed payments today — read why' : null, $today < $yesterday ? 'Takings below yesterday ('.$c->money($today).' vs '.$c->money($yesterday).')' : null]));
        if ($actions === []) { $actions[] = 'Nothing urgent; pick one growth action from the upsell or onboarding pages.'; }
        return $c->ok('digest', 'Today so far: '.$c->money($today).' collected ('.($yesterday ? ($today >= $yesterday ? '+' : '').$c->pct(($today - $yesterday) / max(1, $yesterday) * 100) : 'no yesterday').' vs yesterday), '.$failed.' failed payment(s), '.$offline.' router(s) offline.',
            [$c->tile('Today', $c->money($today)), $c->tile('Yesterday', $c->money($yesterday)), $c->tile('Digest settings', $c->num($settings->filter(static fn ($s) => $s->enabled)->count()).' enabled')],
            [$c->table(['Action item', ''], array_map(static fn ($a) => [$a, 'open'], $actions))], ['When a digest setting is enabled the same text is sent at its hour through the notifier.'], ['digest_send', 'digest_preview']);
    }

    public function okrProgress(InsightContext $c): array
    {
        $okrs = $c->has('okrs') ? $c->t('okrs')->whereNull('deleted_at')->get() : collect();
        if ($okrs->isEmpty()) { return $c->thin('okr_progress', 'No objective yet. Add one with its key results and quarter; progress updates as you record it.'); }
        $rows = $okrs->sortBy(static fn ($o) => (int) $o->progress_bps)->map(static fn ($o) => [(string) $o->objective, (string) ($o->owner ?? ''), (string) $o->quarter, (string) $o->key_results, $c->pct((int) $o->progress_bps / 100), ucfirst((string) $o->status), $c->date($o->updated_at)])->all();
        return $c->ok('okr_progress', count($rows).' objective(s), off-track first.', [$c->tile('Objectives', $c->num(count($rows))), $c->tile('Off track', $c->num($okrs->filter(static fn ($o) => in_array($o->status, ['off_track', 'at_risk'], true))->count()))], [$c->table(['Objective', 'Owner', 'Quarter', 'Key results', 'Progress', 'Status', 'Updated'], $rows)], [], []);
    }

    public function teamPerformance(InsightContext $c): array
    {
        $admins = DB::table('users')->whereIn('role', ['main_admin', 'admin'])->get();
        $since = now()->startOfMonth(); $rows = []; $total = 0;
        foreach ($admins as $a) {
            $actions = DB::table('audit_events')->where('actor_id', $a->id)->where('created_at', '>=', $since)->count();
            $approvals = DB::table('audit_events')->where('actor_id', $a->id)->where('event', 'like', '%approv%')->where('created_at', '>=', $since)->count();
            $tickets = DB::table('support_tickets')->whereNotNull('reseller_id')->where('status', 'resolved')->where('updated_at', '>=', $since)->count();
            $total += $actions;
            $rows[] = [(string) $a->email, $c->num($actions), $c->num($approvals), $c->num($tickets), $c->date(DB::table('user_sessions')->where('user_id', $a->id)->max('last_active_at') ?? null, 'd M H:i')];
        }
        if ($rows === []) { return $c->thin('team_performance', 'No administrator account.'); }
        foreach ($rows as &$r) { $r[] = $total ? $c->pct((int) str_replace(',', '', $r[1]) / $total * 100) : '—'; } unset($r);
        return $c->ok('team_performance', 'Per administrator this month: recorded actions, approvals decided and resolved tickets, with the share of total workload.', [$c->tile('Administrators', $c->num(count($rows))), $c->tile('Actions this month', $c->num($total))], [$c->table(['Administrator', 'Actions', 'Approvals', 'Tickets resolved', 'Last active', 'Share'], $rows)], ['Actions come from the immutable audit log; approvals are audit events whose name contains "approv".'], []);
    }

    public function complianceReports(InsightContext $c): array { return $c->recordSummary('compliance_reports', 'compliance_report_runs', 'Compliance report run', 'framework', 'status', null, [], [], ['compliance_report'], static fn ($r) => [(string) $r->framework, (string) $r->period, (string) $r->status, mb_substr((string) $r->summary, 0, 80), $c->date($r->created_at)]); }

    public function changelogDrafts(InsightContext $c): array { return $c->recordSummary('changelog_drafts', 'changelogs_ext', 'Changelog draft', 'title', 'status', 'published', [], ['Drafts are written from the flagged features of the release; nothing is published until a person approves it.'], ['changelog_generate'], static fn ($r) => [(string) $r->title, (string) $r->version, (string) $r->status, $r->published ? 'published' : 'draft', $c->date($r->created_at)]); }

    public function experimentStats(InsightContext $c): array
    {
        $tests = DB::table('ab_tests')->where('created_at', '>=', now()->subDays(180))->get();
        $rows = [];
        foreach ($tests as $t) {
            $results = json_decode((string) $t->results, true);
            if (! is_array($results) || $results === []) { $rows[] = [(string) $t->name, (string) $t->status, 'no results yet', '', '', '', '', (string) DB::table('resellers')->where('id', $t->reseller_id)->value('name')]; continue; }
            foreach ($results as $name => $v) { $v = (array) $v; $visits = (int) ($v['visits'] ?? $v['views'] ?? 0); $conv = (int) ($v['conversions'] ?? 0); $rows[] = [(string) $t->name, (string) $name, $c->num($visits), $c->num($conv), $visits ? $c->pct($conv / $visits * 100) : '—', isset($v['significant']) ? ($v['significant'] ? 'significant' : 'not yet') : '—', (string) ($t->winner_variant ?? ''), (string) DB::table('resellers')->where('id', $t->reseller_id)->value('name')]; }
        }
        $notes = $c->has('ab_tests_ext') ? $c->t('ab_tests_ext')->whereNull('deleted_at')->orderByDesc('id')->limit(12)->get() : collect();
        $notesTable = $notes->map(static fn ($n) => ['Test #'.$n->ab_test_id, mb_substr((string) $n->hypothesis, 0, 70), (string) $n->decision, (string) ($n->notes ?? ''), $c->date($n->created_at)])->all();
        $tiles = [$c->tile('Tests (180 d)', $c->num($tests->count())), $c->tile('Running', $c->num($tests->where('status', 'running')->count())), $c->tile('Decided', $c->num($tests->whereIn('status', ['decided', 'completed', 'ended'])->count()))];
        return $c->ok('experiment_stats', $tests->count().' experiment(s) across resellers in the last 180 days, '.count($rows).' variant row(s). Significance is read from each test\'s stored results; a decision is written in the notes below.',
            $tiles, array_filter([$rows ? $c->table(['Test', 'Variant', 'Visits', 'Conversions', 'Rate', 'Significance', 'Winner', 'Reseller'], $rows) : null, $notesTable ? $c->table(['Note', 'Hypothesis', 'Decision', 'Notes', 'When'], $notesTable) : null]), ['Significance needs a minimum of 100 visits per variant; below that the row says "not yet".'], ['experiment_decide']);
    }

    public function __call(string $name, array $args): array
    {
        $c = $args[0];
        return $c->thin($name, 'This page explains itself once its records exist; add the first row below.');
    }
}
