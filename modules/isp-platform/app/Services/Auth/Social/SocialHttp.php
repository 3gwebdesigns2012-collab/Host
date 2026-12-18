<?php
namespace App\Services\Auth\Social;

use Illuminate\Support\Facades\Http;

/**
 * The two calls every provider makes after the browser comes back: exchange the authorization code for an access
 * token, and read the profile. Each one fails with a SocialAuthException rather than returning a half-answer.
 */
final class SocialHttp
{
    /** @return array<string,mixed> */
    public static function token(string $url, array $form): array
    {
        $response = Http::asForm()->acceptJson()->timeout(15)->post($url, $form);
        if (! $response->successful()) { throw new SocialAuthException('The provider refused the authorization code (HTTP '.$response->status().').'); }
        $json = $response->json();
        if (! is_array($json) || ! is_string($json['access_token'] ?? null) || $json['access_token'] === '') { throw new SocialAuthException('The provider did not return an access token.'); }
        return $json;
    }

    /** @return array<string,mixed> */
    public static function profile(string $url, string $accessToken, array $query = []): array
    {
        $response = Http::withToken($accessToken)->acceptJson()->timeout(15)->get($url, $query);
        if (! $response->successful()) { throw new SocialAuthException('The provider did not return the profile (HTTP '.$response->status().').'); }
        $json = $response->json();
        if (! is_array($json)) { throw new SocialAuthException('The provider returned an unreadable profile.'); }
        return $json;
    }
}
