<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PasswordVerifier;
use App\Services\Auth\TotpService;
use App\Services\Platform\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Separate sign-in surface for the platform owner (main_admin).
 *
 * Deliberately does NOT share /api/login: resellers and clients can never reach the
 * platform console through it. Two-factor authentication is optional by default: the owner
 * signs in with e-mail + password and enables it for the account under Security. An administrator
 * who has enabled it always goes through the code challenge; Settings → Auth → "Require
 * administrator two-factor" makes enrolment mandatory before any console API works.
 */
final class AdminAuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200']);
        $email = strtolower($data['email']);
        $key = 'admin-login:' . hash('sha256', $email . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($key, 8)) {
            return response()->json(['message' => 'Too many administrator sign-in attempts. Try again later.'], 429, ['Retry-After' => (string)RateLimiter::availableIn($key)]);
        }
        // Payment security (196–219): banned networks and the database-backed brute-force lockout (survives cache resets).
        if (\App\Services\Platform\FeatureService::isIpBanned($request->ip())) { return response()->json(['message' => 'This network is not allowed to sign in.'], 403); }
        if (($locked = \App\Services\Platform\FeatureService::lockedUntil($email, $request->ip())) !== null) { return response()->json(['message' => 'Too many failed sign-ins. Try again in ' . $locked . ' minute(s).', 'locked_minutes' => $locked], 423); }
        $user = DB::table('users')->where('email', $email)->first();
        // Same message for unknown account, wrong password and non-admin accounts: no role enumeration.
        if (!$user || $user->role !== 'main_admin' || !PasswordVerifier::check($data['password'], (string)$user->password)) {
            RateLimiter::hit($key, 900);
            if (($locked = \App\Services\Platform\FeatureService::registerFailure($email, $request->ip(), 'admin')) !== null) { return response()->json(['message' => 'Too many failed sign-ins. This account is locked for ' . $locked . ' minute(s).', 'locked_minutes' => $locked], 423); }
            return response()->json(['message' => 'Invalid administrator email or password'], 401);
        }
        RateLimiter::clear($key); \App\Services\Platform\FeatureService::clearFailures($email, $request->ip());
        \App\Services\Platform\FeatureService::recordLogin((int)$user->id, 'login', null, $email);
        // A hash made with another algorithm (e.g. bcrypt from the bootstrap script) is accepted and upgraded.
        PasswordVerifier::upgrade((int)$user->id, $data['password'], (string)$user->password);
        DB::table('audit_events')->insert(['actor_id' => $user->id, 'event' => 'auth.admin_password_verified', 'subject_type' => 'user', 'subject_id' => (string)$user->id, 'ip_address' => $request->ip(), 'created_at' => now()]);

        if (!$user->two_factor_enabled && PlatformSettings::admin2faRequired()) {
            // Two-factor is mandatory on this platform: issue a short-lived enrolment token that can ONLY call the 2FA endpoints.
            $model = User::findOrFail($user->id);
            $token = $model->createToken('admin-2fa-enrolment', ['2fa:enrol'])->plainTextToken;
            return response()->json(['token' => $token, 'token_type' => 'Bearer', 'two_factor_enrolment_required' => true, 'redirect' => '/isp/admin/mfa']);
        }
        if (!$user->two_factor_enabled) {
            // Two-factor not enabled on this account and not mandatory: straight to the console.
            $issued = User::findOrFail($user->id)->createToken('admin-console');
            \App\Services\Platform\FeatureService::recordSession((int)$user->id, 'admin', (int)$issued->accessToken->id);
            return response()->json(['token' => $issued->plainTextToken, 'token_type' => 'Bearer', 'redirect' => '/isp/admin', 'two_factor_enabled' => false]);
        }
        $challenge = Str::random(48);
        DB::table('mfa_challenges')->insert(['user_id' => $user->id, 'challenge_hash' => hash('sha256', $challenge), 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['mfa_required' => true, 'challenge' => $challenge, 'redirect' => '/isp/admin/mfa']);
    }

    /** Validates the bearer token held by the console page and returns the administrator profile. */
    public function session(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'main_admin', 403, 'Platform administrator access is required.');
        $token = $user->currentAccessToken();
        $mainSiteSso = $token && ($token->name ?? null) === 'remitova-main-admin';
        return response()->json([
            'user' => ['id' => (int)$user->id, 'name' => $user->name, 'email' => $user->email],
            // The main site is the source of truth for SSO 2FA; do not prompt administrators to enrol twice.
            'two_factor_enabled' => $mainSiteSso || (bool)$user->two_factor_enabled,
            'two_factor_required' => $mainSiteSso ? false : PlatformSettings::admin2faRequired(),
            'redirect' => (!$mainSiteSso && !$user->two_factor_enabled && PlatformSettings::admin2faRequired()) ? '/admin/mfa' : '/admin',
        ]);
    }

    /**
     * Completes the mandatory 2FA enrolment (Settings → Auth → "Require administrator two-factor").
     * Called with the limited enrolment token issued by login(); swaps it for a full console token.
     */
    public function enrol(Request $request, TotpService $totp)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'main_admin', 403, 'Platform administrator access is required.');
        $d = $request->validate(['code' => 'required|digits:6']);
        abort_if((bool)$user->two_factor_enabled, 409, 'Two-factor authentication is already enabled.');
        abort_unless($user->two_factor_secret, 409, 'Request a setup secret first.');
        if (!$totp->verify(\Illuminate\Support\Facades\Crypt::decryptString($user->two_factor_secret), $d['code'])) {
            return response()->json(['message' => 'Invalid authenticator code'], 422);
        }
        $codes = []; $hashes = [];
        for ($i = 0; $i < 8; $i++) { $code = strtoupper(Str::random(12)); $codes[] = $code; $hashes[] = hash_hmac('sha256', strtoupper(str_replace('-', '', $code)), (string)config('app.key')); }
        DB::table('users')->where('id', $user->id)->update(['two_factor_enabled' => true, 'two_factor_recovery_codes' => json_encode($hashes), 'updated_at' => now()]);
        DB::table('audit_events')->insert(['actor_id' => $user->id, 'event' => 'security.2fa_enabled', 'subject_type' => 'user', 'subject_id' => (string)$user->id, 'metadata' => json_encode(['surface' => 'admin-login']), 'ip_address' => $request->ip(), 'created_at' => now()]);
        // Retire the limited enrolment token and mint a full console token.
        $current = $request->user()->currentAccessToken();
        if ($current) { $current->delete(); }
        $issued = User::findOrFail($user->id)->createToken('admin-console');
        \App\Services\Platform\FeatureService::recordSession((int)$user->id, 'admin', (int)$issued->accessToken->id);
        $token = $issued->plainTextToken;
        return response()->json(['enabled' => true, 'token' => $token, 'token_type' => 'Bearer', 'redirect' => '/isp/admin', 'recovery_codes' => $codes, 'warning' => 'Save these recovery codes securely. They will not be shown again.']);
    }
}
