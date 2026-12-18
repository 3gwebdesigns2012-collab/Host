<?php
namespace App\Services\Access;

use Illuminate\Support\Facades\DB;

/** Application-side authorization check. A router/RADIUS deployment is still required for packet enforcement. */
final class AccessGate
{
    public function allowed(string $sessionToken): bool
    {
        if ($sessionToken === '' || strlen($sessionToken) > 512) return false;
        $session = DB::table('client_sessions as s')
            ->join('isp_clients as c','c.id','=','s.isp_client_id')
            ->join('resellers as r','r.id','=','s.reseller_id')
            ->leftJoin('billing_payments as p','p.id','=','s.billing_payment_id')
            ->where('s.session_token_hash',hash('sha256',$sessionToken))
            ->where('s.status','active')->where('c.status','active')->whereIn('r.status',['active','trial'])
            ->where(function($q){$q->whereNull('r.subscription_ends_at')->orWhere('r.subscription_ends_at', '>', \App\Services\Platform\ResellerSubscription::cutoff());})
            ->whereNotNull('s.paid_until')->where('s.paid_until','>',now())
            ->where('p.status','succeeded')->exists();
        return (bool)$session;
    }

    /** Same rule as allowed(), for a session row already loaded by its id (RADIUS bridge, scheduler sweeps). */
    public function allowedSession(object $session): bool
    {
        $paid = DB::table('billing_payments as p')
            ->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')
            ->join('resellers as r', 'r.id', '=', 'p.reseller_id')
            ->where('p.id', $session->billing_payment_id)
            ->where('c.id', $session->isp_client_id)->where('c.status', 'active')->whereIn('r.status', ['active', 'trial'])
            ->where(function ($q) { $q->whereNull('r.subscription_ends_at')->orWhere('r.subscription_ends_at', '>', \App\Services\Platform\ResellerSubscription::cutoff()); })
            ->where('p.status', 'succeeded')->exists();
        return $paid && $session->status === 'active' && $session->paid_until !== null && \Illuminate\Support\Carbon::parse($session->paid_until)->isFuture();
    }
}
