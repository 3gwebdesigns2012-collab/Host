<?php
namespace App\Services\Platform;

use App\Services\Extension\SessionLifecycleService;
use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Reseller automations that run from the platform reconcile step (extended feature specification AP.225, AP.227,
 * AO.196): scheduled actions, alert rules and client onboarding sequences. Every step is read-only unless a
 * reseller-created row says otherwise, is scoped to that reseller and writes its outcome back on the row.
 */
final class ResellerAutomationService
{
    /** Scheduled actions whose run_at has passed: one pass, outcome written to status/result. @return array<string,int> */
    public function runScheduledActions(): array
    {
        $counts = ['done' => 0, 'failed' => 0];
        $due = DB::table('reseller_scheduled_actions')->whereNull('deleted_at')->where('status', 'scheduled')
            ->whereNotNull('run_at')->where('run_at', '<=', now())->orderBy('id')->limit(200)->get();
        foreach ($due as $row) {
            try {
                $result = $this->performScheduledAction($row);
                DB::table('reseller_scheduled_actions')->where('id', $row->id)->update(['status' => 'done', 'result' => mb_substr($result, 0, 200), 'updated_at' => now()]);
                $counts['done']++;
            } catch (Throwable $e) {
                DB::table('reseller_scheduled_actions')->where('id', $row->id)->update(['status' => 'failed', 'result' => mb_substr($e->getMessage(), 0, 200), 'updated_at' => now()]);
                $counts['failed']++;
                Log::debug('scheduled_action_failed', ['id' => $row->id, 'e' => $e->getMessage()]);
            }
        }
        return $counts;
    }

    private function performScheduledAction(object $row): string
    {
        $rid = (int)($row->reseller_id ?? 0);
        abort_if($rid <= 0, 422, 'Scheduled action has no reseller.');
        $target = trim((string)($row->target ?? '')); $payload = trim((string)($row->payload ?? ''));
        return match ((string)$row->action) {
            'price_change' => $this->changePackagePrice($rid, $target, $payload),
            'end_package' => $this->endPackage($rid, $target),
            'discount_start' => $this->setDiscount($rid, $target, true),
            'discount_end' => $this->setDiscount($rid, $target, false),
            'send_sms' => $this->sendSms($rid, $target, $payload),
            'disconnect_segment' => $this->disconnectSegment($rid, $target),
            default => throw new \RuntimeException('Unknown action "'.$row->action.'".'),
        };
    }

    private function package(int $rid, string $target): object
    {
        $pkg = DB::table('internet_packages')->where('reseller_id', $rid)->where('id', (int)$target)->first();
        abort_unless($pkg, 404, 'Package #'.$target.' not found.');
        return $pkg;
    }

    private function changePackagePrice(int $rid, string $target, string $payload): string
    {
        $pkg = $this->package($rid, $target);
        $price = (int)$payload; abort_if($price < 0, 422, 'New price must be zero or more (minor units).');
        DB::table('internet_packages')->where('id', $pkg->id)->update(['price_minor' => $price, 'updated_at' => now()]);
        return 'Price of '.$pkg->name.' set to '.$price.' minor units.';
    }

    private function endPackage(int $rid, string $target): string
    {
        $pkg = $this->package($rid, $target);
        DB::table('internet_packages')->where('id', $pkg->id)->update(['enabled' => false, 'updated_at' => now()]);
        return $pkg->name.' disabled; existing bundles keep running until they end.';
    }

    /** Coupons carry the discount: starting one re-enables the code, ending one disables it. */
    private function setDiscount(int $rid, string $code, bool $on): string
    {
        $coupon = DB::table('coupon_codes')->where('reseller_id', $rid)->where('code', strtoupper($code))->first();
        abort_unless($coupon, 404, 'Coupon "'.$code.'" not found.');
        DB::table('coupon_codes')->where('id', $coupon->id)->update(['enabled' => $on, 'updated_at' => now()]);
        return 'Coupon '.strtoupper($code).($on ? ' activated.' : ' switched off.');
    }

