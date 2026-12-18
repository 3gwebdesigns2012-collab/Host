<?php
namespace App\Services\Auth\Social;

/**
 * Google ("Sign in with Google"): OpenID Connect authorization-code flow with PKCE. The profile comes from the
 * userinfo endpoint over TLS with the access token, and Google states whether it has verified the e-mail address.
 */
final class GoogleProvider extends SocialProvider
{
    private const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN = 'https://oauth2.googleapis.com/token';
    private const USERINFO = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function key(): string
    {
        return 'google';
    }

    public function label(): string
    {
        return 'Google';
    }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'OAuth client ID', 'type' => 'text', 'secret' => false, 'hint' => 'Ends in apps.googleusercontent.com.'],
            ['key' => 'client_secret', 'label' => 'OAuth client secret', 'type' => 'password', 'secret' => true, 'hint' => 'Shown next to the client ID.'],
        ];
    }

    public function setup(): string
    {
        return 'Google Cloud console → APIs & Services → Credentials → Create credentials → OAuth client ID → Web application. Add the callback URL below under "Authorized redirect URIs".';
    }

    public function authorizeUrl(array $config, array $flow, string $redirectUri): string
    {
        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
            'code_challenge' => Jwt::base64UrlEncode(hash('sha256', (string)$flow['code_verifier'], true)),
            'code_challenge_method' => 'S256',
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);
        return self::AUTHORIZE.'?'.$query;
    }

    public function identity(array $config, array $callback, array $flow, string $redirectUri): SocialIdentity
    {
        $tokens = SocialHttp::token(self::TOKEN, [
            'client_id' => $config['client_id'],
            'client_secret' => (string)($config['secrets']['client_secret'] ?? ''),
            'code' => (string)($callback['code'] ?? ''),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
            'code_verifier' => (string)$flow['code_verifier'],
        ]);
        $profile = SocialHttp::profile(self::USERINFO, (string)$tokens['access_token']);
        return SocialIdentity::make('google', $profile['sub'] ?? null, $profile['email'] ?? null, filter_var($profile['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN), $profile['name'] ?? null, $profile['picture'] ?? null, $profile);
    }
}
