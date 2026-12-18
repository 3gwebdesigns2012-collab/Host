<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Routeros\RouterProvisioner;
use App\Services\Routeros\RouterGatewayFactory;
use App\Services\Routeros\RouterUserCredentials;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ClientPortalController extends Controller
{
    private function session(Request $request)
    {
        $token=(string)$request->bearerToken(); abort_if($token==='' || strlen($token)>512,401);
        $session=DB::table('client_sessions as s')->join('isp_clients as c','c.id','=','s.isp_client_id')->join('resellers as r','r.id','=','s.reseller_id')->where('s.session_token_hash',hash('sha256',$token))->whereColumn('c.reseller_id','s.reseller_id')->select(['s.*','c.name as client_name','c.phone as client_phone','c.email as client_email','c.referral_code','c.referred_by','r.name as reseller_name','r.status as reseller_status'])->first();
        abort_unless($session,401,'Invalid client session'); return $session;
    }
    public function overview(Request $request)
    {
        $s=$this->session($request);
        return response()->json(['client'=>['name'=>$s->client_name,'phone'=>$s->client_phone,'email'=>$s->client_email],'reseller'=>$s->reseller_name,'session'=>['status'=>$s->status,'paid_until'=>$s->paid_until,'bytes_in'=>$s->bytes_in,'bytes_out'=>$s->bytes_out,'mac_address'=>$s->mac_address,'referral_code'=>\App\Services\Billing\ReferralService::codeForId((int)$s->isp_client_id, $s->referral_code ?? null),'referred_by'=>isset($s->referred_by)?(int)$s->referred_by:null],'payment'=>DB::table('billing_payments')->where('id',$s->billing_payment_id)->where('reseller_id',$s->reseller_id)->where('isp_client_id',$s->isp_client_id)->select(['reference','amount_minor','currency','status','created_at'])->first()]);
    }
    /** Hotspot username/password derived from this session plus the router login URL, for captive-portal auto-login (HTTP-PAP). */
    public function routerLogin(Request $request, RouterProvisioner $provisioner, RouterGatewayFactory $factory)
    {
        $s=$this->session($request);
        abort_unless($s->status==='active' && $s->paid_until && strtotime((string)$s->paid_until)>time(),409,'This session is not active. Complete a payment first.');
        // Round 4 (no free internet): a reseller-level sandbox checkout simulates payment only; it never receives router credentials unless the whole platform is in sandbox mode.
        $provider=(string)DB::table('billing_payments')->where('id',$s->billing_payment_id)->value('provider');
        abort_if($provider==='sandbox' && !\App\Services\Platform\FeatureService::sandboxMode(),409,'Sandbox checkouts are simulations and never receive Wi-Fi access.');
        $sessionId=(int)$s->id; $resellerId=(int)$s->reseller_id;
        $routerId=(int)DB::table('client_sessions')->where('id',$sessionId)->value('isp_router_id');
        if(!$routerId || !DB::table('isp_routers')->where('id',$routerId)->where('reseller_id',$resellerId)->where('enabled',true)->exists()) {
            $provisioner->syncSession($sessionId);
            $routerId=(int)DB::table('client_sessions')->where('id',$sessionId)->value('isp_router_id');
        }
        $router=$routerId?DB::table('isp_routers')->where('id',$routerId)->where('reseller_id',$resellerId)->where('enabled',true)->first():null;
        if(!$router) $router=DB::table('isp_routers')->where('reseller_id',$resellerId)->where('enabled',true)->orderBy('id')->first();
        abort_unless($router,404,'This network has no router linked to RemitOva yet, so automatic login is unavailable. Ask the provider to enable it.');
        $credentials=RouterUserCredentials::forSession($s);
        DB::table('audit_events')->insert(['reseller_id'=>$resellerId,'event'=>'router.login_credentials_issued','subject_type'=>'client_session','subject_id'=>(string)$sessionId,'metadata'=>json_encode(['router_id'=>(int)$router->id]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['username'=>$credentials['username'],'password'=>$credentials['password'],'login_url'=>$factory->loginUrl($router),'method'=>'http-pap','provisioned'=>(bool)$routerId,'paid_until'=>$s->paid_until]);
    }

    public function updateProfile(Request $request)
    {
        $s=$this->session($request); $d=$request->validate(['name'=>'required|string|max:160','email'=>'nullable|email|max:190']);
        DB::transaction(function() use($request,$s,$d) {
            $client=DB::table('isp_clients')->where('id',$s->isp_client_id)->where('reseller_id',$s->reseller_id)->lockForUpdate()->first(); abort_unless($client,404);
            if(!empty($d['email'])) abort_if(DB::table('isp_clients')->where('reseller_id',$s->reseller_id)->where('email',$d['email'])->where('id','<>',$s->isp_client_id)->exists(),422,'This email is already used by another client.');
            DB::table('isp_clients')->where('id',$s->isp_client_id)->where('reseller_id',$s->reseller_id)->update(['name'=>$d['name'],'email'=>$d['email'] ?? null,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$s->reseller_id,'event'=>'client.profile_updated','subject_type'=>'isp_client','subject_id'=>(string)$s->isp_client_id,'metadata'=>json_encode(['fields'=>['name','email']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['updated'=>true,'client'=>['name'=>$d['name'],'email'=>$d['email'] ?? null]]);
    }

    /**
     * Directory of Wi-Fi networks whose customers can sign in. Not published to the open Internet: the client
     * dashboard is hotspot-only, so the directory answers only a device that is on a customer network.
     */
    public function networks(Request $request)
    {
        abort_unless(\App\Support\HotspotNetwork::resolve($request) !== null, 403, 'Connect to your provider\'s Wi-Fi or hotspot to list customer networks.');
        $tenant=$request->attributes->get('custom_domain');
        $rows=DB::table('sales_points as sp')->join('resellers as r','r.id','=','sp.reseller_id')->where('sp.status','active')->whereIn('r.status',['active','trial'])
            ->when(is_array($tenant),static fn($q)=>$q->where('r.id',(int)$tenant['reseller']['id']))
            ->whereNotNull('sp.slug')->where('sp.slug','!=','')->orderBy('sp.name')->orderBy('sp.id')->limit(300)->get(['sp.slug','sp.name','sp.address','r.name as reseller_name']);
        return response()->json(['networks'=>$rows->map(static fn($x)=>['slug'=>(string)$x->slug,'name'=>(string)$x->name,'reseller'=>(string)$x->reseller_name,'address'=>(string)($x->address ?? '')])->values()->all()]);
    }

    private function dateFilters(Request $request,array $rules=[]): array
    {
        $d=$request->validate(array_merge(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from'],$rules));
        if(!empty($d['from']) && !empty($d['to'])) abort_if((strtotime($d['to'])-strtotime($d['from']))/86400>365,422,'Date ranges cannot exceed 366 calendar days.');
        return $d;
    }
    public function receipts(Request $request)
    {
        $s=$this->session($request); $d=$this->dateFilters($request,['per_page'=>'sometimes|integer|min:1|max:100']);
        $query=DB::table('billing_payments')->where('reseller_id',$s->reseller_id)->where('isp_client_id',$s->isp_client_id)->where('status','succeeded');
        if(!empty($d['from'])) $query->whereDate('created_at','>=',$d['from']); if(!empty($d['to'])) $query->whereDate('created_at','<=',$d['to']);
        return $query->select(['reference','provider','amount_minor','currency','status','created_at'])->orderByDesc('id')->paginate((int)($d['per_page'] ?? 20))->appends($d);
    }
    public function exportReceipts(Request $request)
    {
        $s=$this->session($request); $d=$this->dateFilters($request);
        $query=DB::table('billing_payments')->where('reseller_id',$s->reseller_id)->where('isp_client_id',$s->isp_client_id)->where('status','succeeded');
        if(!empty($d['from'])) $query->whereDate('created_at','>=',$d['from']); if(!empty($d['to'])) $query->whereDate('created_at','<=',$d['to']);
        $query->select(['reference','provider_reference','provider','amount_minor','currency','status','created_at'])->orderBy('id');
        return response()->streamDownload(static function() use($query) {
            $out=fopen('php://output','w'); fputcsv($out,['reference','provider_reference','provider','amount_minor','currency','status','created_at']);
            foreach($query->cursor() as $payment) fputcsv($out,CsvSanitizer::row([$payment->reference,$payment->provider_reference,$payment->provider,$payment->amount_minor,$payment->currency,$payment->status,$payment->created_at]));
            fclose($out);
        },'netbill-receipts.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function exportData(Request $request)
    {
        $s=$this->session($request); $clientId=$s->isp_client_id; $resellerId=$s->reseller_id;
        $payload=['client'=>DB::table('isp_clients')->where('id',$clientId)->where('reseller_id',$resellerId)->select(['name','phone','email','status','mac_address','created_at','updated_at'])->first(),'sessions'=>DB::table('client_sessions')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->select(['status','paid_until','bytes_in','bytes_out','mac_address','ip_address','created_at'])->get(),'payments'=>DB::table('billing_payments as p')->leftJoin('internet_packages as pkg','pkg.id','=','p.internet_package_id')->where('p.reseller_id',$resellerId)->where('p.isp_client_id',$clientId)->select(['p.reference','p.provider_reference','pkg.name as package','p.provider','p.amount_minor','p.currency','p.status','p.created_at'])->get(),'vouchers'=>DB::table('internet_vouchers')->where('reseller_id',$resellerId)->where('client_id',$clientId)->select(['code_suffix','status','expires_at','redeemed_at'])->get(),'tickets'=>DB::table('support_tickets')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->select(['reference','category','subject','message','response','status','priority','responded_at','created_at','updated_at'])->get(),'privacy_requests'=>DB::table('privacy_requests')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->select(['type','status','created_at','completed_at'])->orderBy('id')->get()];
        $json=json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); abort_if($json===false,500,'Unable to prepare personal data export');
        DB::table('privacy_requests')->insert(['reseller_id'=>$s->reseller_id,'isp_client_id'=>$clientId,'type'=>'access_export','status'=>'completed','completed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        return response()->streamDownload(static function() use($json){echo $json;},'netbill-personal-data.json',['Content-Type'=>'application/json; charset=UTF-8']);
    }
    public function eraseData(Request $request)
    {
        $s=$this->session($request); $request->validate(['confirm'=>'required|in:DELETE']); $clientId=(int)$s->isp_client_id; $resellerId=(int)$s->reseller_id;
        DB::transaction(function() use($request,$clientId,$resellerId) {
            $client=DB::table('isp_clients')->where('id',$clientId)->where('reseller_id',$resellerId)->lockForUpdate()->first(); abort_unless($client,404);
            $originalPhone=$client->phone;
            $refs=DB::table('billing_payments')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->get(['reference','provider_reference']);
            $resellerSlug=DB::table('resellers')->where('id',$resellerId)->value('slug');
            if($refs) DB::table('webhook_inbox')->whereIn('scope',[(string)$resellerId,(string)$resellerSlug])->orderBy('id')->chunkById(100,function($events) use($refs) {
                foreach($events as $event) foreach($refs as $ref) if(str_contains((string)$event->raw_body,(string)$ref->reference) || ($ref->provider_reference && str_contains((string)$event->raw_body,(string)$ref->provider_reference))) { DB::table('webhook_inbox')->where('id',$event->id)->update(['raw_body'=>'{"personal_data_erased":true}','headers'=>json_encode(['redacted'=>true]),'updated_at'=>now()]); break; }
            });
            DB::table('isp_clients')->where('id',$clientId)->where('reseller_id',$resellerId)->update(['name'=>null,'phone'=>'REDACTED-'.$clientId,'email'=>null,'status'=>'suspended','mac_address'=>null,'updated_at'=>now()]);
            $clientSessions=DB::table('client_sessions')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->get(['id']); $routerSessionIds=array_map('intval',$clientSessions->pluck('id')->all());
            foreach($clientSessions as $clientSession) DB::table('client_sessions')->where('id',$clientSession->id)->where('reseller_id',$resellerId)->update(['ended_reason'=>DB::raw("COALESCE(ended_reason, 'personal_data_erased')"),'session_token_hash'=>hash('sha256',Str::random(64)),'status'=>'revoked','paid_until'=>now(),'mac_address'=>null,'ip_address'=>null,'bytes_in'=>0,'bytes_out'=>0,'updated_at'=>now()]);
            DB::table('billing_payments')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->update(['provider_metadata'=>json_encode(['personal_data_erased'=>true])]);
            $voucherIds=array_map('intval',DB::table('internet_vouchers')->where('reseller_id',$resellerId)->where('client_id',$clientId)->pluck('id')->all());
            DB::table('internet_vouchers')->where('reseller_id',$resellerId)->whereIn('id',$voucherIds)->update(['client_id'=>null,'updated_at'=>now()]);
            $ticketIds=array_map('intval',DB::table('support_tickets')->where('reseller_id',$resellerId)->where('isp_client_id',$clientId)->pluck('id')->all());
            DB::table('support_tickets')->where('reseller_id',$resellerId)->whereIn('id',$ticketIds)->update(['subject'=>'Personal data erased','message'=>'Personal data erased at client request.','response'=>null,'responded_at'=>null,'updated_at'=>now()]);
            DB::table('sms_logs')->where('reseller_id',$resellerId)->where('recipient','REDACTED-'.$clientId)->update(['message'=>'[REDACTED]','provider_response'=>null,'campaign'=>null,'updated_at'=>now()]);
            $digits=preg_replace('/\\D+/','',(string)$originalPhone); $national=str_starts_with((string)$digits,'254')?'0'.substr((string)$digits,3):(str_starts_with((string)$digits,'0')?'254'.substr((string)$digits,1):null); $variants=array_values(array_unique(array_filter([$originalPhone,$digits,$digits?'+'.$digits:null,$national,$national?'+'.$national:null])));
            DB::table('sms_logs')->where('reseller_id',$resellerId)->whereIn('recipient',$variants)->update(['recipient'=>'REDACTED-'.$clientId,'message'=>'[REDACTED]','provider_response'=>null,'campaign'=>null,'updated_at'=>now()]);
            $auditQuery=DB::table('audit_events')->where('reseller_id',$resellerId)->where(function($q) use($clientId,$voucherIds,$ticketIds) {
                $q->where(function($x) use($clientId){$x->where('subject_type','isp_client')->where('subject_id',(string)$clientId);});
                if($voucherIds) $q->orWhere(function($x) use($voucherIds){$x->where('subject_type','internet_voucher')->whereIn('subject_id',$voucherIds);});
                if($ticketIds) $q->orWhere(function($x) use($ticketIds){$x->where('subject_type','support_ticket')->whereIn('subject_id',$ticketIds);});
            });
            foreach($auditQuery->get(['id','event','metadata']) as $audit) {
                $meta=json_decode((string)$audit->metadata,true); if(!is_array($meta)) $meta=[];
                unset($meta['client_id'],$meta['isp_client_id']); $meta['client_data_erased']=true;
                $changes=['metadata'=>json_encode($meta),'subject_id'=>null];
                if(in_array($audit->event,['voucher.redeemed','support.ticket_created'],true)) $changes['ip_address']=null;
                DB::table('audit_events')->where('id',$audit->id)->update($changes);
            }
            DB::table('privacy_requests')->insert(['reseller_id'=>$resellerId,'isp_client_id'=>$clientId,'type'=>'erasure','status'=>'completed','completed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$resellerId,'event'=>'privacy.client_data_erased','subject_type'=>'isp_client','subject_id'=>null,'metadata'=>json_encode(['financial_records_retained'=>true]),'ip_address'=>null,'created_at'=>now()]);
        });
        app(RouterProvisioner::class)->syncSessions($routerSessionIds);
        return response()->json(['erased'=>true,'financial_records_retained'=>true,'message'=>'Personal identifiers were erased; legally required payment history remains anonymized.']);
    }
    public function tickets(Request $request)
    {
        $s=$this->session($request); $d=$this->dateFilters($request,['search'=>'nullable|string|max:120','status'=>'nullable|in:open,in_progress,resolved','category'=>'nullable|in:billing,connection,installation,account,general','per_page'=>'sometimes|integer|min:1|max:100']);
        $query=DB::table('support_tickets')->where('reseller_id',$s->reseller_id)->where('isp_client_id',$s->isp_client_id);
        if(!empty($d['search'])) { $term=$d['search']; $query->where(function($q) use($term){$q->where('reference','like','%'.$term.'%')->orWhere('subject','like','%'.$term.'%')->orWhere('message','like','%'.$term.'%');}); }
        if(!empty($d['status'])) $query->where('status',$d['status']); if(!empty($d['category'])) $query->where('category',$d['category']);
        if(!empty($d['from'])) $query->whereDate('created_at','>=',$d['from']); if(!empty($d['to'])) $query->whereDate('created_at','<=',$d['to']);
        return $query->select(['reference','category','subject','message','response','status','priority','responded_at','created_at','updated_at'])->orderByDesc('id')->paginate((int)($d['per_page'] ?? 20))->appends($d);
    }
    public function createTicket(Request $request)
    {
        $s=$this->session($request);
        $d=$request->validate(['category'=>'required|in:billing,connection,installation,account,general','subject'=>'required|string|max:160','message'=>'required|string|min:10|max:4000']);
        $slaHours=max(1,(int)(json_decode((string)(DB::table('resellers')->where('id',$s->reseller_id)->value('settings') ?? 'null'),true)['sla_hours'] ?? 24));
        $id=DB::transaction(function() use($s,$d,$request,$slaHours) {
            $id=DB::table('support_tickets')->insertGetId(['reseller_id'=>$s->reseller_id,'isp_client_id'=>$s->isp_client_id,'reference'=>'TKT-'.Str::upper(Str::random(14)),'category'=>$d['category'],'subject'=>$d['subject'],'message'=>$d['message'],'status'=>'open','priority'=>'normal','created_at'=>now(),'updated_at'=>now()]);
            // SLA desk: the first response is due sla_hours after creation (reseller setting, default 24 h).
            DB::table('support_tickets')->where('id',$id)->update(['sla_hours'=>$slaHours,'sla_due_at'=>now()->addHours($slaHours)]);
            DB::table('audit_events')->insert(['reseller_id'=>$s->reseller_id,'event'=>'support.ticket_created','subject_type'=>'support_ticket','subject_id'=>(string)$id,'metadata'=>json_encode(['client_id'=>$s->isp_client_id]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $id;
        });
        return response()->json(DB::table('support_tickets')->where('id',$id)->select(['reference','category','subject','message','status','priority','created_at'])->first(),201);
    }
}