    private function sendSms(int $rid, string $segment, string $message): string
    {
        abort_if(mb_strlen($message) < 3, 422, 'The message is empty.');
        $q = DB::table('isp_clients')->where('reseller_id', $rid)->where('status', 'active')->whereNotNull('phone');
        if (str_starts_with($segment, 'package:')) { $q->whereIn('id', DB::table('billing_payments')->select('isp_client_id')->where('reseller_id', $rid)->where('internet_package_id', (int)substr($segment, 8))->where('status', 'succeeded')); }
        $phones = $q->orderBy('id')->limit(500)->pluck('phone')->map(static fn($p) => (string)$p)->all();
        abort_if($phones === [], 422, 'No active clients in this segment.');
        $out = app(Notifier::class)->send($rid, 'scheduled_message', ['message' => $message], $phones, 'scheduled', $message);
        return 'Sent to '.count($phones).' client(s): '.($out['status'] ?? 'unknown').'.';
    }

    private function disconnectSegment(int $rid, string $target): string
    {
        $q = DB::table('client_sessions')->where('reseller_id', $rid)->where('status', 'active');
        if ($target !== '' && $target !== 'all') { $q->whereIn('billing_payment_id', DB::table('billing_payments')->select('id')->where('reseller_id', $rid)->where('internet_package_id', (int)$target)); }
        $ids = $q->orderBy('id')->limit(500)->pluck('id')->map(static fn($id) => (int)$id)->all();
        if ($ids === []) { return 'No active sessions to disconnect.'; }
        $r = SessionLifecycleService::end($ids, 'scheduled_action', 0, $rid);
        return 'Disconnected '.(int)($r['ended'] ?? 0).' session(s).';
    }

    /** Reseller alert rules (AP.227): each metric is read through the shared alert value reader, scoped to the reseller. @return array<int,array<string,mixed>> */
    public function evaluateResellerAlertRules(): array
    {
        $fired = [];
        foreach (DB::table('reseller_alert_rules')->whereNull('deleted_at')->where('enabled', true)->orderBy('id')->get() as $rule) {
            $rid = (int)($rule->reseller_id ?? 0);
            if ($rid <= 0 || ! in_array($rule->metric, ['revenue_today', 'failed_payments_1h', 'router_silent_min', 'sessions_active', 'tickets_open', 'sms_balance'], true)) { continue; }
            try {
                $value = $this->metricValue($rid, (string)$rule->metric);
                $threshold = (float)$rule->threshold;
                $hit = match ((string)$rule->operator) { 'below' => $value < $threshold, 'equals' => abs($value - $threshold) < 0.0001, default => $value > $threshold };
                $coolDown = $rule->last_fired_at && strtotime((string)$rule->last_fired_at) > time() - max(60, (int)($rule->cooldown_minutes ?? 60)) * 60;
                if (! $hit || $coolDown) { continue; }
                $title = 'Alert: '.str_replace('_', ' ', $rule->metric).' is '.$rule->operator.' '.$rule->threshold.' (now '.round($value, 2).')';
                $this->deliverAlert($rid, (string)($rule->channels ?? ''), (string)($rule->name ?? $title), $title);
                DB::table('reseller_alert_rules')->where('id', $rule->id)->update(['last_fired_at' => now(), 'updated_at' => now()]);
                $fired[] = ['id' => (int)$rule->id, 'reseller_id' => $rid, 'metric' => $rule->metric, 'value' => $value];
            } catch (Throwable $e) { Log::debug('reseller_alert_rule_failed', ['id' => $rule->id, 'e' => $e->getMessage()]); }
        }
        return $fired;
    }

    private function metricValue(int $rid, string $metric): float
    {
        return (float)match ($metric) {
            'revenue_today' => FeatureService::alertValue('revenue_today_minor', $rid) / 100,
            'failed_payments_1h' => FeatureService::alertValue('failed_payments', $rid),
            'router_silent_min' => FeatureService::alertValue('offline_routers', $rid),
            'sessions_active' => DB::table('client_sessions')->where('reseller_id', $rid)->where('status', 'active')->where('paid_until', '>', now())->count(),
            'tickets_open' => DB::table('support_tickets')->where('reseller_id', $rid)->where('status', 'open')->count(),
            'sms_balance' => FeatureService::alertValue('sms_balance', $rid),
            default => 0,
        };
    }

