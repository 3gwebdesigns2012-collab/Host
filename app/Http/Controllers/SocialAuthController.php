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
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Dynamic Social Login (Google, Facebook, Apple) powered by admin-editable DB settings.
 */
class SocialAuthController extends Controller
{
    protected array $allowed = ['google', 'facebook', 'apple'];

    public function redirect(string $provider): RedirectResponse
    {
        $provider = strtolower($provider);
        if (! in_array($provider, $this->allowed, true)) {
            abort(404);
        }

        if (! (bool) Setting::getValue("social.{$provider}_enabled", false)) {
            return redirect()->route('login')->withErrors([
                'email' => ucfirst($provider).' login is currently disabled by the site administrator.',
            ]);
        }

        $clientId = (string) Setting::getValue("social.{$provider}_client_id", '');
        $clientSecret = (string) Setting::getValue("social.{$provider}_client_secret", '');
        $rawRedirect = trim((string) Setting::getValue("social.{$provider}_redirect_uri", ''));
        $redirectUri = $rawRedirect !== ''
            ? \App\Support\SiteUrl::expandPlaceholders($rawRedirect, \App\Support\SiteUrl::baseUrl(), true)
            : \App\Support\SiteUrl::baseUrl()."/auth/{$provider}/callback";

        if ($clientId === '' || $clientSecret === '') {
            return redirect()->route('login')->withErrors([
                'email' => ucfirst($provider).' OAuth credentials are not yet configured in Admin → Social Logins.',
            ]);
        }

        if (! class_exists(\Laravel\Socialite\Facades\Socialite::class)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Run `composer require laravel/socialite` on the server to activate OAuth redirection.',
            ]);
        }

        Config::set("services.{$provider}", [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect' => $redirectUri,
        ]);

        return \Laravel\Socialite\Facades\Socialite::driver($provider)->redirect();
    }

    public function callback(string $provider): RedirectResponse
    {
        $provider = strtolower($provider);
        if (! in_array($provider, $this->allowed, true)) {
            abort(404);
        }

        if (! class_exists(\Laravel\Socialite\Facades\Socialite::class)) {
            return redirect()->route('login')->withErrors(['email' => 'Socialite package is not installed.']);
        }

        try {
            $socialUser = \Laravel\Socialite\Facades\Socialite::driver($provider)->user();
            $email = strtolower((string) $socialUser->getEmail());

            if ($email === '') {
                return redirect()->route('login')->withErrors(['email' => 'No email returned by '.ucfirst($provider).'.']);
            }

            $user = User::withTrashed()->where('email', $email)->first();

            if (! $user) {
                $user = User::query()->create([
                    'name' => $socialUser->getName() ?: explode('@', $email)[0],
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'role' => 'user',
                    'avatar' => $socialUser->getAvatar(),
                    'oauth_provider' => $provider,
                    'oauth_provider_id' => (string) $socialUser->getId(),
                    'status' => 'active',
                    'county' => 'Nairobi',
                    'referral_code' => 'RMT'.strtoupper(Str::random(6)),
                    'email_verified_at' => now(),
                    'account_verified_at' => now(),
                    'verification_channel' => 'social_'.$provider,
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ]);
            } else {
                if ($user->isRestricted()) {
                    return redirect()->route('login')->withErrors(['email' => 'Your account is suspended or banned.']);
                }
                if ($user->trashed()) {
                    $user->restore();
                }
                $user->forceFill([
                    'oauth_provider' => $provider,
                    'oauth_provider_id' => (string) $socialUser->getId(),
                    'avatar' => $user->avatar ?: $socialUser->getAvatar(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    'account_verified_at' => $user->account_verified_at ?? now(),
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ])->save();
            }

            Auth::login($user, true);
            AuditLog::record('user.social_login', "Signed in via {$provider}: {$user->email}", $user);

            return redirect()->intended(route($user->dashboardRouteName()));
        } catch (Throwable $e) {
            return redirect()->route('login')->withErrors([
                'email' => ucfirst($provider).' authentication failed: '.$e->getMessage(),
            ]);
        }
    }
}
