<?php
namespace App\Services\Notifications;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Event-driven notifications that are produced by sweeps instead of inline hooks, so every payment path
 * (STK callback, Paybill/Till match, voucher redemption, manual settlement) behaves the same.
 * Each subject is recorded in `notification_log` before sending — the unique key makes every sweep idempotent.
 */
final class NotificationRuns
{
    public function __construct(private readonly Notifier $notifier) {}

    /** Payment receipts for succeeded payments of the last 24 hours that have not been acknowledged yet. */
    public function sendReceipts(?string $body = null): int
    {
        $payments = DB::table('billing_payments as p')
            ->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')->join('resellers as r', 'r.id', '=', 'p.reseller_id')
            ->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')
            ->where('p.status', 'succeeded')->whereIn('r.status', ['trial', 'active'])->where('p.created_at', '>=', now()->subDay())
            ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('notification_log as n')->whereColumn('n.reseller_id', 'p.reseller_id')->where('n.event', 'payment_receipt')->whereRaw("n.subject = CONCAT('payment:', p.id)"))
            ->orderBy('p.id')->limit(300)->get(['p.id', 'p.reseller_id', 'p.reference', 'p.amount_minor', 'p.created_at', 'c.phone', 'c.name', 'pk.name as package']);
        $count = 0;
        foreach ($payments as $payment) {
            $expires = DB::table('client_sessions')->where('billing_payment_id', $payment->id)->where('reseller_id', $payment->reseller_id)->where('status', 'active')->orderByDesc('paid_until')->value('paid_until');
            $vars = ['name' => (string)($payment->name ?? ''), 'package' => (string)($payment->package ?? 'your bundle'), 'amount' => number_format(((int)$payment->amount_minor) / 100, 2), 'reference' => (string)$payment->reference, 'expires_at' => $expires ? \Illuminate\Support\Carbon::parse($expires)->format('d M Y H:i') : ''];
            $count += $this->dispatch((int)$payment->reseller_id, 'payment_receipt', 'payment:'.$payment->id, (string)$payment->phone, $vars, $body) ? 1 : 0;
        }
        return $count;
    }

    /** T-60 and T-10 minute reminders for live sessions (wide windows so a once-a-minute cron never misses them). @return array{60:int,10:int} */
    /** @param array<int, ?string>|null $bodies minutes-before → body (null = catalogue default); null = both windows with defaults */
    public function sendExpiryReminders(?array $bodies = null): array
    {
        $now = now(); $out = ['60' => 0, '10' => 0];
        $windows = [60 => [$now->copy()->addMinutes(50), $now->copy()->addMinutes(70)], 10 => [$now->copy()->addMinutes(6), $now->copy()->addMinutes(14)]];
        foreach ($bodies ?? [60 => null, 10 => null] as $minutes => $body) {
            [$from, $to] = $windows[$minutes];
            $sessions = DB::table('client_sessions as s')
                ->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->join('resellers as r', 'r.id', '=', 's.reseller_id')
                ->leftJoin('billing_payments as p', 'p.id', '=', 's.billing_payment_id')->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')
                ->where('s.status', 'active')->whereIn('r.status', ['trial', 'active'])->whereBetween('s.paid_until', [$from, $to])
                ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('notification_log as n')->whereColumn('n.reseller_id', 's.reseller_id')->where('n.event', 'session_expiry_reminder')->whereRaw('n.subject = CONCAT(\'session:\', s.id, \':\', ?)', [(string)$minutes]))
                ->orderBy('s.id')->limit(300)->get(['s.id', 's.reseller_id', 's.paid_until', 'c.phone', 'c.name', 'pk.name as package']);
            foreach ($sessions as $session) {
                $vars = ['name' => (string)($session->name ?? ''), 'package' => (string)($session->package ?? 'your bundle'), 'minutes' => (string)$minutes, 'expires_at' => \Illuminate\Support\Carbon::parse($session->paid_until)->format('d M Y H:i')];
                if ($this->dispatch((int)$session->reseller_id, 'session_expiry_reminder', 'session:'.$session->id.':'.$minutes, (string)$session->phone, $vars, $body)) { $out[(string)$minutes]++; }
            }
        }
        return $out;
    }

    /** Renewal reminder for long bundles (seven days or more) three days before they end (5.21). */
    public function sendRenewalReminders(?string $body = null): int
    {
        $now = now();
        $sessions = DB::table('client_sessions as s')
            ->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->join('resellers as r', 'r.id', '=', 's.reseller_id')
            ->leftJoin('billing_payments as p', 'p.id', '=', 's.billing_payment_id')->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')
            ->where('s.status', 'active')->whereIn('r.status', ['trial', 'active'])->where('pk.validity_minutes', '>=', 10080)
            ->whereBetween('s.paid_until', [$now->copy()->addHours(66), $now->copy()->addHours(78)])
            ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('notification_log as n')->whereColumn('n.reseller_id', 's.reseller_id')->where('n.event', 'subscription_renewal_reminder')->whereRaw("n.subject = CONCAT('session:', s.id, ':renewal')"))
            ->orderBy('s.id')->limit(300)->get(['s.id', 's.reseller_id', 's.paid_until', 'c.phone', 'c.name', 'pk.name as package']);
        $count = 0;
        foreach ($sessions as $session) {
            $count += $this->dispatch((int)$session->reseller_id, 'subscription_renewal_reminder', 'session:'.$session->id.':renewal', (string)$session->phone, ['name' => (string)($session->name ?? ''), 'package' => (string)($session->package ?? 'your plan'), 'expires_at' => \Illuminate\Support\Carbon::parse($session->paid_until)->format('d M Y H:i')], $body) ? 1 : 0;
        }
        return $count;
    }

    /** Suspension notice for sessions that ended within the last hour (after the reconcile pass revoked them). */
    public function sendSuspensionNotices(?string $body = null): int
    {
        $now = now();
        $sessions = DB::table('client_sessions as s')
            ->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->join('resellers as r', 'r.id', '=', 's.reseller_id')
            ->leftJoin('billing_payments as p', 'p.id', '=', 's.billing_payment_id')->leftJoin('internet_packages as pk', 'pk.id', '=', 'p.internet_package_id')
            ->whereIn('s.status', ['revoked', 'expired'])->whereIn('r.status', ['trial', 'active'])->whereBetween('s.paid_until', [$now->copy()->subHour(), $now])
            ->whereExists(static fn($q) => $q->selectRaw('1')->from('billing_payments as p')->whereColumn('p.id', 's.billing_payment_id')->where('p.status', 'succeeded'))
            ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('notification_log as n')->whereColumn('n.reseller_id', 's.reseller_id')->where('n.event', 'suspension_notice')->whereRaw("n.subject = CONCAT('session:', s.id)"))
            ->orderBy('s.id')->limit(300)->get(['s.id', 's.reseller_id', 'c.phone', 'c.name', 'pk.name as package']);
        $count = 0;
        foreach ($sessions as $session) {
            $vars = ['name' => (string)($session->name ?? ''), 'package' => (string)($session->package ?? 'your bundle')];
            $count += $this->dispatch((int)$session->reseller_id, 'suspension_notice', 'session:'.$session->id, (string)$session->phone, $vars, $body) ? 1 : 0;
        }
        return $count;
    }

    /** Claims the subject (first time only), sends, and records the outcome. */
    private function dispatch(int $resellerId, string $event, string $subject, string $phone, array $vars, ?string $defaultBody = null): bool
    {
        try {
            DB::table('notification_log')->insert(['reseller_id' => $resellerId, 'event' => $event, 'subject' => $subject, 'recipient' => mb_substr($phone, 0, 32), 'status' => 'pending', 'created_at' => now()]);
        } catch (Throwable) {
            return false; // already handled
        }
        try {
            $result = $this->notifier->send($resellerId, $event, $vars, [$phone], $event, $defaultBody);
            $status = (string)($result['status'] ?? 'skipped');
            $detail = $result;
        } catch (Throwable $e) {
            $status = 'failed'; $detail = ['error' => $e->getMessage()];
        }
        DB::table('notification_log')->where('reseller_id', $resellerId)->where('event', $event)->where('subject', $subject)->update(['status' => $status, 'detail' => json_encode($detail)]);
        return true;
    }
}
