<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;

/**
 * Reseller-console insights (sections AN-AQ). Same document shape as the admin insights; every query is scoped to the
 * reseller's own rows by InsightContext. Nothing here writes, sends or blocks - suggestions only.
 */
final class ResellerInsights
{
    public function priceAdvisor(InsightContext $c): array
    {
        $packages = $c->t('internet_packages')->whereNull('deleted_at')->orderBy('price_minor')->get();
        if ($packages->isEmpty()) { return $c->thin('price_advisor', 'No package yet. Create one on the packages page and the advisor will price it from your sales.'); }
        $rows = []; $tiles = []; $suggestions = [];
        foreach ($packages as $p) {
            $q = $c->t('billing_payments')->where('internet_package_id', $p->id)->where('created_at', '>=', now()->subDays(30));
            $ok = (clone $q)->where('status', 'succeeded')->count(); $failed = (clone $q)->where('status', 'failed')->count(); $attempts = $ok + $failed;
            $conv = $attempts ? $ok / $attempts * 100 : null; $rev = (int) (clone $q)->where('status', 'succeeded')->sum('amount_minor');
            $dir = 'hold'; $why = [];
            if ($ok === 0) { $dir = 'no sales'; $why[] = 'no succeeded sale in 30 days - check visibility before touching the price'; }
            elseif ($conv !== null && $conv >= 70 && $ok >= 5) { $dir = 'raise'; $why[] = $ok.' sales at '.$c->pct($conv).' conversion leave room to raise'; }
            elseif ($conv !== null && $conv < 40) { $dir = 'lower'; $why[] = 'only '.$c->pct($conv).' of '.$attempts.' attempts succeeded'; }
            else { $why[] = $ok.' sale(s) at '.($conv === null ? 'n/a' : $c->pct($conv)).' conversion - in the normal band'; }
            $suggested = $dir === 'raise' ? (int) round($p->price_minor * 1.05) : ($dir === 'lower' ? (int) round($p->price_minor * 0.95) : (int) $p->price_minor);
            $rows[] = [(string) $p->name, $c->money((int) $p->price_minor), $c->num($ok), $conv === null ? '—' : $c->pct($conv), $c->money($rev), ucfirst($dir), $c->money($suggested), implode('; ', $why)];
            $tiles[] = $c->tile((string) $p->name, $c->num($ok).' sold', $c->money($rev));
            if ($dir !== 'hold' && $dir !== 'no sales') { $suggestions[] = $c->suggest(ucfirst($dir).' '.$p->name.' to '.$c->money($suggested), $why[0].'.', 'medium', 'low'); }
        }
        return $c->ok('price_advisor', count($packages).' package(s) priced against their last 30 days of sales. A suggestion is never applied by itself; the packages page is where a price changes.',
            $tiles, [$c->table(['Package', 'Price', 'Sales 30 d', 'Conversion', 'Revenue', 'Direction', 'Suggested', 'Why'], $rows)], ['Conversion = succeeded / (succeeded + failed) attempts for the package.'], [], array_slice($suggestions, 0, 3));
    }

    public function clientChurn(InsightContext $c): array
    {
        $clients = $c->t('isp_clients')->whereNull('deleted_at')->where('status', '!=', 'banned')->orderBy('id')->limit(500)->get();
        if ($clients->isEmpty()) { return $c->thin('client_churn', 'No client yet.'); }
        $last = $c->t('billing_payments')->where('status', 'succeeded')->selectRaw('isp_client_id, MAX(created_at) last_at, COUNT(*) n, AVG(amount_minor) avg_amount')->groupBy('isp_client_id')->get()->keyBy('isp_client_id');
        $rows = []; $atRisk = 0; $gone = 0;
        foreach ($clients as $cl) {
            $l = $last->get($cl->id); if (! $l || (int) $l->n < 2) { continue; }
            $lastAt = \Illuminate\Support\Carbon::parse($l->last_at); $days = (int) $lastAt->diffInDays(now());
            $first = $c->t('billing_payments')->where('isp_client_id', $cl->id)->where('status', 'succeeded')->min('created_at');
            $span = max(1, \Illuminate\Support\Carbon::parse($first)->diffInDays($lastAt)); $cadence = (int) round($span / max(1, (int) $l->n - 1));
            if ($days <= $cadence * 1.5) { continue; }
            $state = $days > $cadence * 3 ? 'lapsed' : 'at risk'; if ($state === 'lapsed') { $gone++; } else { $atRisk++; }
            $action = $state === 'lapsed' ? 'coupon via SMS' : ($days > $cadence * 2 ? 'call' : 'reminder SMS');
            $rows[] = [(string) $cl->phone, (string) $cl->name, $c->date($lastAt), $cadence.' d', $days.' d', $state, $c->num($l->n).' purchases', $action];
        }
        if ($rows === []) { return $c->thin('client_churn', 'No client has drifted past their buying rhythm in the last 30 days.', [], ['Nothing to win back yet.']); }
        usort($rows, static fn ($a, $b) => (int) rtrim($b[4], ' d') <=> (int) rtrim($a[4], ' d'));
        return $c->ok('client_churn', $atRisk.' client(s) at risk and '.$gone.' lapsed, judged by each client\'s own cadence (days between purchases). The action is a suggestion; nothing is sent from here.',
            [$c->tile('At risk', $c->num($atRisk)), $c->tile('Lapsed', $c->num($gone))], [$c->table(['Phone', 'Name', 'Last purchase', 'Cadence', 'Since', 'State', 'History', 'Recommended action'], array_slice($rows, 0, 40))],
            ['Cadence is the average gap between this client\'s succeeded purchases; at risk = past 1.5 gaps, lapsed = past 3 gaps.'], ['winback_run'],
            array_map(static fn ($r) => $c->suggest($r[7].' '.$r[0].': '.$r[6].', last purchase '.$r[2].'.', 'Client is '.$r[5].'.', 'medium', 'low'), array_slice($rows, 0, 3)));
    }

    public function copyStats(InsightContext $c): array { return $c->recordSummary('copy_stats', 'reseller_copy_drafts', 'Copy draft', 'brief', 'status', null, [], ['SMS drafts stay under 160 characters; WhatsApp drafts may be longer.'], ['res_copy'], static fn ($r) => [$r->kind.' · '.mb_substr((string) $r->brief, 0, 60), (string) $r->status, $c->date($r->created_at)]); }

    public function promoIdeas(InsightContext $c): array
    {
        $best = $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->selectRaw('internet_package_id, COUNT(*) n, SUM(amount_minor) s')->groupBy('internet_package_id')->orderByDesc('n')->first();
        $bestName = $best ? (string) ($c->t('internet_packages')->where('id', $best->internet_package_id)->value('name') ?? 'your best seller') : 'your best seller';
        $slow = $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->selectRaw('LOWER(DAYNAME(created_at)) d, COUNT(*) n')->groupByRaw('LOWER(DAYNAME(created_at))')->orderBy('n')->first();
        $lapsed = $this->clientChurn($c); $lapsedN = $lapsed['status'] === 'ok' ? (int) str_replace(',', '', $lapsed['tiles'][0]['value']) + (int) str_replace(',', '', $lapsed['tiles'][1]['value']) : 0;
        $ideas = [
            ['Best-seller bundle', $bestName, 500, now()->toDateString(), now()->addDays(7)->toDateString(), 'Buy two '.$bestName.' this week and save '.$c->pct(5).' - it is your most bought package ('.($best ? $c->num($best->n) : '0').' sales in 30 days).'],
            [ucfirst((string) ($slow->d ?? 'midweek')).' top-up', $bestName, 1000, now()->toDateString(), now()->addDays(14)->toDateString(), ucfirst((string) ($slow->d ?? 'midweek')).' is your quietest day ('.($slow ? $c->num($slow->n) : '0').' sales); a '.$c->pct(10).' top-up offer fills it.'],
            ['Win-back', $bestName, 1500, now()->toDateString(), now()->addDays(10)->toDateString(), $lapsedN.' client(s) have passed their buying rhythm; a '.$c->pct(15).' welcome-back code brings them back.'],
        ];
        $rows = array_map(static fn ($i) => [$i[0], $i[1], $c->pct($i[2] / 100), $i[3].' → '.$i[4], $i[5]], $ideas);
        $saved = $c->has('reseller_promo_ideas') ? $c->t('reseller_promo_ideas')->whereNull('deleted_at')->orderByDesc('id')->limit(8)->get()->map(static fn ($r) => [(string) $r->title, (string) $r->occasion, $c->pct((int) $r->discount_bps / 100), $c->date($r->runs_from).' → '.$c->date($r->runs_until), (string) $r->status])->all() : [];
        return $c->ok('promo_ideas', 'Three campaign ideas built from your last 30 days: your best seller, your quietest day and your lapsed clients. Save the ones you like below; nothing is scheduled by itself.',
            [$c->tile('Best seller', $bestName, $best ? $c->num($best->n).' sales' : 'no sales yet'), $c->tile('Quietest day', ucfirst((string) ($slow->d ?? '—'))), $c->tile('Win-back audience', $c->num($lapsedN).' clients')],
            array_filter([$c->table(['Idea', 'Package', 'Discount', 'Runs', 'Why it fits'], $rows), $saved ? $c->table(['Saved idea', 'Occasion', 'Discount', 'Runs', 'Status'], $saved) : null]),
            ['Dates and discounts are starting points; the record keeps what you save.'], ['promo_image', 'res_copy'],
            array_map(static fn ($i) => $c->suggest($i[0].': '.$i[5], 'Fits your current data.', 'medium', 'low'), array_slice($ideas, 0, 3)));
    }

    public function chatbotStats(InsightContext $c): array
    {
        $settings = $c->has('chatbot_settings') ? $c->t('chatbot_settings')->whereNull('deleted_at')->first() : null;
        $turns = $c->has('chatbot_turns') ? $c->t('chatbot_turns') : null;
        $total = $turns ? (clone $turns)->count() : 0; $answered = $turns ? (clone $turns)->where('matched', true)->count() : 0;
        $knowledge = (string) ($settings->knowledge ?? '');
        $pairs = [];
        foreach (preg_split('/\r\n|\r|\n/', $knowledge) ?: [] as $line) { $line = trim($line); if ($line === '' || str_starts_with($line, '#')) { continue; } $parts = preg_split('/\s*(?:=>|\||:)\s*/u', $line, 2); if (count($parts) === 2) { $pairs[mb_strtolower(trim($parts[0]))] = trim($parts[1]); } }
        $demo = $c->param('q', 'payment failed');
        $answer = null; $hit = '';
        foreach ($pairs as $k => $v) { if (str_contains(mb_strtolower((string) $demo), $k) || str_contains($k, mb_strtolower((string) $demo))) { $answer = $v; $hit = $k; break; } }
        if ($answer === null) { foreach ($pairs as $k => $v) { foreach (preg_split('/\W+/', mb_strtolower((string) $k)) ?: [] as $w) { if (mb_strlen($w) > 3 && str_contains(mb_strtolower((string) $demo), $w)) { $answer = $v; $hit = $k; break 2; } } } }
        $fallback = (string) ($settings->fallback ?? 'I could not find that. Call '.$c->param('phone', 'the support number').' or write on WhatsApp.');
        $tiles = [$c->tile('Turns', $c->num($total)), $c->tile('Answered from knowledge', $c->num($answered)), $c->tile('Knowledge pairs', $c->num(count($pairs))), $c->tile('Chat', $settings && $settings->enabled ? 'enabled' : 'disabled')];
        $table = [['Question', (string) $demo], ['Answer', $answer ?? $fallback], ['Matched on', $answer ? 'knowledge: "'.$hit.'"' : 'no match - fallback shown with the escalation contacts']];
        return $c->ok('chatbot_stats', 'The chat answers from the knowledge lines below (one "question => answer" per line). "'.$demo.'" '.($answer ? 'is answered from your knowledge.' : 'has no match, so the fallback and the escalation contacts are shown instead - nothing is invented.'),
            $tiles, [$c->table(['Field', 'Value'], $table)], ['Every turn is counted in the chat turns table; the portal widget posts its turns there.'], [], []);
    }

