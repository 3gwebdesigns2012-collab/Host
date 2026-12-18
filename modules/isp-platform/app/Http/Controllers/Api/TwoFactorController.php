<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\TotpService;
use App\Services\Auth\PasswordVerifier;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\PlatformSettings;
use App\Support\SecurityQuestions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class TwoFactorController extends Controller
{
    private function digest(string $v): string { return hash_hmac('sha256',strtoupper(str_replace('-','',$v)),(string)config('app.key')); }
    public function setup(Request $request, TotpService $totp)
    {
        abort_if((bool)$request->user()->two_factor_enabled,409,'Two-factor authentication is already enabled. Verify your code to disable it first.');
        $secret=$totp->secret(); DB::table('users')->where('id',$request->user()->id)->update(['two_factor_secret'=>Crypt::encryptString($secret),'two_factor_enabled'=>false,'updated_at'=>now()]);
        // The label is kept short so the QR code stays coarse enough to scan on a small screen; the encoder holds ~200 bytes.
        $name=mb_substr(trim((string)PlatformSettings::value('brand','name','RemitOva')),0,24); if($name==='') $name='RemitOva'; $issuer=rawurlencode($name); $account=rawurlencode((string)$request->user()->email);
        $url="otpauth://totp/$issuer:$account?secret=$secret&issuer=$issuer&algorithm=SHA1&digits=6&period=30";
        // A QR code of this user's own secret (a new one is generated on every call), rendered here so no third party sees it.
        $svg=\App\Support\QrCode::svg($url,220);
        return response()->json(['secret'=>$secret,'otpauth_url'=>$url,'issuer'=>$name,'account'=>(string)$request->user()->email,
            'qr_svg'=>$svg,'qr_data_uri'=>$svg !== '' ? 'data:image/svg+xml;base64,'.base64_encode($svg) : null]);
    }
    public function confirm(Request $request, TotpService $totp)
    {
        $d=$request->validate(['code'=>'required|digits:6']); $user=User::findOrFail($request->user()->id);
        if(!$user->two_factor_secret || !$totp->verify(Crypt::decryptString($user->two_factor_secret),$d['code'])) return response()->json(['message'=>'Invalid authenticator code'],422);
        $codes=[]; for($i=0;$i<8;$i++) { $code=strtoupper(Str::random(12)); $codes[]=$code; $hashes[]=$this->digest($code); }
        DB::table('users')->where('id',$user->id)->update(['two_factor_enabled'=>true,'two_factor_recovery_codes'=>json_encode($hashes),'updated_at'=>now()]);
        DB::table('audit_events')->insert(['actor_id'=>$user->id,'event'=>'security.2fa_enabled','subject_type'=>'user','subject_id'=>(string)$user->id,'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['enabled'=>true,'recovery_codes'=>$codes,'warning'=>'Save these recovery codes securely. They will not be shown again.']);
    }
    public function disable(Request $request, TotpService $totp)
    {
        $d=$request->validate(['code'=>'required|digits:6']); $user=User::findOrFail($request->user()->id);
        abort_unless($user->two_factor_enabled && $user->two_factor_secret,422);
        if(!$totp->verify(Crypt::decryptString($user->two_factor_secret),$d['code'])) return response()->json(['message'=>'Invalid authenticator code'],422);
        DB::table('users')->where('id',$user->id)->update(['two_factor_enabled'=>false,'two_factor_secret'=>null,'two_factor_recovery_codes'=>null,'updated_at'=>now()]);
        DB::table('audit_events')->insert(['actor_id'=>$user->id,'event'=>'security.2fa_disabled','subject_type'=>'user','subject_id'=>(string)$user->id,'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['enabled'=>false]);
    }
    /** Password + the user's one-way hashed registration answer can recover a lost authenticator without SMS. */
    public function recover(Request $request)
    {
        $d=$request->validate([
            'email'=>'required|email|max:190',
            'password'=>'required|string|max:200',
            'security_question'=>'required|string|in:'.implode(',',array_keys(SecurityQuestions::options())),
            'security_answer'=>'required|string|min:2|max:120',
        ]);
        $email=mb_strtolower(trim($d['email']));
        $key='mfa-recovery:'.hash('sha256',$email.'|'.$request->ip());
        if(RateLimiter::tooManyAttempts($key,5)) return response()->json(['message'=>'Too many recovery attempts. Try again later.'],429,['Retry-After'=>(string)RateLimiter::availableIn($key)]);
        RateLimiter::hit($key,900);

        $row=DB::table('users')->where('email',$email)->first();
        $valid=false;
        if($row && $row->two_factor_enabled && $row->security_question_key===$d['security_question'] && !empty($row->security_answer_hash)) {
            try {
                $passwordOk=PasswordVerifier::check($d['password'],(string)$row->password);
                $answerOk=hash_equals((string)$row->security_answer_hash,SecurityQuestions::answerHash((int)$row->id,$d['security_answer']));
                $valid=$passwordOk && $answerOk;
            } catch(\Throwable) { $valid=false; }
        }

        if($valid) {
            $reset=DB::transaction(function() use($row,$d,$request) {
                $current=DB::table('users')->where('id',$row->id)->lockForUpdate()->first();
                if(!$current || !$current->two_factor_enabled || $current->security_question_key!==$d['security_question'] || empty($current->security_answer_hash)) return false;
                if(!PasswordVerifier::check($d['password'],(string)$current->password) || !hash_equals((string)$current->security_answer_hash,SecurityQuestions::answerHash((int)$current->id,$d['security_answer']))) return false;
                DB::table('users')->where('id',$current->id)->update(['two_factor_enabled'=>false,'two_factor_secret'=>null,'two_factor_recovery_codes'=>null,'updated_at'=>now()]);
                DB::table('personal_access_tokens')->where('tokenable_type',User::class)->where('tokenable_id',$current->id)->delete();
                DB::table('user_sessions')->where('user_id',$current->id)->whereNull('revoked_at')->update(['revoked_at'=>now()]);
                DB::table('mfa_challenges')->where('user_id',$current->id)->delete();
                DB::table('webauthn_credentials')->where('admin_user_id',$current->id)->delete();
                AuditHashChain::record(['actor_id'=>$current->id,'event'=>'security.2fa_recovered','subject_type'=>'user','subject_id'=>(string)$current->id,'metadata'=>json_encode(['method'=>'password_and_security_question']),'ip_address'=>$request->ip()]);
                return true;
            });
            if($reset) RateLimiter::clear($key);
        }

        // Identical response for a missing account, wrong credentials, and a successful reset avoids account enumeration.
        return response()->json(['message'=>'If the details matched, two-factor has been reset. Sign in again and enrol your authenticator on a new device.'],202);
    }

    public function verifyChallenge(Request $request, TotpService $totp)
    {
        $d=$request->validate(['challenge'=>'required|string|min:32|max:128','code'=>'nullable|digits:6','recovery_code'=>'nullable|string|min:8|max:32']);
        abort_unless(!empty($d['code']) || !empty($d['recovery_code']),422,'A code is required');
        $challengeHash=hash('sha256',$d['challenge']);
        $result=DB::transaction(function() use($d,$challengeHash,$totp,$request) {
            $row=DB::table('mfa_challenges')->where('challenge_hash',$challengeHash)->lockForUpdate()->first();
            if(!$row || $row->used_at || strtotime($row->expires_at)<=time() || $row->attempts>=5) return null;
            $user=User::find($row->user_id); if(!$user || !$user->two_factor_enabled || !$user->two_factor_secret) return null;
            $secret=Crypt::decryptString($user->two_factor_secret); $valid=false; $recovery=null;
            if(!empty($d['code'])) $valid=$totp->verify($secret,$d['code']);
            elseif(!empty($d['recovery_code'])) {
                $hash=$this->digest($d['recovery_code']); $codes=json_decode($user->two_factor_recovery_codes ?: '[]',true) ?: [];
                foreach($codes as $i=>$stored) if(hash_equals($stored,$hash)) { $valid=true; $recovery=$i; break; }
            }
            if(!$valid) { DB::table('mfa_challenges')->where('id',$row->id)->increment('attempts'); return null; }
            DB::table('mfa_challenges')->where('id',$row->id)->update(['used_at'=>now(),'updated_at'=>now()]);
            if($recovery!==null) { array_splice($codes,$recovery,1); DB::table('users')->where('id',$user->id)->update(['two_factor_recovery_codes'=>json_encode($codes),'updated_at'=>now()]); }
            DB::table('audit_events')->insert(['actor_id'=>$user->id,'event'=>'security.2fa_challenge_passed','subject_type'=>'user','subject_id'=>(string)$user->id,'ip_address'=>$request->ip(),'created_at'=>now()]);
            return ['token'=>$user->createToken('mfa-login')->plainTextToken,'role'=>$user->role];
        });
        if(!$result) return response()->json(['message'=>'Challenge code is invalid, expired, or locked.'],422);
        return response()->json(['token'=>$result['token'],'token_type'=>'Bearer','redirect'=>$result['role']==='main_admin'?'/admin':'/dashboard']);
    }

    // ---- WebAuthn / FIDO2 hardware keys (AM.157, opt-in second factor for administrators) -------------------------------
    /** Step 1 of registration: creation options for the browser's navigator.credentials.create(). Admin session required. */
    public function webauthnOptions(Request $request)
    {
        $user = $request->user();
        abort_unless($user && in_array($user->role, ['main_admin', 'admin'], true), 403, 'Administrator access is required.');
        $d = $request->validate(['name' => 'required|string|min:2|max:80']);
        $options = \App\Services\Auth\WebAuthn::registrationOptions((int) $user->id, (string) $user->email, (string) $user->name, (string) $request->getHost());
        $options['name'] = $d['name'];
        if (function_exists('openssl_get_md_methods') && ! in_array('sha256', openssl_get_md_methods(), true)) { return response()->json(['message' => 'This server cannot verify WebAuthn signatures.'], 501); }
        return response()->json($options);
    }

    /** Step 2 of registration: verify the attestation, store the credential (public key PEM, never a secret). */
    public function webauthnRegister(Request $request)
    {
        $user = $request->user();
        abort_unless($user && in_array($user->role, ['main_admin', 'admin'], true), 403, 'Administrator access is required.');
        $d = $request->validate(['name' => 'required|string|min:2|max:80', 'credential' => 'required|array']);
        try { $c = \App\Services\Auth\WebAuthn::verifyRegistration((int) $user->id, (array) $d['credential'], (string) $request->getHost()); }
        catch (\Throwable $e) { return response()->json(['message' => 'The key could not be registered: '.$e->getMessage()], 422); }
        $id = DB::table('webauthn_credentials')->insertGetId(['name' => $d['name'], 'credential_id' => $c['credential_id'], 'transports' => $c['transports'], 'sign_count' => $c['sign_count'],
            'admin_user_id' => (int) $user->id, 'public_key' => $c['public_key'], 'alg' => (int) $c['alg'], 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('audit_events')->insert(['actor_id' => $user->id, 'event' => 'security.webauthn_registered', 'subject_type' => 'webauthn_credential', 'subject_id' => (string) $id, 'ip_address' => $request->ip(), 'metadata' => json_encode(['attestation' => $c['attestation'], 'aaguid' => $c['aaguid']]), 'created_at' => now()]);
        return response()->json(['registered' => true, 'id' => $id, 'name' => $d['name'], 'attestation' => $c['attestation'], 'message' => 'Key registered. It is now accepted as your second factor next to authenticator codes.'], 201);
    }

    /** Sign-in step: assertion options for the hardware keys of the administrator behind an open MFA challenge. */
    public function webauthnAssertOptions(Request $request)
    {
        $d = $request->validate(['challenge' => 'required|string|min:32|max:128']);
        $row = DB::table('mfa_challenges')->where('challenge_hash', hash('sha256', $d['challenge']))->first();
        abort_unless($row && ! $row->used_at && strtotime((string) $row->expires_at) > time() && (int) $row->attempts < 5, 422, 'This sign-in challenge is no longer open.');
        $user = User::find($row->user_id); abort_unless($user && $user->two_factor_enabled, 422, 'Two-factor is not enabled for this account.');
        $credentials = \App\Services\Auth\WebAuthn::credentialsFor((int) $user->id);
        if ($credentials === []) { return response()->json(['message' => 'No hardware key is registered for this account. Use an authenticator code instead.'], 422); }
        return response()->json(\App\Services\Auth\WebAuthn::assertionOptions($credentials, (string) $request->getHost()));
    }

    /** Sign-in step: verify the assertion and mint the console token for the open challenge. */
    public function webauthnVerify(Request $request)
    {
        $d = $request->validate(['challenge' => 'required|string|min:32|max:128', 'credential' => 'required|array']);
        $challengeHash = hash('sha256', $d['challenge']);
        $result = DB::transaction(function () use ($d, $challengeHash, $request) {
            $row = DB::table('mfa_challenges')->where('challenge_hash', $challengeHash)->lockForUpdate()->first();
            if (! $row || $row->used_at || strtotime((string) $row->expires_at) <= time() || (int) $row->attempts >= 5) { return null; }
            $user = User::find($row->user_id); if (! $user || ! $user->two_factor_enabled || ! in_array($user->role, ['main_admin', 'admin'], true)) { return null; }
            $credentialId = \App\Services\Auth\WebAuthn::b64url(\App\Services\Auth\WebAuthn::unb64url((string) ($d['credential']['id'] ?? '')));
            $credential = collect(\App\Services\Auth\WebAuthn::credentialsFor((int) $user->id))->firstWhere('credential_id', $credentialId);
            if (! $credential) { DB::table('mfa_challenges')->where('id', $row->id)->increment('attempts'); return null; }
            $v = \App\Services\Auth\WebAuthn::verifyAssertion($credential, (array) $d['credential'], (string) $request->getHost(), '');
            if (! $v['ok']) { DB::table('mfa_challenges')->where('id', $row->id)->increment('attempts'); return ['error' => $v['error'] ?? 'verification_failed']; }
            DB::table('webauthn_credentials')->where('id', $credential->id)->update(['sign_count' => $v['sign_count'], 'last_used_at' => now(), 'updated_at' => now()]);
            DB::table('mfa_challenges')->where('id', $row->id)->update(['used_at' => now(), 'updated_at' => now()]);
            DB::table('audit_events')->insert(['actor_id' => $user->id, 'event' => 'security.webauthn_challenge_passed', 'subject_type' => 'webauthn_credential', 'subject_id' => (string) $credential->id, 'ip_address' => $request->ip(), 'metadata' => json_encode(['user_verified' => $v['user_verified']]), 'created_at' => now()]);
            return ['token' => $user->createToken('mfa-login')->plainTextToken, 'role' => $user->role];
        });
        if (! $result) { return response()->json(['message' => 'The security key did not verify this challenge.'], 422); }
        if (isset($result['error'])) { return response()->json(['message' => 'Security key verification failed ('.$result['error'].').'], 422); }
        return response()->json(['token' => $result['token'], 'token_type' => 'Bearer', 'redirect' => '/isp/admin']);
    }
}
