<?php

namespace App\Services\Payments;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One mobile-money aggregator described by config/aggregators.php (feature 7.13). Pure functions: body and header
 * construction from the profile templates, dotted-path lookup into provider payloads, and callback verification.
 * The profile is data, so adding a provider is a config entry, not a new service.
 */
final class AggregatorProfile
{
    /** @param array<string,mixed> $credentials @return array<string,mixed> */
    public static function credentialsFor(string $provider, ?string $encrypted): array
    {
        if (! $encrypted) { return []; }
        try { $decoded = json_decode(Crypt::decryptString($encrypted), true); } catch (\Throwable) { return []; }
        return is_array($decoded) ? $decoded : [];
    }

    public static function exists(string $provider): bool
    {
        return (bool) config('aggregators.'.$provider);
    }

    public static function name(string $provider): string
    {
        return (string) config('aggregators.'.$provider.'.name', ucfirst($provider));
    }

    /** @param array<string,mixed> $credentials */
    public static function baseUrl(string $provider, array $credentials): string
    {
        $environment = (string)($credentials['environment'] ?? 'sandbox');
        $base = config('aggregators.'.$provider.'.environments.'.$environment) ?? config('aggregators.'.$provider.'.environments.sandbox');
        if (! is_string($base) || $base === '') { throw new RuntimeException('No base URL configured for '.$provider); }
        return rtrim($base, '/');
    }

    /** Which credentials a reseller must store before the method can be used. @return string[] */
    public static function requiredCredentials(string $provider): array
    {
        $auth = (array) config('aggregators.'.$provider.'.collection.auth', []);
        $keys = [];
        if (($auth['type'] ?? '') === 'basic_token' || ($auth['type'] ?? '') === 'bearer') { $keys[] = (string)($auth['credential'] ?? ''); }
        if (($auth['type'] ?? '') === 'oauth2_client_credentials') { foreach ((array)($auth['credential'] ?? []) as $key) { $keys[] = (string)$key; } }
        foreach (Arr::dot((array) config('aggregators.'.$provider.'.collection.body', [])) as $value) {
            if (is_string($value) && preg_match('/^\{credential:([a-z_]+)\}$/', $value, $m) === 1) { $keys[] = $m[1]; }
        }
        // The callback signing secret is as mandatory as the API key: without it no event can be accepted.
        $signature = (array) config('aggregators.'.$provider.'.webhook.signature', []);
        if (! empty($signature['credential'])) { $keys[] = (string)$signature['credential']; }
        $keys = array_values(array_unique(array_filter($keys)));
        return $keys === [] ? ['api_key'] : $keys;
    }

