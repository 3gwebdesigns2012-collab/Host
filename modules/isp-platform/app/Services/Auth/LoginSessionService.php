<?php
namespace App\Services\Auth;

use App\Models\User;
use App\Services\Platform\FeatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Opens a console session for a user whose identity has just been proven - by a password, by a social provider, or
 * by any other factor added later. Password sign-in and social sign-in both end here, so two-factor, the
 * workspace's mandatory two-factor rule and the sign-in / session records apply to both in exactly the same way.
 */
final class LoginSessionService
{
    /**
     * @param object $user a row of the users table
     * @param string $surface 'login' for a password sign-in, 'social' for a provider sign-in (names the token)
     * @param string|null $identifier what the sign-in was attempted with (the e-mail address); defaults to the user's
     * @return array{0:int,1:array<string,mixed>} HTTP status and JSON body
     */
    public function issue(Request $request, object $user, string $surface = 'login', ?string $identifier = null): array
    {
        $identifier ??= (string)$user->email;
        // A second factor is never skipped: the caller gets a five-minute challenge, not a token.
        if ($user->two_factor_enabled) {
            $challenge = Str::random(48);
            DB::table('mfa_challenges')->insert(['user_id' => $user->id, 'challenge_hash' => hash('sha256', $challenge), 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now()]);
            return [202, ['mfa_required' => true, 'challenge' => $challenge]];
        }
        $model = User::findOrFail($user->id);
        $membership = DB::table('reseller_members')->where('user_id', $user->id)->orderBy('id')->first();
        // A reseller workspace may make two-factor mandatory (opt-in setting, default off): the member gets an enrolment-only token.
        if (! $user->two_factor_enabled && $membership && (bool)DB::table('resellers')->where('id', $membership->reseller_id)->value('require_2fa')) {
            return [200, ['token' => $model->createToken('2fa-enrolment', ['2fa:enrol'])->plainTextToken, 'token_type' => 'Bearer', 'two_factor_enrolment_required' => true, 'redirect' => '/isp/security', 'message' => 'Your workspace requires two-factor authentication. Enrol it on the security page to continue.']];
        }
        $issued = $model->createToken($surface === 'social' ? 'social-login' : 'web-login');
        FeatureService::recordLogin((int)$user->id, 'login', $membership ? (int)$membership->reseller_id : null, $identifier);
        FeatureService::recordSession((int)$user->id, 'reseller', (int)$issued->accessToken->id);
        return [200, ['token' => $issued->plainTextToken, 'token_type' => 'Bearer', 'redirect' => $model->role === 'main_admin' ? ($model->two_factor_enabled ? '/admin' : '/security') : '/dashboard']];
    }
}
