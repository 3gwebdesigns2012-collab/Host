<?php
namespace App\Services\Notifications;

use App\Services\Platform\PlatformSettings;
use App\Services\Platform\ResellerSubscription;
use App\Services\Sms\ResellerSmsSender;
use App\Support\BillingPackageCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Evaluates the admin's notification triggers on every scheduler pass (once a minute on the live site).
 *
 * Every trigger maps to a `kind`; each kind knows how to find the situations it describes and uses
 * `notification_log` (unique per reseller + trigger + subject) so a situation is announced exactly once
 * even if the scheduler runs late or twice. Timing triggers (72 h / 48 h / 24 h before a package ends)
 * are evaluated as a group so a late scheduler sends the most urgent reminder only.
 *
 * Reseller-owner messages go to the owner members (e-mail always, SMS/WhatsApp when a provider is
 * configured); customer messages go through Notifier with the trigger wording as the default body
 * (a reseller's own template override still wins).
 */
final class TriggerRunner
{
    private const LOOKBACK_MINUTES = 15; // events of the last quarter hour (scheduler-safe for missed runs up to 15 min)
    /** @var array<int, object>|null */
    private ?array $enabled = null;

    public function __construct(private readonly Notifier $notifier, private readonly ResellerSmsSender $sms, private readonly WhatsAppService $whatsapp, private readonly NotificationRuns $runs) {}

    /** @return array<string,mixed> report keyed by trigger code (or kind for grouped kinds) */
    public function run(): array
    {
        $report = [];
        $grouped = ['reseller_subscription_expiring', 'session_expiry_reminder'];
        foreach ($this->triggers() as $trigger) {
            if (in_array($trigger->kind, $grouped, true)) { continue; }
            $report = $this->step($report, $trigger->code, fn () => $this->evaluate($trigger));
        }
        $report = $this->step($report, 'reseller_subscription_expiring', fn () => $this->resellerExpiring());
        $report = $this->step($report, 'session_expiry_reminder', fn () => $this->expiryReminders());
        return $report;
    }

    /** Enabled triggers (one query per run). @return array<int, object> */
    private function triggers(): array
    {
        return $this->enabled ??= NotificationTriggers::enabled();
    }

    /** Enabled triggers of one kind keyed by offset (null → 0), ascending. @return array<int, object> */
    private function ofKind(string $kind): array
    {
        $out = [];
        foreach ($this->triggers() as $trigger) { if ($trigger->kind === $kind) { $out[(int)($trigger->offset_minutes ?? 0)] = $trigger; } }
        ksort($out);
        return $out;
    }

    private function evaluate(object $t): mixed
    {
        return match ($t->kind) {
            'reseller_subscription_expired' => $this->resellerExpired($t),
            'reseller_suspended' => $this->resellerSuspended($t),
            'platform_payment_received' => $this->platformPaymentReceived($t),
            'platform_invoice_overdue' => $this->platformInvoiceOverdue($t),
            'router_offline' => $this->routerHealth($t, true),
            'router_back_online' => $this->routerHealth($t, false),
            'daily_sales_summary' => $this->salesSummary($t, false),
            'weekly_sales_summary' => $this->salesSummary($t, true),
            'new_customer_registered' => $this->newCustomers($t),
            'payment_receipt' => $this->runs->sendReceipts($t->body),
            'payment_failed' => $this->paymentEvents($t, ['failed'], 'failed'),
            'payment_abandoned' => $this->paymentEvents($t, ['expired', 'cancelled'], 'abandoned'),
            'subscription_renewal_reminder' => $this->runs->sendRenewalReminders($t->body),
            'suspension_notice' => $this->runs->sendSuspensionNotices($t->body),
            'customer_welcome' => $this->customerWelcome($t),
            default => 'unsupported kind: '.$t->kind,
        };
    }

    /** ------------------------------------------------------------------ reseller owner */

    /** 72/48/24 h warnings: the most urgent due reminder that has not been sent yet; later thresholds are marked as covered. */
    private function resellerExpiring(): array
    {
        $triggers = $this->ofKind('reseller_subscription_expiring');
        if ($triggers === []) { return ['status' => 'disabled']; }
        $now = now(); $sent = 0; $seen = 0;
        $rows = DB::table('resellers')->whereIn('status', ['trial', 'active'])->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '>', $now)->where('subscription_ends_at', '<=', $now->copy()->addMinutes(max(array_keys($triggers))))
            ->orderBy('id')->limit(500)->get(['id', 'name', 'status', 'subscription_ends_at']);
        foreach ($rows as $r) {
            $seen++;
            $remaining = (int) ceil((strtotime((string)$r->subscription_ends_at) - $now->getTimestamp()) / 60);
            $eligible = array_filter($triggers, static fn (object $t, int $offset): bool => $remaining <= $offset, ARRAY_FILTER_USE_BOTH);
            ksort($eligible);
            $chosen = null;
            foreach ($eligible as $offset => $t) { if (! $this->logged((int)$r->id, $t->code, $this->subSubject($r, $offset))) { $chosen = [$offset, $t]; break; } }
            if ($chosen === null) { continue; }
            [$offset, $t] = $chosen;
            $result = $this->notifyOwners($t, (int)$r->id, $this->subSubject($r, $offset), $this->resellerVars($r));
            $sent += ($result['status'] ?? '') === 'sent' ? 1 : 0;
            foreach ($eligible as $o => $later) { if ($o > $offset) { $this->claim((int)$r->id, $later->code, $this->subSubject($r, $o), 'superseded', 'superseded'); } }
        }
        return ['status' => 'ran', 'due' => $seen, 'sent' => $sent];
    }

    private function resellerExpired(object $t): array
    {
        if (! ResellerSubscription::autoSuspend()) { return ['status' => 'skipped', 'reason' => 'automatic suspension is off']; } // no grace period to announce
        $now = now(); $sent = 0;
        $rows = DB::table('resellers')->whereIn('status', ['trial', 'active'])->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '<=', $now)->where('subscription_ends_at', '>', ResellerSubscription::cutoff())
            ->orderBy('id')->limit(500)->get(['id', 'name', 'status', 'subscription_ends_at']);
        foreach ($rows as $r) {
            $subject = 'expired:'.$r->id.':'.$this->stamp($r->subscription_ends_at);
            if ($this->logged((int)$r->id, $t->code, $subject)) { continue; }
            $sent += ($this->notifyOwners($t, (int)$r->id, $subject, $this->resellerVars($r))['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    private function resellerSuspended(object $t): array
    {
        $sent = 0;
        $rows = DB::table('resellers')->where('status', 'suspended')->whereNotNull('subscription_ends_at')->where('updated_at', '>=', now()->subDay())->orderBy('id')->limit(500)->get(['id', 'name', 'status', 'subscription_ends_at']);
        foreach ($rows as $r) {
            $subject = 'suspended:'.$r->id.':'.$this->stamp($r->subscription_ends_at);
            if ($this->logged((int)$r->id, $t->code, $subject)) { continue; }
            $sent += ($this->notifyOwners($t, (int)$r->id, $subject, $this->resellerVars($r))['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    private function platformPaymentReceived(object $t): array
    {
        $sent = 0;
        $rows = DB::table('platform_invoices as i')->join('resellers as r', 'r.id', '=', 'i.reseller_id')
            ->leftJoin('platform_subscriptions as s', 's.id', '=', 'i.platform_subscription_id')->leftJoin('platform_plans as p', 'p.id', '=', 's.platform_plan_id')
            ->where('i.status', 'paid')->where('i.paid_at', '>=', now()->subDays(2))->orderBy('i.id')->limit(300)
            ->get(['i.id', 'i.reseller_id', 'i.reference', 'i.amount_minor', 'i.currency', 'i.paid_at', 'r.name', 'r.status', 'r.subscription_ends_at', 'p.name as plan']);
        foreach ($rows as $i) {
            if ($this->logged((int)$i->reseller_id, $t->code, 'invoice:'.$i->id)) { continue; }
            $vars = $this->resellerVars($i, (int)$i->reseller_id) + ['amount' => BillingPackageCatalog::money((int)$i->amount_minor, (string)($i->currency ?: 'KES')), 'reference' => (string)$i->reference];
            $sent += ($this->notifyOwners($t, (int)$i->reseller_id, 'invoice:'.$i->id, $vars)['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    private function platformInvoiceOverdue(object $t): array
    {
        $sent = 0;
        $rows = DB::table('platform_invoices as i')->join('resellers as r', 'r.id', '=', 'i.reseller_id')
            ->whereNotIn('i.status', ['paid', 'void', 'cancelled', 'refunded'])->whereNotNull('i.due_at')->where('i.due_at', '<', now())->where('i.due_at', '>=', now()->subDays(90))
            ->orderBy('i.id')->limit(300)->get(['i.id', 'i.reseller_id', 'i.reference', 'i.amount_minor', 'i.currency', 'i.due_at', 'r.name', 'r.status', 'r.subscription_ends_at']);
        foreach ($rows as $i) {
            if ($this->logged((int)$i->reseller_id, $t->code, 'invoice:'.$i->id.':overdue')) { continue; }
            $vars = $this->resellerVars($i, (int)$i->reseller_id) + ['amount' => BillingPackageCatalog::money((int)$i->amount_minor, (string)($i->currency ?: 'KES')), 'reference' => (string)$i->reference, 'due_at' => $this->stamp($i->due_at, 'd M Y')];
            $sent += ($this->notifyOwners($t, (int)$i->reseller_id, 'invoice:'.$i->id.':overdue', $vars)['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    private function routerHealth(object $t, bool $offline): array
    {
        $sent = 0;
        $query = DB::table('isp_routers as rt')->join('resellers as r', 'r.id', '=', 'rt.reseller_id')->where('rt.enabled', true)->whereIn('r.status', ['trial', 'active']);
        $rows = $offline
            ? (clone $query)->where('rt.health', 'offline')->orderBy('rt.id')->limit(300)->get(['rt.id', 'rt.reseller_id', 'rt.name', 'rt.host', 'rt.heartbeat_at', 'rt.updated_at', 'r.name', 'r.status', 'r.subscription_ends_at'])
            : (clone $query)->whereIn('rt.health', ['online', 'degraded'])->where('rt.updated_at', '>=', now()->subDay())->orderBy('rt.id')->limit(300)->get(['rt.id', 'rt.reseller_id', 'rt.name', 'rt.host', 'rt.heartbeat_at', 'rt.updated_at', 'r.name', 'r.status', 'r.subscription_ends_at']);
        foreach ($rows as $rt) {
            $subject = 'router:'.$rt->id.':'.($offline ? 'offline' : 'online').':'.now()->format('Ymd'); // at most once a day per router and state
            if (! $offline && ! DB::table('notification_log')->where('reseller_id', $rt->reseller_id)->where('event', 'router_offline')->where('subject', 'like', 'router:'.$rt->id.':offline:%')->exists()) { continue; } // never reported down
            if ($this->logged((int)$rt->reseller_id, $t->code, $subject)) { continue; }
            $vars = $this->resellerVars($rt, (int)$rt->reseller_id) + ['router' => (string)$rt->name, 'host' => (string)$rt->host, 'since' => $this->stamp($rt->heartbeat_at ?: $rt->updated_at)];
            $sent += ($this->notifyOwners($t, (int)$rt->reseller_id, $subject, $vars)['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    private function salesSummary(object $t, bool $weekly): array
    {
        $now = now();
        if ($weekly ? $now->dayOfWeekIso !== 1 : $now->hour < 18) { return ['status' => 'not_due']; }
        $from = $weekly ? $now->copy()->subDays(7)->startOfDay() : $now->copy()->startOfDay(); $to = $weekly ? $from->copy()->addDays(7) : $now->copy();
        $isoWeek = str_pad((string)$now->isoWeek(), 2, '0', STR_PAD_LEFT); $isoYear = (string)$now->isoWeekYear();
        $label = $weekly ? 'week '.$isoYear.'-W'.$isoWeek : $now->format('D d M Y');
        $sent = 0;
        $resellers = DB::table('resellers')->whereIn('status', ['trial', 'active'])->orderBy('id')->limit(1000)->get(['id', 'name', 'status', 'subscription_ends_at']);
        foreach ($resellers as $r) {
            $subject = ($weekly ? 'week:'.$r->id.':'.$isoYear.'W'.$isoWeek : 'day:'.$r->id.':'.$now->format('Ymd'));
            if ($this->logged((int)$r->id, $t->code, $subject)) { continue; }
            $stats = $this->salesStats((int)$r->id, $from, $to);
            if ($stats['payments'] === 0 && ! $weekly) { $this->claim((int)$r->id, $t->code, $subject, 'none', 'skipped'); continue; } // nothing sold today: stay quiet
            $vars = $this->resellerVars($r) + $stats + ['date' => $now->format('D d M Y'), 'week' => $label];
            $sent += ($this->notifyOwners($t, (int)$r->id, $subject, $vars)['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    /** @return array{payments:int, revenue:string, sessions:int, customers:int} */
    private function salesStats(int $resellerId, Carbon $from, Carbon $to): array
    {
        $paid = DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->selectRaw('COUNT(*) AS c, COALESCE(SUM(amount_minor),0) AS s')->first();
        return [
            'payments' => (int)($paid->c ?? 0), 'revenue' => BillingPackageCatalog::money((int)($paid->s ?? 0)),
            'sessions' => (int)DB::table('client_sessions')->where('reseller_id', $resellerId)->whereBetween('created_at', [$from, $to])->count(),
            'customers' => (int)DB::table('isp_clients')->where('reseller_id', $resellerId)->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    private function newCustomers(object $t): array
    {
        $sent = 0;
        $rows = DB::table('isp_clients as c')->join('resellers as r', 'r.id', '=', 'c.reseller_id')
            ->where('c.created_at', '>=', now()->subMinutes(self::LOOKBACK_MINUTES))->whereIn('r.status', ['trial', 'active'])
            ->whereExists(static fn ($q) => $q->selectRaw('1')->from('billing_payments as p')->whereColumn('p.isp_client_id', 'c.id')->where('p.status', 'succeeded'))
            ->orderBy('c.id')->limit(200)->get(['c.id', 'c.name', 'c.phone', 'c.reseller_id', 'r.name', 'r.status', 'r.subscription_ends_at']);
        foreach ($rows as $c) {
            if ($this->logged((int)$c->reseller_id, $t->code, 'client:'.$c->id)) { continue; }
            $site = (string)DB::table('client_sessions as s')->join('isp_routers as rt', 'rt.id', '=', 's.isp_router_id')->join('sales_points as sp', 'sp.id', '=', 'rt.sales_point_id')->where('s.isp_client_id', $c->id)->orderByDesc('s.id')->value('sp.name');
            $vars = $this->resellerVars($c, (int)$c->reseller_id) + ['name' => (string)($c->name ?: $c->phone), 'phone' => (string)$c->phone, 'site' => $site !== '' ? $site : 'the portal', 'customers' => (string)DB::table('isp_clients')->where('reseller_id', $c->reseller_id)->count()];
            $sent += ($this->notifyOwners($t, (int)$c->reseller_id, 'client:'.$c->id, $vars)['status'] ?? '') === 'sent' ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    /** ------------------------------------------------------------------ customers */

    private function expiryReminders(): mixed
    {
        $bodies = [];
        foreach ($this->ofKind('session_expiry_reminder') as $minutes => $t) { if (in_array($minutes, [60, 10], true)) { $bodies[$minutes] = $t->body; } }
        if ($bodies === []) { return ['status' => 'disabled']; }
        return $this->runs->sendExpiryReminders($bodies);
    }

    private function paymentEvents(object $t, array $statuses, string $tag): array
    {
        $sent = 0;
        $rows = DB::table('billing_payments as p')->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')->join('resellers as r', 'r.id', '=', 'p.reseller_id')->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')
            ->whereIn('p.status', $statuses)->whereNotIn('p.provider', ['voucher', 'manual'])->whereBetween('p.updated_at', [now()->subMinutes(self::LOOKBACK_MINUTES), now()])
            ->whereIn('r.status', ['trial', 'active'])->orderBy('p.id')->limit(200)
            ->get(['p.id', 'p.reseller_id', 'p.reference', 'p.amount_minor', 'p.currency', 'c.phone', 'c.name', 'pk.name as package']);
        foreach ($rows as $p) {
            $vars = ['name' => (string)($p->name ?? ''), 'package' => (string)($p->package ?? 'your bundle'), 'amount' => BillingPackageCatalog::money((int)$p->amount_minor, (string)($p->currency ?: 'KES')), 'reference' => (string)$p->reference];
            $sent += $this->notifyCustomer($t, (int)$p->reseller_id, 'payment:'.$p->id.':'.$tag, (string)$p->phone, $vars) ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    private function customerWelcome(object $t): array
    {
        $sent = 0;
        $rows = DB::table('isp_clients as c')->join('resellers as r', 'r.id', '=', 'c.reseller_id')
            ->where('c.created_at', '>=', now()->subMinutes(self::LOOKBACK_MINUTES))->whereIn('r.status', ['trial', 'active'])
            ->whereExists(static fn ($q) => $q->selectRaw('1')->from('billing_payments as p')->whereColumn('p.isp_client_id', 'c.id')->where('p.status', 'succeeded'))
            ->orderBy('c.id')->limit(200)->get(['c.id', 'c.phone', 'c.name', 'c.reseller_id']);
        foreach ($rows as $c) {
            $sent += $this->notifyCustomer($t, (int)$c->reseller_id, 'welcome:'.$c->id, (string)$c->phone, ['name' => (string)($c->name ?: '')]) ? 1 : 0;
        }
        return ['status' => 'ran', 'sent' => $sent];
    }

    /** ------------------------------------------------------------------ delivery */

    /** Owner members (role owner) of a reseller: e-mail + phone per member. @return array<string,mixed> */
    private function notifyOwners(object $t, int $resellerId, string $subject, array $vars): array
    {
        $members = DB::table('reseller_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.reseller_id', $resellerId)->where('m.role', 'owner')->get(['u.id', 'u.email', 'u.phone']);
        if ($members->isEmpty()) { return ['status' => 'skipped', 'reason' => 'no_owner']; }
        $out = ['status' => 'skipped', 'recipients' => $members->count(), 'channels' => []];
        foreach ($members as $m) {
            $key = mb_substr($subject.':u'.$m->id, 0, 80);
            if (! $this->claim($resellerId, $t->code, $key, (string)($m->email ?: $m->phone ?: ''))) { continue; }
            $result = $this->deliver($t, $resellerId, $m, $vars);
            DB::table('notification_log')->where('reseller_id', $resellerId)->where('event', $t->code)->where('subject', $key)->update(['status' => $result['status'], 'detail' => json_encode($result)]);
            $out['channels'][(string)$m->id] = $result['channels'];
            if ($result['status'] !== 'skipped') { $out['status'] = $result['status']; }
        }
        return $out;
    }

    private function deliver(object $t, int $resellerId, object $member, array $vars): array
    {
        $body = TemplateCatalog::render((string)$t->body, $vars);
        $subject = TemplateCatalog::render((string)($t->subject ?? ''), $vars);
        $channels = (array)$t->channels;
        $result = ['status' => 'skipped', 'channels' => [], 'subject' => $subject, 'body' => $body];
        $email = (string)($member->email ?? '');
        if (in_array('email', $channels, true) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::raw($body, static fn ($message) => $message->to($email)->subject($subject !== '' ? $subject : 'RemitOva notification'));
                $result['channels']['email'] = ['status' => 'sent', 'to' => $email];
            } catch (Throwable $e) {
                $result['channels']['email'] = ['status' => 'failed', 'message' => $e->getMessage()];
            }
        }
        $phone = $this->notifier->msisdn((string)($member->phone ?? ''));
        if ($phone !== null) {
            if (in_array('sms', $channels, true)) {
                if (! $this->notifier->smsConfigured($resellerId)) { $result['channels']['sms'] = ['status' => 'skipped', 'reason' => 'no_sms_provider']; }
                else {
                    try { $r = $this->sms->send($resellerId, [$phone], $body, (string)$t->code); $result['channels']['sms'] = ['status' => 'sent', 'provider' => $r['provider'] ?? null, 'sms_log_id' => $r['sms_log_id'] ?? null]; }
                    catch (Throwable $e) { $result['channels']['sms'] = ['status' => 'failed', 'message' => $e->getMessage()]; }
                }
            }
            if (in_array('whatsapp', $channels, true)) {
                $r = $this->whatsapp->send($resellerId, [$phone], $body, $vars, (string)$t->code);
                $result['channels']['whatsapp'] = isset($r['error']) ? ['status' => 'skipped', 'reason' => $r['error']] : ['status' => ! empty($r['accepted']) ? 'sent' : 'failed', 'provider' => $r['provider'] ?? null];
            }
        }
        $statuses = array_column($result['channels'], 'status');
        $result['status'] = in_array('sent', $statuses, true) ? 'sent' : (in_array('failed', $statuses, true) ? 'failed' : 'skipped');
        return $result;
    }

    /** Customer message through Notifier (SMS/WhatsApp) with the trigger wording as default body. */
    private function notifyCustomer(object $t, int $resellerId, string $subject, string $phone, array $vars): bool
    {
        if (! $this->claim($resellerId, $t->code, $subject, mb_substr($phone, 0, 32))) { return false; }
        try {
            $result = $this->notifier->send($resellerId, (string)$t->code, $vars, [$phone], (string)$t->code, (string)$t->body);
            $status = (string)($result['status'] ?? 'skipped'); $detail = $result;
        } catch (Throwable $e) {
            $status = 'failed'; $detail = ['error' => $e->getMessage()];
        }
        DB::table('notification_log')->where('reseller_id', $resellerId)->where('event', $t->code)->where('subject', $subject)->update(['status' => $status, 'detail' => json_encode($detail)]);
        return true;
    }

    /** Inserts the pending log row; false when the subject was already handled. */
    private function claim(int $resellerId, string $event, string $subject, string $recipient, string $status = 'pending'): bool
    {
        try {
            DB::table('notification_log')->insert(['reseller_id' => $resellerId, 'event' => $event, 'subject' => mb_substr($subject, 0, 80), 'recipient' => mb_substr($recipient, 0, 32), 'status' => $status, 'created_at' => now()]);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function logged(int $resellerId, string $event, string $subject): bool
    {
        return DB::table('notification_log')->where('reseller_id', $resellerId)->where('event', $event)->where('subject', mb_substr($subject, 0, 80))->exists();
    }

    /** @return array<string,string> */
    private function resellerVars(object $r, ?int $resellerId = null): array
    {
        $plan = DB::table('platform_subscriptions as s')->join('platform_plans as p', 'p.id', '=', 's.platform_plan_id')->where('s.reseller_id', $resellerId ?? $r->id)->orderByDesc('s.id')->value('p.name');
        $support = trim((string)PlatformSettings::value('contact', 'support_email', '')) ?: trim((string)PlatformSettings::value('contact', 'email', ''));
        return [
            'business' => (string)$r->name, 'plan' => (string)($plan ?: 'current'),
            'expires_at' => $r->subscription_ends_at ? Carbon::parse($r->subscription_ends_at)->format('d M Y H:i') : '',
            'grace_hours' => (string)ResellerSubscription::graceHours(), 'grace_left' => (string)(ResellerSubscription::graceLeftHours($r->subscription_ends_at ?? null) ?? 0),
            'pay_url' => url('/reseller/billing'), 'support_email' => $support !== '' ? $support : 'support@netbill.co.ke',
        ];
    }

    private function subSubject(object $r, int $offsetMinutes): string
    {
        return 'sub:'.$r->id.':'.$this->stamp($r->subscription_ends_at).':'.$offsetMinutes;
    }

    /** Compact, sortable stamp (20261210093000) for idempotency keys; or a formatted date when $format is given. */
    private function stamp(?string $time, string $format = 'YmdHis'): string
    {
        return $time ? Carbon::parse($time)->format($format) : 'none';
    }

    private function step(array $report, string $key, callable $call): array
    {
        try { $report[$key] = $call(); }
        catch (Throwable $e) { $report[$key] = 'error: '.$e->getMessage(); Log::warning('notification.trigger.failed', ['trigger' => $key, 'error' => $e->getMessage()]); }
        return $report;
    }
}
