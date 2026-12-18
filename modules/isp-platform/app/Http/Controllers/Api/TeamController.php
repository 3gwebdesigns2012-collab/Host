<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TeamController extends Controller
{
    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
    }

    private function manager(Request $request): int
    {
        $tenant=$this->tenant($request); $user=$request->user();
        $membershipRole=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role');
        abort_unless(ResellerRolePolicy::canManage((string)$user->role,$membershipRole),403,'Only reseller managers can manage team access.');
        return $tenant;
    }

    public function index(Request $request)
    {
        $tenant=$this->manager($request);
        return DB::table('reseller_members as m')->join('users as u','u.id','=','m.user_id')->where('m.reseller_id',$tenant)
            ->select(['m.user_id','u.name','u.email','m.role','m.created_at'])->orderByRaw("CASE m.role WHEN 'owner' THEN 0 WHEN 'admin' THEN 1 WHEN 'manager' THEN 2 ELSE 3 END")->orderBy('u.name')->paginate(50);
    }

    public function add(Request $request)
    {
        $tenant=$this->manager($request); $d=$request->validate(['email'=>'required|email|max:190','role'=>'required|in:admin,manager,agent,viewer']);
        $user=DB::table('users')->where('email',strtolower($d['email']))->whereNotNull('verified_at')->first(['id','role']);
        abort_unless($user && in_array($user->role,['reseller','reseller_admin','agent'],true),404,'No verified reseller team account was found for that email.');
        abort_if(DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->exists(),409,'This user is already a member.');
        try {
            DB::transaction(function() use($request,$tenant,$user,$d) {
                DB::table('reseller_members')->insert(['reseller_id'=>$tenant,'user_id'=>$user->id,'role'=>$d['role'],'permissions'=>json_encode([]),'created_at'=>now(),'updated_at'=>now()]);
                DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'team.member_added','subject_type'=>'user','subject_id'=>(string)$user->id,'metadata'=>json_encode(['role'=>$d['role']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            });
        } catch(\Illuminate\Database\QueryException $e) {
            if(DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->exists()) abort(409,'This user is already a member.');
            throw $e;
        }
        return response()->json(['user_id'=>$user->id,'role'=>$d['role']],201);
    }

    public function updateRole(Request $request, int $userId)
    {
        $tenant=$this->manager($request); $d=$request->validate(['role'=>'required|in:admin,manager,agent,viewer']);
        DB::transaction(function() use($request,$tenant,$userId,$d) {
            $member=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->lockForUpdate()->first(); abort_unless($member,404);
            abort_if($member->role==='owner',422,'The owner role cannot be changed through this endpoint.');
            DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->update(['role'=>$d['role'],'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'team.member_role_changed','subject_type'=>'user','subject_id'=>(string)$userId,'metadata'=>json_encode(['role'=>$d['role']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['user_id'=>$userId,'role'=>$d['role']]);
    }

    public function transferOwnership(Request $request, int $userId)
    {
        $tenant=$this->manager($request); $actorId=(int)$request->user()->id;
        abort_if($actorId===$userId,422,'You already own this reseller.');
        DB::transaction(function() use($request,$tenant,$userId,$actorId) {
            $members=DB::table('reseller_members')->where('reseller_id',$tenant)->whereIn('user_id',[$actorId,$userId])->orderBy('user_id')->lockForUpdate()->get();
            $actor=$members->firstWhere('user_id',$actorId); $target=$members->firstWhere('user_id',$userId);
            abort_unless($actor && $actor->role==='owner',403,'Only the current owner can transfer ownership.');
            abort_unless($target,404,'Team member not found.');
            abort_if($target->role==='owner',422,'This user is already an owner.');
            DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$actorId)->update(['role'=>'manager','updated_at'=>now()]);
            DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->update(['role'=>'owner','permissions'=>json_encode(['*']),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$actorId,'event'=>'team.ownership_transferred','subject_type'=>'user','subject_id'=>(string)$userId,'metadata'=>json_encode(['previous_owner_id'=>$actorId]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['previous_owner_id'=>$actorId,'owner_id'=>$userId]);
    }

    public function leave(Request $request)
    {
        $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']); $userId=(int)$request->user()->id;
        DB::transaction(function() use($request,$tenant,$userId) {
            $member=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->lockForUpdate()->first(); abort_unless($member,404);
            abort_if($member->role==='owner',422,'Transfer ownership before leaving this reseller.');
            DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->delete();
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$userId,'event'=>'team.member_left','subject_type'=>'user','subject_id'=>(string)$userId,'metadata'=>json_encode(['previous_role'=>$member->role]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['left'=>true]);
    }

    public function remove(Request $request, int $userId)
    {
        $tenant=$this->manager($request); abort_if((int)$request->user()->id===$userId,422,'Use account settings to leave this reseller.');
        DB::transaction(function() use($request,$tenant,$userId) {
            $member=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->lockForUpdate()->first(); abort_unless($member,404);
            abort_if($member->role==='owner',422,'Transfer ownership before removing the owner.');
            DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$userId)->delete();
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'team.member_removed','subject_type'=>'user','subject_id'=>(string)$userId,'metadata'=>json_encode(['previous_role'=>$member->role]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['user_id'=>$userId,'removed'=>true]);
    }
}