    /** Render the profile's body template for one collection request. @param array<string,mixed> $credentials @return array<string,mixed> */
    public static function buildBody(string $provider, array $credentials, string $phone, string $amount, string $currency, string $reference, string $callback, ?string $email = null, ?string $channel = null): array
    {
        $vars = [
            '{amount}' => ctype_digit($amount) ? (int)$amount : $amount, '{phone}' => ltrim($phone, '+'), '{phone_local}' => '0'.substr(ltrim($phone, '+'), 3), '{phone_plus}' => '+'.ltrim($phone, '+'),
            '{currency}' => $currency, '{reference}' => $reference, '{callback}' => $callback, '{email}' => $email ?? (ltrim($phone, '+').'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'portal.netbill.co.ke')),
            '{channel_provider}' => $channel === 'airtel' ? 'atl' : 'mpesa', '{first_name}' => 'RemitOva', '{last_name}' => 'Customer',
        ];
        foreach ($credentials as $key => $value) { if (is_scalar($value)) { $vars['{credential:'.$key.'}'] = ctype_digit((string)$value) ? (int)$value : (string)$value; } }
        return self::render((array) config('aggregators.'.$provider.'.collection.body', []), $vars);
    }

    /** @param array<string,mixed> $template @param array<string,mixed> $vars @return array<string,mixed> */
    private static function render(array $template, array $vars): array
    {
        $out = [];
        foreach ($template as $key => $value) {
            $out[$key] = is_array($value) ? self::render($value, $vars) : (is_string($value) ? ($vars[$value] ?? $value) : $value);
        }
        return $out;
    }

    /** @param array<string,mixed> $credentials @return array<string,string> */
    public static function buildHeaders(string $provider, array $credentials): array
    {
        $auth = (array) config('aggregators.'.$provider.'.collection.auth', []);
        $headers = ['Accept' => 'application/json'];
        if (($auth['type'] ?? '') === 'bearer') { $headers['Authorization'] = 'Bearer '.($credentials[$auth['credential']] ?? ''); }
        elseif (($auth['type'] ?? '') === 'basic_token') { $headers['Authorization'] = 'Basic '.base64_encode(($credentials[$auth['credential']] ?? '').':'); }
        if (! empty($auth['content_type'])) { $headers['Content-Type'] = (string)$auth['content_type']; }
        return $headers;
    }

    /** First value found under any of the dotted candidate paths. @param array<string,mixed> $payload @return mixed */
    public static function first(array $payload, array $paths)
    {
        foreach ($paths as $path) {
            $value = Arr::get($payload, $path);
            if ($value !== null && $value !== '') { return $value; }
        }
        return null;
    }

    /** Map a provider status string to a platform payment state through the profile's status_map (case-insensitive). */
    public static function state(string $provider, $status): ?string
    {
        if ($status === null || $status === '') { return null; }
        $map = (array) config('aggregators.'.$provider.'.webhook.status_map', []);
        foreach ($map as $key => $state) {
            if (is_string($key) ? strcasecmp($key, (string)$status) === 0 : (string)$key === (string)$status) {
                return $state === 'succeeded' || $state === 'failed' || $state === 'processing' || $state === 'reversed' ? $state : null;
            }
        }
        return null;
    }

    /**
     * Authenticate an inbound callback according to the profile's signature scheme.
     * @param array<string,string> $headers lower-cased header map @param array<string,mixed> $credentials
     */
    public static function verifyCallback(string $provider, string $rawBody, array $headers, array $query, array $credentials): bool
    {
        $scheme = (string) config('aggregators.'.$provider.'.webhook.signature.scheme', 'none');
        $secret = (string)($credentials[config('aggregators.'.$provider.'.webhook.signature.credential', 'webhook_secret')] ?? '');
        if ($secret === '') { return false; }
        switch ($scheme) {
            case 'hmac_sha256_body':
            case 'hmac_sha512_body':
                $header = strtolower((string) config('aggregators.'.$provider.'.webhook.signature.header', ''));
                $provided = (string)($headers[$header] ?? '');
                if ($provided === '') { return false; }
                $algo = $scheme === 'hmac_sha512_body' ? 'sha512' : 'sha256';
                $expected = hash_hmac($algo, $rawBody, $secret);
                return hash_equals($expected, strtolower($provided)) || hash_equals($expected, strtolower(base64_decode($provided, true) ?: ''));
            case 'callback_token':
                $key = (string) config('aggregators.'.$provider.'.webhook.signature.query', 'token');
                $provided = (string)($query[$key] ?? '');
                return $provided !== '' && hash_equals($secret, $provided);
            default:
                return false;
        }
    }

    /** The callback URL a reseller must register with the provider. */
    public static function callbackUrl(string $provider, string $resellerSlug, array $credentials): string
    {
        $url = rtrim((string) config('app.url'), '/');
        $scheme = (string) config('aggregators.'.$provider.'.webhook.signature.scheme', 'none');
        $query = ['provider' => $provider, 'scope' => $resellerSlug];
        if ($scheme === 'callback_token' && ! empty($credentials['callback_token'])) { $query['token'] = (string)$credentials['callback_token']; }
        return $url.'/api/webhooks/'.rawurlencode($provider).'?'.http_build_query($query);
    }

    /** Human-readable summary of what a reseller must still configure (never the secrets). @param array<string,mixed> $credentials */
    public static function readiness(string $provider, array $credentials): array
    {
        $missing = array_values(array_filter(self::requiredCredentials($provider), static fn(string $key) => ! isset($credentials[$key]) || $credentials[$key] === '' || $credentials[$key] === null));
        $signatureScheme = (string) config('aggregators.'.$provider.'.webhook.signature.scheme', 'none');
        return ['provider' => $provider, 'name' => self::name($provider), 'ready' => $missing === [], 'missing' => $missing, 'callback_scheme' => $signatureScheme,
            'callback_url' => isset($credentials['scope']) ? self::callbackUrl($provider, (string)$credentials['scope'], $credentials) : null];
    }

    /** Normalised reference string from a provider response (or the Location header for REST-style providers). */
    public static function responseReference(string $provider, array $response, array $headers = []): string
    {
        $key = self::first($response, (array) config('aggregators.'.$provider.'.collection.reference_key', []));
        if (is_string($key) || is_int($key)) { return (string)$key; }
        $header = (string) config('aggregators.'.$provider.'.collection.reference_header', '');
        foreach ($headers as $name => $value) {
            if (strcasecmp((string)$name, $header) === 0) { $location = is_array($value) ? (string)($value[0] ?? '') : (string)$value; return trim(basename((string)parse_url($location, PHP_URL_PATH) ?: $location), '/'); }
        }
        return '';
    }
}
