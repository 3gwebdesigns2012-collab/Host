<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Access\AccessGate;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RadiusController extends Controller
{
    private function bridge(Request $r): void { $key=(string)config('services.access_control_token'); abort_if($key==='' || !hash_equals($key,(string)$r->bearerToken()),401); }
    public function accounting(Request $request, AccessGate $gate)
    {
        $this->bridge($request);
        $d=$request->validate(['session_token'=>'required|string|max:512','input_octets'=>'sometimes|integer|min:0','output_octets'=>'sometimes|integer|min:0','status'=>'required|in:start,interim,stop','nas_identifier'=>'nullable|string|max:120']);
        $hash=hash('sha256',$d['session_token']);
        $result=DB::transaction(function() use($hash,$d,$gate) {
            $session=DB::table('client_sessions')->where('session_token_hash',$hash)->lockForUpdate()->first(); abort_unless($session,404);
            $authorized=$gate->allowed($d['session_token']);
            if($d['status']==='start' && !$authorized) return ['accept'=>false,'authorized'=>false,'disconnect_required'=>true];
            $totalIn=(int)($d['input_octets'] ?? $session->bytes_in); $totalOut=(int)($d['output_octets'] ?? $session->bytes_out);
            $changes=['bytes_in'=>max((int)$session->bytes_in,$totalIn),'bytes_out'=>max((int)$session->bytes_out,$totalOut),'last_accounting_at'=>now(),'updated_at'=>now()];
            if($d['status']==='stop') { $changes['status']='expired'; $changes['paid_until']=now(); $changes['ended_reason']='accounting_stop'; }
            elseif(!$authorized) { $changes['status']='revoked'; $changes['paid_until']=now(); $changes['ended_reason']='payment_or_license_invalid'; }
            DB::table('client_sessions')->where('id',$session->id)->where('reseller_id',$session->reseller_id)->update($changes);
            return ['accept'=>true,'authorized'=>$authorized && $d['status']!=='stop','disconnect_required'=>$d['status']==='stop' || !$authorized,'session_id'=>(int)$session->id];
        });
        if(!$result['accept']) return response()->json(['accept'=>false,'reason'=>'payment_or_license_invalid'],403);
        if($result['authorized']) { try { app(\App\Services\Routeros\RouterProvisioner::class)->applyFairUsage($result['session_id']); } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('session.fair_usage_check_failed',['session_id'=>$result['session_id'],'error'=>$e->getMessage()]); } }
        return response()->json(['accepted'=>true,'authorized'=>$result['authorized'],'disconnect_required'=>$result['disconnect_required']]);
    }
    /** FreeRADIUS rlm_rest authorize hook (8.06): Access-Request attributes in, control/reply attribute lists out. */
    public function authorize(Request $request, \App\Services\Access\RadiusBridge $bridge)
    {
        $this->bridge($request);
        $result=$bridge->authorize($request->validate(['User-Name'=>'sometimes|string|max:120','username'=>'sometimes|string|max:120','User-Password'=>'sometimes|string|max:120','password'=>'sometimes|string|max:120','Calling-Station-Id'=>'sometimes|string|max:32','calling_station_id'=>'sometimes|string|max:32','NAS-IP-Address'=>'sometimes|string|max:45']));
        unset($result['session_id']);
        return response()->json($result);
    }

    /** FreeRADIUS rlm_rest post-auth hook: records which router handed out the session address. */
    public function postAuth(Request $request, \App\Services\Access\RadiusBridge $bridge)
    {
        $this->bridge($request);
        $d=$request->validate(['User-Name'=>'sometimes|string|max:120','username'=>'sometimes|string|max:120','Called-Station-Id'=>'sometimes|string|max:64','NAS-IP-Address'=>'sometimes|string|max:45','Framed-IP-Address'=>'sometimes|string|max:45']);
        return response()->json($bridge->postAuth($d));
    }

    /** FreeRADIUS rlm_rest accounting hook using standard Accounting-Request attribute names. */
    public function accountingRest(Request $request, \App\Services\Access\RadiusBridge $bridge)
    {
        $this->bridge($request);
        $d=$request->validate(['User-Name'=>'required|string|max:120','Acct-Status-Type'=>'required|string|max:20','Acct-Input-Octets'=>'sometimes|integer|min:0','Acct-Output-Octets'=>'sometimes|integer|min:0','Framed-IP-Address'=>'sometimes|string|max:45']);
        $result=$bridge->accounting($d);
        abort_if(($result['accept'] ?? true)===false,403,'payment_or_license_invalid');
        if($result['authorized'] ?? false) { try { app(\App\Services\Routeros\RouterProvisioner::class)->applyFairUsage((int)$result['session_id']); } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('session.fair_usage_check_failed',['session_id'=>$result['session_id'] ?? null,'error'=>$e->getMessage()]); } }
        $out=['accepted'=>true,'authorized'=>$result['authorized'] ?? true,'disconnect_required'=>$result['disconnect_required'] ?? false];
        if(isset($result['ignored'])) { $out['ignored']=$result['ignored']; }
        return response()->json($out);
    }

    public function live(Request $request)
    {
        $user=$request->user(); abort_unless($user,401);
        $q=DB::table('client_sessions as s')->join('isp_clients as c',function($join){$join->on('c.id','=','s.isp_client_id')->on('c.reseller_id','=','s.reseller_id');})->join('resellers as r','r.id','=','s.reseller_id')->leftJoin('isp_routers as ro',function($join){$join->on('ro.id','=','s.isp_router_id')->on('ro.reseller_id','=','s.reseller_id');});
        if($user->role==='main_admin') abort_unless(\App\Services\Platform\PlatformSettings::admin2faSatisfied($user->two_factor_enabled),403);
        else { $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']); $q->where('s.reseller_id',$tenant); }
        return $q->select(['s.id','s.status','s.ended_reason','s.paid_until','s.throttled_at','s.bytes_in','s.bytes_out','s.mac_address','s.ip_address','s.last_accounting_at','c.name as client_name','c.phone','r.name as reseller_name','ro.name as router_name'])->orderByDesc('s.updated_at')->paginate(50);
    }
    public function forceDisconnect(Request $request, int $id)
    {
        $user=$request->user(); abort_unless($user,401);
        $q=DB::table('client_sessions');
        if($user->role==='main_admin') abort_unless(\App\Services\Platform\PlatformSettings::admin2faSatisfied($user->two_factor_enabled),403);
        else {
            $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
            $membershipRole=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role');
            abort_unless(ResellerRolePolicy::canOperate((string)$user->role,$membershipRole),403,'Your reseller membership does not permit session disconnects.');
            $q->where('reseller_id',$tenant);
        }
        DB::transaction(function() use($q,$id,$request,$user) {
            $session=$q->where('id',$id)->lockForUpdate()->first(); abort_unless($session,404);
            DB::table('client_sessions')->where('id',$id)->where('reseller_id',$session->reseller_id)->update(['status'=>'revoked','paid_until'=>now(),'ended_reason'=>'admin_disconnect','updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$session->reseller_id,'actor_id'=>$user->id,'event'=>'session.force_disconnect','subject_type'=>'client_session','subject_id'=>(string)$id,'metadata'=>json_encode(['external_router_coa'=>'not_configured']),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['disconnected'=>true,'router_disconnect_sent'=>false]);
    }
}
