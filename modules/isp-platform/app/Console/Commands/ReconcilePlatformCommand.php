<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\Routeros\RouterProvisioner;

final class ReconcilePlatformCommand extends Command
{
    protected $signature='platform:reconcile';
    protected $description='Expire stale billing/access records, prune expired security tokens and old data, mark missed router heartbeats offline, grant loyalty bonuses';

    public function handle(): int
    {
        $now=now();
        $counts=DB::transaction(function() use($now) {
            // Manual Paybill/Till payments wait up to seven days for a statement import; everything else expires after five minutes.
            $payments=DB::table('billing_payments')->whereIn('status',['pending','processing'])->where(function($q) use($now){
                $q->where(function($x) use($now){$x->where('provider','<>','mpesa_paybill')->where('created_at','<=',$now->copy()->subMinutes(5));})
                    ->orWhere(function($x) use($now){$x->where('provider','mpesa_paybill')->where('created_at','<=',$now->copy()->subDays(7));});
            })->update(['status'=>'expired','updated_at'=>$now]);
            // Suspension happens when the grace period (Settings → Lifecycle) is over, not at the first unpaid second.
            $cutoff=\App\Services\Platform\ResellerSubscription::cutoff();
            $resellers=\App\Services\Platform\ResellerSubscription::autoSuspend() ? DB::table('resellers')->whereIn('status',['trial','active'])->whereNotNull('subscription_ends_at')->where('subscription_ends_at','<=',$cutoff)->update(['status'=>'suspended','updated_at'=>$now]) : 0;
            $subscriptions=DB::table('platform_subscriptions')->whereIn('status',['trial','active'])->whereNotNull('ends_at')->where('ends_at','<=',$cutoff)->update(['status'=>'expired','updated_at'=>$now]);
            // Sessions AccessGate would no longer admit: select first so the routers can be told which accounts to delete.
            $stale=function($q) use($now) {
                // Sessions of a manual Paybill/Till payment keep waiting (up to seven days) while that payment is unresolved.
                $q->whereNotExists(function($y) use($now){$y->selectRaw('1')->from('billing_payments as p')->whereColumn('p.id','client_sessions.billing_payment_id')->where('p.provider','mpesa_paybill')->whereIn('p.status',['pending','processing'])->where('p.created_at','>',$now->copy()->subDays(7));})
                    ->where(function($w) use($now) {
                        $w->where(function($x) use($now){$x->whereNotNull('paid_until')->where('paid_until','<=',$now);})
                            ->orWhere(function($x){
                                $x->whereNotExists(function($y){$y->selectRaw('1')->from('billing_payments as p')->whereColumn('p.id','client_sessions.billing_payment_id')->where('p.status','succeeded');});
                            })
                            ->orWhereExists(function($x){$x->selectRaw('1')->from('isp_clients as c')->whereColumn('c.id','client_sessions.isp_client_id')->whereColumn('c.reseller_id','client_sessions.reseller_id')->where('c.status','<>','active');})
                            ->orWhereNotExists(function($x){$x->selectRaw('1')->from('isp_clients as c')->whereColumn('c.id','client_sessions.isp_client_id')->whereColumn('c.reseller_id','client_sessions.reseller_id');})
                            ->orWhereExists(function($x) use($now){$x->selectRaw('1')->from('resellers as r')->whereColumn('r.id','client_sessions.reseller_id')->where(function($z) use($now){$z->whereNotIn('r.status',['active','trial'])->orWhere(function($e) use($now){$e->whereNotNull('r.subscription_ends_at')->where('r.subscription_ends_at','<=',\App\Services\Platform\ResellerSubscription::cutoff());});});})
                            ->orWhereNotExists(function($x){$x->selectRaw('1')->from('resellers as r')->whereColumn('r.id','client_sessions.reseller_id');});
                    });
            };
            $revokedIds=DB::table('client_sessions')->whereIn('status',['active','pending'])->where($stale)->limit(5000)->pluck('id');
            $sessions=$revokedIds->isEmpty()?0:DB::table('client_sessions')->whereIn('id',$revokedIds)->update(['status'=>'revoked','paid_until'=>$now,'ended_reason'=>'expired','updated_at'=>$now]);

            $nonces=DB::table('router_heartbeat_nonces')->where('created_at','<=',$now->copy()->subMinutes(10))->limit(1000)->delete();
            $oldCodes=DB::table('verification_codes')->where('expires_at','<=',$now->copy()->subDay())->limit(1000)->delete();
            $oldChallenges=DB::table('mfa_challenges')->where(function($q) use($now){$q->where('expires_at','<=',$now->copy()->subDay())->orWhere(function($x) use($now){$x->whereNotNull('used_at')->where('used_at','<=',$now->copy()->subDay());});})->limit(1000)->delete();
            $oldResetTokens=DB::table('password_reset_tokens')->where('created_at','<=',$now->copy()->subDay())->limit(1000)->delete();
            $expiredAccessTokens=0; $tokenExpiry=(int)config('sanctum.expiration',10080);
            if($tokenExpiry>0) $expiredAccessTokens=DB::table('personal_access_tokens')->where(function($q) use($now,$tokenExpiry){$q->whereNotNull('expires_at')->where('expires_at','<=',$now)->orWhere('created_at','<=',$now->copy()->subMinutes($tokenExpiry));})->limit(1000)->delete();
            $routers=DB::table('isp_routers')->where('enabled',true)->where(function($q) use($now){$q->whereNull('heartbeat_at')->orWhere('heartbeat_at','<=',$now->copy()->subMinutes(2));})->where('health','<>','offline')->update(['health'=>'offline','updated_at'=>$now]);
            $pruned=app(\App\Services\Platform\RetentionService::class)->purge();
            return ['pruned_sms_logs'=>$pruned['sms_logs'],'pruned_ended_sessions'=>$pruned['client_sessions'],'pruned_webhook_inbox'=>$pruned['webhook_inbox'],'pruned_notification_log'=>$pruned['notification_log'],'pruned_audit_events'=>$pruned['audit_events'],'expired_payments'=>$payments,'suspended_resellers'=>$resellers,'expired_subscriptions'=>$subscriptions,'revoked_sessions'=>$sessions,'revoked_session_ids'=>$revokedIds,'expired_heartbeat_nonces'=>$nonces,'pruned_otp_codes'=>$oldCodes,'pruned_mfa_challenges'=>$oldChallenges,'pruned_password_reset_tokens'=>$oldResetTokens,'pruned_access_tokens'=>$expiredAccessTokens,'offline_routers'=>$routers];
        });
        $revokedIds=$counts['revoked_session_ids']; unset($counts['revoked_session_ids']);
        $counts['loyalty_bonuses']=app(\App\Services\Billing\LoyaltyService::class)->applyBonuses();
        $counts['referral_credits']=app(\App\Services\Billing\ReferralService::class)->applyCredits();
        // Master feature set: alert rules, scheduled reports/digests, affiliate rewards, SLA breaches.
        $counts['alerts_fired']=count(\App\Services\Platform\FeatureService::evaluateAlerts());
        $counts['reports_run']=count(\App\Services\Platform\FeatureService::runDueSchedules());
        $counts['digests_sent']=\App\Services\Platform\FeatureService::sendDueDigests();
        $counts['affiliate_rewards']=\App\Services\Platform\FeatureService::settleReferrals();
        $counts['sla_breaches']=\App\Services\Platform\FeatureService::flagBreachedTickets();
        // Extended feature specification AP.225/AP.227/AO.196: reseller scheduled actions, alert rules and onboarding sequences.
        $automation=app(\App\Services\Platform\ResellerAutomationService::class);
        $scheduled=$automation->runScheduledActions(); $counts['scheduled_actions']=$scheduled['done']; $counts['scheduled_actions_failed']=$scheduled['failed'];
        $counts['reseller_alert_rules']=count($automation->evaluateResellerAlertRules());
        $counts['onboarding_steps']=$automation->applyOnboardingSequences();
        // RADIUS SQL mirror (checked every minute): each reseller's live sessions are mirrored into radcheck/radreply/radusergroup and
        // orphan rows are removed. A fingerprint of the live sessions gates the write so sync runs/audit rows are only produced when
        // something actually changed, plus one full pass an hour per reseller as a safety net.
        $counts['radius_synced']=0;
        foreach (DB::table('client_sessions')->whereIn('status',['active','pending'])->whereNotNull('reseller_id')->distinct()->pluck('reseller_id') as $rid) {
            try {
                $rid=(int)$rid;
                $fp=md5(json_encode(DB::table('client_sessions')->where('reseller_id',$rid)->whereIn('status',['active','pending'])->orderBy('id')->get(['id','status','paid_until','billing_payment_id','interim_interval'])->map(static fn($s)=>[(string)$s->id,$s->status,(string)$s->paid_until,(string)$s->billing_payment_id,(string)$s->interim_interval])->all()));
                $key='radius_sync_fp_'.$rid;
                if($fp===Cache::get($key) && (time()-(int)Cache::get($key.'_full',0))<3600) { continue; }
                \App\Services\Platform\FeatureService::radiusSqlSync($rid,true,false);
                Cache::put($key,$fp,now()->addDay()); Cache::put($key.'_full',time(),now()->addDay());
                $counts['radius_synced']++;
            } catch (\Throwable $e) { report($e); }
        }
        Log::info('Platform reconciliation completed',$counts);
        $removed=0;
        foreach($revokedIds as $id) { if(app(RouterProvisioner::class)->syncSession((int)$id)==='removed') { $removed++; } }
        $counts['router_accounts_removed']=$removed;
        // Proof of life: the live health probe and the smoke check read this file to tell a running scheduler from a missing cron.
        try { @file_put_contents(storage_path('app/scheduler-last-run.txt'), now()->toIso8601String()); } catch(\Throwable) {}
        foreach($counts as $key=>$count) $this->line($key.': '.(is_array($count)?json_encode($count):(string)$count));
        return self::SUCCESS;
    }
}
