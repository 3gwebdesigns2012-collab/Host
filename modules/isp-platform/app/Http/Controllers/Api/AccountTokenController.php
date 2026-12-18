<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\BreachedPasswordChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;

final class AccountTokenController extends Controller
{
    private function guard(Request $request): int
    {
        $user=$request->user(); abort_unless($user,401);
        abort_if($user->role==='main_admin' && !\App\Services\Platform\PlatformSettings::admin2faSatisfied($user->two_factor_enabled),403,'Enroll in two-factor authentication before managing sessions.');
        return (int)$user->id;
    }
    public function index(Request $request)
    {
        $userId=$this->guard($request); $current=$request->user()->currentAccessToken(); $expiration=(int)config('sanctum.expiration',10080);
        return DB::table('personal_access_tokens')->where('tokenable_type',User::class)->where('tokenable_id',$userId)->select(['id','name','created_at','last_used_at','expires_at'])->orderByDesc('id')->limit(50)->get()->map(function($token) use($current,$expiration){
            $effectiveExpiry=$token->expires_at;
            if(!$effectiveExpiry && $expiration>0 && $token->created_at) $effectiveExpiry=Carbon::parse($token->created_at)->addMinutes($expiration)->toIso8601String();
            return ['id'=>(int)$token->id,'name'=>$token->name,'created_at'=>$token->created_at,'last_used_at'=>$token->last_used_at,'expires_at'=>$effectiveExpiry,'current'=>(int)$token->id===(int)($current?->getKey() ?? 0)];
        });
    }
    public function changePassword(Request $request,BreachedPasswordChecker $passwords)
    {
        $userId=$this->guard($request); $data=$request->validate(['current_password'=>'required|string|max:200','password'=>'required|string|min:12|max:200|confirmed']);
        $breached=$passwords->isBreached($data['password']); if($breached===null) return response()->json(['message'=>'Password safety check is temporarily unavailable; try again shortly.'],503); abort_if($breached,422,'Choose a password that has not appeared in known data breaches.');
        $current=$request->user()->currentAccessToken(); $currentId=(int)($current?->getKey() ?? 0);
        abort_if($currentId<1,401,'Sign in again to change your password.');
        DB::transaction(function() use($request,$userId,$data,$currentId) {
            $user=DB::table('users')->where('id',$userId)->lockForUpdate()->first(['password']); abort_unless($user && \App\Services\Auth\PasswordVerifier::check($data['current_password'],(string)$user->password),422,'The current password is incorrect.');
            DB::table('users')->where('id',$userId)->update(['password'=>Hash::make($data['password']),'updated_at'=>now()]);
            DB::table('personal_access_tokens')->where('tokenable_type',User::class)->where('tokenable_id',$userId)->where('id','<>',$currentId)->delete();
            DB::table('audit_events')->insert(['actor_id'=>$userId,'event'=>'account.password_changed','subject_type'=>'personal_access_token','subject_id'=>(string)$currentId,'metadata'=>json_encode(['other_sessions_revoked'=>true]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['changed'=>true,'other_sessions_revoked'=>true,'message'=>'Password updated. This session remains active; other sessions were signed out.']);
    }

    public function revoke(Request $request,int $id)
    {
        $userId=$this->guard($request); $current=$request->user()->currentAccessToken();
        abort_if($current && (int)$current->getKey()===$id,422,'Use sign out to end the current session.');
        $deleted=DB::transaction(function() use($id,$userId,$request){
            $token=DB::table('personal_access_tokens')->where('id',$id)->where('tokenable_type',User::class)->where('tokenable_id',$userId)->lockForUpdate()->first(); abort_unless($token,404);
            DB::table('personal_access_tokens')->where('id',$id)->where('tokenable_type',User::class)->where('tokenable_id',$userId)->delete();
            DB::table('audit_events')->insert(['actor_id'=>$userId,'event'=>'account.session_revoked','subject_type'=>'personal_access_token','subject_id'=>(string)$id,'metadata'=>json_encode(['token_name'=>$token->name]),'ip_address'=>$request->ip(),'created_at'=>now()]); return true;
        });
        return response()->json(['revoked'=>$deleted]);
    }
}