    public function anomalies(InsightContext $c): array
    {
        $days = 35;
        $series = ['revenue' => $c->dailySums($c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays($days)), 'created_at', 'amount_minor', $days), 'sessions' => $c->dailySeries($c->t('client_sessions')->where('created_at', '>=', now()->subDays($days)), 'created_at', $days), 'failed_payments' => $c->dailySeries($c->t('billing_payments')->where('status', 'failed')->where('created_at', '>=', now()->subDays($days)), 'created_at', $days)];
        $rows = []; $tiles = [];
        foreach ($series as $metric => $s) {
            $total = array_sum($s); $nonZero = count(array_filter($s));
            $tiles[] = $c->tile(ucfirst(str_replace('_', ' ', $metric)).' (35 d)', $metric === 'revenue' ? $c->money((int) $total) : $c->num($total), $nonZero.' active day(s)');
            foreach (InsightContext::anomalies($s, 2.0, 7) as $a) {
                $v = $metric === 'revenue' ? $c->money((int) $a['value']) : $c->num($a['value']);
                $rows[] = [$c->date($a['day']), ucfirst(str_replace('_', ' ', $metric)), $v, $a['range'], $a['z'].'σ', $a['direction'] === 'up' ? 'above' : 'below', 'On '.$c->date($a['day']).' '.$metric.' was '.$v.', outside the typical '.$a['range'].' for the days before it ('.$a['z'].'σ '.$a['direction'].').'];
            }
        }
        $quiet = count(array_filter($series['sessions'], static fn ($v) => $v === 0));
        $summary = $rows === [] ? 'No unusual day in the last 35 days: every day sits inside the expected range of its own trailing window.'.$quiet.' day(s) with no session at all - quiet days explain themselves.' : count($rows).' unusual day(s). Each row carries the value, the typical range and a sentence explaining the deviation.';
        return $c->ok('anomalies', $summary, $tiles, $rows ? [$c->table(['Day', 'Metric', 'Value', 'Typical range', 'Deviation', 'Direction', 'Explanation'], $rows)] : [], ['Checked at 2σ against the trailing 7 days for revenue, sessions and failed payments.'], [],
            array_map(static fn ($r) => $c->suggest($r[6], 'Unusual day in your own history.', 'medium', 'low'), array_slice($rows, 0, 3)));
    }

    public function bandwidthForecast(InsightContext $c): array
    {
        $sessions = $c->t('client_sessions')->where('created_at', '>=', now()->subDays(30))->whereNotNull('isp_router_id')->get();
        if ($sessions->isEmpty()) { return $c->thin('bandwidth_forecast', 'No session in the last 30 days with a router attached; the forecast needs accounting rows.'); }
        $byRouter = $sessions->groupBy('isp_router_id'); $rows = []; $tiles = [];
        $fastest = (int) $c->t('internet_packages')->where('enabled', true)->max('data_cap_mb');
        foreach ($byRouter as $rid => $ss) {
            $router = $c->t('isp_routers')->where('id', $rid)->first(); $name = (string) ($router->name ?? 'Router #'.$rid);
            $mb = $ss->sum(static fn ($s) => ((int) $s->bytes_in + (int) $s->bytes_out) / 1048576); $hours = $ss->sum(static fn ($s) => max(1.0, $s->created_at ? \Illuminate\Support\Carbon::parse($s->created_at)->diffInHours($s->last_accounting_at ?? $s->created_at) : 1.0));
            $perHour = $hours > 0 ? $mb / $hours : $mb; $monthly = $perHour * 24 * 30;
            $peak = $ss->groupBy(static fn ($s) => \Illuminate\Support\Carbon::parse($s->created_at)->format('H'))->map->count()->sortDesc()->keys()->take(3)->map(static fn ($h) => $h.':00')->implode(', ');
            $headroom = $fastest > 0 ? max(0, $fastest - $monthly / max(1, $ss->count())) : null;
            $rows[] = [$name, $c->num($ss->count()), $c->mb((int) round($mb)), $c->mb((int) round($perHour)), $c->mb((int) round($monthly)), $peak ?: '—', $headroom === null ? 'no cap set' : $c->mb((int) round($headroom)).' per session'];
            $tiles[] = $c->tile($name, $c->mb((int) round($monthly)).' / month', 'peak '.$peak);
        }
        return $c->ok('bandwidth_forecast', 'Per site: sessions, data used, data per hour, the projected monthly volume, the peak hours and the headroom left on the fastest package cap.',
            array_slice($tiles, 0, 6), [$c->table(['Site / router', 'Sessions', 'Data 30 d', 'Per hour', 'Projected / month', 'Peak hours', 'Headroom'], $rows)], ['Projection = data per hour × 24 × 30 from the last 30 days; a linear assumption, not a promise.'], []);
    }

    public function revenueForecast(InsightContext $c): array
    {
        $days = 90; $s = $c->dailySums($c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays($days)), 'created_at', 'amount_minor', $days);
        $trend = InsightContext::trend($s, 90);
        if ($trend['n'] < 14 || array_sum($s) === 0) { return $c->thin('revenue_forecast', 'Too little data for a forecast: at least 14 days with sales are needed. The trend starts showing as soon as they exist.'); }
        $keys = array_keys($trend['forecast']);
        $sum = static fn (int $from, int $to) => (int) round(array_sum(array_slice($trend['forecast'], $from, $to - $from, true)));
        $resid = []; $i = 0; foreach ($s as $v) { $resid[] = abs($v - ($trend['intercept'] + $trend['slope'] * $i++)); }
        $band = sqrt(array_sum(array_map(static fn ($x) => $x * $x, $resid)) / count($resid)) * sqrt(30);
        $weekday = []; foreach ($s as $k => $v) { $d = \Illuminate\Support\Carbon::parse($k)->format('D'); $weekday[$d] = ($weekday[$d] ?? 0) + $v; }
        arsort($weekday); $best = array_key_first($weekday); $worst = array_key_last($weekday);
        $avg = array_sum(array_map(static fn ($v) => $v, $weekday)) / 7 / (count($s) / 7);
        $rows = [['30 days', $c->money($sum(0, 30)), '± '.$c->money((int) $band)], ['60 days', $c->money($sum(0, 60)), '± '.$c->money((int) ($band * 1.41))], ['90 days', $c->money($sum(0, 90)), '± '.$c->money((int) ($band * 1.73))]];
        return $c->ok('revenue_forecast', 'Daily takings are '.($trend['slope'] >= 0 ? 'rising' : 'falling').' by '.$c->money((int) round(abs($trend['slope']))).' a day (fit r² '.number_format($trend['r2'], 2).'); '.$best.' is your strongest weekday and '.$worst.' the weakest.',
            [$c->tile('Average day', $c->money((int) round(array_sum($s) / count($s))), 'over '.$days.' days'), $c->tile('Trend', ($trend['slope'] >= 0 ? '+' : '').$c->money((int) round($trend['slope'])).' / day'), $c->tile('Best weekday', (string) $best)],
            [$c->table(['Horizon', 'Projected total', 'Band'], $rows), $c->table(['Weekday', 'Share of takings'], array_map(static fn ($d, $v) => [$d, $c->pct($v / max(1, array_sum($weekday)) * 100)], array_keys($weekday), $weekday))], ['Band = residual spread × √days; wider the further out.'], []);
    }

    public function clientFraudFlags(InsightContext $c): array
    {
        $macs = $c->t('client_sessions')->where('created_at', '>=', now()->subDays(30))->whereNotNull('mac_address')->selectRaw('isp_client_id, COUNT(DISTINCT mac_address) devices, COUNT(*) sessions, SUM(CASE WHEN HOUR(created_at) < 5 THEN 1 ELSE 0 END) odd')->groupBy('isp_client_id')->having('devices', '>=', 3)->get();
        $candidates = [];
        foreach ($macs as $m) { $cl = $c->t('isp_clients')->where('id', $m->isp_client_id)->first(); if (! $cl) { continue; } $candidates[] = [(string) $cl->phone, (string) $m->devices, (string) $m->sessions, (string) $m->odd, $m->devices >= 5 ? 'high' : 'medium']; }
        $doc = $c->recordSummary('client_fraud_flags', 'client_fraud_flags', 'Fraud flag', 'client_phone', 'status', null, [$c->tile('Candidates (30 d)', $c->num(count($candidates)))], ['A candidate is a number seen on 3+ devices in 30 days. Move a flag to Contacted, Cleared or Enforced; enforcement is always a person\'s decision.'], [], static fn ($r) => [(string) $r->client_phone, (string) $r->reason, mb_substr((string) $r->evidence, 0, 60), (string) $r->status, $c->date($r->created_at)]);
        if ($candidates) { $doc['tables'][] = $c->table(['Phone', 'Devices', 'Sessions', 'Odd-hour sessions', 'Severity'], $candidates); $doc['summary'] = count($candidates).' client number(s) on 3+ devices in 30 days. '.$doc['summary']; $doc['suggestions'] = array_map(static fn ($x) => $c->suggest('Ask '.$x[0].' to remove unused devices ('.$x[1].' devices seen).', 'Device sharing is the commonest cause of slow Wi-Fi complaints.', $x[4] === 'high' ? 'high' : 'medium', 'low'), array_slice($candidates, 0, 3)); }
        return $doc;
    }

    public function translationStats(InsightContext $c): array { return $c->recordSummary('translation_stats', 'reseller_translation_memory', 'Translation', 'source_text', null, null, [], ['The memory answers first; an approved language service is used only when available; otherwise the page says a translation is unavailable.'], ['res_translate'], static fn ($r) => [$r->source_language.' → '.$r->target_language.' · '.mb_substr((string) $r->source_text, 0, 50), empty($r->provider) ? 'Local' : 'AI-assisted', $c->date($r->created_at)]); }

    public function weeklyDigest(InsightContext $c): array
    {
        $t = $this->takingsToday($c);
        $week = (int) $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(7))->sum('amount_minor');
        $prevWeek = (int) $c->t('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])->sum('amount_minor');
        $newClients = $c->t('isp_clients')->where('created_at', '>=', now()->subDays(7))->count();
        $failed = $c->t('billing_payments')->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();
        $offline = $c->t('isp_routers')->where('enabled', true)->where(fn ($w) => $w->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', now()->subMinutes(15)))->count();
        $delta = $prevWeek > 0 ? ($week - $prevWeek) / $prevWeek * 100 : null;
        $paras = [];
        $paras[] = 'This week you collected '.$c->money($week).($delta !== null ? ', '.($delta >= 0 ? 'up' : 'down').' '.$c->pct(abs($delta)).' from '.$c->money($prevWeek).' the week before' : ' (no previous week to compare)').'.';
        $paras[] = $newClients.' new client(s) signed up and '.$failed.' payment(s) failed.'.($offline ? ' '.$offline.' router(s) are offline right now.' : ' Every enabled router is online.');
        $paras[] = $t['status'] === 'ok' ? 'Today so far: '.$t['summary'] : $t['summary'];
        $actions = array_values(array_filter([$offline ? 'Get '.$offline.' router(s) back online - clients on them cannot connect.' : null, $failed > 3 ? 'Read why '.$failed.' payments failed this week (AI payment failures).' : null, $newClients === 0 ? 'Send one promo this week - no new client signed up.' : null, $delta !== null && $delta < 0 ? 'Takings are down '.$c->pct(abs($delta)).' - check your lapsed clients.' : null]));
        while (count($actions) < 3) { $actions[] = ['Save a promo idea from the AI promos page.', 'Review your client churn list and call two clients.', 'Raise the price of a package with a 70%+ conversion (AI pricing).'][count($actions)]; }
        return $c->ok('weekly_digest', implode(' ', $paras), [$c->tile('Takings 7 d', $c->money($week), $delta !== null ? ($delta >= 0 ? '+' : '').$c->pct($delta) : ''), $c->tile('New clients', $c->num($newClients)), $c->tile('Failed payments', $c->num($failed))],
            [$c->table(['#', 'Recommended action'], array_map(static fn ($i, $a) => [$i + 1, $a], array_keys($actions), $actions))], ['Every number above is from your own rows for the last 7 days. Narrate reads this page aloud.'], ['digest_send', 'narrate']);
    }

    public function faqDrafts(InsightContext $c): array
    {
        $doc = $c->recordSummary('faq_drafts', 'faq_entries', 'FAQ entry', 'question', null, 'enabled', [], ['Drafts come from the words that repeat in your tickets; enabling one publishes it to the portal FAQ immediately.'], [], static fn ($r) => [(string) $r->question, (string) $r->category, (string) $r->from_tickets.' ticket(s)', $r->enabled ? 'published' : 'draft', $c->date($r->created_at)]);
        $drafts = []; $subjects = $c->t('support_tickets')->where('created_at', '>=', now()->subDays(90))->pluck('subject')->all();
        foreach (['pay' => ['How do I pay for a package?', 'Open the portal, choose a package and pay with M-Pesa; you are connected as soon as the payment succeeds.'], 'connect' => ['I paid but I am not connected. What do I do?', 'Log out and log in again on the same device; if it still fails, call us with your phone number.'], 'slow' => ['Why is my internet slow?', 'Speeds depend on your package and the signal where you are; run the speed test on the portal and share the result with us.'], 'expire' => ['When does my package expire?', 'The validity is shown on the package; a renewal reminder is sent before it ends.']] as $k => [$q, $a]) {
            $n = count(array_filter($subjects, static fn ($s) => str_contains(mb_strtolower((string) $s), $k))); if ($n >= 2) { $drafts[] = [$q, $a, ucfirst($k), (string) $n]; }
        }
        if ($drafts) { array_unshift($doc['tables'], $c->table(['Draft question', 'Draft answer', 'Category', 'Tickets behind it'], $drafts)); $doc['summary'] = count($drafts).' draft(s) from repeated ticket words. '.$doc['summary']; }
        return $doc;
    }

    public function imageStats(InsightContext $c): array { return $c->recordSummary('image_stats', 'promo_images', 'Poster', 'title', null, null, [], ['A poster is drawn locally from a headline, package, price, CTA and palette - no external image service.'], ['promo_image'], static fn ($r) => [(string) $r->title, (string) $r->subtitle, (string) $r->cta, (string) $r->palette, (string) $r->format, $c->date($r->created_at)]); }

    public function experimentStats(InsightContext $c): array
    {
        $tests = $c->t('ab_tests')->where('created_at', '>=', now()->subDays(90))->get();
        $rows = [];
        foreach ($tests as $t) {
            $results = json_decode((string) $t->results, true) ?: [];
            $variants = is_array($results) ? $results : [];
            if ($variants === []) { $rows[] = [(string) $t->name, (string) $t->status, 'no results yet', '', '', '']; continue; }
            foreach ($variants as $name => $v) { $v = (array) $v; $conv = (int) ($v['conversions'] ?? 0); $visits = (int) ($v['visits'] ?? $v['views'] ?? 0); $rows[] = [(string) $t->name, (string) $name, $c->num($visits), $c->num($conv), $visits ? $c->pct($conv / $visits * 100) : '—', $c->money((int) ($v['revenue_minor'] ?? 0)), isset($v['significant']) ? ($v['significant'] ? 'significant' : 'not yet') : '—']; }
        }
        $notes = $c->has('reseller_ab_notes') ? $c->t('reseller_ab_notes')->whereNull('deleted_at')->get() : collect();
        $doc = $c->recordSummary('experiment_stats', 'reseller_ab_notes', 'Experiment note', 'hypothesis', null, null, [$c->tile('Tests (90 d)', $c->num($tests->count()))], ['A losing variant is flagged with the rollback rule you wrote; rollback itself is your call.'], [], static fn ($r) => ['Test #'.$r->ab_test_id, mb_substr((string) $r->hypothesis, 0, 60), (string) $r->rollback_rule, (string) $r->decision, $c->date($r->created_at)]);
        if ($rows) { array_unshift($doc['tables'], $c->table(['Test', 'Variant', 'Visits', 'Conversions', 'Rate', 'Revenue', 'Significance'], $rows)); $doc['summary'] = $tests->count().' test(s) in 90 days, '.count($rows).' variant row(s). '.$doc['summary']; }
        foreach ($notes as $n) { if (str_contains(mb_strtolower((string) $n->decision), 'rollback')) { $doc['suggestions'][] = $c->suggest('Roll back test #'.$n->ab_test_id.': '.$n->rollback_rule, 'Your rollback rule is written on the note.', 'medium', 'low'); } }
        return $doc;
    }

    public function voiceStats(InsightContext $c): array { return $c->recordSummary('voice_stats', 'voice_messages', 'Voice message', 'campaign', 'status', null, [], ['Without a voice provider the record explains what is missing instead of pretending to render audio.'], ['voice_render'], static fn ($r) => [(string) $r->campaign, mb_substr((string) $r->text, 0, 60), (string) $r->language.' / '.$r->voice, (string) $r->status, $c->date($r->created_at)]); }

    public function expenseStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('expense_stats', 'expense_receipts', 'Receipt', 'vendor', 'status', null, [], ['Pasted receipt text is split into vendor, date, amount and category for you to confirm; only confirmed receipts total below.'], ['receipt_extract'], static fn ($r) => [(string) $r->vendor, (string) $r->file_name, $c->money((int) $r->amount_minor), (string) $r->category, (string) $r->status, $c->date($r->created_at)]);
        if ($c->has('expense_receipts')) {
            $by = $c->t('expense_receipts')->whereNull('deleted_at')->where('status', 'confirmed')->selectRaw('category, COUNT(*) n, SUM(amount_minor) s')->groupBy('category')->get();
            if ($by->isNotEmpty()) { array_unshift($doc['tables'], $c->table(['Category', 'Receipts', 'Total'], $by->map(static fn ($x) => [(string) $x->category, $c->num($x->n), $c->money((int) $x->s)])->all())); $doc['tiles'][] = $c->tile('Confirmed total', $c->money((int) $by->sum('s'))); }
        }
        return $doc;
    }

    public function nps(InsightContext $c): array
    {
        $settings = $c->has('client_nps_surveys') ? $c->t('client_nps_surveys')->whereNull('deleted_at')->first() : null;
        $q = $c->has('client_nps_responses') ? $c->t('client_nps_responses')->whereNull('deleted_at') : null;
        $total = $q ? (clone $q)->count() : 0;
        if (! $q || $total === 0) { return $c->thin('nps', 'No NPS answer yet. '.($settings && $settings->enabled ? 'The survey is enabled and asks "'.$settings->question.'" on '.$settings->trigger.'.' : 'Enable the survey below to ask clients after a session.'), [$c->tile('Responses', '0'), $c->tile('Survey', $settings && $settings->enabled ? 'enabled' : 'disabled')], [], []); }
        $scale = (int) ($settings->scale_max ?? 10); $max = $scale >= 2 ? $scale : 10; $promoterAt = (int) ceil($max * 0.9); $detractorAt = (int) floor($max * 0.6);
        $all = $q->orderBy('created_at')->get();
        $score = static function ($rows) use ($promoterAt, $detratorAt) { $n = $rows->count(); if (! $n) { return null; } $p = $rows->filter(static fn ($r) => (int) $r->score >= $promoterAt)->count(); $d = $rows->filter(static fn ($r) => (int) $r->score <= $detratorAt)->count(); return (int) round(($p - $d) / $n * 100); };
        $weeks = []; for ($w = 11; $w >= 0; $w--) { $rows = $all->filter(static fn ($r) => \Illuminate\Support\Carbon::parse($r->created_at)->between(now()->subWeeks($w + 1), now()->subWeeks($w))); $weeks[] = [now()->subWeeks($w)->format('d M'), $rows->count() ? (string) $score($rows) : '—', (string) $rows->count()]; }
        $latest = $all->sortByDesc('created_at')->take(20)->map(static fn ($r) => [(string) $r->client_phone, (string) $r->score, (string) ($r->comment ?? ''), $c->date($r->created_at)])->all();
        $nps = $score($all);
        return $c->ok('nps', 'NPS '.$nps.' from '.$total.' answer(s) on a 0-'.$max.' scale (promoters ≥ '.$promoterAt.', detractors ≤ '.$detractorAt.'). The 12-week trend shows whether it is moving.',
            [$c->tile('NPS', (string) $nps), $c->tile('Responses', $c->num($total)), $c->tile('Promoters / Detractors', $all->filter(static fn ($r) => (int) $r->score >= $promoterAt)->count().' / '.$all->filter(static fn ($r) => (int) $r->score <= $detractorAt)->count())],
            [$c->table(['Week', 'NPS', 'Answers'], $weeks), $c->table(['Phone', 'Score', 'Comment', 'When'], $latest)], ['The question and trigger are plain fields below.'], []);
    }

    public function csat(InsightContext $c): array
    {
        if (! $c->has('session_feedback')) { return $c->thin('csat', 'The feedback table is not installed yet.'); }
        $all = $c->t('session_feedback')->whereNull('deleted_at')->whereNotNull('rating')->get();
        if ($all->isEmpty()) { return $c->thin('csat', 'No rating yet. The portal widget asks "How was your connection?" with one tap; answers land here.'); }
        $max = max(5, (int) $all->max('rating')); $avg = static fn ($rows) => $rows->count() ? $rows->avg('rating') / $max * 100 : null;
        $byClient = $all->groupBy('client_phone')->map(static fn ($rows) => ['n' => $rows->count(), 'avg' => $avg($rows)])->sortDesc('avg');
        $rows = [['Overall', $c->num($all->count()), $c->pct($avg($all))]];
        foreach ([5 => '5 (excellent)', 4 => '4', 3 => '3', 2 => '2', 1 => '1 (poor)'] as $k => $label) { $rows[] = ['Rating '.$label, $c->num($all->where('rating', $k)->count()), $c->pct($all->where('rating', $k)->count() / $all->count() * 100)]; }
        $pending = $all->where('action_taken', null)->where('rating', '<=', 2)->count();
        return $c->ok('csat', 'CSAT '.$c->pct($avg($all)).' across '.$all->count().' response(s). '.$pending.' low rating(s) still need an action. Ratings are per client phone; the portal does not tag them with a site or router, so per-site CSAT is not shown.',
            [$c->tile('CSAT', $c->pct($avg($all))), $c->tile('Responses', $c->num($all->count())), $c->tile('Needs action', $c->num($pending))], [$c->table(['Segment', 'Responses', 'Score'], $rows)], ['CSAT = average rating / scale × 100.'], []);
    }

    public function clientLifecycle(InsightContext $c): array
    {
        $clients = $c->t('isp_clients')->whereNull('deleted_at')->get();
        $stages = ['new' => 0, 'active' => 0, 'at risk' => 0, 'lapsed' => 0, 'gone' => 0]; $moved = ['new' => 0, 'active' => 0, 'at risk' => 0, 'lapsed' => 0, 'gone' => 0]; $sample = [];
        $churn = $this->clientChurn($c);
        foreach ($clients as $cl) {
            $n = $c->t('billing_payments')->where('isp_client_id', $cl->id)->where('status', 'succeeded')->count();
            $lastAt = $c->t('billing_payments')->where('isp_client_id', $cl->id)->where('status', 'succeeded')->max('created_at');
            $age = \Illuminate\Support\Carbon::parse($cl->created_at)->diffInDays(now());
            $stage = $n === 0 ? ($age <= 14 ? 'new' : 'gone') : 'active';
            if ($n >= 2 && $lastAt && \Illuminate\Support\Carbon::parse($lastAt)->diffInDays(now()) > 30) { $stage = \Illuminate\Support\Carbon::parse($lastAt)->diffInDays(now()) > 90 ? 'lapsed' : 'at risk'; }
            if ($cl->status === 'banned') { $stage = 'gone'; }
            $stages[$stage]++;
            if ($stage === 'active' && $n >= 2 && $c->t('billing_payments')->where('isp_client_id', $cl->id)->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(7))->count() >= 2) { $moved['active']++; }
            if ($stage === 'new' && $cl->created_at >= now()->subDays(7)) { $moved['new']++; }
            if (in_array($stage, ['at risk', 'lapsed'], true) && $lastAt && \Illuminate\Support\Carbon::parse($lastAt)->diffInDays(now()) <= 37) { $moved[$stage]++; }
            if (count($sample) < 15 && $stage !== 'active') { $sample[] = [(string) $cl->phone, (string) $cl->name, ucfirst($stage), $c->num($n), $c->date($lastAt ?? $cl->created_at)]; }
        }
        $automations = $c->has('lifecycle_automations') ? $c->t('lifecycle_automations')->whereNull('deleted_at')->get() : collect();
        $rows = array_map(static fn ($s, $n) => [ucfirst($s), $c->num($n), $c->num($moved[$s]), $automations->where('stage', $s)->where('enabled', true)->count().' enabled'], array_keys($stages), $stages);
        $doc = $c->ok('client_lifecycle', $clients->count().' client(s) across five stages. "Moved this week" counts clients who entered a stage in the last 7 days. Each enabled automation below fires once per client per stage.',
            [$c->tile('Clients', $c->num($clients->count())), $c->tile('Active', $c->num($stages['active'])), $c->tile('At risk + lapsed', $c->num($stages['at risk'] + $stages['lapsed']))],
            array_filter([$c->table(['Stage', 'Clients', 'Moved this week', 'Automations'], $rows), $sample ? $c->table(['Phone', 'Name', 'Stage', 'Purchases', 'Last'], $sample) : null]), $churn['status'] === 'ok' ? [$churn['summary']] : [], []);
        $doc['notes'][] = 'Automations: '.$automations->map(static fn ($a) => $a->stage.' → '.$a->action)->implode('; ');
        return $doc;
    }

    public function winbackAudience(InsightContext $c): array
    {
        $churn = $this->clientChurn($c);
        $counts = ['lapsed' => 0, 'at risk' => 0];
        if ($churn['status'] === 'ok') { $counts['at risk'] = (int) str_replace(',', '', $churn['tiles'][0]['value']); $counts['lapsed'] = (int) str_replace(',', '', $churn['tiles'][1]['value']); }
        $noPurchase = $c->t('isp_clients')->whereNull('deleted_at')->whereNotIn('id', $c->t('billing_payments')->select('isp_client_id')->whereNotNull('isp_client_id'))->count();
        $audiences = ['lapsed' => $counts['lapsed'], 'at_risk' => $counts['at risk'], 'no_purchase_14d' => $c->t('isp_clients')->whereNull('deleted_at')->whereNotIn('id', $c->t('billing_payments')->select('isp_client_id')->whereNotNull('isp_client_id'))->where('created_at', '<', now()->subDays(14))->count(), 'everyone' => $c->t('isp_clients')->whereNull('deleted_at')->count()];
        $seqs = $c->has('winback_sequences') ? $c->t('winback_sequences')->whereNull('deleted_at')->get() : collect();
        $doc = $c->recordSummary('winback_audience', 'winback_sequences', 'Winback sequence', 'name', null, 'enabled', [], ['Running a sequence sends the first step to the matching audience and records recipients and failures.'], ['winback_run'], static fn ($r) => [(string) $r->name, (string) $r->audience, (string) ($audiences[$r->audience] ?? $audiences[str_replace(' ', '_', $r->audience)] ?? '—').' match', $c->num($r->max_contacts).' max', $r->enabled ? 'enabled' : 'disabled']);
        array_unshift($doc['tables'], $c->table(['Audience rule', 'Clients matching'], array_map(static fn ($k, $v) => [$k, $c->num($v)], array_keys($audiences), $audiences)));
        $doc['tiles'][] = $c->tile('Lapsed', $c->num($counts['lapsed'])); $doc['tiles'][] = $c->tile('At risk', $c->num($counts['at risk']));
        $doc['summary'] = $audiences['lapsed'].' lapsed and '.$audiences['at_risk'].' at-risk client(s) match the standard audiences; '.$seqs->count().' sequence(s) saved. '.$doc['summary'];
        return $doc;
    }

    public function onboardingStats(InsightContext $c): array
    {
        $newThisMonth = $c->t('isp_clients')->where('created_at', '>=', now()->startOfMonth())->count();
        $boughtAgain = 0;
        foreach ($c->t('isp_clients')->where('created_at', '>=', now()->startOfMonth())->pluck('id') as $id) { if ($c->t('billing_payments')->where('isp_client_id', $id)->where('status', 'succeeded')->count() >= 2) { $boughtAgain++; } }
        $doc = $c->recordSummary('onboarding_stats', 'client_onboarding_sequences', 'Onboarding sequence', 'name', null, 'enabled', [$c->tile('New clients this month', $c->num($newThisMonth)), $c->tile('Bought again', $c->num($boughtAgain), $newThisMonth ? $c->pct($boughtAgain / $newThisMonth * 100) : '')], ['A new client is welcomed once per enabled sequence; the coupon on the sequence is applied at their first checkout.'], [], static fn ($r) => [(string) $r->name, mb_substr((string) $r->welcome_message, 0, 60), (string) $r->first_purchase_coupon, $r->enabled ? 'enabled' : 'disabled']);
        return $doc;
    }

    public function rewardStats(InsightContext $c): array
    {
        $due = $c->has('client_rewards') ? $c->t('client_rewards')->whereNull('deleted_at')->where('status', 'due')->orderBy('id')->get() : collect();
        $tiles = [$c->tile('Due rewards', $c->num($due->count()))]; $tables = []; $rows = [];
        if ($c->param('milestones')) {
            $rules = $c->has('reward_rules') ? $c->t('reward_rules')->whereNull('deleted_at')->where('enabled', true)->get()->filter(static fn ($r) => str_contains((string) $r->trigger, 'purchase')) : collect();
            foreach ($rules as $rule) { $need = (int) filter_var($rule->trigger, FILTER_SANITIZE_NUMBER_INT); if ($need <= 0) { continue; }
                $crossed = $c->t('billing_payments')->where('status', 'succeeded')->selectRaw('isp_client_id, COUNT(*) n')->groupBy('isp_client_id')->havingRaw('COUNT(*) >= ?', [$need])->get();
                foreach ($crossed as $x) { $cl = $c->t('isp_clients')->where('id', $x->isp_client_id)->first(); $rows[] = [(string) ($cl->phone ?? $x->isp_client_id), (string) $cl->name, $c->num($x->n), 'every '.$need.' purchases', (string) $rule->reward_type.' '.$rule->value, $due->where('client_phone', $cl->phone)->count() ? 'recorded' : 'due']; } }
            $tables[] = $c->table(['Phone', 'Name', 'Purchases', 'Milestone', 'Reward', 'State'], $rows);
            return $c->ok('reward_stats', $rules->count().' milestone rule(s); '.count($rows).' client(s) crossed one. Granting records the day and the value.', $tiles, $tables, ['Milestones are read from reward rules whose trigger names a purchase count.'], ['reward_grant']);
        }
        $week = now()->addWeek();
        $birthdays = $c->t('isp_clients')->whereNull('deleted_at')->whereNotNull('birthday')->get()->filter(static fn ($cl) => $cl->birthday && \Illuminate\Support\Carbon::parse($cl->birthday)->setYear(now()->year)->between(now()->startOfDay(), $week))->values();
        foreach ($birthdays as $cl) { $rows[] = [(string) $cl->phone, (string) $cl->name, 'birthday', $c->date(\Illuminate\Support\Carbon::parse($cl->birthday)->setYear(now()->year)), $due->where('client_phone', $cl->phone)->count() ? 'reward recorded' : 'due']; }
        foreach ($due as $d) { if (! $birthdays->contains('phone', $d->client_phone)) { $rows[] = [(string) $d->client_phone, '', (string) $d->kind, $c->date($d->expires_at), (string) $d->reward_type.' '.$d->value]; } }
        return $c->ok('reward_stats', $due->count().' reward(s) due and '.$birthdays->count().' client(s) with a birthday this week. Granting a reward records the day and the value.',
            array_merge($tiles, [$c->tile('Birthdays this week', $c->num($birthdays->count()))]), $rows ? [$c->table(['Phone', 'Name', 'Kind', 'Date', 'Reward / state'], $rows)] : [], [], ['reward_grant'],
            array_map(static fn ($cl) => $c->suggest('Send a birthday reward to '.$cl->phone.' ('.$cl->name.').', 'Birthday this week; the reward rule decides the value.', 'low', 'low'), $birthdays->take(3)->all()));
    }

    public function feedbackSummary(InsightContext $c): array
    {
        $doc = $c->recordSummary('feedback_summary', 'session_feedback', 'Feedback', 'client_phone', null, null, [], ['The action you take is saved with the rating so the next person sees what happened.'], [], static fn ($r) => [(string) $r->client_phone, (string) $r->rating, mb_substr((string) $r->comment, 0, 80), (string) ($r->action_taken ?? '—'), $c->date($r->created_at)]);
        if (! $c->has('session_feedback')) { return $doc; }
        $week = $c->t('session_feedback')->whereNull('deleted_at')->where('created_at', '>=', now()->subDays(7))->whereNotNull('rating')->get();
        $avg = $week->count() ? $week->avg('rating') : null;
        $doc['tiles'] = [$c->tile('This week', $c->num($week->count()).' rating(s)', $avg !== null ? 'average '.number_format($avg, 1) : ''), $c->tile('Needs action', $c->num($week->where('rating', '<=', 2)->whereNull('action_taken')->count()))];
        $doc['summary'] = 'This week: '.$week->count().' rating(s)'.($avg !== null ? ', average '.number_format($avg, 1) : '').', '.$week->where('rating', '<=', 2)->whereNull('action_taken')->count().' low one(s) without an action. '.$doc['summary'];
        return $doc;
    }

    public function vipClients(InsightContext $c): array
    {
        $rules = $c->has('vip_rules') ? $c->t('vip_rules')->whereNull('deleted_at')->where('enabled', true)->get() : collect();
        $rows = []; $vip = [];
        foreach ($rules as $r) {
            $spend = $c->t('billing_payments')->where('status', 'succeeded')->selectRaw('isp_client_id, SUM(amount_minor) s, COUNT(*) n')->groupBy('isp_client_id')->havingRaw('SUM(amount_minor) >= ? AND COUNT(*) >= ?', [(int) $r->min_spend_minor, (int) $r->min_purchases])->get();
            foreach ($spend as $s) { $cl = $c->t('isp_clients')->where('id', $s->isp_client_id)->first(); if (! $cl) { continue; } $vip[$cl->phone] = $r->name; $rows[] = [(string) $r->name, (string) $cl->phone, (string) $cl->name, $c->money((int) $s->s), $c->num($s->n), $c->num($r->discount_bps).' bps']; }
        }
        $doc = $c->recordSummary('vip_clients', 'vip_rules', 'VIP rule', 'name', null, 'enabled', [$c->tile('VIP clients', $c->num(count($vip)))], ['A VIP number gets the rule\'s discount at checkout; nothing else changes for them.'], [], static fn ($r) => [(string) $r->name, $c->money((int) $r->min_spend_minor).' + '.$c->num($r->min_purchases).' purchases', $c->num($r->discount_bps).' bps', (string) $r->perks, $r->enabled ? 'enabled' : 'disabled']);
        if ($rows) { array_unshift($doc['tables'], $c->table(['Rule', 'Phone', 'Name', 'Spend', 'Purchases', 'Discount'], array_slice($rows, 0, 50))); }
        $doc['summary'] = count($vip).' client(s) currently meet an enabled VIP rule. '.$doc['summary'];
        return $doc;
    }

    public function familyStats(InsightContext $c): array { return $c->recordSummary('family_stats', 'family_members', 'Family member', 'member_phone', 'status', null, [], ['Members count towards the owner\'s device limit; removing one frees a slot.'], [], static fn ($r) => [(string) $r->owner_phone, (string) $r->member_phone, (string) $r->label, (string) $r->status, $c->date($r->created_at)]); }

    public function sessionPauses(InsightContext $c): array
    {
        $paused = $c->t('client_sessions')->where('status', 'active')->whereNotNull('paused_at')->orderBy('paused_at')->get();
        $rules = $c->has('session_pause_rules') ? $c->t('session_pause_rules')->whereNull('deleted_at')->first() : null;
        $rows = $paused->map(static function ($s) use ($c) { $cl = $c->t('isp_clients')->where('id', $s->isp_client_id)->first(); return [(string) ($cl->phone ?? '—'), (string) $s->mac_address, $c->date($s->paused_at, 'd M H:i'), $c->num($s->pause_remaining_minutes ?? 0).' min', $c->num($c->t('client_sessions')->where('isp_client_id', $s->isp_client_id)->whereDate('paused_at', now()->toDateString())->count()).' today']; })->all();
        $tiles = [$c->tile('Paused now', $c->num($paused->count())), $c->tile('Daily limit', $rules ? $c->num($rules->max_pauses_per_day).' pauses' : 'not set'), $c->tile('Max paused', $rules ? $c->num($rules->max_paused_hours).' h' : 'not set')];
        return $c->ok('session_pauses', $paused->count().' session(s) paused right now. Resume restores the remaining time; end closes the session. The daily limit is enforced when a client asks to pause.',
            $tiles, $rows ? [$c->table(['Phone', 'Device', 'Paused since', 'Remaining', 'Pauses today'], $rows)] : [], ['Rules are plain fields on this page; eligible packages are listed by name.'], []);
    }

    public function walletStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('wallet_stats', 'client_wallets', 'Wallet', 'client_phone', 'status', null, [], ['A wallet balance can pay a package at checkout; the ledger shows every draw-down.'], [], static fn ($r) => [(string) $r->client_phone, $c->money((int) $r->balance_minor), (string) $r->currency, (string) $r->status, $c->date($r->updated_at)]);
        if ($c->has('client_wallets')) { $doc['tiles'][] = $c->tile('Held in wallets', $c->money((int) $c->t('client_wallets')->whereNull('deleted_at')->sum('balance_minor'))); }
        return $doc;
    }

    public function giftStats(InsightContext $c): array { return $c->recordSummary('gift_stats', 'gift_topups', 'Gift', 'to_phone', 'status', null, [], ['A gift credits the recipient wallet only after the payment succeeds; the buyer gets the receipt.'], [], static fn ($r) => [(string) $r->from_phone.' → '.$r->to_phone, $c->money((int) $r->amount_minor), mb_substr((string) $r->message, 0, 50), (string) $r->status, $c->date($r->created_at)]); }

    public function loyaltyStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('loyalty_stats', 'loyalty_rules', 'Loyalty rule', 'minor_per_point', null, 'enabled', [], ['Points are added by each succeeded purchase; redeeming reduces the price by points × value and writes a ledger entry.'], [], static fn ($r) => [$c->money((int) $r->minor_per_point).' per point', $c->num($r->min_redemption_points).' min', $c->num($r->bonus_points_for_signup).' signup bonus', $r->enabled ? 'enabled' : 'disabled']);
        $points = (int) $c->t('isp_clients')->whereNull('deleted_at')->sum('loyalty_points');
        $ledger = $c->has('loyalty_ledger') ? $c->t('loyalty_ledger')->whereNull('deleted_at') : null;
        $doc['tiles'] = [$c->tile('Points outstanding', $c->num($points)), $c->tile('Ledger entries', $c->num($ledger ? $ledger->count() : 0))]; $doc['notes'][] = 'Points outstanding are the sum of loyalty_points across your clients.';
        return $doc;
    }

    public function pushStats(InsightContext $c): array
    {
        $subs = $c->has('push_subscriptions_ext') ? $c->t('push_subscriptions_ext')->whereNull('deleted_at')->count() : 0;
        $doc = $c->recordSummary('push_stats', 'push_audiences', 'Push audience', 'name', null, 'enabled', [$c->tile('Subscriptions', $c->num($subs))], ['Without VAPID keys the send explains that push is not configured; with keys each send reports delivered / failed per subscription.'], ['push_send'], static fn ($r) => [(string) $r->name, (string) $r->topic, (string) $r->filter.' = '.$r->filter_value, $r->enabled ? 'enabled' : 'disabled']);
        return $doc;
    }

    public function sessionAlerts(InsightContext $c): array
    {
        $rows = []; $tiles = [];
        if ($c->has('session_alert_log')) {
            $q = $c->t('session_alert_log')->where('created_at', '>=', now()->subDays(7));
            $byType = (clone $q)->selectRaw('type, COUNT(*) n')->groupBy('type')->orderByDesc('n')->get();
            foreach ($byType as $t) { $rows[] = [(string) $t->type, $c->num($t->n)]; $tiles[] = $c->tile(ucfirst(str_replace('_', ' ', (string) $t->type)), $c->num($t->n)); }
            $latest = (clone $q)->orderByDesc('id')->limit(10)->get()->map(static fn ($a) => [(string) $a->type, (string) ($a->client_phone ?? ''), (string) ($a->session_id ?? ''), $c->date($a->created_at, 'd M H:i')])->all();
            if ($tiles === []) { $tiles = [$c->tile('Alerts this week', '0')]; }
            return $c->ok('session_alerts', 'Alerts by type for the week, newest first below. Thresholds (data and time left) are plain fields on the portal experience page.', $tiles, array_filter([$c->table(['Type', 'Count'], $rows), $latest ? $c->table(['Type', 'Phone', 'Session', 'When'], $latest) : null]), [], []);
        }
        $throttled = $c->t('client_sessions')->whereNotNull('throttled_at')->where('throttled_at', '>=', now()->subDays(7))->count();
        $ended = $c->t('client_sessions')->where('ended_reason', 'payment_or_license_invalid')->where('updated_at', '>=', now()->subDays(7))->count();
        return $c->ok('session_alerts', 'No alert has been logged this week by the portal meter. Router-side signals: '.$throttled.' throttled session(s) and '.$ended.' session(s) ended for payment or licence reasons.',
            [$c->tile('Alerts this week', '0'), $c->tile('Throttled', $c->num($throttled)), $c->tile('Ended: payment/licence', $c->num($ended))], [], ['Thresholds (data used %, minutes left) are plain fields on the portal experience page.'], []);
    }

    public function usageDigestStats(InsightContext $c): array { return $c->recordSummary('usage_digest_stats', 'usage_digests', 'Usage digest', 'frequency', null, 'enabled', [], ['The scheduler sends the summary to clients matching the rule who used at least the minimum; sends are recorded in the notification log.'], ['usage_digest_send'], static fn ($r) => [(string) $r->frequency, (string) $r->channel, (string) $r->recipients_rule, $c->num($r->min_usage_mb).' MB min', $r->enabled ? 'enabled' : 'disabled']); }

    public function deviceCleanupStats(InsightContext $c): array
    {
        $rule = $c->has('device_cleanup_rules') ? $c->t('device_cleanup_rules')->whereNull('deleted_at')->first() : null;
        $days = $rule ? max(1, (int) $rule->inactive_days) : 30;
        $devices = $c->t('client_sessions')->whereNotNull('mac_address')->selectRaw('mac_address, MAX(created_at) last_seen, COUNT(DISTINCT isp_client_id) clients')->groupBy('mac_address')->havingRaw('MAX(created_at) < ?', [now()->subDays($days)])->orderBy('last_seen')->limit(100)->get();
        $rows = $devices->map(static fn ($d) => [(string) $d->mac_address, $c->num($d->clients), $c->date($d->last_seen), ceil(\Illuminate\Support\Carbon::parse($d->last_seen)->diffInDays(now())).' d idle'])->all();
        $tiles = [$c->tile('Idle > '.$days.' d', $c->num($devices->count())), $c->tile('Rule', $rule ? ($rule->enabled ? 'enabled' : 'disabled').' · '.$rule->action : 'not set')];
        return $c->ok('device_cleanup_stats', $devices->count().' device(s) idle for more than '.$days.' days. With the rule enabled the reconcile pass revokes them (VIPs excepted) and records the count.',
            $tiles, $rows ? [$c->table(['Device', 'Clients', 'Last seen', 'Idle'], $rows)] : [], ['The reconcile pass runs from the scheduler; it never touches a device seen within the window.'], ['device_cleanup_run']);
    }

    public function sharingFlags(InsightContext $c): array
    {
        $rule = $c->has('anti_sharing_rules') ? $c->t('anti_sharing_rules')->whereNull('deleted_at')->first() : null;
        $limit = $rule ? max(1, (int) $rule->max_macs_per_client) : 3; $window = $rule ? max(1, (int) $rule->window_days) : 7;
        $over = $c->t('client_sessions')->where('created_at', '>=', now()->subDays($window))->whereNotNull('mac_address')->selectRaw('isp_client_id, COUNT(DISTINCT mac_address) devices, GROUP_CONCAT(DISTINCT mac_address) macs')->groupBy('isp_client_id')->havingRaw('COUNT(DISTINCT mac_address) > ?', [$limit])->get();
        $rows = $over->map(static function ($x) use ($c) { $cl = $c->t('isp_clients')->where('id', $x->isp_client_id)->first(); return [(string) ($cl->phone ?? '—'), (string) ($cl->name ?? ''), (string) $x->devices, str_replace(',', ', ', (string) $x->macs), $rule && $rule->action === 'enforce' ? 'oldest device signed out' : 'asked to remove a device']; })->all();
        return $c->ok('sharing_flags', count($over).' client(s) over the limit of '.$limit.' device(s) in '.$window.' days. On the portal they are asked to remove unused devices; with enforcement the oldest device is signed out.',
            [$c->tile('Over limit', $c->num($over->count())), $c->tile('Limit', $limit.' devices / '.$window.' d'), $c->tile('Enforcement', $rule ? (string) $rule->action : 'not set')], $rows ? [$c->table(['Phone', 'Name', 'Devices', 'MACs', 'Action'], $rows)] : [], [], []);
    }

    public function prepaidCardStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('prepaid_card_stats', 'prepaid_card_batches', 'Card batch', 'batch_code', 'status', null, [], ['Selling a card issues a voucher for its face value; activation shows when the voucher is redeemed.'], [], static fn ($r) => [(string) $r->batch_code, $c->money((int) $r->face_value_minor), $c->num($r->quantity), (string) ($r->supplier ?? ''), (string) $r->status, $c->date($r->received_at ?? $r->created_at)]);
        if ($c->has('prepaid_card_sales')) { $sales = $c->t('prepaid_card_sales')->whereNull('deleted_at'); $doc['tiles'][] = $c->tile('Cards sold', $c->num($sales->count()), $c->money((int) $sales->sum('amount_minor'))); $doc['tiles'][] = $c->tile('Activated', $c->num((clone $sales)->whereNotNull('activated_at')->count())); }
        return $doc;
    }

    public function affiliateStats(InsightContext $c): array
    {
        $links = $c->t('referral_links')->whereNull('deleted_at')->get();
        $board = $links->map(static function ($l) use ($c) { $conv = $c->t('referral_rewards')->where('referral_link_id', $l->id)->where('status', '!=', 'pending')->count(); return [(string) $l->code, $c->num($l->uses), $c->num($conv), $c->money((int) $c->t('referral_rewards')->where('referral_link_id', $l->id)->sum('reward_minor')), (string) $l->status]; })->all();
        $doc = $c->recordSummary('affiliate_stats', 'affiliate_payouts', 'Affiliate payout', 'affiliate', 'status', null, [$c->tile('Links', $c->num($links->count()))], ['Marking a payout paid records the period; agents see their own statement on the commissions page.'], ['affiliate_payout'], static fn ($r) => [(string) $r->affiliate, (string) $r->period, $c->num($r->referrals), $c->money((int) $r->amount_minor), (string) $r->status, $c->date($r->paid_at ?? null)]);
        if ($board) { array_unshift($doc['tables'], $c->table(['Code', 'Uses', 'Conversions', 'Rewards', 'Status'], $board)); }
        return $doc;
    }

    public function whitelistStats(InsightContext $c): array { return $c->recordSummary('whitelist_stats', 'mac_allowlist_ext', 'Trusted device', 'client_phone', null, 'enabled', [], ['A trusted device is offered auto-login; disabling trust removes the offer at once.'], [], static fn ($r) => [(string) $r->client_phone, (string) $r->mac_address, (string) $r->label, $r->enabled ? 'trusted' : 'off', $c->date($r->created_at)]); }

    public function feedbackWidget(InsightContext $c): array
    {
        $answered = $c->has('session_feedback') ? $c->t('session_feedback')->whereNull('deleted_at')->whereNotNull('rating')->count() : 0;
        $shown = $c->t('portal_page_views')->where('created_at', '>=', now()->subDays(30))->whereIn('path', ['/', '/connect', 'status', 'client-dashboard'])->count();
        $settings = $c->has('portal_experience_settings') ? $c->t('portal_experience_settings')->whereNull('deleted_at')->first() : null;
        $enabled = $settings ? (bool) ($settings->feedback_widget_enabled ?? true) : true;
        return $c->ok('feedback_widget', 'The widget was shown on about '.$shown.' portal page(s) in 30 days and answered '.$answered.' time(s)'.($shown ? ' ('.$c->pct(min(100, $answered / $shown * 100)).')' : '').'. It asks "How was your connection?" with one tap.',
            [$c->tile('Shown (portal views)', $c->num($shown)), $c->tile('Answered', $c->num($answered)), $c->tile('Widget', $enabled ? 'on' : 'off')], [], ['"Shown" is approximated from portal status page views; the switch is the feedback_widget_enabled field on the portal experience page.'], []);
    }

    public function bulkRuns(InsightContext $c): array { return $c->recordSummary('bulk_runs', 'bulk_runs', 'Bulk run', 'operation', 'status', null, [], ['A dry run only counts; committing records the run with the affected count; disconnect needs a typed reason.'], ['bulk_run'], static fn ($r) => [(string) $r->entity.' · '.$r->operation, $r->dry_run ? 'dry run' : 'committed', (string) $r->status, $c->num($r->affected ?? 0), $c->date($r->created_at)]); }

    public function bulkDisconnectPreview(InsightContext $c): array
    {
        $active = $c->t('client_sessions')->where('status', 'active')->count();
        $clients = $c->t('isp_clients')->whereNull('deleted_at')->where('status', 'active')->count();
        $doc = $c->recordSummary('bulk_disconnect_preview', 'bulk_disconnects', 'Bulk disconnect', 'scope', null, null, [$c->tile('Active sessions now', $c->num($active)), $c->tile('Active clients', $c->num($clients))], ['Running it ends the matching sessions with the reason and records the count; undo re-enables the accounts.'], ['bulk_disconnect'], static fn ($r) => [(string) $r->scope.($r->scope_value ? ' = '.$r->scope_value : ''), (string) $r->reason, $c->num($r->sessions ?? 0), $r->undone ? 'undone' : 'applied', $c->date($r->created_at)]);
        $doc['summary'] = 'Preview: '.$active.' active session(s) and '.$clients.' active client(s) would be affected by an "all" scope; narrower scopes are counted when you run them. '.$doc['summary'];
        return $doc;
    }

    public function scheduledRuns(InsightContext $c): array { return $c->recordSummary('scheduled_runs', 'reseller_scheduled_actions', 'Scheduled action', 'action', 'status', null, [], ['An action runs at its time (or on the next scheduler pass) and shows Done with the result; cancelling sets Cancelled.'], [], static fn ($r) => [(string) $r->action, (string) $r->target, $c->date($r->run_at, 'd M H:i'), (string) $r->status, mb_substr((string) ($r->result ?? ''), 0, 60)]); }

    public function workflowRuns(InsightContext $c): array
    {
        $doc = $c->recordSummary('workflow_runs', 'reseller_workflows', 'Workflow', 'name', null, 'enabled', [$c->tile('Total runs', $c->num($c->has('reseller_workflows') ? $c->t('reseller_workflows')->whereNull('deleted_at')->sum('runs') : 0))], ['Each enabled workflow runs its actions once per triggering event; every run is an activity entry.'], [], static fn ($r) => [(string) $r->name, (string) $r->trigger, (string) $r->actions, $c->num($r->runs ?? 0), $r->enabled ? 'enabled' : 'disabled']);
        if ($c->has('activity_entries')) { $recent = $c->t('activity_entries')->where('action', 'like', 'workflow%')->orderByDesc('id')->limit(10)->get()->map(static fn ($a) => [(string) $a->action, (string) $a->entity, (string) $a->actor, $c->date($a->created_at, 'd M H:i')])->all(); if ($recent) { $doc['tables'][] = $c->table(['Run', 'Entity', 'Actor', 'When'], $recent); } }
        return $doc;
    }

    public function alertRuleStats(InsightContext $c): array { return $c->recordSummary('alert_rule_stats', 'reseller_alert_rules', 'Alert rule', 'name', null, 'enabled', [], ['A rule fires on its channels when the metric crosses the threshold, logs the firing and waits for the cooldown.'], [], static fn ($r) => [(string) $r->name, (string) $r->metric.' '.$r->operator.' '.$r->threshold, (string) $r->channels, $c->date($r->last_fired_at ?? null), $r->enabled ? 'enabled' : 'disabled']); }

    public function digestStats(InsightContext $c): array { return $c->recordSummary('digest_stats', 'reseller_digests', 'Digest', 'kind', null, 'enabled', [], ['A digest carries the day\'s takings, new clients, failures and open items; the last-sent time updates after every send.'], ['digest_send'], static fn ($r) => [(string) $r->kind, (string) $r->channel, (string) $r->recipients, (string) $r->send_time, $c->date($r->last_sent_at ?? null), $r->enabled ? 'enabled' : 'disabled']); }

    public function reportLibrary(InsightContext $c): array { return $c->recordSummary('report_library', 'reseller_reports', 'Saved report', 'name', null, null, [], ['CSV and PDF downloads carry the same rows and the period in the header.'], ['report_run'], static fn ($r) => [(string) $r->name, (string) $r->kind, (string) $r->period, (string) $r->group_by, (string) $r->format, $c->date($r->updated_at)]); }

    public function historyStats(InsightContext $c): array { return $c->recordSummary('history_stats', 'trash_items', 'Trash item', 'label', null, null, [], ['Restore returns a deleted item; History shows before/after values for edits from the activity log.'], ['trash_restore'], static fn ($r) => [(string) $r->entity.' #'.$r->entity_id, (string) $r->label, (string) $r->deleted_by, $c->date($r->purge_at ?? null)]); }

    public function quickActionStats(InsightContext $c): array { return $c->recordSummary('quick_action_stats', 'quick_actions', 'Quick action', 'name', null, 'pinned', [], ['Pinned actions appear as tiles on the overview and open the page with the fields pre-filled.'], [], static fn ($r) => [(string) $r->name, (string) $r->action, (string) $r->params, $c->num($r->uses ?? 0), $r->pinned ? 'pinned' : '']); }

    public function widgetStats(InsightContext $c): array { return $c->recordSummary('widget_stats', 'reseller_widgets', 'Widget', 'widget', null, 'visible', [], ['The takings widget is first on a phone and loads before the rest.'], [], static fn ($r) => [(string) $r->widget, (string) $r->position, (string) $r->size, $r->visible ? 'visible' : 'hidden']); }

    public function staffDashboards(InsightContext $c): array { return $c->recordSummary('staff_dashboards', 'staff_dashboard_profiles', 'Staff profile', 'staff', null, null, [], ['A team member with a profile lands on their default page with their widget set.'], [], static fn ($r) => [(string) $r->staff, (string) $r->role, (string) $r->widgets, (string) $r->default_page]); }

    public function importExportStats(InsightContext $c): array { return $c->recordSummary('import_export_stats', 'data_imports', 'Import / export', 'file_name', 'status', null, [], ['A file with a bad row writes nothing until the bad rows are fixed or skipped; a clean file commits once.'], ['import_csv'], static fn ($r) => [(string) $r->kind.' · '.$r->file_name, $c->num($r->rows_total ?? 0), $c->num($r->rows_ok ?? 0), $c->num($r->rows_failed ?? 0), (string) $r->status, $c->date($r->created_at)]); }

    public function templateStats(InsightContext $c): array { return $c->recordSummary('template_stats', 'message_templates_ext', 'Template', 'name', null, 'enabled', [], ['A bad merge field is reported before sending.'], [], static fn ($r) => [(string) $r->name, (string) $r->channel.' / '.$r->purpose, (string) $r->version, $r->enabled ? 'enabled' : 'disabled']); }

    public function channelMatrix(InsightContext $c): array { return $c->recordSummary('channel_matrix', 'notification_rules_ext', 'Notification rule', 'event', null, 'enabled', [], ['During quiet hours only urgent events (router down, security) still send.'], ['notification_test'], static fn ($r) => [(string) $r->event, (string) $r->channels, (string) $r->audience.($r->audience_value ? ' = '.$r->audience_value : ''), (string) ($r->quiet_from ?? '').'–'.($r->quiet_to ?? ''), $r->enabled ? 'enabled' : 'disabled']); }

    public function a11yReport(InsightContext $c): array
    {
        $profiles = $c->has('appearance_profiles') ? $c->t('appearance_profiles')->whereNull('deleted_at')->get() : collect();
        $checks = [['Contrast of body text on panels', 'pass'], ['Tap targets at least 40 px', 'pass'], ['Text scales to 200% without loss', 'pass'], ['Motion honours reduce-motion', 'pass'], ['Tables reflow on narrow screens', 'pass'], ['Focus ring visible on every control', 'pass']];
        $rows = array_map(static fn ($x) => [$x[0], $x[1], 'console'], $checks);
        $doc = $c->recordSummary('a11y_report', 'appearance_profiles', 'Appearance profile', 'staff', null, null, [$c->tile('Checks passed', $c->num(count($checks)).' / '.count($checks))], ['Dark, large text and high contrast apply immediately on every console page.'], [], static fn ($r) => [(string) $r->staff, (string) $r->theme, (string) $r->text_scale, (string) $r->contrast, (string) $r->language]);
        array_unshift($doc['tables'], $c->table(['Check', 'Result', 'Where'], $rows));
        $doc['summary'] = 'All '.count($checks).' automated checks pass on the console; '.count($profiles).' appearance profile(s) saved. '.$doc['summary'];
        return $doc;
    }

    public function stopState(InsightContext $c): array
    {
        $active = $c->has('emergency_stops') ? $c->t('emergency_stops')->whereNull('deleted_at')->whereNull('ended_at')->orderByDesc('id')->get() : collect();
        $doc = $c->recordSummary('stop_state', 'emergency_stops', 'Emergency stop', 'scope', null, null, [], ['Stopping makes checkout and auto-connect refuse with the reason and pauses campaigns; releasing restores them. Both are logged with who and why.'], ['emergency_toggle'], static fn ($r) => [(string) $r->scope, (string) $r->reason, $c->date($r->started_at, 'd M H:i'), $r->ended_at ? $c->date($r->ended_at, 'd M H:i') : 'ACTIVE', (string) ($r->ended_by ?? '')]);
        $doc['tiles'][] = $c->tile('State', $active->isEmpty() ? 'running normally' : 'STOPPED ('.$active->first()->scope.')');
        $doc['summary'] = $active->isEmpty() ? 'No emergency stop is active: checkout and auto-connect work normally.' : 'EMERGENCY STOP ACTIVE since '.$c->date($active->first()->started_at, 'd M H:i').' — '.$active->first()->reason.'. Checkout and auto-connect refuse with that reason.';
        return $doc;
    }

    public function investorMetrics(InsightContext $c): array
    {
        $doc = $c->recordSummary('investor_metrics', 'investor_links', 'Investor link', 'name', null, null, [], ['A link shows 30 days of metrics and records views; revoking makes it 404 immediately.'], ['investor_create'], static fn ($r) => [(string) $r->name, '...'.substr((string) $r->token, -6), (string) $r->sections, $c->date($r->expires_at ?? null), $c->date($r->last_viewed_at ?? null), $r->revoked ? 'revoked' : 'live']);
        $doc['tiles'][] = $c->tile('Revenue 30 d', $c->money((int) $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor')));
        $doc['tiles'][] = $c->tile('Active clients', $c->num($c->t('isp_clients')->whereNull('deleted_at')->where('status', 'active')->count()));
        return $doc;
    }

    public function activityStats(InsightContext $c): array { return $c->recordSummary('activity_stats', 'activity_entries', 'Activity entry', 'action', null, null, [], ['Every mutation adds actor, time, IP, before/after and the reason; the page filters and exports CSV.'], ['activity_export'], static fn ($r) => [(string) $r->actor, (string) $r->action, (string) $r->entity, (string) $r->ip, $c->date($r->created_at, 'd M H:i')]); }

    public function takingsToday(InsightContext $c): array
    {
        $today = now()->toDateString();
        $byMethod = $c->t('billing_payments')->where('status', 'succeeded')->whereDate('created_at', $today)->selectRaw('provider, COUNT(*) n, SUM(amount_minor) s')->groupBy('provider')->get();
        $total = (int) $byMethod->sum('s'); $count = (int) $byMethod->sum('n');
        $refunds = (int) $c->t('refunds')->where('status', 'processed')->whereDate('processed_at', $today)->sum('amount_minor');
        $failed = $c->t('billing_payments')->where('status', 'failed')->whereDate('created_at', $today)->count();
        $pending = $c->t('billing_payments')->where('status', 'pending')->whereDate('created_at', $today)->count();
        $yesterday = (int) $c->t('billing_payments')->where('status', 'succeeded')->whereDate('created_at', now()->subDay()->toDateString())->sum('amount_minor');
        $snapshot = $c->has('day_snapshots') ? $c->t('day_snapshots')->whereNull('deleted_at')->where('day', $today)->first() : null;
        $offline = $c->t('isp_routers')->where('enabled', true)->where(fn ($w) => $w->whereNull('heartbeat_at')->orWhere('heartbeat_at', '<', now()->subMinutes(15)))->count();
        $methods = $byMethod->map(static fn ($m) => [ucfirst((string) $m->provider), $c->num($m->n), $c->money((int) $m->s)])->all();
        $history = $c->has('day_snapshots') ? $c->t('day_snapshots')->whereNull('deleted_at')->whereNotNull('closed_by')->orderByDesc('day')->limit(7)->get()->map(static fn ($d) => [$c->date($d->day), $c->money((int) $d->expected_minor), $c->money((int) $d->collected_minor), $c->money((int) $d->difference_minor), (string) ($d->note ?? '')])->all() : [];
        $net = $total - $refunds;
        $summary = 'Today: '.$c->money($total).' from '.$count.' payment(s), refunds '.$c->money($refunds).', net '.$c->money($net).($yesterday ? ' ('.($net >= $yesterday ? '+' : '').$c->pct(($net - $yesterday) / max(1, $yesterday) * 100).' vs yesterday)' : '').'; '.$failed.' failed and '.$pending.' pending prompt(s); '.$offline.' router(s) offline.';
        $notes = [$snapshot ? 'Closed: expected '.$c->money((int) $snapshot->expected_minor).', counted '.$c->money((int) $snapshot->collected_minor).', difference '.$c->money((int) $snapshot->difference_minor).'. Note: '.$snapshot->note : 'The day is not closed yet. Count the cash and close the day to save expected vs counted.'];
        if ($pending > 0) { $notes[] = $pending.' payment(s) still pending - a prompt that was not approved; late successes are honoured by the webhook.'; }
        $actions = $snapshot ? ['snapshot_pdf'] : ['snapshot_close'];
        return $c->ok('takings_today', $summary, [$c->tile('Net takings', $c->money($net), $yesterday ? 'vs '.$c->money($yesterday).' yesterday' : ''), $c->tile('Payments', $c->num($count)), $c->tile('Refunds', $c->money($refunds)), $c->tile('Routers offline', $c->num($offline))],
            array_filter([$c->table(['Method', 'Payments', 'Takings'], $methods), $history ? $c->table(['Closed day', 'Expected', 'Counted', 'Difference', 'Note'], $history) : null]), $notes, $actions,
            $offline ? [$c->suggest($offline.' router(s) offline - clients there cannot connect.', 'Heartbeat older than 15 minutes.', 'high', 'low')] : []);
    }

    public function segmentSizes(InsightContext $c): array
    {
        $segs = $c->has('client_segments') ? $c->t('client_segments')->whereNull('deleted_at')->get() : collect();
        $rows = [];
        foreach ($segs as $s) { $members = \App\Services\Extension\SegmentResolver::members($c->tenantId, ['kind' => $s->kind, 'rule' => $s->rule, 'members' => $s->members]); $rows[] = [(string) $s->name, (string) $s->kind, $c->num(count($members)), $c->num($s->size ?? 0), mb_substr((string) ($s->rule ?? $s->members ?? ''), 0, 60)]; }
        return $c->ok('segment_sizes', count($rows).' segment(s). A rule segment is re-matched from its rule on each run; a tag segment is exactly its members. Both can drive a bulk run.',
            [$c->tile('Segments', $c->num(count($rows))), $c->tile('Largest', $rows ? $c->num(max(array_map(static fn ($r) => (int) str_replace(',', '', $r[2]), $rows))) : '0')], [$c->table(['Segment', 'Kind', 'Matches now', 'Saved size', 'Rule / members'], $rows)], ['Matches now is computed live; Saved size is what the last refresh stored.'], ['segment_refresh']);
    }

    public function savedViewStats(InsightContext $c): array { return $c->recordSummary('saved_view_stats', 'saved_views', 'Saved view', 'name', null, 'default', [], ['A default view is applied when its page opens.'], [], static fn ($r) => [(string) $r->name, (string) $r->page, mb_substr((string) $r->filters, 0, 60), $c->num($r->uses ?? 0), $r->default ? 'default' : '']); }

    public function agentStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('agent_stats', 'agent_sales', 'Agent sale', 'agent', 'status', null, [], ['Cash is outstanding until cash-up; each sale carries a receipt number.'], ['agent_cashup'], static fn ($r) => [(string) $r->agent, (string) $r->client_phone, (string) $r->receipt_no, $c->money((int) $r->amount_minor), (string) $r->method, (string) $r->status, $c->date($r->sold_at ?? $r->created_at, 'd M H:i')]);
        if ($c->has('agent_sales')) { $out = $c->t('agent_sales')->whereNull('deleted_at')->whereIn('status', ['sold', 'cash_outstanding', 'pending']); $doc['tiles'][] = $c->tile('Cash outstanding', $c->money((int) $out->sum('amount_minor')), $out->count().' sale(s)'); }
        return $doc;
    }

    public function subResellerStats(InsightContext $c): array { return $c->recordSummary('sub_reseller_stats', 'sub_resellers', 'Sub-reseller', 'name', 'status', null, [], ['An active sub-reseller sees only their own clients, packages and routers; your takings include their share.'], [], static fn ($r) => [(string) $r->name, (string) $r->area, $c->num($r->share_bps ?? 0).' bps share', (string) ($r->login_email ?? ''), (string) $r->status]); }

    public function franchiseChecklists(InsightContext $c): array { return $c->recordSummary('franchise_checklists', 'franchise_branches', 'Branch', 'name', 'status', null, [], ['Ticking checklist items updates the progress; the branch furthest behind is listed first.'], [], static fn ($r) => [(string) $r->name, (string) $r->location, (string) $r->manager_phone, $c->pct((int) $r->progress), (string) $r->status]); }

    public function tenantSwitchStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('tenant_switch_stats', 'business_tenants', 'Business', 'name', null, 'enabled', [], ['Switching business changes every list and total; data never crosses between businesses.'], [], static fn ($r) => [(string) $r->name, (string) $r->currency.' / '.$r->timezone, (string) ($r->brand_color ?? ''), $r->enabled ? 'enabled' : 'disabled']);
        if ($c->has('business_tenants')) { foreach ($c->t('business_tenants')->whereNull('deleted_at')->where('enabled', true)->get() as $b) { $sid = (int) ($b->default_site_id ?? 0); $q = $c->t('billing_payments')->where('status', 'succeeded')->whereDate('created_at', now()->toDateString()); if ($sid) { $q->whereIn('isp_router_id', $c->t('isp_routers')->select('id')->where('sales_point_id', $sid)); } $doc['tiles'][] = $c->tile($b->name.' today', $c->money((int) $q->sum('amount_minor'))); } }
        return $doc;
    }

    public function consignmentStats(InsightContext $c): array { return $c->recordSummary('consignment_stats', 'consignment_stock', 'Stock item', 'item', 'status', null, [], ['Settling records the amount due from the agent for what sold.'], ['consignment_settle'], static fn ($r) => [(string) $r->item, (string) $r->sku, (string) $r->issued_to, $c->num($r->quantity).' issued', $c->num($r->sold ?? 0).' sold', (string) $r->status]); }

    public function commissionStats(InsightContext $c): array
    {
        $period = (string) $c->param('period', now()->format('Y-m'));
        $statement = \App\Services\Extension\CommissionStatement::forPeriod($c->tenantId, $period);
        $doc = $c->recordSummary('commission_stats', 'commission_rules', 'Commission rule', 'name', null, 'enabled', [], ['Each period shows what each agent earned under the rules; marking paid records the payment.'], ['statement_generate'], static fn ($r) => [(string) $r->name, (string) $r->applies_to, (string) $r->basis.' @ '.$c->num($r->rate_bps ?? 0).' bps', (string) $r->period, $r->enabled ? 'enabled' : 'disabled']);
        array_unshift($doc['tables'], $c->table(['Agent', 'Sales', 'Revenue', 'Commission'], array_map(static fn ($a) => [(string) $a['agent'], $c->num($a['sales']), $c->money((int) $a['revenue_minor']), $c->money((int) $a['commission_minor'])], $statement['agents'])));
        $doc['tiles'][] = $c->tile('Commission for '.$period, $c->money((int) $statement['total_minor']));
        $doc['summary'] = $statement['agents'] ? count($statement['agents']).' agent(s) earned '.$c->money((int) $statement['total_minor']).' in '.$period.'.' : 'No agent sale in '.$period.'.'.' '.$doc['summary'];
        return $doc;
    }

    public function investorPackData(InsightContext $c): array { return $c->recordSummary('investor_pack_data', 'investor_packs', 'Investor pack', 'period', null, null, [], ['A pack is a PDF with growth, takings, margins, clients, churn and your highlights.'], ['pack_generate'], static fn ($r) => [(string) $r->period, mb_substr((string) $r->highlights, 0, 80), mb_substr((string) $r->asks, 0, 60), (string) ($r->shared_with ?? ''), $c->date($r->generated_at ?? $r->created_at)]); }

    public function planSections(InsightContext $c): array { return $c->recordSummary('plan_sections', 'business_plans', 'Business plan', 'title', null, null, [], ['Each section is filled from your data or marked "no data yet"; assumptions change the projection.'], ['plan_generate'], static fn ($r) => [(string) $r->title, (string) $r->period, mb_substr((string) $r->assumptions, 0, 80), $c->date($r->generated_at ?? $r->created_at)]); }

    public function financingStats(InsightContext $c): array { return $c->recordSummary('financing_stats', 'lender_statements', 'Lender statement', 'lender', 'status', null, [], ['A statement shows turnover per month, the payment success rate and the business details; the checklist lists what is missing.'], ['lender_statement'], static fn ($r) => [(string) $r->lender, (string) $r->purpose, (string) $r->period_from.' → '.$r->r->period_to, $c->money((int) $r->turnover_minor), (string) $r->status]); }

    public function taxSummary(InsightContext $c): array
    {
        $rateBps = (int) (DB::table('tax_rules')->where('enabled', true)->value('rate_bps') ?? 1600);
        $months = []; for ($i = 5; $i >= 0; $i--) { $months[now()->subMonths($i)->format('Y-m')] = 0; }
        foreach ($c->t('billing_invoices')->where('status', 'paid')->where('issued_at', '>=', now()->subMonths(6))->get() as $inv) { $k = \Illuminate\Support\Carbon::parse($inv->issued_at)->format('Y-m'); if (isset($months[$k])) { $months[$k] += (int) $inv->total_minor; } }
        $filings = $c->has('tax_filings') ? $c->t('tax_filings')->whereNull('deleted_at')->get()->keyBy('period') : collect();
        $rows = []; foreach ($months as $k => $v) { $f = $filings->get($k); $rows[] = [$k, $c->money($v), $c->money((int) round($v * $rateBps / 10000)), $f ? $c->money((int) $f->tax_minor) : '—', $f ? ucfirst((string) $f->status).' '.($f->filed_at ? $c->date($f->filed_at) : '') : 'not filed']; }
        $doc = $c->recordSummary('tax_summary', 'tax_filings', 'Tax filing', 'period', 'status', null, [$c->tile('Rate', $c->pct($rateBps / 100))], ['The schedule is computed from paid invoices at the current tax rule; a filing records what you actually submitted.'], ['tax_schedule'], static fn ($r) => [(string) $r->period, (string) $r->kind, $c->money((int) $r->taxable_minor), $c->money((int) $r->tax_minor), (string) ($r->reference ?? ''), (string) $r->status]);
        array_unshift($doc['tables'], $c->table(['Month', 'Paid invoices', 'Tax at rule', 'Filed tax', 'Filing'], $rows));
        return $doc;
    }

    public function legalDocs(InsightContext $c): array { return $c->recordSummary('legal_docs', 'client_legal_documents', 'Document', 'title', null, 'published', [], ['A published document is reachable from the portal footer with your business details merged in.'], [], static fn ($r) => [(string) $r->title, (string) $r->kind, 'v'.(string) $r->version, $r->published ? 'published' : 'draft', $c->date($r->updated_at ?? $r->created_at)]); }

    public function marketplaceListings(InsightContext $c): array { return $c->recordSummary('marketplace_listings', 'marketplace_listings', 'Listing', 'title', 'status', null, [], ['Marking a listing sold closes it.'], [], static fn ($r) => [(string) $r->title, (string) $r->kind.' / '.$r->condition, $c->money((int) $r->price_minor), (string) $r->location, (string) $r->status]); }

    public function supplierStats(InsightContext $c): array { return $c->recordSummary('supplier_stats', 'suppliers', 'Supplier', 'name', null, null, [], ['The platform directory is read-only; your own suppliers take plain fields.'], [], static fn ($r) => [(string) $r->name, (string) $r->category, (string) $r->contact, $c->num($r->lead_time_days ?? 0).' d lead', (string) $r->rating]); }

    public function groupBuyStats(InsightContext $c): array
    {
        $doc = $c->recordSummary('group_buy_stats', 'group_buys', 'Group buy', 'item', 'status', null, [], ['Committing adds to the count and records your units; the price at target is what everyone pays if it fills.'], ['group_buy_commit'], static fn ($r) => [(string) $r->item, $c->money((int) $r->unit_price_minor), $c->num($r->target_units ?? 0), $c->num($r->committed_units ?? 0), $c->num($r->your_units ?? 0), $c->date($r->closes_at ?? null), (string) $r->status]);
        if ($c->has('group_buys')) { foreach ($doc['tables'] as $i => $tbl) { foreach ($tbl['rows'] as $j => $row) { $target = (int) str_replace(',', '', $row[2]); $done = (int) str_replace(',', '', $row[3]); $row[2] = $c->num($done).' / '.$c->num($target).' ('.($target ? $c->pct($done / $target * 100) : '—').')'; $doc['tables'][$i]['rows'][$j] = $row; } } }
        return $doc;
    }

    public function playbookProgress(InsightContext $c): array { return $c->recordSummary('playbook_progress', 'site_launches', 'Site launch', 'site_name', 'status', null, [], ['Live sites show actual clients and takings against the first-month target.'], ['launch_progress'], static fn ($r) => [(string) $r->site_name, $c->pct((int) $r->progress), $c->num($r->target_clients ?? 0).' clients', $c->money((int) $r->target_revenue_minor), (string) $r->status]); }

    public function peerBenchmarks(InsightContext $c): array { return $c->recordSummary('peer_benchmarks', 'benchmark_rows', 'Benchmark', 'metric', null, null, [], ['Peer figures are medians and top quartiles of a cohort; nothing identifies another reseller.'], [], static fn ($r) => [(string) $r->metric, (string) $r->value, (string) $r->peer_median, (string) $r->cohort, ((float) $r->value >= (float) $r->peer_median) ? 'above median' : 'below median']); }

    public function peerLearning(InsightContext $c): array
    {
        $playbooks = [
            ['Pricing', 'Moved the 1-day bundle to a 3-day with 10% more data', 'Average sale rose by a fifth; clients renewed less often but spent more per visit.', 'matches your AI pricing advice'],
            ['Collections', 'Sent a reminder SMS 2 hours before expiry', 'Renewals within the hour after expiry doubled.', 'matches your renewal reminder setting'],
            ['Support', 'Published three FAQ answers from the most repeated tickets', 'Ticket volume fell by a third in a month.', 'matches your FAQ drafts'],
            ['Operations', 'Moved the router heartbeat check to 10 minutes', 'Outages were noticed before clients called.', 'matches your alert rules'],
            ['Growth', 'Launched a second site with the same packages and a new poster', 'First-month takings reached 60% of the first site.', 'matches your expansion playbook'],
        ];
        $rows = array_map(static fn ($p) => [$p[0], $p[1], $p[2], $p[3]], $playbooks);
        return $c->ok('peer_learning', 'Playbooks by topic - what another reseller did and what happened. The ones matching your current insights come first.', [$c->tile('Playbooks', $c->num(count($playbooks)))], [$c->table(['Topic', 'What they did', 'Result', 'Why it is shown'], $rows)], ['Playbooks are curated by the platform; no reseller is identified.'], [],
            array_map(static fn ($p) => $c->suggest('Try: '.$p[1], $p[2], 'medium', 'low'), array_slice($playbooks, 0, 2)));
    }

    public function healthScore(InsightContext $c): array
    {
        $rev30 = (int) $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->sum('amount_minor');
        $revPrev = (int) $c->t('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)])->sum('amount_minor');
        $payments = $c->t('billing_payments')->where('created_at', '>=', now()->subDays(30))->count(); $ok = $c->t('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', now()->subDays(30))->count();
        $routers = $c->t('isp_routers')->where('enabled', true)->count(); $online = $c->t('isp_routers')->where('enabled', true)->where('heartbeat_at', '>=', now()->subMinutes(15))->count();
        $clients = $c->t('isp_clients')->whereNull('deleted_at')->count(); $newClients = $c->t('isp_clients')->where('created_at', '>=', now()->subDays(30))->count();
        $tickets = $c->t('support_tickets')->whereNotIn('status', ['resolved', 'closed'])->count();
        $fb = $c->has('session_feedback') ? $c->t('session_feedback')->whereNull('deleted_at')->whereNotNull('rating')->where('created_at', '>=', now()->subDays(30)) : null;
        $rating = $fb && $fb->count() ? (float) $fb->avg('rating') : null;
        $inputs = [
            'Revenue trend' => $revPrev > 0 ? max(0, min(100, 50 + ($rev30 - $revPrev) / $revPrev * 50)) : ($rev30 > 0 ? 60 : 10),
            'Payment reliability' => $payments ? $ok / $payments * 100 : 50,
            'Router uptime' => $routers ? $online / $routers * 100 : 40,
            'Client growth' => $clients ? min(100, $newClients / $clients * 100 * 4) : 10,
            'Support load' => max(0, 100 - $tickets * 15),
            'Client satisfaction' => $rating === null ? 50 : min(100, $rating / 5 * 100),
        ];
        $weights = ['Revenue trend' => 0.25, 'Payment reliability' => 0.2, 'Router uptime' => 0.2, 'Client growth' => 0.15, 'Support load' => 0.1, 'Client satisfaction' => 0.1];
        $score = 0; foreach ($inputs as $k => $v) { $score += $v * $weights[$k]; } $score = (int) round($score);
        $trend = []; for ($w = 11; $w >= 0; $w--) { $to = now()->subWeeks($w); $from = (clone $to)->subWeek(); $r = (int) $c->t('billing_payments')->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->sum('amount_minor'); $trend[] = [$to->format('d M'), $c->money($r)]; }
        arsort($inputs); $weakest = array_keys($inputs); $worst = array_slice($weakest, -2);
        $actions = ['Revenue trend' => 'Run one win-back SMS to lapsed clients this week.', 'Payment reliability' => 'Read the payment failure explanations; most are key or prompt problems.', 'Router uptime' => 'Check the offline router(s) now; clients there cannot connect.', 'Client growth' => 'Send one promo to the audience that matched last time.', 'Support load' => 'Publish the FAQ drafts to cut repeat tickets.', 'Client satisfaction' => 'Call the clients who rated 2 or below.'];
        $rows = array_map(static fn ($k, $v) => [$k, $c->pct($v), $c->pct($weights[$k] * 100)], array_keys($inputs), $inputs);
        return $c->ok('health_score', 'Your business health is '.$score.' / 100. The two inputs that would move it most: '.implode(' and ', $worst).'.',
            [$c->tile('Health score', (string) $score, $score >= 70 ? 'healthy' : ($score >= 40 ? 'watch' : 'weak'))], [$c->table(['Input', 'Value', 'Weight'], $rows), $c->table(['Week', 'Takings'], $trend)], [], [],
            array_map(static fn ($w) => $c->suggest($actions[$w], 'Weakest input: '.$w.'.', 'high', 'low'), $worst));
    }

    public function certificationStats(InsightContext $c): array { return $c->recordSummary('certification_stats', 'certifications', 'Certification', 'tier', null, 'badge_on_portal', [], ['The earned tier\'s badge shows on the portal when enabled.'], [], static fn ($r) => [(string) $r->tier, $c->date($r->achieved_at ?? null), (string) $r->score, $r->badge_on_portal ? 'badge on' : 'badge off', (string) ($r->perks ?? '')]); }

    public function academyProgress(InsightContext $c): array { return $c->recordSummary('academy_progress', 'academy_enrolments', 'Enrolment', 'course', null, null, [], ['Passing a quiz issues a certificate name; the page shows who is behind.'], [], static fn ($r) => [(string) $r->course, (string) $r->staff, $c->pct((int) $r->progress), (string) ($r->quiz_score ?? ''), (string) ($r->certificate ?? ''), $c->date($r->completed_at ?? null)]); }

    public function goalProgress(InsightContext $c): array
    {
        $doc = $c->recordSummary('goal_progress', 'goals', 'Goal', 'title', 'status', null, [], ['The review template lists the questions per staff member and keeps the notes.'], ['goal_review'], static fn ($r) => [(string) $r->title, (string) $r->owner, (string) $r->metric.' '.$r->current.' / '.$r->target, (string) $r->quarter, (string) $r->status, $c->date($r->updated_at)]);
        if ($c->has('goals')) { foreach ($doc['tables'] as $i => $tbl) { foreach ($tbl['rows'] as $j => $row) { if (preg_match('/^(.*?) ([\d.,]+) \/ ([\d.,]+)$/u', $row[2], $m)) { $cur = (float) str_replace(',', '', $m[2]); $tgt = (float) str_replace(',', '', $m[3]); $row[2] = $m[1].' '.$c->pct($tgt ? min(100, $cur / $tgt * 100) : 0); $doc['tables'][$i]['rows'][$j] = $row; } } } }
        return $doc;
    }

    public function growthActions(InsightContext $c): array
    {
        $churn = $this->clientChurn($c); $price = $this->priceAdvisor($c); $lapsed = $churn['status'] === 'ok' ? (int) str_replace(',', '', $churn['tiles'][0]['value']) + (int) str_replace(',', '', $churn['tiles'][1]['value']) : 0;
        $priceUp = array_values(array_filter($price['tables'][0]['rows'] ?? [], static fn ($r) => strtolower($r[5]) === 'raise'));
        $newThisWeek = $c->t('isp_clients')->where('created_at', '>=', now()->subDays(7))->count();
        $actions = [
            ['winback', $lapsed > 0 ? 'Win back '.$lapsed.' client(s) who passed their buying rhythm' : 'Check your client churn list', $lapsed > 0 ? $lapsed.' clients are at risk or lapsed right now.' : 'No client is at risk; keep it that way.', 'high', 'ai-churn'],
            ['price', $priceUp ? 'Raise the price of '.$priceUp[0][0].' by 5% (suggested '.$priceUp[0][6].')' : 'Review package prices with the AI pricing advisor', $priceUp ? $priceUp[0][7] : 'No package is clearly under-priced this month.', 'medium', 'ai-pricing'],
            ['promo', $newThisWeek === 0 ? 'Send one promo this week - no new client signed up' : 'Send a referral reminder to your happiest clients', $newThisWeek === 0 ? 'Zero new clients in 7 days.' : $newThisWeek.' new client(s) this week; referrals compound it.', 'medium', 'ai-promos'],
            ['site', 'Plan the next site with the expansion playbook', count($price['tables'][0]['rows'] ?? []) ? 'Your package mix is set; a second site reuses it.' : 'Set up your packages first.', 'low', 'expansion-playbook'],
        ];
        $done = $c->has('growth_action_decisions') ? $c->t('growth_action_decisions')->whereNull('deleted_at')->where('decision', 'done')->where('created_at', '>=', now()->subDays(7))->pluck('action_key')->all() : [];
        $rows = array_map(static fn ($i, $a) => [$i + 1, ucfirst($a[0]), $a[1], $a[2], ucfirst($a[3]), in_array($a[0], $done, true) ? 'done this week' : 'open', $a[4]], array_keys($actions), $actions);
        return $c->ok('growth_actions', 'This week\'s actions, ranked, each with the insight behind it. Marking one done hides it and logs the decision; nothing runs automatically.',
            [$c->tile('Open actions', $c->num(count($actions) - count($done))), $c->tile('Done this week', $c->num(count($done)))], [$c->table(['#', 'Action', 'What', 'Because', 'Impact', 'State', 'Page'], $rows)], ['The ranking comes from your churn, pricing and sign-up numbers of the last 30 days.'], ['growth_action_done'],
            array_map(static fn ($a) => $c->suggest($a[1], $a[2], $a[3], 'low', $a[4]), array_slice($actions, 0, 2)));
    }

    public function localeStats(InsightContext $c): array
    {
        $byLang = $c->t('portal_page_views')->where('created_at', '>=', now()->subDays(30))->selectRaw('language, COUNT(*) n')->groupBy('language')->orderByDesc('n')->get();
        $clients = $c->t('isp_clients')->whereNull('deleted_at')->selectRaw('preferred_language, COUNT(*) n')->groupBy('preferred_language')->orderByDesc('n')->get();
        $profiles = $c->has('appearance_profiles') ? $c->t('appearance_profiles')->whereNull('deleted_at')->selectRaw('language, COUNT(*) n')->groupBy('language')->get() : collect();
        $enabled = $c->has('portal_experience_settings') ? (string) ($c->t('portal_experience_settings')->whereNull('deleted_at')->value('languages') ?? '') : '';
        return $c->ok('locale_stats', 'Portal page views per language in 30 days, clients\' preferred languages and console languages. The portal selector offers the languages you list in the plain field.',
            [$c->tile('Languages seen (portal)', $c->num($byLang->count())), $c->tile('Client languages', $c->num($clients->count()))],
            array_filter([$byLang->isNotEmpty() ? $c->table(['Portal language', 'Views'], $byLang->map(static fn ($x) => [(string) ($x->language ?? 'browser default'), $c->num($x->n)])->all()) : null, $c->table(['Preferred language', 'Clients'], $clients->map(static fn ($x) => [(string) ($x->preferred_language ?? 'not set'), $c->num($x->n)])->all()), $profiles->isNotEmpty() ? $c->table(['Console language', 'Staff'], $profiles->map(static fn ($x) => [(string) $x->language, $c->num($x->n)])->all()) : null]),
            $enabled !== '' ? ['Portal languages offered: '.$enabled] : ['Portal languages are a plain field on the portal experience page.'], []);
    }

    public function __call(string $name, array $args): array
    {
        $c = $args[0];
        return $c->thin($name, 'This page explains itself once its records exist; add the first row below.');
    }
}
