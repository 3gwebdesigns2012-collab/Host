<?php
namespace App\Services\Auth\Social;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Sign in with Apple (web): the browser is sent to Apple and Apple POSTs the authorization code back
 * (response_mode=form_post), so the callback route answers POST as well as GET.
 *
 * There is no profile endpoint. The identity comes from the id_token Apple returns at the token endpoint, whose
 * RS256 signature is verified against Apple's public keys; the person's name is sent only with the very first
 * authorization, in the callback's "user" field.
 *
 * The client secret is not a fixed string: it is a short-lived ES256 JWT signed with the team's .p8 key, minted for
 * every exchange (Apple accepts at most six months).
 */
final class AppleProvider extends SocialProvider
{
    public const JWKS_CACHE_KEY = 'social:apple:jwks';

    private const AUTHORIZE = 'https://appleid.apple.com/auth/authorize';
    private const TOKEN = 'https://appleid.apple.com/auth/token';
    private const KEYS = 'https://appleid.apple.com/auth/keys';
    private const ISSUER = 'https://appleid.apple.com';
    private const JWKS_SECONDS = 3600;

    public function key(): string
    {
        return 'apple';
    }

    public function label(): string
    {
        return 'Apple';
    }

    public function fields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Services ID', 'type' => 'text', 'secret' => false, 'hint' => 'The Services ID created for this website, e.g. com.example.web.'],
            ['key' => 'team_id', 'label' => 'Team ID', 'type' => 'text', 'secret' => false, 'hint' => 'Apple Developer account → Membership → Team ID.'],
            ['key' => 'key_id', 'label' => 'Key ID', 'type' => 'text', 'secret' => false, 'hint' => 'The Key ID of the Sign in with Apple key.'],
            ['key' => 'private_key', 'label' => 'Private key (.p8)', 'type' => 'textarea', 'secret' => true, 'hint' => 'The whole contents of the .p8 file, including the BEGIN and END lines.'],
        ];
    }

    public function setup(): string
    {
        return 'Apple Developer account → Certificates, Identifiers & Profiles → Identifiers → create a Services ID with "Sign in with Apple", add this website under Domains and the callback URL below as a Return URL. Then Keys → create a key with "Sign in with Apple" and download the .p8 (it downloads once).';
    }

    public function authorizeUrl(array $config, array $flow, string $redirectUri): string
    {
        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'response_mode' => 'form_post',
            'scope' => 'name email',
            'state' => $flow['state'],
            'nonce' => $flow['nonce'],
        ]);
        return self::AUTHORIZE.'?'.$query;
    }

    public function identity(array $config, array $callback, array $flow, string $redirectUri): SocialIdentity
    {
        $clientId = (string)$config['client_id'];
        $now = time();
        $clientSecret = Jwt::signEs256([
            'iss' => (string)($config['options']['team_id'] ?? ''),
            'iat' => $now,
            'exp' => $now + 300,
            'aud' => self::ISSUER,
            'sub' => $clientId,
        ], self::privateKey((string)($config['secrets']['private_key'] ?? '')), (string)($config['options']['key_id'] ?? ''));

        $tokens = SocialHttp::token(self::TOKEN, [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code' => (string)($callback['code'] ?? ''),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ]);
        if (! is_string($tokens['id_token'] ?? null) || $tokens['id_token'] === '') { throw new SocialAuthException('Apple did not return an identity token.'); }

        $claims = $this->claims($tokens['id_token'], $clientId, (string)$flow['nonce']);
        $name = null;
        $user = json_decode((string)($callback['user'] ?? ''), true);
        if (is_array($user) && is_array($user['name'] ?? null)) {
            $name = trim((string)($user['name']['firstName'] ?? '').' '.(string)($user['name']['lastName'] ?? ''));
        }
        return SocialIdentity::make('apple', $claims['sub'] ?? null, $claims['email'] ?? null, filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN), $name, null, $claims);
    }

    /**
     * Verify the id_token: signature against Apple's JWKS, issuer, audience (our Services ID), expiry and the
     * nonce of this sign-in. A key Apple has just rotated is picked up by asking for the JWKS once more.
     *
     * @return array<string,mixed>
     * @throws SocialAuthException
     */
    private function claims(string $idToken, string $clientId, string $nonce): array
    {
        try {
            $claims = Jwt::verifyRs256($idToken, $this->jwks(false));
        } catch (SocialAuthException) {
            $claims = Jwt::verifyRs256($idToken, $this->jwks(true));
        }
        if (($claims['iss'] ?? '') !== self::ISSUER) { throw new SocialAuthException('The identity token was issued by someone other than Apple.'); }
        $audience = $claims['aud'] ?? '';
        if (! (is_array($audience) ? in_array($clientId, $audience, true) : hash_equals($clientId, (string)$audience))) { throw new SocialAuthException('The identity token was issued for another application.'); }
        if ((int)($claims['exp'] ?? 0) <= time()) { throw new SocialAuthException('The identity token has expired.'); }
        if ($nonce === '' || ! hash_equals($nonce, (string)($claims['nonce'] ?? ''))) { throw new SocialAuthException('The identity token does not belong to this sign-in.'); }
        return $claims;
    }

    /**
     * Apple's public keys, cached for an hour.
     *
     * @return array<string,mixed>
     * @throws SocialAuthException
     */
    private function jwks(bool $fresh): array
    {
        if ($fresh) { Cache::forget(self::JWKS_CACHE_KEY); }
        $keys = Cache::remember(self::JWKS_CACHE_KEY, self::JWKS_SECONDS, static function (): array {
            $response = Http::acceptJson()->timeout(10)->get(self::KEYS);
            $json = $response->successful() ? $response->json() : null;
            if (! is_array($json) || ! is_array($json['keys'] ?? null) || $json['keys'] === []) { throw new SocialAuthException('Apple\'s public keys could not be read.'); }
            return $json;
        });
        return is_array($keys) ? $keys : [];
    }

    /**
     * The administrator pastes the .p8 file. It may arrive with real line breaks, with the literal characters \n
     * (a single-line copy), or as the bare base64 body.
     */
    public static function privateKey(string $pasted): string
    {
        $key = trim(str_replace(['\\r\\n', '\\n', "\r\n", "\r"], "\n", $pasted));
        if ($key !== '' && ! str_contains($key, '-----BEGIN')) {
            $key = "-----BEGIN PRIVATE KEY-----\n".chunk_split((string)preg_replace('/\s+/', '', $key), 64, "\n")."-----END PRIVATE KEY-----\n";
        }
        return $key;
    }
}
