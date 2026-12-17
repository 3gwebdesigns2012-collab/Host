<?php
namespace App\Services\Auth\Social;

use Illuminate\Support\Facades\Http;

/**
 * Facebook Login: authorization-code flow against the Graph API. The version is pinned in the URL, as Meta requires;
 * v25.0 (February 2026) is supported until July 2028.
 *
 * Facebook does not say whether it has verified the e-mail address it returns (and may return none at all), so an
 * identity from Facebook is never linked to an existing account by e-mail alone: see SocialLoginService.
 */
final class FacebookProvider extends SocialProvider
{
    private const VERSION = 'v25.0';
    private const AUTHORIZE = 'https://www.facebook.com/'.self::VERSION.'/dialog/oauth';
    private const TOKEN = 'https://graph.facebook.com/'.self::VERSION.'/oauth/access_token';
    private const PROFILE = 'https://graph.facebook.com/'.self::VERSION.'/me';

    public function key(): string
    {
        return 'facebook';
    }

    public function label(): string
    {
        return 'Facebook';
    }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'App ID', 'type' => 'text', 'secret' => false, 'hint' => 'The App ID shown at the top of the app dashboard.'],
            ['key' => 'client_secret', 'label' => 'App secret', 'type' => 'password', 'secret' => true, 'hint' => 'App dashboard → App settings → Basic → App secret.'],
        ];
    }

    public function setup(): string
    {
        return 'Meta for Developers → My Apps → Create App → "Authenticate and request data from users with Facebook Login" → Facebook Login → Settings. Add the callback URL below under "Valid OAuth Redirect URIs" and turn the app live.';
    }

    public function authorizeUrl(array $config, array $flow, string $redirectUri): string
    {
        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'email,public_profile',
            'state' => $flow['state'],
        ]);
        return self::AUTHORIZE.'?'.$query;
    }

    public function identity(array $config, array $callback, array $flow, string $redirectUri): SocialIdentity
    {
        $response = Http::acceptJson()->timeout(15)->get(self::TOKEN, [
            'client_id' => $config['client_id'],
            'client_secret' => (string)($config['secrets']['client_secret'] ?? ''),
            'redirect_uri' => $redirectUri,
            'code' => (string)($callback['code'] ?? ''),
        ]);
        if (! $response->successful()) { throw new SocialAuthException('Facebook refused the authorization code (HTTP '.$response->status().').'); }
        $tokens = $response->json();
        if (! is_array($tokens) || ! is_string($tokens['access_token'] ?? null) || $tokens['access_token'] === '') { throw new SocialAuthException('Facebook did not return an access token.'); }
        $profile = SocialHttp::profile(self::PROFILE, (string)$tokens['access_token'], ['fields' => 'id,name,email,picture.type(large)']);
        return SocialIdentity::make('facebook', $profile['id'] ?? null, $profile['email'] ?? null, false, $profile['name'] ?? null, $profile['picture']['data']['url'] ?? null, $profile);
    }
}
