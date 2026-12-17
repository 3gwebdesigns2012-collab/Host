<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Models\SalesAgentSetting;
use App\Services\SalesAgentService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class TrackReferralAndPasswordPolicyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Track ?ref=CODE cookie & UTM params (first-click vs last-click attribution)
        if ($request->isMethod('GET') && $request->filled('ref')) {
            try {
                if (Schema::hasTable('sales_agent_profiles')) {
                    $code = strtoupper(trim((string) $request->query('ref')));
                    if ($code !== '' && strlen($code) <= 40) {
                        $settings = Schema::hasTable('sales_agent_settings')
                            ? SalesAgentSetting::current()
                            : null;
                        $model = $settings?->attribution_model ?? 'last_click';
                        $days = max(1, min(365, (int) ($settings?->cookie_duration_days ?? 90)));

                        $hasExisting = $request->hasCookie(SalesAgentService::REF_COOKIE);
                        if ($model === 'last_click' || ! $hasExisting) {
                            $agent = app(SalesAgentService::class)->recordClick($code, $request);
                            if ($agent) {
                                $payload = json_encode([
                                    'code' => $agent->referral_code,
                                    'utm_source' => $request->query('utm_source'),
                                    'utm_medium' => $request->query('utm_medium'),
                                    'utm_campaign' => $request->query('utm_campaign'),
                                    'landing_page' => '/'.ltrim($request->path(), '/'),
                                    'at' => now()->toIso8601String(),
                                ]);
                                Cookie::queue(SalesAgentService::REF_COOKIE, $payload, $days * 24 * 60);
                                session(['kad_sales_ref_meta' => $payload]);
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Never break page render for tracking hiccups
            }
        }

        // 2. Enforce first-login 6-digit OTP verification gate (e.g. auto-created career applicants)
        $user = $request->user();
        if ($user && ! empty($user->must_confirm_otp_on_first_login) && ! $request->expectsJson()) {
            $otpAllowed = $request->routeIs(
                'account.first-login-otp',
                'account.first-login-otp.verify',
                'account.first-login-otp.resend',
                'logout',
                'welcome.pixel',
            );
            if (! $otpAllowed && ! $request->is('logout', 'account/first-login-otp*', 'track/*')) {
                return redirect()->route('account.first-login-otp');
            }
        }

        // 3. Enforce forced password change for newly admin-created / applicant-created accounts
        if ($user && ! empty($user->must_change_password) && ! $request->expectsJson()) {
            $allowed = $request->routeIs(
                'account.force-password',
                'account.force-password.update',
                'account.first-login-otp',
                'account.first-login-otp.verify',
                'account.first-login-otp.resend',
                'logout',
                'welcome.pixel',
            );
            if (! $allowed && ! $request->is('logout', 'account/force-password*', 'account/first-login-otp*', 'track/*')) {
                return redirect()->route('account.force-password');
            }
        }

        // 4. Redirect unverified Sales Agents straight to the verification payment window
        //    when entering working portal routes (after OTP & password are confirmed)
        if ($user && ! $user->isAdmin() && $user->role === 'sales_agent' && ! $request->expectsJson()) {
            $inPortal = $request->is('portal/sales-agent', 'portal/sales-agent/*');
            $verifyAllowed = $request->routeIs(
                'sales-agent.verify',
                'sales-agent.verify.submit',
                'sales-agent.wallet',
                'sales-agent.wallet.statement',
                'sales-agent.wallet.export',
            );
            if ($inPortal && ! $verifyAllowed) {
                try {
                    $redirectUrl = app(\App\Services\CareerFeeAndOnboardingService::class)->pendingVerificationRedirectUrl($user);
                    if ($redirectUrl) {
                        return redirect($redirectUrl)
                            ->with('info', 'Please complete your quick account verification payment below. Your account will auto-verify immediately and 100% of the fee will be redeposited into your wallet.');
                    }
                } catch (\Throwable) {
                }
            }
        }

        return $next($request);
    }
}
