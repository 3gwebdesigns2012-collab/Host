<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Sends one STK-push style collection request to an aggregator described in config/aggregators.php (7.13).
 * Returns the provider's own reference (or our reference when the provider echoes none); the payment is only
 * activated by a verified callback, never by this response.
 */
final class AggregatorClient
{
    /** @param array<string,mixed> $credentials @return array{reference:string,status:string,raw:array} */
    public function collect(string $provider, array $credentials, string $phone, int $amountMinor, string $currency, string $reference, string $callback, ?string $email = null, ?string $channel = null): array
    {
        $amount = (string) config('aggregators.'.$provider.'.collection.amount_units', 'major') === 'minor' ? (string)$amountMinor : ltrim(rtrim(rtrim(number_format($amountMinor / 100, 2, '.', ''), '0'), '.'), '.');
        $body = AggregatorProfile::buildBody($provider, $credentials, $phone, $amount, $currency, $reference, $callback, $email, $channel);
        $headers = AggregatorProfile::buildHeaders($provider, $credentials);
        $base = AggregatorProfile::baseUrl($provider, $credentials);
        $auth = (array) config('aggregators.'.$provider.'.collection.auth', []);
        if (($auth['type'] ?? '') === 'oauth2_client_credentials') {
            $headers['Authorization'] = 'Bearer '.$this->oauthToken($provider, $base, $credentials);
            $headers['Content-Type'] = 'application/json';
        }
        try {
            $response = Http::withHeaders($headers)->acceptJson()->timeout(20)->post($base.(string) config('aggregators.'.$provider.'.collection.path'), $body);
        } catch (Throwable $e) {
            throw new RuntimeException(AggregatorProfile::name($provider).' could not be reached: '.$e->getMessage(), 0, $e);
        }
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $providerReference = AggregatorProfile::responseReference($provider, $json, $response->headers());
        $status = AggregatorProfile::first($json, (array) config('aggregators.'.$provider.'.collection.status_key', ['status']));
        $status = $status === true ? 'true' : (string)($status ?? '');
        $accepted = in_array($status, array_merge((array) config('aggregators.'.$provider.'.collection.accepted_status', []), ['true']), true) || ($response->successful() && $status === '');
        if (! $response->successful() || ! $accepted) {
            $message = (string)(AggregatorProfile::first($json, ['message', 'data.message', 'error', 'errors.0']) ?? $response->body());
            throw new RuntimeException(AggregatorProfile::name($provider).' rejected the payment request: '.mb_substr($message, 0, 200));
        }
        return ['reference' => $providerReference !== '' ? $providerReference : $reference, 'status' => $status, 'raw' => $json];
    }

    /** @param array<string,mixed> $credentials */
    private function oauthToken(string $provider, string $base, array $credentials): string
    {
        $auth = (array) config('aggregators.'.$provider.'.collection.auth', []);
        [$idKey, $secretKey] = array_values((array)($auth['credential'] ?? ['client_id', 'client_secret'])) + ['client_id', 'client_secret'];
        $cacheKey = 'aggregator.oauth.'.$provider.'.'.hash('sha256', $base.'|'.($credentials[$idKey] ?? ''));
        return (string) Cache::remember($cacheKey, now()->addMinutes(25), static function () use ($base, $provider, $credentials, $idKey, $secretKey) {
            $response = Http::acceptJson()->asJson()->timeout(20)->post($base.(string) config('aggregators.'.$provider.'.collection.auth.token_path'), [
                'client_id' => $credentials[$idKey] ?? '', 'client_secret' => $credentials[$secretKey] ?? '', 'grant_type' => 'client_credentials',
            ]);
            if (! $response->successful() || empty($response->json('access_token'))) { throw new RuntimeException('Could not obtain an access token from '.AggregatorProfile::name($provider).'.'); }
            return (string)$response->json('access_token');
        });
    }
}
