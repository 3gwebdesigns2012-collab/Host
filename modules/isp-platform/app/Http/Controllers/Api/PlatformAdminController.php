<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CsvSanitizer;
use App\Jobs\ProcessSnapCashWebhookJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlatformAdminController extends Controller
{
    private function guard(Request $request): void { abort_unless($request->user()?->role==='main_admin' && \App\Services\Platform\PlatformSettings::admin2faSatisfied($request->user()->two_factor_enabled),403,'Main-admin access requires enrolled two-factor authentication'); }
    public function queueHealth(Request $request)
    {
        $this->guard($request);
        $queues=DB::table('jobs')->select('queue')->selectRaw('COUNT(*) as pending, MIN(created_at) as oldest_created_at')->groupBy('queue')->orderBy('queue')->get();
        $failedByQueue=DB::table('failed_jobs')->select('queue')->selectRaw('COUNT(*) as failed')->groupBy('queue')->orderBy('queue')->get();
        $failed=DB::table('failed_jobs')->select(['uuid','queue','failed_at'])->orderByDesc('id')->limit(20)->get();
        $now=time();
        return response()->json(['checked_at'=>now()->toIso8601String(),'queues'=>$queues->map(fn($q)=>['queue'=>$q->queue,'pending'=>(int)$q->pending,'oldest_age_seconds'=>$q->oldest_created_at?max(0,$now-(int)$q->oldest_created_at):null]),'failed_by_queue'=>$failedByQueue->map(fn($q)=>['queue'=>$q->queue,'failed'=>(int)$q->failed]),'recent_failures'=>$failed->map(fn($f)=>['uuid'=>$f->uuid,'queue'=>$f->queue,'failed_at'=>$f->failed_at]),'worker_configuration'=>config('queue.default'),'note'=>'Queue depth is not proof of a running worker. Confirm worker process health independently.']);
    }
    /** Effective retention policy and what the next reconcile pass would prune. */
    public function retention(Request $request, \App\Services\Platform\RetentionService $retention)
    {
        $this->guard($request);
        return response()->json(['policy_days' => $retention->policy(), 'purgeable_now' => $retention->purgeable(), 'note' => 'Set RETENTION_*_DAYS in .env (0 disables a rule); pruning runs inside platform:reconcile every minute in batches of 5000.']);
    }

    /** Fraud signals across every reseller for a window (hours): duplicate references, repeat amounts, failure velocity, invalid webhooks. */
    public function fraud(Request $request, \App\Services\Platform\FraudDashboardService $fraud)
    {
        $this->guard($request);
        $d=$request->validate(['hours'=>'sometimes|integer|min:1|max:720']);
        return response()->json($fraud->report((int)($d['hours'] ?? 24)));
    }

    public function summary(Request $request)
    {
        $this->guard($request);
        $mrr=DB::table('platform_subscriptions as s')->join('platform_plans as p','p.id','=','s.platform_plan_id')->where('s.status','active')->get(['p.price_minor','p.billing_period'])->sum(fn($r)=>(int)round($r->price_minor/($r->billing_period==='annual'?12:1)));
        return response()->json([
            'resellers'=>DB::table('resellers')->count(),
            'active_resellers'=>DB::table('resellers')->where('status','active')->count(),
            'trial_resellers'=>DB::table('resellers')->where('status','trial')->count(),
            'suspended_resellers'=>DB::table('resellers')->where('status','suspended')->count(),
            'clients'=>DB::table('isp_clients')->count(),
            'active_sessions'=>DB::table('client_sessions')->where('status','active')->where('paid_until','>',now())->count(),
            'pending_platform_invoices'=>DB::table('platform_invoices')->where('status','pending')->count(),
            'mrr_minor'=>$mrr,
            // Charts (round 4): platform revenue per month, sign-ups per month, resellers by status and by plan.
            'revenue_by_month'=>array_values(DB::table('platform_invoices')->where('status','paid')->whereNotNull('paid_at')->where('paid_at','>=',now()->subMonths(11)->startOfMonth())
                ->select(DB::raw("DATE_FORMAT(paid_at,'%Y-%m') as month"),DB::raw('SUM(amount_minor) as minor'),DB::raw('COUNT(*) as invoices'))->groupBy('month')->orderBy('month')->get()->map(fn($r)=>['month'=>(string)$r->month,'minor'=>(int)$r->minor,'invoices'=>(int)$r->invoices])->all()),
            'signups_by_month'=>array_values(DB::table('resellers')->where('created_at','>=',now()->subMonths(11)->startOfMonth())
                ->select(DB::raw("DATE_FORMAT(created_at,'%Y-%m') as month"),DB::raw('COUNT(*) as signups'))->groupBy('month')->orderBy('month')->get()->map(fn($r)=>['month'=>(string)$r->month,'signups'=>(int)$r->signups])->all()),
            'resellers_by_status'=>DB::table('resellers')->select('status',DB::raw('COUNT(*) as n'))->groupBy('status')->get()->map(fn($r)=>['label'=>(string)$r->status,'value'=>(int)$r->n])->values()->all(),
            'resellers_by_plan'=>DB::table('platform_subscriptions as s')->join('platform_plans as p','p.id','=','s.platform_plan_id')->where('s.status','active')->select('p.name',DB::raw('COUNT(*) as n'))->groupBy('p.name')->get()->map(fn($r)=>['label'=>(string)$r->name,'value'=>(int)$r->n])->values()->all(),
            'sessions_by_hour'=>array_values(DB::table('client_sessions')->where('created_at','>=',now()->subDays(13))->select(DB::raw('HOUR(created_at) as h'),DB::raw('COUNT(*) as n'))->groupBy('h')->orderBy('h')->get()->map(fn($r)=>['hour'=>str_pad((string)(int)$r->h,2,'0',STR_PAD_LEFT).':00','sessions'=>(int)$r->n])->all()),
        ]);
    }
    /** Main-admin recovery action: clears another account's second factor and revokes every active session. */
    public function disableUserTwoFactor(Request $request)
    {
        $this->guard($request);
        $data=$request->validate(['email'=>'required|email|max:190','reason'=>'required|string|min:5|max:500']);
        $target=DB::table('users')->where('email',mb_strtolower(trim($data['email'])))->first(); abort_unless($target,404,'User not found.');
        $userId=(int)$target->id;
        abort_if((int)$request->user()->id===$userId,422,'You cannot reset your own two-factor authentication from this tool. Use the recovery flow instead.');
        DB::transaction(function() use($request,$userId,$data) {
            $current=DB::table('users')->where('id',$userId)->lockForUpdate()->first(); abort_unless($current,404,'User not found.');
            DB::table('users')->where('id',$userId)->update(['two_factor_enabled'=>false,'two_factor_secret'=>null,'two_factor_recovery_codes'=>null,'updated_at'=>now()]);
            DB::table('personal_access_tokens')->where('tokenable_type',\App\Models\User::class)->where('tokenable_id',$userId)->delete();
            DB::table('user_sessions')->where('user_id',$userId)->whereNull('revoked_at')->update(['revoked_at'=>now()]);
            DB::table('mfa_challenges')->where('user_id',$userId)->delete();
            DB::table('webauthn_credentials')->where('admin_user_id',$userId)->delete();
            \App\Services\Platform\AuditHashChain::record(['actor_id'=>$request->user()->id,'event'=>'admin.user_two_factor_disabled','subject_type'=>'user','subject_id'=>(string)$userId,'metadata'=>json_encode(['reason'=>$data['reason'],'sessions_revoked'=>true]),'ip_address'=>$request->ip()]);
        });
        return response()->json(['user_id'=>$userId,'two_factor_enabled'=>false,'sessions_revoked'=>true,'message'=>'Two-factor was disabled. The user must sign in again and re-enrol if workspace policy requires it.']);
    }

    private function resellerQuery(Request $request)
    {
        $filters=$request->validate([
            'q'=>'nullable|string|max:120','status'=>'nullable|in:trial,active,suspended,cancelled',
            'created_from'=>'nullable|date','created_to'=>'nullable|date','expiring_before'=>'nullable|date',
            'sort'=>'nullable|in:id,name,status,created_at,subscription_ends_at','direction'=>'nullable|in:asc,desc',
            'per_page'=>'sometimes|integer|min:1|max:100',
        ]);
        abort_if(!empty($filters['created_from']) && !empty($filters['created_to']) && strtotime($filters['created_to'])<strtotime($filters['created_from']),422,'The end date must be on or after the start date.');
        $q=DB::table('resellers')->select(['id','name','slug','status','subscription_ends_at','created_at']);
        if(!empty($filters['q'])) { $term=$filters['q']; $q->where(function($x) use($term){$x->where('name','like','%'.$term.'%')->orWhere('slug','like','%'.$term.'%');}); }
        if(!empty($filters['status'])) $q->where('status',$filters['status']);
        if(!empty($filters['created_from'])) $q->whereDate('created_at','>=',$filters['created_from']);
        if(!empty($filters['created_to'])) $q->whereDate('created_at','<=',$filters['created_to']);
        if(!empty($filters['expiring_before'])) $q->whereNotNull('subscription_ends_at')->whereDate('subscription_ends_at','<=',$filters['expiring_before']);
        $sort=$filters['sort'] ?? 'id'; $direction=$filters['direction'] ?? 'desc';
        return $q->orderBy($sort,$direction)->orderBy('id','desc');
    }
    public function resellers(Request $request)
    {
        $this->guard($request);
        $perPage=(int)$request->input('per_page',20);
        return $this->resellerQuery($request)->paginate(max(1,min(100,$perPage)))->withQueryString();
    }
    public function exportResellers(Request $request)
    {
        $this->guard($request);
        $query=$this->resellerQuery($request);
        return response()->streamDownload(static function() use($query){
            $out=fopen('php://output','w'); fputcsv($out,['id','name','slug','status','subscription_ends_at','created_at']);
            foreach($query->cursor() as $r) fputcsv($out,CsvSanitizer::row([$r->id,$r->name,$r->slug,$r->status,$r->subscription_ends_at,$r->created_at]));
            fclose($out);
        },'resellers.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function resellerDetail(Request $request, int $resellerId)
    {
        $this->guard($request); $reseller=DB::table('resellers')->where('id',$resellerId)->first(); abort_unless($reseller,404);
        return response()->json([
            'reseller'=>['id'=>$reseller->id,'name'=>$reseller->name,'slug'=>$reseller->slug,'status'=>$reseller->status,'subscription_ends_at'=>$reseller->subscription_ends_at,'created_at'=>$reseller->created_at],
            'members'=>DB::table('reseller_members as m')->join('users as u','u.id','=','m.user_id')->where('m.reseller_id',$resellerId)->orderByRaw("CASE m.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")->orderBy('m.id')->get(['u.id','u.name','u.email','u.phone','m.role']),
            'counts'=>['clients'=>DB::table('isp_clients')->where('reseller_id',$resellerId)->count(),'sessions'=>DB::table('client_sessions')->where('reseller_id',$resellerId)->count(),'routers'=>DB::table('isp_routers')->where('reseller_id',$resellerId)->count(),'sales_points'=>DB::table('sales_points')->where('reseller_id',$resellerId)->count()],
            'payments'=>DB::table('billing_payments')->where('reseller_id',$resellerId)->where('status','succeeded')->selectRaw('currency,COUNT(*) as count,SUM(amount_minor) as amount_minor')->groupBy('currency')->get(),
        ]);
    }
    public function invoices(Request $request, int $resellerId)
    {
        $this->guard($request); abort_unless(DB::table('resellers')->where('id',$resellerId)->exists(),404);
        $d=$request->validate(['status'=>'nullable|in:pending,paid,void,overdue','from'=>'nullable|date','to'=>'nullable|date','per_page'=>'sometimes|integer|min:1|max:100']);
        abort_if(!empty($d['from']) && !empty($d['to']) && strtotime($d['to'])<strtotime($d['from']),422,'The end date must be on or after the start date.');
        $q=DB::table('platform_invoices')->where('reseller_id',$resellerId);
        if(($d['status'] ?? null)==='overdue') $q->where('status','pending')->whereNotNull('due_at')->where('due_at','<=',now());
        elseif(!empty($d['status'])) $q->where('status',$d['status']);
        if(!empty($d['from'])) $q->whereDate('created_at','>=',$d['from']); if(!empty($d['to'])) $q->whereDate('created_at','<=',$d['to']);
        return $q->select(['reference','amount_minor','currency','status','due_at','paid_at','created_at'])->orderByDesc('id')->paginate((int)($d['per_page'] ?? 20))->withQueryString();
    }
    public function subscriptionHistory(Request $request, int $resellerId)
    {
        $this->guard($request); abort_unless(DB::table('resellers')->where('id',$resellerId)->exists(),404);
        return DB::table('platform_subscriptions as s')->join('platform_plans as p','p.id','=','s.platform_plan_id')->where('s.reseller_id',$resellerId)->select(['s.status','s.starts_at','s.ends_at','s.trial_ends_at','s.created_at','p.code as plan_code','p.name as plan_name','p.price_minor','p.currency','p.billing_period'])->orderByDesc('s.id')->paginate(20);
    }
    public function auditEvents(Request $request, int $resellerId)
    {
        $this->guard($request); abort_unless(DB::table('resellers')->where('id',$resellerId)->exists(),404);
        $d=$request->validate(['event'=>'nullable|string|max:120','from'=>'nullable|date','to'=>'nullable|date','per_page'=>'sometimes|integer|min:1|max:100']);
        abort_if(!empty($d['from']) && !empty($d['to']) && strtotime($d['to'])<strtotime($d['from']),422,'The end date must be on or after the start date.');
        $q=DB::table('audit_events')->where('reseller_id',$resellerId);
        if(!empty($d['event'])) $q->where('event',$d['event']);
        if(!empty($d['from'])) $q->whereDate('created_at','>=',$d['from']); if(!empty($d['to'])) $q->whereDate('created_at','<=',$d['to']);
        return $q->select(['event','subject_type','subject_id','metadata','created_at'])->orderByDesc('id')->paginate((int)($d['per_page'] ?? 20))->withQueryString();
    }
    public function webhookEvents(Request $request)
    {
        $this->guard($request);
        $d=$request->validate(['provider'=>'nullable|in:snapcashpay,mpesa','status'=>'nullable|in:received,processing,processed,failed,rejected','from'=>'nullable|date','to'=>'nullable|date','per_page'=>'sometimes|integer|min:1|max:100']);
        abort_if(!empty($d['from']) && !empty($d['to']) && strtotime($d['to'])<strtotime($d['from']),422,'The end date must be on or after the start date.');
        $q=DB::table('webhook_inbox');
        if(!empty($d['provider'])) $q->where('provider',$d['provider']);
        if(!empty($d['status'])) $q->where('processing_status',$d['status']);
        if(!empty($d['from'])) $q->whereDate('created_at','>=',$d['from']); if(!empty($d['to'])) $q->whereDate('created_at','<=',$d['to']);
        return $q->select(['id','provider','event_key','scope','signature_valid','processing_status','processed_at','created_at'])->orderByDesc('id')->paginate((int)($d['per_page'] ?? 20))->withQueryString();
    }

    public function retryWebhook(Request $request, int $id)
    {
        $this->guard($request);
        $event=DB::transaction(function() use($request,$id) {
            $row=DB::table('webhook_inbox')->where('id',$id)->lockForUpdate()->first(); abort_unless($row,404);
            abort_unless($row->provider==='snapcashpay' && $row->signature_valid && $row->scope && $row->scope!=='main',422,'Only verified reseller SnapCashPay events may be retried.');
            abort_unless($row->processing_status==='failed',409,'Only failed webhook events may be retried.');
            $reseller=DB::table('resellers')->where('slug',$row->scope)->first(); abort_unless($reseller,422,'Webhook reseller scope no longer exists.');
            DB::table('webhook_inbox')->where('id',$id)->update(['processing_status'=>'received','processed_at'=>null,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$reseller->id,'actor_id'=>$request->user()->id,'event'=>'webhook.retry_requested','subject_type'=>'webhook_inbox','subject_id'=>(string)$id,'metadata'=>json_encode(['provider'=>$row->provider]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return ['event_key'=>$row->event_key,'scope'=>$row->scope];
        });
        try { dispatch(new ProcessSnapCashWebhookJob($event['event_key'],$event['scope'])); }
        catch(\Throwable $e) { DB::table('webhook_inbox')->where('id',$id)->update(['processing_status'=>'failed','updated_at'=>now()]); report($e); abort(503,'Webhook retry could not be queued.'); }
        return response()->json(['retried'=>true,'id'=>$id],202);
    }

    public function plans(Request $request)
    {
        $this->guard($request); return DB::table('platform_plans')->orderBy('price_minor')->get();
    }
    /** The platform's own M-Pesa STK credentials used to collect subscription invoices (never returned in clear). */
    public function platformCredentials(Request $request, \App\Services\Billing\PlatformBillingService $billing)
    {
        $this->guard($request);
        if ($request->isMethod('GET')) { return response()->json($billing->credentialsSummary()); }
        $d=$request->validate(['consumer_key'=>'required|string|max:120','consumer_secret'=>'required|string|max:120','short_code'=>'required|string|max:12','passkey'=>'required|string|max:120','environment'=>'sometimes|in:sandbox,live','transaction_type'=>'sometimes|in:CustomerPayBillOnline,CustomerBuyGoodsOnline','paybill_number'=>'nullable|string|max:12']);
        $billing->saveCredentials($d);
        DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'platform.payment_credentials_saved','subject_type'=>'platform','subject_id'=>'mpesa_daraja','metadata'=>json_encode(['environment'=>$d['environment'] ?? 'sandbox','short_code'=>$d['short_code']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json($billing->credentialsSummary());
    }

    /** Every reseller's platform invoices, newest first, filterable by status. */
    public function platformInvoices(Request $request)
    {
        $this->guard($request);
        $d=$request->validate(['status'=>'nullable|in:pending,processing,pending_verification,paid,void,overdue','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=DB::table('platform_invoices as i')->join('resellers as r','r.id','=','i.reseller_id');
        if (($d['status'] ?? null) === 'overdue') { $q->where('i.status','pending')->whereNotNull('i.due_at')->where('i.due_at','<=',now()); }
        elseif (!empty($d['status'])) { $q->where('i.status', $d['status']); }
        return $q->select(['i.id','i.reseller_id','r.name as reseller','i.reference','i.amount_minor','i.currency','i.status','i.due_at','i.paid_at','i.payment_method','i.payment_reference','i.payment_phone','i.payment_claim','i.gateway','i.payment_note','i.created_at'])->orderByDesc('i.id')->paginate((int)($d['per_page'] ?? 20))->withQueryString();
    }

    /** Confirm a Paybill claim or record a manual settlement (cash, bank transfer, another gateway); extends the subscription like an STK payment. */
    public function markPlatformInvoicePaid(Request $request, int $invoiceId, \App\Services\Billing\PlatformBillingService $billing)
    {
        $this->guard($request);
        $d=$request->validate(['method'=>'required|in:'.implode(',', \App\Services\Billing\PlatformBillingService::METHODS),'reference'=>'nullable|string|max:120','note'=>'nullable|string|max:255']);
        $invoice=$billing->markPaid($invoiceId, $d['method'], $d['reference'] ?? null, $request->user()->id, $d['note'] ?? null);
        $endsAt=DB::table('resellers')->where('id',$invoice->reseller_id)->value('subscription_ends_at');
        return response()->json(['invoice'=>$invoice,'ends_at'=>$endsAt,'message'=>'Payment recorded.'.($endsAt?' The package runs until '.\Illuminate\Support\Carbon::parse($endsAt)->toDateTimeString().'.':'')]);
    }

    /** Manual activation (cash, bank transfer, delayed gateway payment): plan + method + reference → active subscription and a settled invoice. */
    public function activate(Request $request, int $resellerId, \App\Services\Billing\PlatformBillingService $billing)
    {
        $this->guard($request);
        $d=$request->validate(['plan_id'=>'required|integer','method'=>'required|in:'.implode(',', \App\Services\Billing\PlatformBillingService::METHODS),'reference'=>'nullable|string|max:120','note'=>'nullable|string|max:255']);
        $result=$billing->activateManually($resellerId, (int)$d['plan_id'], $d['method'], $d['reference'] ?? null, $d['note'] ?? null, $request->user()->id);
        return response()->json(['message'=>'Package activated manually. The reseller can keep working until '.$result['ends_at'].'.']+['ends_at'=>$result['ends_at'],'invoice'=>$result['invoice'],'subscription'=>$result['subscription']],201);
    }

    /** Payment gateways the owner uses to collect reseller package payments: M-Pesa, Paystack, PayPal, SnapCashPay — key fields only. */
    public function gateways(Request $request, \App\Services\Billing\PlatformPaymentGateways $gateways)
    {
        $this->guard($request);
        return response()->json(['gateways'=>$gateways->summary(),'methods'=>\App\Services\Billing\PlatformBillingService::METHODS,'bank'=>\App\Services\Platform\PlatformSettings::get('payments')]);
    }

    /** Save one gateway's keys (declared keys only; secrets encrypted, never echoed back). */
    public function saveGateway(Request $request, string $provider, \App\Services\Billing\PlatformPaymentGateways $gateways)
    {
        $this->guard($request);
        $fields=\App\Support\CredentialFields::platformGateway($provider);
        // Keys are optional one by one: blank = keep the stored value; the service checks the merged set for required keys.
        $rules=['credentials'=>'required|array','enabled'=>'sometimes|boolean'];
        foreach ($fields as $f) { $rules['credentials.'.$f['key']]='nullable|string|max:'.($f['type']==='password'?512:190).(isset($f['options'])?'|in:'.implode(',',array_keys($f['options'])):''); }
        $d=$request->validate($rules);
        $result=$gateways->save($provider, (array)$d['credentials'], (bool)($d['enabled'] ?? true), $request->user()->id);
        return response()->json($result+['message'=>ucfirst($provider).' keys saved.']);
    }

    /** Key fields for every credential the owner enters (SMS providers, gateways) — the console renders inputs from this. */
    public function credentialFields(Request $request)
    {
        $this->guard($request);
        $sms=[]; foreach (['vertext','africas_talking'] as $p) { $sms[$p]=\App\Support\CredentialFields::sms($p); }
        $gateways=[]; foreach (array_keys(\App\Services\Billing\PlatformPaymentGateways::PROVIDERS) as $p) { $gateways[$p]=\App\Support\CredentialFields::platformGateway($p); }
        return response()->json(['sms'=>$sms,'gateways'=>$gateways,'router'=>\App\Support\CredentialFields::router()]);
    }

    /** Plan → limit matrix (1.08): edit what a plan allows (clients, sales points, routers, SMS per month) plus price and availability. */
    public function updatePlan(Request $request, int $planId)
    {
        $this->guard($request);
        $d=$request->validate(self::PLAN_RULES);
        $plan=DB::table('platform_plans')->where('id',$planId)->first(); abort_unless($plan,404);
        if (array_key_exists('code',$d) && DB::table('platform_plans')->where('code',$d['code'])->where('id','<>',$planId)->exists()) { abort(422,'Another package already uses that code.'); }
        if (array_key_exists('slug',$d) && DB::table('platform_plans')->where('slug',$d['slug'])->where('id','<>',$planId)->exists()) { abort(422,'Another package already uses that slug.'); }
        $limits=json_decode((string)($plan->limits ?? 'null'),true) ?: [];
        foreach(['clients','sales_points','routers','sms_monthly'] as $key) { if(array_key_exists('limits',$d) && array_key_exists($key,$d['limits'])) { if($d['limits'][$key]===null) { unset($limits[$key]); } else { $limits[$key]=(int)$d['limits'][$key]; } } }
        $changes=array_intersect_key($d,array_flip(['code','slug','name','icon','headline','summary','price_minor','currency','billing_period','enabled','featured','show_on_website','sort_order']));
        $changes['limits']=json_encode($limits);
        if (array_key_exists('features',$d)) { $changes['features']=json_encode(array_values(array_filter(array_map('trim',(array)$d['features']), static fn($f)=>$f!==''))); }
        $changes['updated_at']=now();
        DB::transaction(function() use($request,$plan,$d,$limits,$changes) {
            DB::table('platform_plans')->where('id',$plan->id)->update($changes);
            DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'platform.plan_updated','subject_type'=>'platform_plan','subject_id'=>(string)$plan->id,'metadata'=>json_encode(['code'=>$plan->code,'fields'=>array_keys($d),'limits'=>$limits]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(DB::table('platform_plans')->where('id',$plan->id)->first());
    }

    /** Validation shared by package create/update (website copy + limits + pricing). */
    private const PLAN_RULES = [
        'code'=>'sometimes|required|string|max:60|regex:/^[a-z0-9_\-]+$/','slug'=>'sometimes|required|string|max:60|regex:/^[a-z0-9\-]+$/',
        'name'=>'sometimes|required|string|max:120','icon'=>'nullable|string|max:8','headline'=>'nullable|string|max:160','summary'=>'nullable|string|max:2000',
        'price_minor'=>'sometimes|required|integer|min:0','currency'=>'sometimes|required|in:KES,UGX','billing_period'=>'sometimes|required|in:monthly,annual','enabled'=>'sometimes|boolean',
        'featured'=>'sometimes|boolean','show_on_website'=>'sometimes|boolean','sort_order'=>'sometimes|integer|min:0|max:1000',
        'features'=>'sometimes|array|max:12','features.*'=>'nullable|string|max:300',
        'limits'=>'sometimes|array:clients,sales_points,routers,sms_monthly','limits.clients'=>'sometimes|nullable|integer|min:0|max:100000000','limits.sales_points'=>'sometimes|nullable|integer|min:0|max:100000000','limits.routers'=>'sometimes|nullable|integer|min:0|max:100000000','limits.sms_monthly'=>'sometimes|nullable|integer|min:0|max:100000000',
    ];

    /** Create a billing package (shown on the website when enabled + show_on_website). */
    public function storePlan(Request $request)
    {
        $this->guard($request);
        $d=$request->validate(array_merge(self::PLAN_RULES, ['code'=>'required|string|max:60|regex:/^[a-z0-9_\-]+$/','name'=>'required|string|max:120','price_minor'=>'required|integer|min:0']));
        abort_if(DB::table('platform_plans')->where('code',$d['code'])->exists(),422,'Another package already uses that code.');
        $slug=$d['slug'] ?? $d['code']; abort_if(DB::table('platform_plans')->where('slug',$slug)->exists(),422,'Another package already uses that slug.');
        $limits=[]; foreach(['clients','sales_points','routers','sms_monthly'] as $key) { if(isset($d['limits'][$key]) && $d['limits'][$key]!==null) { $limits[$key]=(int)$d['limits'][$key]; } }
        $row=['code'=>$d['code'],'slug'=>$slug,'name'=>$d['name'],'icon'=>$d['icon'] ?? null,'headline'=>$d['headline'] ?? null,'summary'=>$d['summary'] ?? null,'price_minor'=>(int)$d['price_minor'],'currency'=>$d['currency'] ?? 'KES','billing_period'=>$d['billing_period'] ?? 'monthly',
            'enabled'=>(bool)($d['enabled'] ?? true),'featured'=>(bool)($d['featured'] ?? false),'show_on_website'=>(bool)($d['show_on_website'] ?? true),'sort_order'=>(int)($d['sort_order'] ?? 0),'limits'=>json_encode($limits),
            'features'=>json_encode(array_values(array_filter(array_map('trim',(array)($d['features'] ?? [])), static fn($f)=>$f!==''))),'created_at'=>now(),'updated_at'=>now()];
        $id=DB::transaction(function() use($request,$row) {
            $id=DB::table('platform_plans')->insertGetId($row);
            DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'platform.plan_created','subject_type'=>'platform_plan','subject_id'=>(string)$id,'metadata'=>json_encode(['code'=>$row['code'],'price_minor'=>$row['price_minor']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $id;
        });
        return response()->json(DB::table('platform_plans')->where('id',$id)->first(), 201);
    }

    /** Delete a billing package that no subscription references; otherwise hide it instead (409). */
    public function destroyPlan(Request $request, int $planId)
    {
        $this->guard($request);
        $plan=DB::table('platform_plans')->where('id',$planId)->first(); abort_unless($plan,404);
        $used=DB::table('platform_subscriptions')->where('platform_plan_id',$planId)->count();
        if ($used>0) { abort(409, $used.' subscription(s) reference this package; disable it or hide it from the website instead of deleting.'); }
        DB::transaction(function() use($request,$plan) {
            DB::table('platform_plans')->where('id',$plan->id)->delete();
            DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'platform.plan_deleted','subject_type'=>'platform_plan','subject_id'=>(string)$plan->id,'metadata'=>json_encode(['code'=>$plan->code]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['deleted'=>(int)$planId]);
    }

    public function assignPlan(Request $request, int $resellerId)
    {
        $this->guard($request);
        $d=$request->validate(['plan_id'=>'required|integer','trial_days'=>'sometimes|integer|min:0|max:30']);
        $reseller=DB::table('resellers')->where('id',$resellerId)->first(); abort_unless($reseller,404);
        $plan=DB::table('platform_plans')->where('id',$d['plan_id'])->where('enabled',true)->first(); abort_unless($plan,404);
        $trialDays=(int)($d['trial_days'] ?? 14); $start=now(); $trialEnd=$start->copy()->addDays($trialDays);
        $invoiceId=DB::transaction(function() use($request,$reseller,$plan,$start,$trialEnd) {
            $lockedReseller=DB::table('resellers')->where('id',$reseller->id)->lockForUpdate()->first(); abort_unless($lockedReseller,404);
            DB::table('platform_subscriptions')->where('reseller_id',$lockedReseller->id)->whereIn('status',['trial','active'])->update(['status'=>'superseded','updated_at'=>now()]);
            $subscriptionId=DB::table('platform_subscriptions')->insertGetId(['reseller_id'=>$lockedReseller->id,'platform_plan_id'=>$plan->id,'status'=>$trialEnd->greaterThan($start)?'trial':'pending','starts_at'=>$start,'ends_at'=>($plan->billing_period==='annual' ? $start->copy()->addYear() : $start->copy()->addMonth()),'trial_ends_at'=>$trialEnd,'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            $invoiceId=DB::table('platform_invoices')->insertGetId(['reseller_id'=>$lockedReseller->id,'platform_subscription_id'=>$subscriptionId,'reference'=>'PLAT-'.Str::upper(Str::random(16)),'amount_minor'=>$plan->price_minor,'currency'=>$plan->currency,'status'=>'pending','due_at'=>$trialEnd,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('resellers')->where('id',$lockedReseller->id)->update(['status'=>$trialDays>0?'trial':'suspended','subscription_ends_at'=>$trialDays>0?$trialEnd:null,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$lockedReseller->id,'actor_id'=>$request->user()->id,'event'=>'platform.subscription_assigned','subject_type'=>'reseller','subject_id'=>(string)$reseller->id,'metadata'=>json_encode(['plan'=>$plan->code,'trial_days'=>$trialDays,'invoice_id'=>$invoiceId]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $invoiceId;
        });
        return response()->json(['invoice'=>DB::table('platform_invoices')->where('id',$invoiceId)->where('reseller_id',$resellerId)->first(),'message'=>'Plan assigned. Invoice remains pending until a verified payment is recorded.'],201);
    }
    public function setStatus(Request $request, int $resellerId)
    {
        $this->guard($request); $d=$request->validate(['status'=>'required|in:active,suspended']);
        $reseller=DB::table('resellers')->where('id',$resellerId)->first(); abort_unless($reseller,404);
        DB::transaction(function() use($request,$reseller,$d) {
            $lockedReseller=DB::table('resellers')->where('id',$reseller->id)->lockForUpdate()->first(); abort_unless($lockedReseller,404);
            if($d['status']==='active' && !\App\Services\Platform\ResellerSubscription::admits($lockedReseller->subscription_ends_at)) abort(422,'Cannot activate a reseller whose package and grace period have ended. Assign a valid plan first.');
            $subscription=DB::table('platform_subscriptions')->where('reseller_id',$lockedReseller->id)->orderByDesc('id')->first();
            $ends=$lockedReseller->subscription_ends_at;
            if($subscription && $d['status']==='active') { DB::table('platform_subscriptions')->where('id',$subscription->id)->where('reseller_id',$lockedReseller->id)->update(['status'=>'active','updated_at'=>now()]); $ends=$subscription->ends_at ?: $ends; }
            elseif($subscription && $d['status']==='suspended') DB::table('platform_subscriptions')->where('id',$subscription->id)->where('reseller_id',$lockedReseller->id)->update(['status'=>'suspended','updated_at'=>now()]);
            DB::table('resellers')->where('id',$lockedReseller->id)->update(['status'=>$d['status'],'subscription_ends_at'=>$ends,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$lockedReseller->id,'actor_id'=>$request->user()->id,'event'=>'reseller.status_changed','subject_type'=>'reseller','subject_id'=>(string)$lockedReseller->id,'metadata'=>json_encode(['status'=>$d['status']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['id'=>$resellerId,'status'=>$d['status']]);
    }

    /** Edit a reseller account: display name, URL slug, a subscription-end override and the owner's contact details. */
    public function update(Request $request, int $resellerId)
    {
        $this->guard($request);
        $reseller=DB::table('resellers')->where('id',$resellerId)->first(); abort_unless($reseller,404);
        $d=$request->validate([
            'name'=>'sometimes|required|string|max:120',
            'slug'=>['sometimes','required','string','max:60','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'subscription_ends_at'=>'nullable|date','clear_subscription_end'=>'sometimes|boolean',
            'owner_name'=>'sometimes|nullable|string|max:120','owner_phone'=>'sometimes|nullable|string|max:32','owner_email'=>'sometimes|nullable|email|max:190',
        ]);
        if (array_key_exists('slug',$d) && DB::table('resellers')->where('slug',$d['slug'])->where('id','<>',$resellerId)->exists()) { abort(422,'Another reseller uses that slug.'); }
        $changes=array_intersect_key($d,array_flip(['name','slug']));
        if (!empty($d['clear_subscription_end'])) { $changes['subscription_ends_at']=null; }
        elseif (array_key_exists('subscription_ends_at',$d)) { $changes['subscription_ends_at']=$d['subscription_ends_at'] ?: null; }
        DB::transaction(function() use($request,$reseller,$d,$changes) {
            $owner=DB::table('reseller_members')->where('reseller_id',$reseller->id)->where('role','owner')->orderBy('id')->first();
            $ownerChanges=[]; foreach(['owner_name'=>'name','owner_phone'=>'phone','owner_email'=>'email'] as $key=>$column) { if(array_key_exists($key,$d)) { $ownerChanges[$column]=$d[$key] ?: null; } }
            if ($owner && isset($ownerChanges['email']) && DB::table('users')->where('email',$ownerChanges['email'])->where('id','<>',$owner->user_id)->exists()) { abort(422,'Another user already uses that e-mail.'); }
            if ($changes) { DB::table('resellers')->where('id',$reseller->id)->update($changes+['updated_at'=>now()]); }
            if ($owner && $ownerChanges) { DB::table('users')->where('id',$owner->user_id)->update($ownerChanges+['updated_at'=>now()]); }
            DB::table('audit_events')->insert(['reseller_id'=>$reseller->id,'actor_id'=>$request->user()->id,'event'=>'platform.reseller_updated','subject_type'=>'reseller','subject_id'=>(string)$reseller->id,'metadata'=>json_encode(['fields'=>array_keys(array_merge($changes,$ownerChanges))]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        $out=DB::table('resellers')->where('id',$resellerId)->first(['id','name','slug','status','subscription_ends_at','updated_at']);
        $out->owner=DB::table('reseller_members as m')->join('users as u','u.id','=','m.user_id')->where('m.reseller_id',$resellerId)->where('m.role','owner')->orderBy('m.id')->first(['u.id','u.name','u.email','u.phone']);
        return response()->json(['reseller'=>$out]);
    }

    /**
     * Delete a reseller and everything they own (clients, sessions, payments, routers, invoices cascade).
     * The request must repeat the slug as confirmation. Member users who belong to no other reseller are
     * removed with their tokens; the admin stays untouched. An audit row (reseller_id nulled by the FK) keeps the summary.
     */
    public function destroy(Request $request, int $resellerId)
    {
        $this->guard($request);
        $d=$request->validate(['confirm'=>'required|string|max:60']);
        $reseller=DB::table('resellers')->where('id',$resellerId)->first(); abort_unless($reseller,404);
        abort_unless(hash_equals((string)$reseller->slug,(string)$d['confirm']),422,'Type the reseller slug exactly to confirm deletion.');
        $summary=DB::transaction(function() use($request,$reseller) {
            $id=(int)$reseller->id;
            $counts=['clients'=>DB::table('isp_clients')->where('reseller_id',$id)->count(),'sessions'=>DB::table('client_sessions')->where('reseller_id',$id)->count(),'payments'=>DB::table('billing_payments')->where('reseller_id',$id)->count(),'routers'=>DB::table('isp_routers')->where('reseller_id',$id)->count(),'invoices'=>DB::table('platform_invoices')->where('reseller_id',$id)->count()];
            $userIds=DB::table('reseller_members')->where('reseller_id',$id)->pluck('user_id')->map(static fn($u)=>(int)$u)->all();
            DB::table('sms_provider_settings')->where('scope_key','reseller:'.$id)->delete();
            DB::table('platform_payment_credentials')->where('scope_key','reseller:'.$id)->delete();
            DB::table('resellers')->where('id',$id)->delete();
            $orphans=$userIds===[]?[]:DB::table('users')->whereIn('id',$userIds)->where('role','<>','main_admin')->whereNotExists(static fn($q)=>$q->selectRaw('1')->from('reseller_members as m')->whereColumn('m.user_id','users.id'))->pluck('id')->all();
            if ($orphans!==[]) { DB::table('personal_access_tokens')->where('tokenable_type',\App\Models\User::class)->whereIn('tokenable_id',$orphans)->delete(); DB::table('users')->whereIn('id',$orphans)->delete(); }
            $counts['users_removed']=count($orphans);
            DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'platform.reseller_deleted','subject_type'=>'reseller','subject_id'=>(string)$id,'metadata'=>json_encode(['name'=>$reseller->name,'slug'=>$reseller->slug]+$counts),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $counts;
        });
        return response()->json(['deleted'=>(int)$resellerId,'removed'=>$summary]);
    }

    /**
     * Log in as a reseller member (owner by default) for one hour: returns a short-lived token the console
     * accepts in its URL fragment. Every impersonation is audited; DELETE /impersonations/{tokenId} ends it early.
     */
    public function impersonate(Request $request, int $resellerId)
    {
        $this->guard($request);
        $reseller=DB::table('resellers')->where('id',$resellerId)->first(); abort_unless($reseller,404);
        $d=$request->validate(['user_id'=>'nullable|integer']);
        $member=isset($d['user_id'])
            ? DB::table('reseller_members as m')->join('users as u','u.id','=','m.user_id')->where('m.reseller_id',$resellerId)->where('m.user_id',$d['user_id'])->whereIn('m.role',['owner','admin','manager'])->first(['u.id','u.name','u.email','m.role'])
            : DB::table('reseller_members as m')->join('users as u','u.id','=','m.user_id')->where('m.reseller_id',$resellerId)->whereIn('m.role',['owner','admin','manager'])->orderByRaw("CASE m.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")->orderBy('m.id')->first(['u.id','u.name','u.email','m.role']);
        abort_unless($member,422,'This reseller has no owner or admin member to impersonate.');
        abort_if(DB::table('users')->where('id',$member->id)->where('role','main_admin')->exists(),422,'Platform administrators cannot be impersonated.');
        $expires=now()->addHour();
        $token=\App\Models\User::find($member->id)->createToken('impersonation',['impersonate','reseller:'.$resellerId],$expires);
        DB::table('audit_events')->insert(['reseller_id'=>$resellerId,'actor_id'=>$request->user()->id,'event'=>'platform.impersonation_started','subject_type'=>'user','subject_id'=>(string)$member->id,'metadata'=>json_encode(['token_id'=>$token->accessToken->id,'reseller'=>$reseller->name,'member_role'=>$member->role]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['token'=>$token->plainTextToken,'token_id'=>(int)$token->accessToken->id,'expires_at'=>$expires->toIso8601String(),'reseller'=>['id'=>(int)$resellerId,'name'=>$reseller->name,'slug'=>$reseller->slug],'member'=>['id'=>(int)$member->id,'name'=>$member->name,'email'=>$member->email,'role'=>$member->role],'redirect'=>'/dashboard#impersonate']);
    }

    /** Revoke an impersonation token before it expires. */
    public function endImpersonation(Request $request, int $tokenId)
    {
        $this->guard($request);
        $deleted=DB::table('personal_access_tokens')->where('id',$tokenId)->where('name','impersonation')->delete();
        abort_unless($deleted,404,'Unknown impersonation session.');
        DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'platform.impersonation_ended','subject_type'=>'personal_access_token','subject_id'=>(string)$tokenId,'metadata'=>json_encode([]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['ended'=>$tokenId]);
    }
}
