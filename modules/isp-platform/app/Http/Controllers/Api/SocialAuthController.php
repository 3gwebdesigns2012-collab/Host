<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\Social\SocialAuthException;
use App\Services\Auth\SocialLoginService;
use Illuminate\Http\Request;

/**
 * Social sign-in (Google, Facebook, Apple) for the reseller console, and the connected accounts of a signed-in user.
 * The administrator's keys live in AdminSocialLoginController; everything here is what a visitor or a reseller uses.
 */
final class SocialAuthController extends Controller
{
    /** The providers currently offered on the sign-in page. */
    public function providers(SocialLoginService $social)
    {
        return response()->json(['providers' => $social->available()]);
    }

    /** Send the browser to the provider. */
    public function redirect(Request $request, string $provider, SocialLoginService $social)
    {
        try {
            $url = $social->start($request, $provider);
        } catch (SocialAuthException) {
            return redirect()->to('/login?social_error=unavailable');
        }
        return redirect()->away($url);
    }

    /**
     * The provider's answer. Google and Facebook redirect here (GET); Apple posts the code back (POST), so the route
     * is registered for both verbs. The response is always a redirect on this site - never a page of its own.
     */
    public function callback(Request $request, string $provider, SocialLoginService $social)
    {
        return redirect()->to($social->complete($request, $provider));
    }

    /** Exchange the single-use ticket the callback handed to the browser for a console session. */
    public function finish(Request $request, SocialLoginService $social)
    {
        $data = $request->validate(['ticket' => 'required|string|min:32|max:128']);
        [$status, $body] = $social->finish($request, $data['ticket']);
        return response()->json($body, $status);
    }

    /** Signed in: where to go to connect a provider to this account. */
    public function linkIntent(Request $request, SocialLoginService $social)
    {
        $data = $request->validate(['provider' => 'required|string|in:'.implode(',', array_keys(SocialLoginService::registry()))]);
        abort_if($request->user()->role === 'main_admin', 403, 'Platform administrators sign in with their administrator account.');
        try {
            $url = $social->linkIntent($request, (int)$request->user()->id, $data['provider']);
        } catch (SocialAuthException) {
            return response()->json(['message' => 'This sign-in method is not available.'], 422);
        }
        return response()->json(['url' => $url]);
    }

    /** Signed in: the providers connected to this account and the ones that can be connected. */
    public function connections(Request $request, SocialLoginService $social)
    {
        return response()->json($social->connections((int)$request->user()->id));
    }

    /** Signed in: disconnect one of this account's providers. */
    public function disconnect(Request $request, int $id, SocialLoginService $social)
    {
        if (! $social->disconnect((int)$request->user()->id, $id)) {
            return response()->json(['message' => 'That connection does not exist.'], 404);
        }
        return response()->json(['disconnected' => true]);
    }
}
