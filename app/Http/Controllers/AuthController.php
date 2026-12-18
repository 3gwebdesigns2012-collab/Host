<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccountVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        protected AccountVerificationService $verificationService,
    ) {}

    public function showLogin(): View
    {
        return view('auth.login', [
            'googleEnabled' => (bool) Setting::getValue('social.google_enabled', false),
            'facebookEnabled' => (bool) Setting::getValue('social.facebook_enabled', false),
            'appleEnabled' => (bool) Setting::getValue('social.apple_enabled', false),
        ]);
    }

    public function showAdminLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            $u = Auth::user();
            if ($u && $this->isStrictAdminRole($u)) {
                return redirect()->route('admin.dashboard');
            }
        }

        return view('auth.admin-login');
    }

    public function adminLogin(Request $request): RedirectResponse
    {
        $cap = app(\App\Services\CaptchaService::class)->verify($request, 'admin_login');
        if (! $cap['passed']) {
            return back()->withInput($request->only('email', 'remember'))->withErrors(['captcha' => $cap['message']]);
        }

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = 'admin-login:'.strtolower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 6)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withInput($request->only('email'))->withErrors([
                'email' => "Too many administrator login attempts. Please wait {$seconds} seconds.",
            ]);
        }

        try {
            $attempted = Auth::attempt($credentials, $request->boolean('remember'));
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Admin login hash verification exception', [
                'email' => $credentials['email'],
                'host' => $request->getHost(),
                'error' => $e->getMessage(),
            ]);
            $attempted = false;
        }

        if (! $attempted) {
            RateLimiter::hit($throttleKey, 90);

            return back()->withInput($request->only('email', 'remember'))->withErrors([
                'email' => 'Invalid administrator email or password.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        if (! $this->isStrictAdminRole($user)) {
            $isSupport = $this->isStrictSupportRole($user);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('email'))->withErrors([
                'email' => $isSupport
                    ? 'Support Team accounts must sign in at the Support Portal (/support/login).'
                    : 'This login is restricted to Administrators. Please use the standard Sign In page (/login).',
            ]);
        }

        if ($user->isRestricted()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['email' => 'This administrator account is currently restricted.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        try {
            DB::table('users')->where('id', $user->id)->update([
                'last_login_at' => now(),
                'last_login_ip' => substr((string) ($request->ip() ?? ''), 0, 45),
            ]);
        } catch (Throwable) {
            // Non-blocking audit stamp (also handled by Login event listener)
        }

        if (! empty($user->must_change_password)) {
            return redirect()->route('account.force-password')
                ->with('info', 'Please set a new personal password before continuing.');
        }

        $intended = $request->session()->pull('url.intended');
        $target = \App\Support\SiteUrl::safeIntendedUrl(
            is_string($intended) ? $intended : null,
            route('admin.dashboard'),
            $request
        );

        return redirect()->to($target);
    }

    public function showSupportLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            $u = Auth::user();
            if ($u && $this->isStrictSupportRole($u)) {
                return redirect()->route('admin.dashboard');
            }
        }

        return view('auth.support-login');
    }

    public function supportLogin(Request $request): RedirectResponse
    {
        $cap = app(\App\Services\CaptchaService::class)->verify($request, 'support_login');
        if (! $cap['passed']) {
            return back()->withInput($request->only('email', 'remember'))->withErrors(['captcha' => $cap['message']]);
        }

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = 'support-login:'.strtolower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 6)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withInput($request->only('email'))->withErrors([
                'email' => "Too many support login attempts. Please wait {$seconds} seconds.",
            ]);
        }

        try {
            $attempted = Auth::attempt($credentials, $request->boolean('remember'));
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Support login hash verification exception', [
                'email' => $credentials['email'],
                'host' => $request->getHost(),
                'error' => $e->getMessage(),
            ]);
            $attempted = false;
        }

        if (! $attempted) {
            RateLimiter::hit($throttleKey, 90);

            return back()->withInput($request->only('email', 'remember'))->withErrors([
                'email' => 'Invalid support staff email or password.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        if (! $this->isStrictSupportRole($user)) {
            $isAdmin = $this->isStrictAdminRole($user);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('email'))->withErrors([
                'email' => $isAdmin
                    ? 'Administrator accounts must sign in at /admin/login.'
                    : 'This portal is restricted to Support Team staff. Please use /login.',
            ]);
        }

        if ($user->isRestricted()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['email' => 'Your support staff account is currently suspended.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        try {
            DB::table('users')->where('id', $user->id)->update([
                'last_login_at' => now(),
                'last_login_ip' => substr((string) ($request->ip() ?? ''), 0, 45),
            ]);
        } catch (Throwable) {
            // Non-blocking audit stamp
        }

        if (! empty($user->must_confirm_otp_on_first_login)) {
            return redirect()->route('account.first-login-otp');
        }
        if (! empty($user->must_change_password)) {
            return redirect()->route('account.force-password')
                ->with('info', 'Please set a new personal password before continuing.');
        }

        $intended = $request->session()->pull('url.intended');
        $target = \App\Support\SiteUrl::safeIntendedUrl(
            is_string($intended) ? $intended : null,
            route('admin.dashboard'),
            $request
        );

        return redirect()->to($target);
    }

    protected function isStrictAdminRole(User $user): bool
    {
        return (bool) ($user->is_global_super_admin ?? false)
            || in_array(strtolower((string) $user->role), ['admin', 'super_admin', 'superadmin', 'moderator', 'editor'], true);
    }

    protected function isStrictSupportRole(User $user): bool
    {
        return in_array(strtolower((string) $user->role), ['support', 'support_staff'], true);
    }

    public function showFirstLoginOtp(): View|RedirectResponse
    {
        $user = auth()->user();
        if (! $user) {
            return redirect()->route('login');
        }
        if (empty($user->must_confirm_otp_on_first_login)) {
            return redirect()->route($user->must_change_password ? 'account.force-password' : $user->dashboardRouteName());
        }

        return view('auth.first-login-otp');
    }

    public function verifyFirstLoginOtp(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate(['otp_code' => 'required|string|size:6']);

        $expected = (string) ($user->first_login_otp_code ?? '');
        $expired = $user->first_login_otp_expires_at && $user->first_login_otp_expires_at->isPast();
        if ($expected === '' || $expired || ! hash_equals($expected, trim($data['otp_code']))) {
            return back()->withErrors(['otp_code' => $expired ? 'This OTP code has expired. Please click Resend OTP Code.' : 'Invalid 6-digit OTP code. Please try again.']);
        }

        $user->forceFill([
            'must_confirm_otp_on_first_login' => false,
            'first_login_otp_code' => null,
            'first_login_otp_expires_at' => null,
            'first_login_otp_confirmed_at' => now(),
            'otp_verified_at' => $user->otp_verified_at ?? now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'profile_completion_status' => 'otp_confirmed',
        ])->save();

        if (! empty($user->must_change_password)) {
            return redirect()->route('account.force-password')
                ->with('success', 'OTP confirmed! Now please choose a new personal password.');
        }

        if ($verifyUrl = app(\App\Services\CareerFeeAndOnboardingService::class)->pendingVerificationRedirectUrl($user)) {
            return redirect($verifyUrl)
                ->with('success', 'OTP confirmed! Now complete your quick account verification payment below to unlock your account.');
        }

        return redirect()->route($user->dashboardRouteName())
            ->with('success', 'Your account OTP has been confirmed. Welcome!');
    }

    public function resendFirstLoginOtp(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $code = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
        $user->forceFill([
            'first_login_otp_code' => $code,
            'first_login_otp_expires_at' => now()->addHours(24),
        ])->save();

        $brand = \App\Support\BrandingConfig::site();
        $sent = app(\App\Services\CareerFeeAndOnboardingService::class)->sendPoliteEmail(
            $user->email,
            'first_login_otp',
            ['name' => $user->name, 'otp_code' => $code],
            "Your {$brand['trade_name']} 6-Digit First-Login OTP",
            '<p>Hello <strong>'.e($user->name).'</strong>,</p><p>Your 6-digit first-login verification OTP is: <code><strong>'.e($code).'</strong></code> (valid for 24 hours).</p>'
        );

        if (! $sent) {
            return back()->with('warning', "We generated a new verification code for {$user->email}, but the email server couldn't deliver it right now. Please try again shortly or contact support.");
        }

        return back()->with('success', 'A fresh 6-digit verification OTP has been dispatched to your email.');
    }

    public function refreshCaptchaImage(string $formKey): \Illuminate\Http\JsonResponse
    {
        $cleanKey = preg_replace('/[^a-z0-9_]/', '', strtolower($formKey)) ?: 'contact';
        $img = app(\App\Services\CaptchaService::class)->generateImageChallenge($cleanKey);

        return response()->json($img);
    }

    public function login(Request $request): RedirectResponse
    {
        $cap = app(\App\Services\CaptchaService::class)->verify($request, 'login');
        if (! $cap['passed']) {
            return back()->withInput($request->only('email', 'remember'))->withErrors(['captcha' => $cap['message']]);
        }

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $throttleKey = 'login:'.strtolower($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 8)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withInput()->withErrors([
                'email' => "Too many login attempts. Please wait {$seconds} seconds before retrying.",
            ]);
        }

        try {
            $attempted = Auth::attempt($credentials, $request->boolean('remember'));
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('User login hash verification exception', [
                'email' => $credentials['email'],
                'host' => $request->getHost(),
                'error' => $e->getMessage(),
            ]);
            $attempted = false;
        }

        if (! $attempted) {
            RateLimiter::hit($throttleKey, 60);

            return back()->withInput($request->only('email', 'remember'))->withErrors([
                'email' => 'Invalid email address or password.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        /** @var User $user */
        $user = $request->user();

        // Separate Staff Login Paths: redirect Admin & Support roles to their dedicated login URLs
        if ($this->isStrictAdminRole($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Administrator accounts must sign in via the dedicated Admin Login (/admin/login).',
            ]);
        }
        if ($this->isStrictSupportRole($user)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Support Team accounts must sign in via the dedicated Support Login (/support/login).',
            ]);
        }

        if ($user->isRestricted()) {
            $reason = $user->suspension_reason ? ' Reason: '.$user->suspension_reason : '';
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => ($user->is_banned || $user->status === 'banned'
                    ? 'Your account has been banned.'
                    : 'Your account is currently suspended.').$reason,
            ]);
        }

        try {
            DB::table('users')->where('id', $user->id)->update([
                'last_login_at' => now(),
                'last_login_ip' => substr((string) ($request->ip() ?? ''), 0, 45),
            ]);
        } catch (Throwable) {
            // Non-blocking audit stamp
        }

        // Mark first login for admin-created pre-verified accounts
        try {
            if ($user->is_admin_created && \Illuminate\Support\Facades\Schema::hasTable('admin_user_creations')) {
                \App\Models\AdminUserCreation::query()
                    ->where('user_id', $user->id)
                    ->whereNull('first_login_at')
                    ->update([
                        'first_login_at' => now(),
                        'status' => 'active',
                    ]);
            }
        } catch (\Throwable) {
        }

        // Enforce first-login 6-digit OTP verification when flagged
        if (! empty($user->must_confirm_otp_on_first_login)) {
            return redirect()->route('account.first-login-otp')
                ->with('warning', 'Please enter the 6-digit verification OTP sent to your email/phone to activate your account.');
        }

        // Enforce password change on first login when flagged by Admin User Creation
        if (! empty($user->must_change_password)) {
            return redirect()->route('account.force-password')
                ->with('info', 'Please set a new personal password before continuing.');
        }

        // If unified 6-digit account verification is required & pending, send/show verify page
        $requireVerify = (bool) Setting::getValue('security.require_account_verification', true);
        if ($requireVerify && ! $user->isAdmin() && ! $user->isAccountVerified()) {
            return redirect()->route('verification.notice')
                ->with('info', 'Please enter the 6-digit account verification code sent to your email and phone.');
        }

        if ($verifyUrl = app(\App\Services\CareerFeeAndOnboardingService::class)->pendingVerificationRedirectUrl($user)) {
            return redirect($verifyUrl)
                ->with('info', 'Welcome! Please complete your quick account verification payment below. Your account auto-verifies once confirmed and your fee is redeposited into your wallet.');
        }

        $intended = $request->session()->pull('url.intended');
        $target = \App\Support\SiteUrl::safeIntendedUrl(
            is_string($intended) ? $intended : null,
            route($user->dashboardRouteName()),
            $request
        );

        return redirect()->to($target);
    }

    public function showForcePasswordChange(): View|RedirectResponse
    {
        $user = auth()->user();
        if (! $user) {
            return redirect()->route('login');
        }
        if (empty($user->must_change_password)) {
            return redirect()->route($user->dashboardRouteName());
        }

        return view('auth.force-password');
    }

    public function updateForcePasswordChange(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->forceFill([
            'password' => \Illuminate\Support\Facades\Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('admin_user_creations')) {
                \App\Models\AdminUserCreation::query()
                    ->where('user_id', $user->id)
                    ->update([
                        'temporary_password_encrypted' => null,
                        'status' => 'active',
                        'first_login_at' => now(),
                    ]);
            }
        } catch (\Throwable) {
        }

        AuditLog::record('user.password_changed_first_login', "User set personal password: {$user->email}", $user);

        if ($verifyUrl = app(\App\Services\CareerFeeAndOnboardingService::class)->pendingVerificationRedirectUrl($user)) {
            return redirect($verifyUrl)
                ->with('success', 'Password updated! Now complete your quick account verification payment below — it will auto-verify your account immediately.');
        }

        return redirect()->route($user->dashboardRouteName())
            ->with('success', 'Password updated successfully! Welcome to your dashboard.');
    }

    public function showRegister(Request $request): View
    {
        return view('auth.register', [
            'googleEnabled' => (bool) Setting::getValue('social.google_enabled', false),
            'facebookEnabled' => (bool) Setting::getValue('social.facebook_enabled', false),
            'appleEnabled' => (bool) Setting::getValue('social.apple_enabled', false),
            'counties' => config('kenya.counties', []),
            'defaultRole' => in_array($request->query('role', 'user'), ['dealer', 'organization'], true) ? 'organization' : 'user',
            'defaultAccountType' => in_array($request->query('account_type', $request->query('role', 'user')), ['dealer', 'organization'], true) ? 'organization' : 'user',
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $cap = app(\App\Services\CaptchaService::class)->verify($request, 'register');
        if (! $cap['passed']) {
            return back()->withInput()->withErrors(['captcha' => $cap['message']]);
        }

        $rawAccountType = trim((string) ($request->input('account_type') ?: $request->input('role', 'user')));
        $resolvedRole = in_array($rawAccountType, ['dealer', 'organization'], true) ? 'organization' : 'user';

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:191|unique:users,email',
            'phone' => 'required|string|min:9|max:24',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'nullable|in:user,dealer,organization',
            'account_type' => 'nullable|in:user,dealer,organization',
            'organization_name' => 'nullable|string|max:160',
            'county' => 'nullable|string|max:80',
            'referral_code' => 'nullable|string|max:32',
        ]);

        if ($resolvedRole === 'organization' && empty($data['organization_name'])) {
            return back()->withInput()->withErrors(['organization_name' => 'Business or organization name is required for business accounts.']);
        }

        $referrerId = null;
        if (! empty($data['referral_code'])) {
            $referrerId = User::query()->where('referral_code', strtoupper(trim($data['referral_code'])))->value('id');
        }

        $organizationName = $resolvedRole === 'organization' ? trim((string) $data['organization_name']) : null;

        $user = User::query()->create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => trim($data['phone']),
            'whatsapp_number' => preg_replace('/\D+/', '', $data['phone']),
            'password' => Hash::make($data['password']),
            'role' => $resolvedRole,
            'account_category' => $resolvedRole,
            'organization_name' => $organizationName,
            'slug' => $organizationName ? Str::slug($organizationName).'-'.Str::lower(Str::random(4)) : null,
            'county' => ($data['county'] ?? '') ?: 'Nairobi',
            'status' => 'active',
            'is_verified' => false,
            'kyc_status' => $resolvedRole === 'organization' ? 'pending' : 'unverified',
            'referral_code' => 'RMT'.strtoupper(Str::random(6)),
            'referred_by' => $referrerId,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        // Attribute Sales Agent referral (?ref= cookie, session or explicit referral_code input)
        try {
            app(\App\Services\SalesAgentService::class)->attributeSignup(
                $user,
                $request->input('referral_code') ? (string) $request->input('referral_code') : null,
                $request
            );
        } catch (\Throwable) {
        }

        Auth::login($user);
        $request->session()->regenerate();

        // Dispatch ONE unified 6-digit code to BOTH email AND phone (Vertext single-recipient /v1/sms/send, NEVER bulk!)
        $otp = $this->verificationService->sendUnifiedCode($user);

        AuditLog::record('user.registered', "New {$user->role} registered: {$user->email} (OTP via email + {$otp->sms_provider} single SMS)", $user);

        // Stay on unified verification page with 6-digit code input (auto-redirects to dashboard upon verification)
        return redirect()->route('verification.notice')
            ->with('status', 'We sent the same 6-digit verification code to both your email and phone number. Enter the code from whichever arrives first to verify your account.');
    }

    /**
     * Unified 6-digit account verification page (same page for email OR phone code — never splits into two steps).
     */
    public function showVerifyAccount(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->isAccountVerified()) {
            return redirect()->route($user->dashboardRouteName());
        }

        $latestCode = $user->verificationCodes()->whereNull('verified_at')->latest('id')->first();
        $deliveryMessage = $latestCode
            ? $this->verificationService->describeDelivery($latestCode)
            : 'Enter the 6-digit verification code sent to your phone or email.';

        return view('auth.verify-account', [
            'user' => $user,
            'latestCode' => $latestCode,
            'deliveryMessage' => $deliveryMessage,
            'phoneOtpEnabled' => $this->verificationService->isPhoneOtpEnabled(),
            'emailOtpEnabled' => $this->verificationService->isEmailOtpEnabled(),
            'activeSmsProvider' => (string) Setting::getValue('sms.active_provider', 'vertext'),
        ]);
    }

    /**
     * Validate the 6-digit code (from either email OR SMS) and redirect straight to role dashboard.
     */
    public function verifyAccountCode(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Session expired. Please sign in again.'], 401)
                : redirect()->route('login');
        }

        $data = $request->validate([
            'code' => 'required|string|min:6|max:10',
        ]);

        $result = $this->verificationService->verifyCode($user, $data['code']);

        if (! $result['verified']) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $result['message']], 422);
            }

            return back()->withInput()->withErrors(['code' => $result['message']]);
        }

        AuditLog::record('user.verified', "Account verified via unified 6-digit OTP: {$user->email}", $user);
        $target = route($user->dashboardRouteName());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Account verified! Redirecting to your dashboard...',
                'redirect_url' => $target,
            ]);
        }

        return redirect($target)
            ->with('success', 'Your account is now verified! Welcome to your dashboard.');
    }

    /**
     * Resend the SAME fresh 6-digit code to both email and phone (single-recipient SMS).
     */
    public function resendVerificationCode(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        if ($user->isAccountVerified()) {
            $target = route($user->dashboardRouteName());

            return $request->expectsJson()
                ? response()->json(['success' => true, 'redirect_url' => $target])
                : redirect($target);
        }

        $key = 'otp-resend:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $wait = RateLimiter::availableIn($key);
            $msg = "Please wait {$wait} seconds before requesting another 6-digit code.";

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 429)
                : back()->withErrors(['code' => $msg]);
        }
        RateLimiter::hit($key, 90);

        $preferred = $request->input('channel');
        $preferred = in_array($preferred, ['sms', 'email'], true) ? $preferred : null;
        $record = $this->verificationService->sendUnifiedCode($user, $preferred);
        $okMsg = $this->verificationService->describeDelivery($record);

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'channel' => $record->primary_channel,
                'fallback_reason' => $record->fallback_reason,
                'message' => $okMsg,
            ])
            : back()->with('status', $okMsg);
    }

    /**
     * Switch active OTP verification channel between Phone SMS OTP and Email OTP.
     */
    public function switchVerificationChannel(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        if ($user->isAccountVerified()) {
            $target = route($user->dashboardRouteName());

            return $request->expectsJson()
                ? response()->json(['success' => true, 'redirect_url' => $target])
                : redirect($target);
        }

        $data = $request->validate([
            'channel' => 'required|in:email,sms',
        ]);

        $key = 'otp-switch:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $wait = RateLimiter::availableIn($key);
            $msg = "Please wait {$wait} seconds before switching verification channel again.";

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 429)
                : back()->withErrors(['code' => $msg]);
        }
        RateLimiter::hit($key, 90);

        $res = $this->verificationService->switchChannel($user, $data['channel']);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $res['success'],
                'channel' => $res['channel'],
                'message' => $res['message'],
            ], $res['success'] ? 200 : 422);
        }

        return $res['success']
            ? back()->with('status', $res['message'])
            : back()->withErrors(['code' => $res['message']]);
    }

    /**
     * Compatibility handler for signed /verify-email/{id}/{hash} links.
     */
    public function verifyEmailLink(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('verification.notice')->withErrors(['code' => 'Invalid verification link. Please enter your 6-digit code below.']);
        }

        $now = now();
        $user->forceFill([
            'email_verified_at' => $user->email_verified_at ?? $now,
            'phone_verified_at' => $user->phone ? ($user->phone_verified_at ?? $now) : null,
            'account_verified_at' => $now,
            'verification_channel' => 'email_link',
        ])->save();

        Auth::login($user);

        return redirect()->route($user->dashboardRouteName())
            ->with('success', 'Account verified successfully!');
    }

    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $cap = app(\App\Services\CaptchaService::class)->verify($request, 'forgot_password');
        if (! $cap['passed']) {
            return back()->withInput()->withErrors(['captcha' => $cap['message']]);
        }

        $data = $request->validate(['email' => 'required|email']);
        $normalizedEmail = strtolower(trim((string) $data['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if ($user) {
            $token = Str::random(64);
            $tokenEmail = strtolower(trim((string) $user->email));
            DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$tokenEmail])->delete();
            DB::table('password_reset_tokens')->insert([
                'email' => $tokenEmail,
                'token' => Hash::make($token),
                'created_at' => now(),
            ]);

            $baseUrl = rtrim(\App\Support\SiteUrl::baseUrl($request), '/');
            $resetUrl = $baseUrl.'/reset-password/'.urlencode($token).'?email='.urlencode($tokenEmail);
            $site = \App\Support\BrandingConfig::site();
            $brandName = $site['trade_name'] ?? \App\Support\SiteUrl::host($request);
            $subject = "Reset Your {$brandName} Password";

            $pixelUrl = null;
            try {
                $tracker = app(\App\Services\EmailTrackingService::class);
                $trackLog = $tracker->registerOutbound($user->email, $subject, 'password_reset');
                $pixelUrl = $tracker->pixelUrl($trackLog);
            } catch (Throwable) {
            }

            $viewData = [
                'user' => $user,
                'recipientEmail' => $user->email,
                'resetUrl' => $resetUrl,
                'brandName' => $brandName,
                'expiresMinutes' => 60,
                'trackingPixelUrl' => $pixelUrl,
            ];

            $sent = false;
            $lastError = null;
            try {
                if (config('mail.default') === 'smtp' && method_exists(Mail::getFacadeRoot(), 'purge')) {
                    Mail::purge('smtp');
                }
                Mail::send('emails.password-reset', $viewData, static function ($msg) use ($user, $subject): void {
                    $msg->to($user->email)->subject($subject);
                });
                $sent = true;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
                // Hostinger & strict SMTP servers reject From addresses that differ from authenticated smtp.username
                $smtpUser = trim((string) config('mail.mailers.smtp.username', ''));
                $curFrom = strtolower(trim((string) config('mail.from.address', '')));
                $fromName = trim((string) config('mail.from.name', $site['company_legal_name'] ?? $brandName));
                if ($smtpUser !== '' && filter_var($smtpUser, FILTER_VALIDATE_EMAIL) && strtolower($smtpUser) !== $curFrom) {
                    try {
                        Mail::send('emails.password-reset', $viewData, static function ($msg) use ($user, $subject, $smtpUser, $fromName, $site): void {
                            $msg->from($smtpUser, $fromName)->to($user->email)->subject($subject);
                            if (! empty($site['email_support']) && filter_var($site['email_support'], FILTER_VALIDATE_EMAIL)) {
                                $msg->replyTo($site['email_support'], $fromName);
                            }
                        });
                        $sent = true;
                    } catch (Throwable $retryErr) {
                        $lastError = $retryErr->getMessage();
                    }
                }
            }

            if (! $sent) {
                \Illuminate\Support\Facades\Log::warning('Password reset email dispatch failed', [
                    'email' => $user->email,
                    'mailer' => config('mail.default'),
                    'smtp_host' => config('mail.mailers.smtp.host'),
                    'smtp_port' => config('mail.mailers.smtp.port'),
                    'from' => config('mail.from.address'),
                    'error' => $lastError,
                ]);

                return back()->withInput()->withErrors([
                    'email' => 'We could not deliver the reset email right now due to mail server settings. Please try again shortly or contact support.',
                ]);
            }
        }

        return back()->with('status', 'If that email is registered, a password reset link has been sent to your inbox (check spam/junk if it does not arrive within 2 minutes).');
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $cap = app(\App\Services\CaptchaService::class)->verify($request, 'reset_password');
        if (! $cap['passed']) {
            return back()->withInput($request->only('email'))->withErrors(['captcha' => $cap['message']]);
        }

        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $normalizedEmail = strtolower(trim((string) $data['email']));
        $row = DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
        if (! $row || ! Hash::check($data['token'], $row->token)) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Invalid or expired password reset link. Please request a new one.']);
        }

        if (! empty($row->created_at) && \Illuminate\Support\Carbon::parse($row->created_at)->addMinutes(60)->isPast()) {
            DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$normalizedEmail])->delete();

            return back()->withInput($request->only('email'))->withErrors(['email' => 'This password reset link has expired (valid for 60 minutes). Please request a fresh one.']);
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
        if (! $user) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'No account matches that email address.']);
        }

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();
        DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$normalizedEmail])->delete();

        $loginRoute = $this->isStrictAdminRole($user)
            ? 'admin.login'
            : ($this->isStrictSupportRole($user) ? 'support.login' : 'login');

        // Send branded confirmation email (non-blocking if SMTP fails)
        try {
            $site = \App\Support\BrandingConfig::site();
            $brandName = $site['trade_name'] ?? \App\Support\SiteUrl::host($request);
            $subject = "Your {$brandName} Password Was Updated";
            $loginUrl = rtrim(\App\Support\SiteUrl::baseUrl($request), '/').route($loginRoute, [], false);
            $viewData = [
                'user' => $user,
                'recipientEmail' => $user->email,
                'brandName' => $brandName,
                'loginUrl' => $loginUrl,
                'changedAt' => now()->format('d M Y, H:i').' EAT',
                'ipAddress' => (string) ($request->ip() ?? ''),
            ];
            try {
                Mail::send('emails.password-reset-confirmation', $viewData, static function ($msg) use ($user, $subject): void {
                    $msg->to($user->email)->subject($subject);
                });
            } catch (Throwable) {
                $smtpUser = trim((string) config('mail.mailers.smtp.username', ''));
                $fromName = trim((string) config('mail.from.name', $site['company_legal_name'] ?? $brandName));
                if ($smtpUser !== '' && filter_var($smtpUser, FILTER_VALIDATE_EMAIL)) {
                    Mail::send('emails.password-reset-confirmation', $viewData, static function ($msg) use ($user, $subject, $smtpUser, $fromName): void {
                        $msg->from($smtpUser, $fromName)->to($user->email)->subject($subject);
                    });
                }
            }
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Password reset confirmation email failed', ['email' => $user->email, 'error' => $e->getMessage()]);
        }

        return redirect()->route($loginRoute)->with('status', 'Password updated successfully! Sign in with your new password.');
    }

    public function showConfirmPassword(): View
    {
        return view('auth.confirm-password');
    }

    public function confirmPassword(Request $request): RedirectResponse
    {
        $request->validate(['password' => 'required|string']);
        if (! Hash::check($request->password, (string) $request->user()?->password)) {
            return back()->withErrors(['password' => 'Incorrect password.']);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        $intended = $request->session()->pull('url.intended');
        $target = \App\Support\SiteUrl::safeIntendedUrl(
            is_string($intended) ? $intended : null,
            route($request->user()->dashboardRouteName()),
            $request
        );

        return redirect()->to($target);
    }

    public function showTwoFactorChallenge(): View
    {
        return view('auth.two-factor-challenge');
    }

    public function verifyTwoFactorChallenge(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|string|min:6|max:12']);
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $result = $this->verificationService->verifyCode($user, $data['code']);
        if (! $result['verified']) {
            return back()->withErrors(['code' => 'Invalid two-factor authentication code.']);
        }

        $request->session()->put('auth.two_factor_passed', true);

        $intended = $request->session()->pull('url.intended');
        $target = \App\Support\SiteUrl::safeIntendedUrl(
            is_string($intended) ? $intended : null,
            route($user->dashboardRouteName()),
            $request
        );

        return redirect()->to($target);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        $redirectRoute = 'home';
        if ($user && $this->isStrictAdminRole($user)) {
            $redirectRoute = 'admin.login';
        } elseif ($user && $this->isStrictSupportRole($user)) {
            $redirectRoute = 'support.login';
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($redirectRoute)->with('info', 'You have been signed out.');
    }

    public function dashboardRedirect(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return redirect()->route($user->dashboardRouteName());
    }
}
