<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\TenantLimitService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\CsvSanitizer;
use App\Support\BrandingAssets;
use App\Support\HotspotTemplates;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NetworkController extends Controller
{
    private function assertManager(Request $request,int $tenant): void
    {
        $user=$request->user(); $membershipRole=$user ? DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canManage((string)$user->role,$membershipRole),403,'Your account and reseller membership do not permit network configuration changes.');
    }
    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
    }
    private function salesPointQuery(Request $request,int $tenant)
    {
        $f=$request->validate(['search'=>'nullable|string|max:120','status'=>'nullable|string|max:32','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        if(!empty($f['from']) && !empty($f['to'])) abort_if((strtotime($f['to'])-strtotime($f['from']))/86400>365,422,'Inventory date ranges cannot exceed 366 calendar days.');
        $q=DB::table('sales_points')->where('reseller_id',$tenant);
        if(!empty($f['search'])) { $term=$f['search']; $q->where(function($x) use($term){$x->where('name','like','%'.$term.'%')->orWhere('slug','like','%'.$term.'%')->orWhere('address','like','%'.$term.'%');}); }
        if(!empty($f['status'])) $q->where('status',$f['status']);
        if(!empty($f['from'])) $q->whereDate('created_at','>=',$f['from']);
        if(!empty($f['to'])) $q->whereDate('created_at','<=',$f['to']);
        return $q;
    }
    private function routerQuery(Request $request,int $tenant)
    {
        $f=$request->validate(['search'=>'nullable|string|max:120','vendor'=>'nullable|in:mikrotik,unifi,openwrt,tp_link,huawei,cisco,other','health'=>'nullable|in:unknown,online,degraded,offline','enabled'=>'nullable|in:0,1','sales_point_id'=>'nullable|integer','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        if(!empty($f['from']) && !empty($f['to'])) abort_if((strtotime($f['to'])-strtotime($f['from']))/86400>365,422,'Inventory date ranges cannot exceed 366 calendar days.');
        $q=DB::table('isp_routers')->where('reseller_id',$tenant);
        if(!empty($f['search'])) { $term=$f['search']; $q->where(function($x) use($term){$x->where('name','like','%'.$term.'%')->orWhere('host','like','%'.$term.'%')->orWhere('vendor','like','%'.$term.'%');}); }
        if(!empty($f['vendor'])) $q->where('vendor',$f['vendor']);
        if(!empty($f['health'])) $q->where('health',$f['health']);
        if(isset($f['enabled']) && $f['enabled']!=='') $q->where('enabled',(bool)$f['enabled']);
        if(!empty($f['sales_point_id'])) $q->where('sales_point_id',$f['sales_point_id']);
        if(!empty($f['from'])) $q->whereDate('created_at','>=',$f['from']);
        if(!empty($f['to'])) $q->whereDate('created_at','<=',$f['to']);
        return $q;
    }
    public function salesPoints(Request $request)
    {
        $tenant=$this->tenant($request);
        return $this->salesPointQuery($request,$tenant)->select(['id','name','slug','address','status','branding','created_at'])->orderBy('name')->paginate(20)->appends($request->query());
    }
    public function exportSalesPoints(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->salesPointQuery($request,$tenant)->select(['name','slug','address','status','created_at'])->orderBy('name');
        return response()->streamDownload(static function() use($query){$out=fopen('php://output','w');fputcsv($out,['name','slug','address','status','created_at']);foreach($query->cursor() as $item)fputcsv($out,CsvSanitizer::row([$item->name,$item->slug,$item->address,$item->status,$item->created_at]));fclose($out);},'sales-points.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function createSalesPoint(Request $request, TenantLimitService $limits)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant); $limits->assertCan($tenant,'sales_points'); $d=$request->validate(['name'=>'required|string|max:120','address'=>'nullable|string|max:250']);
        $slug=Str::slug($d['name']).'-'.Str::lower(Str::random(5));
        $id=DB::transaction(function() use($request,$tenant,$d,$slug) {
            $id=DB::table('sales_points')->insertGetId(['reseller_id'=>$tenant,'name'=>$d['name'],'slug'=>$slug,'address'=>$d['address'] ?? null,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'sales_point.created','subject_type'=>'sales_point','subject_id'=>(string)$id,'metadata'=>json_encode(['slug'=>$slug]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $id;
        });
        return response()->json(DB::table('sales_points')->where('id',$id)->where('reseller_id',$tenant)->first(),201);
    }
    /** The full captive-portal template library (50 templates) for the reseller picker. */
    public function hotspotTemplates()
    {
        return response()->json(['templates' => HotspotTemplates::all(), 'layouts' => HotspotTemplates::LAYOUTS, 'skins' => HotspotTemplates::SKINS, 'fields' => HotspotTemplates::BRAND_FIELDS, 'default' => HotspotTemplates::DEFAULT_ID]);
    }

    /** Save captive-portal branding (template + business details) for one sales point. */
    public function saveBranding(Request $request, int $id)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $point=DB::table('sales_points')->where('id',$id)->where('reseller_id',$tenant)->first(); abort_unless($point,404);
        $d=$request->validate(['branding'=>'required|array']);
        $branding=HotspotTemplates::sanitiseBranding($d['branding']);
        $branding['business_name']=$branding['business_name'] ?? $point->name;
        DB::table('sales_points')->where('id',$id)->where('reseller_id',$tenant)->update(['branding'=>json_encode($branding),'updated_at'=>now()]);
        DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'sales_point.branding_updated','subject_type'=>'sales_point','subject_id'=>(string)$id,'metadata'=>json_encode(['template'=>$branding['template']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['id'=>$id,'branding'=>$branding,'portal_url'=>'/connect/'.$point->slug]);
    }

    /** Upload a portal logo (PNG/JPEG/WebP, ≤512 KB) for one sales point; returns the root-relative URL to store in branding.logo_url. */
    public function uploadLogo(Request $request, int $id)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $point=DB::table('sales_points')->where('id',$id)->where('reseller_id',$tenant)->first(); abort_unless($point,404);
        $request->validate(['logo'=>'required|file|max:'.BrandingAssets::MAX_KB]);
        try { $url=BrandingAssets::store($request->file('logo'),$id); }
        catch(\RuntimeException $e) { return response()->json(['message'=>$e->getMessage()],422); }
        $branding=HotspotTemplates::sanitiseBranding(json_decode($point->branding ?: 'null',true) ?: []);
        $branding['logo_url']=$url;
        $branding['business_name']=$branding['business_name'] ?? $point->name;
        DB::table('sales_points')->where('id',$id)->where('reseller_id',$tenant)->update(['branding'=>json_encode($branding),'updated_at'=>now()]);
        return response()->json(['logo_url'=>$url,'branding'=>$branding],201);
    }

    /** Upload a header banner photo (PNG/JPEG/WebP, ≤1.5 MB) for one sales point; returns the root-relative URL stored in branding.banner_url. */
    public function uploadBanner(Request $request, int $id)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $point=DB::table('sales_points')->where('id',$id)->where('reseller_id',$tenant)->first(); abort_unless($point,404);
        $request->validate(['banner'=>'required|file|max:'.BrandingAssets::BANNER_MAX_KB]);
        try { $url=BrandingAssets::store($request->file('banner'),$id,'banner'); }
        catch(\RuntimeException $e) { return response()->json(['message'=>$e->getMessage()],422); }
        $branding=HotspotTemplates::sanitiseBranding(json_decode($point->branding ?: 'null',true) ?: []);
        $branding['banner_url']=$url;
        $branding['business_name']=$branding['business_name'] ?? $point->name;
        DB::table('sales_points')->where('id',$id)->update(['branding'=>json_encode($branding),'updated_at'=>now()]);
        return response()->json(['banner_url'=>$url,'branding'=>$branding],201);
    }

    public function routers(Request $request)
    {
        $tenant=$this->tenant($request);
        return $this->routerQuery($request,$tenant)->select(['id','sales_point_id','name','vendor','host','api_port','enabled','health','heartbeat_at','portal_redirect','created_at','router_type','access_mode','firmware_version','shaping_profile','failover_router_id'])->orderBy('name')->orderBy('id')->paginate(20)->appends($request->query());
    }
    public function exportRouters(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->routerQuery($request,$tenant)->select(['name','vendor','host','api_port','sales_point_id','enabled','health','heartbeat_at','created_at'])->orderBy('name')->orderBy('id');
        return response()->streamDownload(static function() use($query){$out=fopen('php://output','w');fputcsv($out,['name','vendor','host','api_port','sales_point_id','enabled','health','heartbeat_at','created_at']);foreach($query->cursor() as $item)fputcsv($out,CsvSanitizer::row([$item->name,$item->vendor,$item->host,$item->api_port,$item->sales_point_id,$item->enabled,$item->health,$item->heartbeat_at,$item->created_at]));fclose($out);},'routers.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function createRouter(Request $request, TenantLimitService $limits)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant); $limits->assertCan($tenant,'routers');
        $d=$request->validate(['name'=>'required|string|max:120','sales_point_id'=>'nullable|integer','vendor'=>'nullable|in:mikrotik,unifi,openwrt,tp_link,huawei,cisco,other','host'=>'required|string|max:253','api_port'=>'sometimes|integer|min:1|max:65535','credentials'=>'nullable|array']);
        if(!filter_var($d['host'],FILTER_VALIDATE_IP) && !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i',$d['host'])) return response()->json(['message'=>'Router host must be a valid IP address or hostname'],422);
        if(!empty($d['sales_point_id'])) abort_unless(DB::table('sales_points')->where('id',$d['sales_point_id'])->where('reseller_id',$tenant)->exists(),404);
        $token=Str::random(64);
        $id=DB::transaction(function() use($request,$tenant,$d,$token) {
            $id=DB::table('isp_routers')->insertGetId(['reseller_id'=>$tenant,'sales_point_id'=>$d['sales_point_id'] ?? null,'name'=>$d['name'],'vendor'=>$d['vendor'] ?? null,'host'=>$d['host'],'api_port'=>$d['api_port'] ?? 8728,'credentials_encrypted'=>isset($d['credentials'])?Crypt::encryptString(json_encode($d['credentials'],JSON_THROW_ON_ERROR)):null,'heartbeat_secret_encrypted'=>Crypt::encryptString($token),'enabled'=>false,'health'=>'unknown','created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'router.registered','subject_type'=>'isp_router','subject_id'=>(string)$id,'metadata'=>json_encode(['vendor'=>$d['vendor'] ?? null]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return $id;
        });
        return response()->json(['router'=>DB::table('isp_routers')->where('id',$id)->select(['id','name','host','api_port','enabled','health'])->first(),'heartbeat_token'=>$token,'heartbeat_script'=>\App\Support\RouterHeartbeatAgent::script($id,$token,\App\Services\Platform\FeatureService::siteUrl()),'heartbeat_import'=>\App\Support\RouterHeartbeatAgent::importFile($id,$token,\App\Services\Platform\FeatureService::siteUrl()),'warning'=>'Save this heartbeat token now; it is shown only once. Router remains disabled until explicitly enabled.'],201);
    }
    /** Bulk transfer (5.24): repoints the primary router of many sessions at once and re-provisioned them on the target. */
    public function transferSessions(Request $request, \App\Services\Routeros\RouterProvisioner $provisioner)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $d=$request->validate(['to_router_id'=>'required|integer|min:1','from_router_id'=>'nullable|integer|min:1','client_ids'=>'nullable|array|max:500','client_ids.*'=>'integer|min:1','all'=>'nullable|boolean','include_ended'=>'nullable|boolean']);
        $target=DB::table('isp_routers')->where('id',$d['to_router_id'])->where('reseller_id',$tenant)->first(['id','name']); abort_unless($target,404,'Target router not found.');
        if(!empty($d['from_router_id'])) { abort_unless(DB::table('isp_routers')->where('id',$d['from_router_id'])->where('reseller_id',$tenant)->exists(),404,'Source router not found.'); abort_if((int)$d['from_router_id']===(int)$d['to_router_id'],422,'Choose a different target router.'); }
        abort_unless(!empty($d['client_ids']) || !empty($d['all']),422,'Choose client IDs or set all to true.');
        $q=DB::table('client_sessions')->where('reseller_id',$tenant);
        if(!empty($d['from_router_id'])) $q->where('isp_router_id',$d['from_router_id']);
        if(!empty($d['client_ids'])) {
            $clientIds=array_values(array_unique(array_map('intval',$d['client_ids'])));
            abort_unless(DB::table('isp_clients')->where('reseller_id',$tenant)->whereIn('id',$clientIds)->count()===count($clientIds),404,'Some clients do not belong to this reseller.');
            $q->whereIn('isp_client_id',$clientIds);
        }
        if(empty($d['include_ended'])) $q->whereIn('status',['active','pending']);
        $ids=$q->orderBy('id')->limit(5000)->pluck('id')->map(static fn($id)=>(int)$id)->all();
        abort_if($ids===[],422,'No sessions match the selection.');
        $router=\App\Models\IspRouter::query()->findOrFail($target->id); $now=now(); $outcomes=[]; $moved=0;
        foreach(array_chunk($ids,200) as $chunk) {
            DB::table('client_sessions')->whereIn('id',$chunk)->where('reseller_id',$tenant)->update(['isp_router_id'=>$target->id,'updated_at'=>$now]);
            foreach(\App\Models\ClientSession::query()->whereIn('id',$chunk)->orderBy('id')->cursor() as $session) {
                $outcome=$provisioner->syncSessionOnRouter($session,$router); $outcomes[$outcome]=($outcomes[$outcome] ?? 0)+1;
                if(in_array($outcome,['provisioned','updated'],true)) { $moved++; }
            }
        }
        DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'router.bulk_transfer','subject_type'=>'isp_router','subject_id'=>(string)$target->id,'metadata'=>json_encode(['from_router_id'=>$d['from_router_id'] ?? null,'sessions'=>count($ids),'outcomes'=>$outcomes]),'ip_address'=>$request->ip(),'created_at'=>$now]);
        return response()->json(['transferred'=>count($ids),'provisioned_on_target'=>$moved,'outcomes'=>$outcomes,'to_router'=>['id'=>(int)$target->id,'name'=>$target->name],'note'=>'Every valid account already exists on all enabled routers of the reseller; the primary router decides where immediate provisioning and per-router reports point.']);
    }

    public function setEnabled(Request $request, int $id)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $d=$request->validate(['enabled'=>'required|boolean']);
        DB::transaction(function() use($request,$tenant,$id,$d) {
            $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($router,404);
            DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->update(['enabled'=>$d['enabled'],'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'router.enabled_changed','subject_type'=>'isp_router','subject_id'=>(string)$id,'metadata'=>json_encode(['enabled'=>(bool)$d['enabled']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['id'=>$id,'enabled'=>(bool)$d['enabled']]);
    }
    /** Configuration snapshots of one router (8.07). */
    public function snapshots(Request $request, int $id)
    {
        $tenant=$this->tenant($request);
        $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->first(['id','name']); abort_unless($router,404);
        $rows=DB::table('router_config_snapshots')->where('isp_router_id',$id)->where('reseller_id',$tenant)->orderByDesc('id')->limit(50)->get();
        $service=app(\App\Services\Routeros\RouterSnapshotService::class);
        return response()->json(['router'=>['id'=>(int)$router->id,'name'=>$router->name],'snapshots'=>$rows->map(static fn($r) => $service->present($r))->values()->all()]);
    }

    public function captureSnapshot(Request $request, int $id)
    {
        $tenant=$this->tenant($request);
        $d=$request->validate(['force'=>'sometimes|boolean']);
        $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->first(); abort_unless($router,404);
        abort_if(empty($router->credentials_encrypted),422,'Router API credentials are not configured.');
        try { $result=app(\App\Services\Routeros\RouterSnapshotService::class)->capture($router,'manual',$request->user()->id,(bool)($d['force'] ?? false)); }
        catch (\App\Services\Routeros\RouterUnreachableException $e) { return response()->json(['message'=>'Router unreachable: '.$e->getMessage()],502); }
        catch (\RuntimeException $e) { return response()->json(['message'=>$e->getMessage()],422); }
        if ($result['created']) { DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'router.snapshot_captured','subject_type'=>'isp_router','subject_id'=>(string)$id,'metadata'=>json_encode(['snapshot_id'=>$result['snapshot']['id'],'changed'=>true,'lines'=>$result['snapshot']['lines']]),'ip_address'=>$request->ip(),'created_at'=>now()]); }
        return response()->json($result, $result['created'] ? 201 : 200);
    }

    public function snapshotDiff(Request $request, int $id)
    {
        $tenant=$this->tenant($request);
        $d=$request->validate(['from'=>'required|integer','to'=>'required|integer']);
        $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->first(['id']); abort_unless($router,404);
        $from=DB::table('router_config_snapshots')->where('id',$d['from'])->where('isp_router_id',$id)->where('reseller_id',$tenant)->first(); abort_unless($from,404);
        $to=DB::table('router_config_snapshots')->where('id',$d['to'])->where('isp_router_id',$id)->where('reseller_id',$tenant)->first(); abort_unless($to,404);
        return response()->json(app(\App\Services\Routeros\RouterSnapshotService::class)->diff($from,$to));
    }

    /** Snapshot download as a `.rsc` script (secrets already masked by hide-sensitive). */
    public function downloadSnapshot(Request $request, int $id, int $snapshot)
    {
        $tenant=$this->tenant($request);
        $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->first(['name']); abort_unless($router,404);
        $row=DB::table('router_config_snapshots')->where('id',$snapshot)->where('isp_router_id',$id)->where('reseller_id',$tenant)->first(); abort_unless($row,404);
        $slug=preg_replace('/[^a-z0-9]+/','-',strtolower($router->name));
        return response((string)$row->content,200,['Content-Type'=>'text/plain; charset=utf-8','Content-Disposition'=>'attachment; filename="'.$slug.'-snapshot-'.$row->id.'.rsc"','X-Content-Type-Options'=>'nosniff']);
    }

    public function deleteSnapshot(Request $request, int $id, int $snapshot)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $deleted=DB::table('router_config_snapshots')->where('id',$snapshot)->where('isp_router_id',$id)->where('reseller_id',$tenant)->delete();
        abort_unless($deleted===1,404);
        return response()->json(['deleted'=>true,'id'=>$snapshot]);
    }

    public function rotateRouterCredentials(Request $request,int $id)
    {
$tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $d=$request->validate(['credentials'=>'sometimes|array|max:12','credentials.*'=>'nullable|string|max:500','rotate_heartbeat_token'=>'sometimes|boolean']);
        abort_if(!isset($d['credentials']) && empty($d['rotate_heartbeat_token']),422,'Supply replacement credentials or request a heartbeat-token rotation.');
        $token=!empty($d['rotate_heartbeat_token'])?Str::random(64):null;
        DB::transaction(function() use($request,$tenant,$id,$d,$token) {
            $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->lockForUpdate()->first(); abort_unless($router,404);
            $changes=['updated_at'=>now()];
            if(array_key_exists('credentials',$d)) $changes['credentials_encrypted']=Crypt::encryptString(json_encode($d['credentials'],JSON_THROW_ON_ERROR));
            if($token!==null) $changes['heartbeat_secret_encrypted']=Crypt::encryptString($token);
            DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->update($changes);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'router.credentials_rotated','subject_type'=>'isp_router','subject_id'=>(string)$id,'metadata'=>json_encode(['credentials_replaced'=>array_key_exists('credentials',$d),'heartbeat_token_rotated'=>$token!==null]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['rotated'=>true,'heartbeat_token'=>$token,'heartbeat_script'=>$token!==null?\App\Support\RouterHeartbeatAgent::script($id,$token,\App\Services\Platform\FeatureService::siteUrl()):null,'heartbeat_import'=>$token!==null?\App\Support\RouterHeartbeatAgent::importFile($id,$token,\App\Services\Platform\FeatureService::siteUrl()):null,'warning'=>$token!==null?'The new heartbeat token is shown only once. Update the router agent before its next heartbeat.':null]);
    }

    /** One-click install: the server pushes the heartbeat agent (script + every-minute scheduler entry) to the router over its API. */
    public function installHeartbeatAgent(Request $request,int $id,\App\Services\Routeros\HeartbeatInstaller $installer)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant);
        $router=DB::table('isp_routers')->where('id',$id)->where('reseller_id',$tenant)->first();
        abort_unless($router,404);
        abort_unless($router->heartbeat_secret_encrypted,422,'This router has no heartbeat token yet. Rotate the heartbeat token first.');
        $secret=Crypt::decryptString((string)$router->heartbeat_secret_encrypted);
        try { $result=$installer->install($router,$secret,\App\Services\Platform\FeatureService::siteUrl()); }
        catch(\App\Services\Routeros\RouterUnreachableException $e) { return response()->json(['installed'=>false,'message'=>'The router could not be reached from the server: '.$e->getMessage()],502); }
        catch(\RuntimeException $e) { return response()->json(['installed'=>false,'message'=>$e->getMessage()],422); }
        DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'router.heartbeat_agent_installed','subject_type'=>'isp_router','subject_id'=>(string)$id,'metadata'=>json_encode(['steps'=>$result['steps']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json($result);
    }

    public function heartbeat(Request $request, int $id)
    {
        $ts=(int)$request->header('X-Router-Timestamp',0); $signature=(string)$request->header('X-Router-Signature',''); $body=$request->getContent();
        // RouterOS cannot compute an HMAC (scripting has no SHA-256), so the shipped agent authenticates with the
        // router's own secret as a bearer token over HTTPS and proves freshness with a random nonce, which is stored
        // to block a replay. The signed JSON mode stays for agents that can sign.
        $bearer=(string)$request->bearerToken(); $nonce=(string)$request->header('X-Router-Nonce','');
        $tokenMode=$signature==='' && $bearer!=='';
        if($tokenMode ? ($nonce==='' || strlen($nonce)>64 || !preg_match('/^[A-Za-z0-9._-]+$/',$nonce)) : (abs(time()-$ts)>300 || $signature==='')) return response()->json(['error'=>'invalid heartbeat'],401);
        $d=$request->validate(['health'=>'sometimes|in:online,degraded,offline','cpu_percent'=>'nullable|numeric|min:0|max:100','memory_percent'=>'nullable|numeric|min:0|max:100','uptime_seconds'=>'nullable|integer|min:0']);
        try {
            $enabled=DB::transaction(function() use($id,$ts,$signature,$body,$d,$tokenMode,$bearer,$nonce) {
                $router=DB::table('isp_routers')->where('id',$id)->lockForUpdate()->first(); abort_unless($router,404);
                if(!$router->heartbeat_secret_encrypted) abort(401,'invalid heartbeat');
                $secret=Crypt::decryptString($router->heartbeat_secret_encrypted);
                if($tokenMode) {
                    abort_unless(hash_equals($secret,$bearer),401,'invalid heartbeat');
                    $requestHash=hash('sha256',$nonce."\0".$body);
                } else {
                    abort_unless(abs(time()-$ts)<=300,401,'invalid heartbeat');
                    $expected=hash_hmac('sha256',$ts.'.'.$body,$secret); abort_unless(hash_equals($expected,$signature),401,'invalid heartbeat');
                    $requestHash=hash('sha256',$ts."\0".$body);
                }
                DB::table('router_heartbeat_nonces')->insert(['isp_router_id'=>$id,'request_hash'=>$requestHash,'request_timestamp'=>$tokenMode?time():$ts,'created_at'=>now()]);
                DB::table('isp_routers')->where('id',$id)->where('reseller_id',$router->reseller_id)->update(['health'=>$d['health'] ?? 'online','telemetry'=>json_encode(array_intersect_key($d,array_flip(['cpu_percent','memory_percent','uptime_seconds']))),'heartbeat_at'=>now(),'updated_at'=>now()]);
                return (bool)$router->enabled;
            });
        } catch(\Illuminate\Database\QueryException $e) {
            if(str_contains(strtolower($e->getMessage()),'unique') || str_contains(strtolower($e->getMessage()),'duplicate')) return response()->json(['error'=>'duplicate heartbeat'],409);
            throw $e;
        }
        return response()->json(['accepted'=>true,'router_enabled'=>$enabled]);
    }
}
