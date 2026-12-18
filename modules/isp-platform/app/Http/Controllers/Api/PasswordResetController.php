<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\User;
use App\Services\Platform\BrandedEmail;
use App\Services\Auth\BreachedPasswordChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

final class PasswordResetController extends Controller
{
    public function requestLink(Request $request)
    {
        $d=$request->validate(['email'=>'required|email|max:190']); $email=strtolower($d['email']);
        $user=DB::table('users')->where('email',$email)->whereNotNull('verified_at')->first(['id','email']);
        if($user) {
            $existing=DB::table('password_reset_tokens')->where('email',$email)->first();
            if(!$existing || strtotime((string)$existing->created_at)<=time()-60) {
                $token=bin2hex(random_bytes(32));
                DB::table('password_reset_tokens')->updateOrInsert(['email'=>$email],['token'=>hash('sha256',$token),'created_at'=>now()]);
                $url=rtrim(BrandedEmail::websiteUrl(), '/').'/reset-password?'.http_build_query(['email'=>$email,'token'=>$token]);
                try {
                    Mail::to($email)->send(new PasswordResetMail($url));
                } catch(\Throwable $e) {
                    // A failed SMTP attempt must not leave an unusable token blocking the next request for an hour.
                    DB::table('password_reset_tokens')->where('email',$email)->where('token',hash('sha256',$token))->delete();
                    report($e);
                }
            }
        }
        return response()->json(['message'=>'If a verified account exists for that email, password reset instructions will be sent.'],202);
    }

    public function reset(Request $request,BreachedPasswordChecker $passwords)
    {
        $d=$request->validate(['email'=>'required|email|max:190','token'=>'required|string|size:64','password'=>'required|string|min:12|max:200|confirmed']);
        $breached=$passwords->isBreached($d['password']); if($breached===null) return response()->json(['message'=>'Password safety check is temporarily unavailable; try again shortly.'],503); abort_if($breached,422,'Choose a password that has not appeared in known data breaches.');
        $email=strtolower($d['email']);
        $reset=DB::table('password_reset_tokens')->where('email',$email)->first();
        abort_unless($reset && strtotime((string)$reset->created_at)>time()-3600 && hash_equals($reset->token,hash('sha256',$d['token'])),422,'The reset link is invalid or expired.');
        DB::transaction(function() use($email,$d) {
            $row=DB::table('password_reset_tokens')->where('email',$email)->lockForUpdate()->first();
            abort_unless($row && strtotime((string)$row->created_at)>time()-3600 && hash_equals($row->token,hash('sha256',$d['token'])),422,'The reset link is invalid or expired.');
            $user=DB::table('users')->where('email',$email)->whereNotNull('verified_at')->lockForUpdate()->first(['id']); abort_unless($user,422,'The reset link is invalid or expired.');
            DB::table('users')->where('id',$user->id)->update(['password'=>Hash::make($d['password']),'updated_at'=>now()]);
            DB::table('personal_access_tokens')->where('tokenable_type',User::class)->where('tokenable_id',$user->id)->delete();
            DB::table('mfa_challenges')->where('user_id',$user->id)->delete();
            DB::table('password_reset_tokens')->where('email',$email)->delete();
            DB::table('audit_events')->insert(['actor_id'=>$user->id,'event'=>'account.password_reset','metadata'=>json_encode(['tokens_revoked'=>true]),'ip_address'=>request()->ip(),'created_at'=>now()]);
        });
        return response()->json(['reset'=>true,'message'=>'Password updated. Sign in again with your new password.']);
    }
}
