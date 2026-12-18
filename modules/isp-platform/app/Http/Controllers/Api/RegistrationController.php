<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordVerifier;
use App\Services\Auth\UnifiedOtpService;
use App\Services\Platform\PlatformSettings;
use App\Services\Auth\BreachedPasswordChecker;
use App\Services\Auth\LoginSessionService;
use App\Support\SecurityQuestions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class RegistrationController extends Controller
{
    public function register(Request $request, UnifiedOtpService $otp,BreachedPasswordChecker $passwords)
    {
        $data=$request->validate(['name'=>'required|string|max:120','email'=>'required|email|max:190|unique:users,email','phone'=>'required|string|min:7|max:32|unique:users,phone','password'=>'required|string|min:12|max:200|confirmed','security_question'=>'required|string|in:'.implode(',',array_keys(SecurityQuestions::options())),'security_answer'=>'required|string|min:2|max:120','plan'=>'nullable|string|max:80']);
        // A package chosen in the public store travels with the sign-up: after registration (and OTP, when on) the reseller lands on the billing page to pay for it.
        $chosen=DB::table('platform_plans')->where(static fn($q)=>$q->where('slug',(string)($data['plan'] ?? ''))->orWhere('code',(string)($data['plan'] ?? '')))->where('enabled',true)->value('slug');
        $after='/dashboard'; if($chosen){$after='/reseller/billing?plan='.rawurlencode((string)$chosen);}
        $breached=$passwords->isBreached($data['password']); if($breached===null) return response()->json(['message'=>'Password safety check is temporarily unavailable; try again shortly.'],503); abort_if($breached,422,'Choose a password that has not appeared in known data breaches.');
        // Verification is on by default. OTP tries active platform SMS providers in randomized order, then falls
        // back to the registered e-mail if no provider accepts the SMS handoff.
        $verificationRequired=PlatformSettings::verificationRequired();
        $trialDays=PlatformSettings::trialDays();
        $userId=DB::transaction(function() use($data,$verificationRequired,$trialDays) {
            $now=now();
            $id=DB::table('users')->insertGetId(['name'=>$data['name'],'email'=>strtolower($data['email']),'phone'=>$data['phone'],'role'=>'reseller','password'=>Hash::make($data['password']),'verified_at'=>$verificationRequired?null:$now,'email_verified_at'=>$verificationRequired?null:$now,'security_question_key'=>$data['security_question'],'created_at'=>$now,'updated_at'=>$now]);
            DB::table('users')->where('id',$id)->update(['security_answer_hash'=>SecurityQuestions::answerHash((int)$id,$data['security_answer'])]);
            $slug=Str::slug($data['name']).'-'.Str::lower(Str::random(6));
            $resellerId=DB::table('resellers')->insertGetId(['name'=>$data['name'],'slug'=>$slug,'status'=>'trial','subscription_ends_at'=>$trialDays>0?$now->copy()->addDays($trialDays):null,'created_at'=>$now,'updated_at'=>$now]);
            DB::table('reseller_members')->insert(['reseller_id'=>$resellerId,'user_id'=>$id,'role'=>'owner','permissions'=>json_encode(['*']),'created_at'=>$now,'updated_at'=>$now]);
            return $id;
        });
        if (!$verificationRequired) {
            $model=\App\Models\User::findOrFail($userId);
            return response()->json(['user_id'=>$userId,'verification_required'=>false,'token'=>$model->createToken('web-login')->plainTextToken,'token_type'=>'Bearer','redirect'=>$after,'plan'=>$chosen ?: null,'message'=>$chosen?'Account created. Your trial is active — pay for your package below.':'Account created. Your trial is active.'],201);
        }
        try { $otp->send($userId); } catch (\Throwable $e) {
            report($e);
            return response()->json(['user_id'=>$userId,'verification_required'=>true,'message'=>'Account created, but the verification code could not be delivered. Check your saved email or phone details, then use Resend code to try again.'],503);
        }
        return response()->json(['user_id'=>$userId,'verification_required'=>true,'redirect'=>$after,'plan'=>$chosen ?: null,'message'=>'A verification code was sent using the preferred available contact method.'],201);
    }

    public function login(Request $request, UnifiedOtpService $otp)
    {
        $data=$request->validate(['email'=>'required|email|max:190','password'=>'required|string|max:200']);
        $email=strtolower($data['email']); $key='login:'.hash('sha256',$email.'|'.$request->ip());
        if(RateLimiter::tooManyAttempts($key,10)) return response()->json(['message'=>'Too many sign-in attempts. Try again later.'],429,['Retry-After'=>(string)RateLimiter::availableIn($key)]);
        // Payment security (196–219): banned networks, database-backed brute-force lockout, per-reseller IP whitelist and mandatory two-factor.
        if(\App\Services\Platform\FeatureService::isIpBanned($request->ip())) return response()->json(['message'=>'This network is not allowed to sign in.'],403);
        if(($locked=\App\Services\Platform\FeatureService::lockedUntil($email,$request->ip()))!==null) return response()->json(['message'=>'Too many failed sign-ins. Try again in '.$locked.' minute(s).','locked_minutes'=>$locked],423);
        $user=DB::table('users')->where('email',$email)->first();
        // The platform owner never signs in through the shared form: keep the surfaces separate.
        if ($user && $user->role==='main_admin') { RateLimiter::hit($key,900); return response()->json(['message'=>'Platform administrators must use the administrator sign-in page.','admin_login'=>true],403); }
        if (!$user || !PasswordVerifier::check($data['password'],(string)$user->password)) { RateLimiter::hit($key,900); if(($locked=\App\Services\Platform\FeatureService::registerFailure($email,$request->ip(),'reseller'))!==null) return response()->json(['message'=>'Too many failed sign-ins. This account is locked for '.$locked.' minute(s).','locked_minutes'=>$locked],423); return response()->json(['message'=>'Invalid email or password'],401); }
        RateLimiter::clear($key); \App\Services\Platform\FeatureService::clearFailures($email,$request->ip());
        PasswordVerifier::upgrade((int)$user->id,$data['password'],(string)$user->password);
        if(!\App\Services\Platform\FeatureService::ipWhitelistAllows((int)$user->id,$request->ip())) return response()->json(['message'=>'Sign-in from this network is not allowed: your workspace restricts console access to approved IP addresses.','ip_not_allowed'=>true],403);
        // When verification is enabled, an unverified account must receive a code before a session is issued.
        if (!$user->verified_at && PlatformSettings::verificationRequired()) {
            try { $otp->send((int)$user->id); } catch (\Throwable $e) {
                report($e);
                return response()->json(['verification_required'=>true,'user_id'=>$user->id,'message'=>'Your account is not verified, but we could not deliver a code. Check your saved email or phone details, then try Resend code again. If a code was already issued recently, wait one minute before requesting another.'],503);
            }
            return response()->json(['verification_required'=>true,'user_id'=>$user->id,'message'=>'Verify your account with the code sent to your registered channels.'],403);
        }
        // Two-factor, the workspace's mandatory two-factor rule and the session records are handled for every sign-in
        // surface by LoginSessionService (password and social sign-in share them).
        [$status,$body]=app(LoginSessionService::class)->issue($request,$user,'login',$email);
        return response()->json($body,$status);
    }

    public function resend(Request $request, UnifiedOtpService $otp)
    {
        $data=$request->validate(['user_id'=>'required|integer']);
        $user=DB::table('users')->where('id',$data['user_id'])->whereNull('verified_at')->first();
        if ($user) {
            try { $otp->send((int)$user->id); } catch (\Throwable $e) { report($e); }
        }
        return response()->json(['message'=>'If the account is eligible, delivery was attempted to its registered contact. Check both your phone and email; a still-valid recent code may need one minute before it can be resent.'],202);
    }

    public function logout(Request $request)
    {
        $token=$request->user()->currentAccessToken();
        if ($token) $token->delete();
        return response()->json(['logged_out'=>true]);
    }

    public function verify(Request $request, UnifiedOtpService $otp)
    {
        $data=$request->validate(['user_id'=>'required|integer','code'=>'required|digits:6']);
        if (!$otp->verify((int)$data['user_id'],$data['code'])) return response()->json(['message'=>'The code is invalid, expired, or locked. Request a new code.'],422);
        $user=\App\Models\User::findOrFail($data['user_id']);
        return response()->json(['token'=>$user->createToken('verified-device')->plainTextToken,'token_type'=>'Bearer','redirect'=>$user->role==='main_admin'?($user->two_factor_enabled?'/admin':'/security'):'/dashboard']);
    }
}
