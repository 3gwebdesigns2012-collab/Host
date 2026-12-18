<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Routeros\RouterProvisioner;
use App\Services\Billing\TenantLimitService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\CsvSanitizer;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class ResellerController extends Controller
{
    private function assertOperator(Request $request): void
    {
        $user=$request->user(); $membershipRole=$user ? DB::table('reseller_members')->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canOperate((string)$user->role,$membershipRole),403,'Your account and reseller membership do not permit this operation.');
    }

    private function assertManager(Request $request): void
    {
        $user=$request->user(); $membershipRole=$user ? DB::table('reseller_members')->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canManage((string)$user->role,$membershipRole),403,'Your account and reseller membership do not permit billing configuration changes.');
    }

    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
    }

    public function workspaces(Request $request)
    {
        $user=$request->user(); abort_unless($user && in_array($user->role,['reseller','reseller_admin','owner','agent'],true),403);
        return DB::table('reseller_members as m')->join('resellers as r','r.id','=','m.reseller_id')->where('m.user_id',$user->id)->whereIn('r.status',['active','trial'])->where(function($q){$q->whereNull('r.subscription_ends_at')->orWhere('r.subscription_ends_at','>',now());})->select(['r.id','r.name','r.slug','r.status','m.role'])->orderBy('r.name')->get();
    }
    public function summary(Request $request)
    {
        $tenant=$this->tenant($request);
        $reseller=DB::table('resellers')->where('id',$tenant)->first();
        return response()->json([
            'clients'=>DB::table('isp_clients')->where('reseller_id',$tenant)->count(),
            'active_sessions'=>DB::table('client_sessions')->where('reseller_id',$tenant)->where('status','active')->where('paid_until','>',now())->count(),
            'packages'=>DB::table('internet_packages')->where('reseller_id',$tenant)->where('enabled',true)->count(),
            'sales_points'=>DB::table('sales_points')->where('reseller_id',$tenant)->where('status','active')->count(),
            'revenue_minor'=>DB::table('billing_payments')->where('reseller_id',$tenant)->where('status','succeeded')->sum('amount_minor'),
            'currency'=>'KES','subscription_status'=>$reseller->status,'subscription_ends_at'=>$reseller->subscription_ends_at,
        ]);
    }
    private function clientQuery(Request $request, int $tenant)
    {
        $filters=$request->validate(['search'=>'nullable|string|max:120','status'=>'nullable|in:active,pending,suspended','from'=>'nullable|date','to'=>'nullable|date']);
        abort_if(!empty($filters['from']) && !empty($filters['to']) && strtotime($filters['to'])<strtotime($filters['from']),422,'The end date must be on or after the start date.');
        $query=DB::table('isp_clients')->where('reseller_id',$tenant);
        if(!empty($filters['search'])) { $term=$filters['search']; $query->where(function($q) use($term){$q->where('name','like','%'.$term.'%')->orWhere('phone','like','%'.$term.'%')->orWhere('email','like','%'.$term.'%');}); }
        if(!empty($filters['status'])) $query->where('status',$filters['status']);
        if(!empty($filters['from'])) $query->whereDate('created_at','>=',$filters['from']);
        if(!empty($filters['to'])) $query->whereDate('created_at','<=',$filters['to']);
        return $query;
    }

    private function packageQuery(Request $request,int $tenant)
    {
        $f=$request->validate(['search'=>'nullable|string|max:120','currency'=>'nullable|in:KES,UGX','enabled'=>'nullable|in:0,1','from'=>'nullable|date','to'=>'nullable|date']);
        abort_if(!empty($f['from']) && !empty($f['to']) && strtotime($f['to'])<strtotime($f['from']),422,'The end date must be on or after the start date.');
        $q=DB::table('internet_packages')->where('reseller_id',$tenant);
        if(!empty($f['search'])) { $term=$f['search']; $q->where(function($x) use($term){$x->where('name','like','%'.$term.'%')->orWhere('currency','like','%'.$term.'%');}); }
        if(!empty($f['currency'])) $q->where('currency',$f['currency']);
        if(isset($f['enabled']) && $f['enabled']!=='') $q->where('enabled',(bool)$f['enabled']);
        if(!empty($f['from'])) $q->whereDate('created_at','>=',$f['from']);
        if(!empty($f['to'])) $q->whereDate('created_at','<=',$f['to']);
        return $q;
    }
    public function packages(Request $request)
    {
        $tenant=$this->tenant($request);
        return $this->packageQuery($request,$tenant)->orderByDesc('id')->paginate(20)->appends($request->query());
    }
    public function exportPackages(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->packageQuery($request,$tenant)->select(['name','speed_mbps','price_minor','currency','validity_minutes','data_cap_mb','enabled','created_at'])->orderBy('id');
        return response()->streamDownload(static function() use($query){$out=fopen('php://output','w');fputcsv($out,['name','speed_mbps','price_minor','currency','validity_minutes','data_cap_mb','throttle_speed_mbps','bonus_after_purchases','bonus_minutes','enabled','created_at']);foreach($query->cursor() as $item)fputcsv($out,CsvSanitizer::row([$item->name,$item->speed_mbps,$item->price_minor,$item->currency,$item->validity_minutes,$item->data_cap_mb,$item->throttle_speed_mbps,$item->bonus_after_purchases,$item->bonus_minutes,$item->enabled,$item->created_at]));fclose($out);},'internet-packages.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function createPackage(Request $request)
    {
        $this->assertManager($request); $tenant = $this->tenant($request);
        $data = $request->validate(['shaping_profile_id'=>'nullable|integer|min:1','name'=>'required|string|max:120','speed_mbps'=>'required|integer|min:1|max:100000','price_minor'=>'required|integer|min:0','currency'=>'sometimes|in:KES,UGX','validity_minutes'=>'required|integer|min:1|max:525600','data_cap_mb'=>'nullable|integer|min:1','throttle_speed_mbps'=>'nullable|integer|min:1|max:100000','bonus_after_purchases'=>'nullable|integer|min:2|max:1000','bonus_minutes'=>'nullable|integer|min:1|max:525600','is_trial'=>'nullable|boolean','badge'=>'nullable|string|max:40','promo_note'=>'nullable|string|max:120','category'=>'nullable|string|max:40','package_type'=>'nullable|in:time,mbps,gb,hybrid,devices','speed_up_mbps'=>'nullable|integer|min:0|max:100000','device_limit'=>'nullable|integer|min:1|max:100','cir_mbps'=>'nullable|integer|min:0|max:100000','mir_mbps'=>'nullable|integer|min:0|max:100000','visible_from'=>'nullable|date','visible_until'=>'nullable|date','auto_renew'=>'sometimes|boolean','trial_convert_package_id'=>'nullable|integer','simultaneous_use'=>'nullable|integer|min:1|max:100','billing_period'=>'nullable|in:daily,weekly,monthly,quarterly,annual','validity_days'=>'nullable|integer|min:1|max:3650']);
        if (! empty($data['shaping_profile_id'])) { abort_unless(DB::table('shaping_profiles')->where('id', (int)$data['shaping_profile_id'])->where('reseller_id', $tenant)->exists(), 422, 'The shaping profile does not belong to this reseller.'); }
        // The form's "Time (default)" option is an empty value: package_type is NOT NULL in storage, so blank means time.
        if (array_key_exists('package_type', $data) && $data['package_type'] === null) { $data['package_type'] = 'time'; }
        // Round 4 (no free internet): only a flagged free trial may cost nothing.
        abort_if((int)($data['price_minor'] ?? 0) === 0 && empty($data['is_trial']), 422, 'A bundle that is not a free trial needs a price of at least 1 shilling.');
        $id = DB::transaction(function() use($request,$tenant,$data) {
            $id=DB::table('internet_packages')->insertGetId($data + ['reseller_id'=>$tenant,'currency'=>$data['currency'] ?? 'KES','enabled'=>true,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'package.created','subject_type'=>'internet_package','subject_id'=>(string)$id,'metadata'=>json_encode(['currency'=>$data['currency'] ?? 'KES']),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $id;
        });
        return response()->json(DB::table('internet_packages')->where('id',$id)->where('reseller_id',$tenant)->first(),201);
    }
    public function updatePackage(Request $request, int $id)
    {
        $this->assertManager($request); $tenant=$this->tenant($request);
        $d=$request->validate(['shaping_profile_id'=>'nullable|integer|min:1','name'=>'sometimes|required|string|max:120','speed_mbps'=>'sometimes|required|integer|min:1|max:100000','price_minor'=>'sometimes|required|integer|min:0','currency'=>'sometimes|required|in:KES,UGX','validity_minutes'=>'sometimes|required|integer|min:1|max:525600','data_cap_mb'=>'nullable|integer|min:1','throttle_speed_mbps'=>'nullable|integer|min:1|max:100000','bonus_after_purchases'=>'nullable|integer|min:2|max:1000','bonus_minutes'=>'nullable|integer|min:1|max:525600','is_trial'=>'sometimes|boolean','enabled'=>'sometimes|boolean','badge'=>'nullable|string|max:40','promo_note'=>'nullable|string|max:120','category'=>'nullable|string|max:40','package_type'=>'nullable|in:time,mbps,gb,hybrid,devices','speed_up_mbps'=>'nullable|integer|min:0|max:100000','device_limit'=>'nullable|integer|min:1|max:100','cir_mbps'=>'nullable|integer|min:0|max:100000','mir_mbps'=>'nullable|integer|min:0|max:100000','visible_from'=>'nullable|date','visible_until'=>'nullable|date','auto_renew'=>'sometimes|boolean','trial_convert_package_id'=>'nullable|integer','simultaneous_use'=>'nullable|integer|min:1|max:100','billing_period'=>'nullable|in:daily,weekly,monthly,quarterly,annual','validity_days'=>'nullable|integer|min:1|max:3650']);
        if (array_key_exists('package_type', $d) && $d['package_type'] === null) { $d['package_type'] = 'time'; }
        if (! empty($d['shaping_profile_id'])) { abort_unless(DB::table('shaping_profiles')->where('id', (int)$d['shaping_profile_id'])->where('reseller_id', $tenant)->exists(), 422, 'The shaping profile does not belong to this reseller.'); }
        DB::transaction(function() use($request,$tenant,$id,$d) {
            $package=DB::table('internet_packages')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($package,404);
            // Round 4 (no free internet): the bundle must keep a price unless it is a flagged free trial.
            $priceAfter=(int)($d['price_minor'] ?? $package->price_minor); $trialAfter=array_key_exists('is_trial',$d) ? (bool)$d['is_trial'] : (bool)$package->is_trial;
            abort_if($priceAfter === 0 && ! $trialAfter, 422, 'A bundle that is not a free trial needs a price of at least 1 shilling.');
            DB::table('internet_packages')->where('id',$id)->where('reseller_id',$tenant)->update($d+['updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'package.updated','subject_type'=>'internet_package','subject_id'=>(string)$id,'metadata'=>json_encode(['fields'=>array_keys($d)]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(DB::table('internet_packages')->where('id',$id)->where('reseller_id',$tenant)->first());
    }
    public function disablePackage(Request $request, int $id)
    {
        $this->assertManager($request); $tenant=$this->tenant($request);
        DB::transaction(function() use($request,$tenant,$id) {
            $package=DB::table('internet_packages')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($package,404);
            DB::table('internet_packages')->where('id',$id)->where('reseller_id',$tenant)->update(['enabled'=>false,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'package.disabled','subject_type'=>'internet_package','subject_id'=>(string)$id,'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['disabled'=>true]);
    }
    /** Update a client's contact details and network identity (static IP / MAC, 5.22). */
    public function updateClient(Request $request, int $id, RouterProvisioner $provisioner)
    {
        $this->assertOperator($request); $tenant=$this->tenant($request);
        $d=$request->validate(['name'=>'sometimes|nullable|string|max:160','email'=>'sometimes|nullable|email|max:190','static_ip'=>'sometimes|nullable|ip|max:45','mac_address'=>'sometimes|nullable|mac_address|max:32']);
        if(!empty($d['static_ip'])) $this->assertStaticIpFree($tenant,$d['static_ip'],$id);
        $before=DB::table('client_sessions')->where('reseller_id',$tenant)->where('isp_client_id',$id)->where('status','active')->pluck('id')->all();
        DB::transaction(function() use($request,$tenant,$id,$d) {
            $client=DB::table('isp_clients')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($client,404);
            if(array_key_exists('mac_address',$d) && $d['mac_address']!==null) $d['mac_address']=strtoupper($d['mac_address']);
            DB::table('isp_clients')->where('id',$id)->where('reseller_id',$tenant)->update($d+['updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'client.updated','subject_type'=>'isp_client','subject_id'=>(string)$id,'metadata'=>json_encode(['fields'=>array_keys($d)]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        $outcomes=[];
        foreach($before as $sid) { if(array_key_exists('static_ip',$d) || array_key_exists('mac_address',$d)) $outcomes[$sid]=$provisioner->syncSession((int)$sid); }
        return response()->json(['client'=>DB::table('isp_clients')->where('id',$id)->where('reseller_id',$tenant)->first(),'router_outcomes'=>$outcomes]);
    }

    private function assertStaticIpFree(int $tenant, string $ip, ?int $exceptId=null): void
    {
        $q=DB::table('isp_clients')->where('reseller_id',$tenant)->where('static_ip',$ip);
        if($exceptId) $q->where('id','!=',$exceptId);
        abort_if($q->exists(),422,'That IP address is already assigned to another client.');
    }

    public function setClientStatus(Request $request, int $id, RouterProvisioner $provisioner)
    {
        $tenant=$this->tenant($request); $this->assertManager($request);
        $d=$request->validate(['status'=>'required|in:active,suspended']);
        $sessionIds=DB::table('client_sessions')->where('reseller_id',$tenant)->where('isp_client_id',$id)->whereIn('status',['active','pending'])->pluck('id');
        DB::transaction(function() use($request,$tenant,$id,$d){
            $client=DB::table('isp_clients')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($client,404);
            DB::table('isp_clients')->where('id',$id)->where('reseller_id',$tenant)->update(['status'=>$d['status'],'updated_at'=>now()]);
            if($d['status']==='suspended') DB::table('client_sessions')->where('reseller_id',$tenant)->where('isp_client_id',$id)->whereIn('status',['active','pending'])->update(['status'=>'revoked','paid_until'=>now(),'ended_reason'=>'client_suspended','updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'client.status_changed','subject_type'=>'isp_client','subject_id'=>(string)$id,'metadata'=>json_encode(['status'=>$d['status']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        $provisioner->syncSessions($sessionIds);
        return response()->json(['id'=>$id,'status'=>$d['status']]);
    }
    public function clients(Request $request)
    {
        $tenant=$this->tenant($request);
        return $this->clientQuery($request,$tenant)->orderByDesc('id')->paginate(20)->appends($request->query());
    }
    public function exportClients(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->clientQuery($request,$tenant)->select(['name','phone','email','status','created_at'])->orderBy('id');
        return response()->streamDownload(static function() use($query) {
            $out=fopen('php://output','w'); fputcsv($out,['name','phone','email','status','created_at']);
            foreach($query->cursor() as $client) { $row=[$client->name,$client->phone,$client->email,$client->status,$client->created_at]; $row=CsvSanitizer::row($row); fputcsv($out,$row); }
            fclose($out);
        },'clients.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function createClient(Request $request, TenantLimitService $limits)
    {
        $this->assertOperator($request); $tenant=$this->tenant($request);
        $data=$request->validate(['name'=>'nullable|string|max:160','phone'=>'required|string|max:32','email'=>'nullable|email|max:190','static_ip'=>'nullable|ip|max:45','mac_address'=>'nullable|mac_address|max:32']);
        if(!empty($data['static_ip'])) $this->assertStaticIpFree($tenant,$data['static_ip']);
        if(!empty($data['mac_address'])) $data['mac_address']=strtoupper($data['mac_address']);
        $exists=DB::table('isp_clients')->where('reseller_id',$tenant)->where('phone',$data['phone'])->exists();
        if($exists) return response()->json(['message'=>'This phone is already registered for this reseller'],422);
        $limits->assertCan($tenant,'clients');
        $id=DB::transaction(function() use($request,$tenant,$data) {
            $id=DB::table('isp_clients')->insertGetId($data+['reseller_id'=>$tenant,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'client.created','subject_type'=>'isp_client','subject_id'=>(string)$id,'metadata'=>json_encode(['status'=>'pending']),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $id;
        });
        return response()->json(DB::table('isp_clients')->where('id',$id)->where('reseller_id',$tenant)->first(),201);
    }
    private function ticketQuery(Request $request,int $tenant)
    {
        $f=$request->validate(['search'=>'nullable|string|max:160','status'=>'nullable|in:open,in_progress,resolved','category'=>'nullable|in:billing,connection,installation,account,general','from'=>'nullable|date','to'=>'nullable|date']);
        abort_if(!empty($f['from']) && !empty($f['to']) && strtotime($f['to'])<strtotime($f['from']),422,'The end date must be on or after the start date.');
        $q=DB::table('support_tickets as t')->join('isp_clients as c','c.id','=','t.isp_client_id')->where('t.reseller_id',$tenant)->whereColumn('c.reseller_id','t.reseller_id');
        if(!empty($f['search'])) { $term=$f['search']; $q->where(function($x) use($term){$x->where('t.reference','like','%'.$term.'%')->orWhere('t.subject','like','%'.$term.'%')->orWhere('t.message','like','%'.$term.'%')->orWhere('c.name','like','%'.$term.'%')->orWhere('c.phone','like','%'.$term.'%');}); }
        if(!empty($f['status'])) $q->where('t.status',$f['status']);
        if(!empty($f['category'])) $q->where('t.category',$f['category']);
        if(!empty($f['from'])) $q->whereDate('t.created_at','>=',$f['from']);
        if(!empty($f['to'])) $q->whereDate('t.created_at','<=',$f['to']);
        return $q;
    }
    public function tickets(Request $request)
    {
        $tenant=$this->tenant($request);
        return $this->ticketQuery($request,$tenant)->select(['t.id','t.reference','t.category','t.subject','t.message','t.response','t.status','t.priority','t.created_at','t.responded_at','c.name as client_name','c.phone as client_phone'])->orderByDesc('t.id')->paginate(20)->appends($request->query());
    }
    public function exportTickets(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->ticketQuery($request,$tenant)->select(['t.reference','c.name as client_name','c.phone as client_phone','t.category','t.subject','t.message','t.response','t.status','t.priority','t.created_at','t.responded_at'])->orderBy('t.id');
        return response()->streamDownload(static function() use($query) {
            $out=fopen('php://output','w'); fputcsv($out,['reference','client_name','client_phone','category','subject','message','response','status','priority','created_at','responded_at']);
            foreach($query->cursor() as $ticket) { $row=[$ticket->reference,$ticket->client_name,$ticket->client_phone,$ticket->category,$ticket->subject,$ticket->message,$ticket->response,$ticket->status,$ticket->priority,$ticket->created_at,$ticket->responded_at]; $row=CsvSanitizer::row($row); fputcsv($out,$row); }
            fclose($out);
        },'support-tickets.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function privacyRequests(Request $request)
    {
        $tenant=$this->tenant($request);
        return DB::table('privacy_requests as p')->join('isp_clients as c','c.id','=','p.isp_client_id')->where('p.reseller_id',$tenant)->whereColumn('c.reseller_id','p.reseller_id')->select(['p.type','p.status','p.created_at','p.completed_at','c.name as client_name','c.phone as client_phone'])->orderByDesc('p.id')->paginate(20);
    }

    public function respondToTicket(Request $request, int $id)
    {
        $this->assertOperator($request); $tenant=$this->tenant($request);
        $d=$request->validate(['status'=>'required|in:open,in_progress,resolved','response'=>'nullable|string|min:2|max:4000']);
        DB::transaction(function() use($request,$tenant,$id,$d) {
            $ticket=DB::table('support_tickets')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($ticket,404);
            DB::table('support_tickets')->where('id',$id)->where('reseller_id',$tenant)->update(['status'=>$d['status'],'response'=>$d['response'] ?? $ticket->response,'responded_by'=>$request->user()->id,'responded_at'=>now(),'updated_at'=>now()]+($ticket->first_response_at?[]:['first_response_at'=>now(),'sla_breached'=>(bool)($ticket->sla_due_at && strtotime((string)$ticket->sla_due_at)<time())]));
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'support.ticket_updated','subject_type'=>'support_ticket','subject_id'=>(string)$id,'metadata'=>json_encode(['status'=>$d['status']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['id'=>$id,'status'=>$d['status']]);
    }

    /** Console preferences (12.06): the reseller's theme, persisted on the reseller record. */
    public function preferences(Request $request)
    {
        $tenant=$this->tenant($request);
        return response()->json(['theme'=>(string)DB::table('resellers')->where('id',$tenant)->value('console_theme') ?: 'light','themes'=>['light','dark']]);
    }

    public function updatePreferences(Request $request)
    {
        $this->assertManager($request); $tenant=$this->tenant($request);
        $d=$request->validate(['theme'=>'required|in:light,dark']);
        DB::table('resellers')->where('id',$tenant)->update(['console_theme'=>$d['theme'],'updated_at'=>now()]);
        DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'reseller.console_theme_changed','subject_type'=>'reseller','subject_id'=>(string)$tenant,'metadata'=>json_encode(['theme'=>$d['theme']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['theme'=>$d['theme']]);
    }

    /** Aggregator adapters available to this reseller (7.13): what each needs, where callbacks go, and whether the stored credentials are complete. */
    public function aggregators(Request $request)
    {
        $tenant=$this->tenant($request);
        $slug=(string)DB::table('resellers')->where('id',$tenant)->value('slug');
        $enabled=DB::table('payment_method_catalog')->whereIn('code',array_keys((array) config('aggregators', [])))->where('globally_enabled',true)->pluck('code')->all();
        $out=[];
        foreach ((array) config('aggregators', []) as $code=>$profile) {
            $activation=DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c','c.id','=','a.payment_method_catalog_id')->where('a.reseller_id',$tenant)->where('c.code',$code)->first(['a.credentials_encrypted','a.enabled']);
            $credentials=\App\Services\Payments\AggregatorProfile::credentialsFor($code,$activation?->credentials_encrypted ?? null);
            $credentials['scope']=$slug;
            $readiness=\App\Services\Payments\AggregatorProfile::readiness($code,$credentials);
            $out[]=['provider'=>$code,'name'=>$readiness['name'],'globally_enabled'=>in_array($code,$enabled,true),'reseller_enabled'=>(bool)($activation?->enabled ?? false),
                'required_credentials'=>\App\Services\Payments\AggregatorProfile::requiredCredentials($code),'callback_scheme'=>$readiness['callback_scheme'],
                'callback_url'=>$readiness['callback_url'],'ready'=>$readiness['ready'],'missing'=>$readiness['missing'],'stored_keys'=>array_keys(array_filter($credentials,static fn($v,$k)=>!is_null($v)&&$k!=='scope',ARRAY_FILTER_USE_BOTH)),
                'channels'=>$code==='paystack'?['mpesa','airtel']:['mpesa'],'environments'=>array_keys((array)($profile['environments'] ?? [])),
                'credentials_configured'=>!empty($activation?->credentials_encrypted)];
        }
        return response()->json(['aggregators'=>$out,'note'=>'An accepted push is never a payment: access is activated only by a verified callback (or a status check). Validate each provider in its sandbox before enabling it for customers.']);
    }

    public function methods(Request $request)
    {
        $tenant = $this->tenant($request);
        $rows = DB::table('payment_method_catalog as c')
            ->leftJoin('reseller_payment_methods as a', function ($join) use ($tenant) {
                $join->on('a.payment_method_catalog_id', '=', 'c.id')->where('a.reseller_id', '=', $tenant);
            })
            ->where('c.globally_enabled', true)
            ->select('c.code', 'c.name', 'c.category', 'c.globally_enabled', 'a.enabled as reseller_enabled', 'a.fee_routing', 'a.priority', 'a.credentials_encrypted')
            ->orderBy('c.category')
            ->get();

        // Do not perform credential/catalog lookups once per method. The encrypted column is used only
        // to report which labelled inputs are already set; it is never included in the API response.
        $slug = $rows->contains(static fn ($method) => $method->code === 'snapcashpay')
            ? (string) DB::table('resellers')->where('id', $tenant)->value('slug')
            : '';

        return $rows->map(function ($method) use ($slug) {
            $setKeys = [];
            $environment = '';
            if (! empty($method->credentials_encrypted)) {
                try {
                    $stored = json_decode(Crypt::decryptString((string) $method->credentials_encrypted), true) ?: [];
                    $setKeys = array_keys($stored);
                    $environment = (string) ($stored['environment'] ?? '');
                } catch (\Throwable) {
                    // An unreadable credential blob is shown as unset; its value is never returned.
                }
            }

            $fields = \App\Support\CredentialFields::paymentMethod((string) $method->code);
            // SnapCashPay callbacks come to the platform's own entry point (same host for every reseller).
            if ($method->code === 'snapcashpay') {
                array_unshift($fields, [
                    'key' => 'callback_url',
                    'label' => 'Webhook (callback) URL — already set up for you',
                    'type' => 'readonly',
                    'required' => false,
                    'hint' => 'Paste this exact address into your SnapCashPay merchant dashboard as the webhook / notify URL. It is the same platform address for every reseller; only the API key and signing secret below are your own.',
                    'value' => rtrim((string) env('SITE_URL', config('app.url')), '/').'/detect.php?provider=snapcashpay&scope='.rawurlencode($slug),
                ]);
            }

            $row = (array) $method;
            unset($row['credentials_encrypted']);
            return array_merge($row, [
                'credential_fields' => $fields,
                'set_keys' => $setKeys,
                'environment' => $environment,
                'callback_url' => $method->code === 'snapcashpay' ? ($fields[0]['value'] ?? null) : null,
            ]);
        })->values();
    }

    /** Key fields for SMS providers and router logins — the console builds its forms from this. */
    public function credentialFields()
    {
        $sms=[]; foreach (['vertext','africas_talking'] as $p) { $sms[$p]=\App\Support\CredentialFields::sms($p); }
        $payments=[]; foreach (DB::table('payment_method_catalog')->pluck('code') as $code) { $payments[(string)$code]=\App\Support\CredentialFields::paymentMethod((string)$code); }
        return response()->json(['sms'=>$sms,'payment_methods'=>$payments,'router'=>\App\Support\CredentialFields::router()]);
    }
    public function activateMethod(Request $request, string $code)
    {
        $this->assertManager($request); $tenant=$this->tenant($request);
        $data=$request->validate(['credentials'=>'sometimes|array','fee_routing'=>'sometimes|in:client_pays,reseller_pays,split','priority'=>'sometimes|integer|min:1|max:999']);
        $catalog=DB::table('payment_method_catalog')->where('code',$code)->where('globally_enabled',true)->first();
        abort_unless($catalog,404);
        // Only the declared keys are kept (CredentialFields); a method without keys stores an empty set.
        // A blank key keeps the value stored earlier, so editing a method never needs every secret again.
        $fields=\App\Support\CredentialFields::paymentMethod($code);
        $stored=[];
        $existing=DB::table('reseller_payment_methods')->where('reseller_id',$tenant)->where('payment_method_catalog_id',$catalog->id)->first();
        if ($existing) { try { $stored=json_decode(Crypt::decryptString((string)$existing->credentials_encrypted),true) ?: []; } catch (\Throwable) {} }
        $credentials=array_merge($stored,\App\Support\CredentialFields::filter($fields,(array)($data['credentials']??[])));
        foreach ($fields as $field) { if ($field['required'] && empty($credentials[$field['key']])) { abort(422, 'Missing '.$field['label'].'.'); } }
        if ($code === 'snapcashpay') { $problem = \App\Services\Payments\SnapCashPayClient::credentialProblem($credentials); if ($problem) { abort(422, $problem); } }
        $encrypted=Crypt::encryptString(json_encode($credentials,JSON_THROW_ON_ERROR));
        DB::transaction(function() use($request,$tenant,$catalog,$data,$encrypted,$code) {
            DB::table('reseller_payment_methods')->updateOrInsert(['reseller_id'=>$tenant,'payment_method_catalog_id'=>$catalog->id],['credentials_encrypted'=>$encrypted,'fee_routing'=>$data['fee_routing'] ?? 'client_pays','priority'=>$data['priority'] ?? 100,'enabled'=>true,'updated_at'=>now(),'created_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'payment_method.activated','subject_type'=>'payment_method_catalog','subject_id'=>(string)$catalog->id,'metadata'=>json_encode(['code'=>$code,'fee_routing'=>$data['fee_routing'] ?? 'client_pays','priority'=>$data['priority'] ?? 100]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['code'=>$code,'enabled'=>true]);
    }
    public function disableMethod(Request $request, string $code)
    {
        $this->assertManager($request); $tenant=$this->tenant($request); $catalog=DB::table('payment_method_catalog')->where('code',$code)->first(); abort_unless($catalog,404);
        DB::transaction(function() use($request,$tenant,$catalog,$code) {
            DB::table('reseller_payment_methods')->where('reseller_id',$tenant)->where('payment_method_catalog_id',$catalog->id)->update(['enabled'=>false,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'payment_method.disabled','subject_type'=>'payment_method_catalog','subject_id'=>(string)$catalog->id,'metadata'=>json_encode(['code'=>$code]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['code'=>$code,'enabled'=>false]);
    }
}