    /** In-app notification for every rule; e-mail / SMS / WhatsApp only on the channels the rule lists. */
    private function deliverAlert(int $rid, string $channels, string $name, string $title): void
    {
        FeatureService::notifyReseller($rid, 'warning', $name, $title, '/reseller/alert-rules');
        $list = array_map('trim', explode(',', strtolower($channels)));
        $owner = DB::table('reseller_members')->where('reseller_id', $rid)->whereIn('role', ['owner', 'reseller_admin'])->orderBy('id')->first();
        $user = $owner ? DB::table('users')->where('id', $owner->user_id)->first() : null;
        if ($user && in_array('email', $list, true) && $user->email && filter_var((string)$user->email, FILTER_VALIDATE_EMAIL)) {
            try { Mail::raw($title, static fn($m) => $m->to((string)$user->email)->subject($name)); } catch (Throwable) {}
        }
        if ($user && $user->phone && (in_array('sms', $list, true) || in_array('whatsapp', $list, true))) {
            try { app(Notifier::class)->send($rid, 'alert_rule', ['rule' => $name], [(string)$user->phone], 'alert_rule', $title); } catch (Throwable) {}
        }
    }

    /** Client onboarding sequences (AO.196): welcome on the first purchase, then one tip per day, each sent once. */
    public function applyOnboardingSequences(): int
    {
        $sent = 0;
        foreach (DB::table('client_onboarding_sequences')->whereNull('deleted_at')->where('enabled', true)->orderBy('id')->get() as $seq) {
            $rid = (int)($seq->reseller_id ?? 0);
            if ($rid <= 0 || trim((string)($seq->welcome_message ?? '')) === '') { continue; }
            // tip_messages is a JSON column: either a list of tips (one per day) or one string with one tip per line.
            $decoded = json_decode((string)($seq->tip_messages ?? ''), true);
            $rawTips = is_array($decoded) ? $decoded : [$decoded ?? (string)($seq->tip_messages ?? '')];
            $tips = [];
            foreach ($rawTips as $tip) { foreach (preg_split('/\r\n|\r|\n/', (string)$tip) ?: [] as $line) { $line = trim($line); if ($line !== '') { $tips[] = $line; } } }
            // Clients whose first succeeded payment is recent enough that the sequence can still be relevant.
            $first = DB::table('billing_payments')->select('isp_client_id', DB::raw('MIN(created_at) as first_paid_at'))
                ->where('reseller_id', $rid)->where('status', 'succeeded')->whereNotNull('isp_client_id')->where('created_at', '>=', now()->subDays(30))
                ->groupBy('isp_client_id')->get();
            foreach ($first as $row) {
                $client = DB::table('isp_clients')->where('id', $row->isp_client_id)->where('reseller_id', $rid)->first();
                if (! $client || ! $client->phone) { continue; }
                $ageDays = (int)floor((time() - strtotime((string)$row->first_paid_at)) / 86400);
                $vars = ['name' => (string)($client->name ?? ''), 'phone' => (string)$client->phone, 'coupon' => (string)($seq->first_purchase_coupon ?? '')];
                if ($ageDays === 0 && ! $this->onboardingDone($rid, (int)$client->id, 'welcome')) {
                    $out = app(Notifier::class)->send($rid, 'onboarding_welcome', $vars, [(string)$client->phone], 'onboarding', (string)$seq->welcome_message);
                    $this->onboardingMark($rid, (int)$client->id, 'welcome', ['status' => $out['status'] ?? 'skipped']);
                    $sent++;
                }
                $tipIndex = $ageDays - 1;
                if ($tipIndex >= 0 && isset($tips[$tipIndex]) && ! $this->onboardingDone($rid, (int)$client->id, 'tip_'.$tipIndex)) {
                    $out = app(Notifier::class)->send($rid, 'onboarding_tip', $vars, [(string)$client->phone], 'onboarding', $tips[$tipIndex]);
                    $this->onboardingMark($rid, (int)$client->id, 'tip_'.$tipIndex, ['status' => $out['status'] ?? 'skipped']);
                    $sent++;
                }
            }
        }
        return $sent;
    }

    private function onboardingDone(int $rid, int $clientId, string $step): bool
    {
        // MySQL renders a JSON column with spaces ("step": "welcome"), SQLite without: compare with the spaces removed.
        return DB::table('audit_events')->where('reseller_id', $rid)->where('event', 'client.onboarding_step')->where('subject_type', 'isp_client')->where('subject_id', (string)$clientId)
            ->whereRaw("REPLACE(metadata, ' ', '') like ?", ['%"step":"'.$step.'"%'])->exists();
    }

    private function onboardingMark(int $rid, int $clientId, string $step, array $extra): void
    {
        DB::table('audit_events')->insert(['reseller_id' => $rid, 'event' => 'client.onboarding_step', 'subject_type' => 'isp_client', 'subject_id' => (string)$clientId,
            'metadata' => json_encode(['step' => $step] + $extra), 'created_at' => now()]);
    }
}
