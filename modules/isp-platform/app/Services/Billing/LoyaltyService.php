<?php
namespace App\Services\Billing;

use App\Services\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Loyalty bonus (feature 5.29): every Nth succeeded purchase of a package extends the bundle that purchase
 * created by the package's bonus minutes. Runs inside the reconcile pass; idempotent per payment through the
 * audit event `session.loyalty_bonus` (subject = billing payment), so a payment can never be rewarded twice.
 */
final class LoyaltyService
{
    private const LOOKBACK_DAYS = 7;

    public function __construct(private readonly Notifier $notifier) {}

    public function applyBonuses(int $withinDays = self::LOOKBACK_DAYS): int
    {
        $packages = DB::table('internet_packages')->whereNotNull('bonus_after_purchases')->where('bonus_after_purchases', '>', 1)
            ->whereNotNull('bonus_minutes')->where('bonus_minutes', '>', 0)
            ->get(['id', 'reseller_id', 'name', 'bonus_after_purchases', 'bonus_minutes']);
        $granted = 0;
        foreach ($packages as $package) {
            $payments = DB::table('billing_payments as p')->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')
                ->where('p.internet_package_id', $package->id)->where('p.reseller_id', $package->reseller_id)->where('p.status', 'succeeded')
                ->where('p.created_at', '>=', now()->subDays(max(1, $withinDays)))
                ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('audit_events as a')->where('a.event', 'session.loyalty_bonus')->where('a.subject_type', 'billing_payment')->whereRaw('a.subject_id = CAST(p.id AS CHAR)'))
                ->orderBy('p.id')->limit(500)->get(['p.id', 'p.reseller_id', 'p.isp_client_id', 'c.name', 'c.phone']);
            foreach ($payments as $payment) {
                $rank = DB::table('billing_payments')->where('isp_client_id', $payment->isp_client_id)->where('internet_package_id', $package->id)->where('status', 'succeeded')->where('id', '<=', $payment->id)->count();
                if ($rank % (int)$package->bonus_after_purchases !== 0) { continue; }
                $granted += $this->grant($package, $payment, $rank);
            }
        }
        return $granted;
    }

    private function grant(object $package, object $payment, int $rank): int
    {
        $session = DB::table('client_sessions')->where('billing_payment_id', $payment->id)->where('reseller_id', $payment->reseller_id)->where('status', 'active')->orderByDesc('id')->first();
        $bonus = (int)$package->bonus_minutes;
        DB::table('audit_events')->insert([
            'reseller_id' => (int)$payment->reseller_id, 'event' => 'session.loyalty_bonus', 'subject_type' => 'billing_payment', 'subject_id' => (string)$payment->id,
            'metadata' => json_encode(['package_id' => (int)$package->id, 'purchase_count' => $rank, 'bonus_minutes' => $bonus, 'session_id' => $session?->id, 'applied' => (bool)$session]), 'created_at' => now(),
        ]);
        if (! $session || ! $session->paid_until) { return 0; }
        DB::table('client_sessions')->where('id', $session->id)->update(['paid_until' => DB::raw('DATE_ADD(paid_until, INTERVAL '.$bonus.' MINUTE)'), 'updated_at' => now()]);
        try {
            $this->notifier->send((int)$payment->reseller_id, 'loyalty_bonus', [
                'name' => (string)$payment->name, 'package' => (string)$package->name, 'bonus_minutes' => (string)$bonus,
                'expires_at' => Carbon::parse($session->paid_until)->addMinutes($bonus)->format('d M Y H:i'),
            ], [(string)$payment->phone], 'loyalty_bonus');
        } catch (Throwable $e) {
            Log::warning('loyalty.bonus_notification_failed', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);
        }
        return 1;
    }
}
