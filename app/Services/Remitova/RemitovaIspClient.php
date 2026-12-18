<?php

declare(strict_types=1);

namespace App\Services\Remitova;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** Signed, bounded-timeout client for the independently deployed ISP application. */
final class RemitovaIspClient
{
    private const API_PREFIX = '/api/internal/remitova/v1';

    public function ready(): array
    {
        return $this->request('GET', '/health');
    }

    public function fulfillResellerPlan(array $payload, string $idempotencyKey): array
    {
        return $this->request('POST', '/reseller-plan-fulfillments', $payload, $idempotencyKey);
    }

    public function catalog(): array
    {
        return $this->request('GET', '/catalog');
    }

    public function saveCatalogItem(string $type, ?int $id, array $payload, string $idempotencyKey): array
    {
        if (! in_array($type, ['plans', 'packages'], true)) {
            throw new RuntimeException('Unsupported ISP catalog resource.');
        }
        $endpoint = '/catalog/'.$type.($id !== null ? '/'.$id : '');
        return $this->request($id === null ? 'POST' : 'PUT', $endpoint, $payload, $idempotencyKey);
    }

    public function createCustomerCheckoutIntent(array $payload, string $idempotencyKey): array
    {
        return $this->request('POST', '/customer-checkout-intents', $payload, $idempotencyKey);
    }

    public function fulfillCustomerBundle(array $payload, string $idempotencyKey): array
    {
        return $this->request('POST', '/customer-bundle-fulfillments', $payload, $idempotencyKey);
    }

    public function customerBundleAccess(array $payload): array
    {
        return $this->request('POST', '/customer-bundle-access', $payload,
            'bundle-access-'.$payload['main_transaction_id']);
    }

    public function portalSummary(array $payload): array
    {
        return $this->request('POST', '/portal-summary', $payload,
            'portal-summary-'.(int) ($payload['main_user_id'] ?? 0).'-'.now()->format('YmdHi'));
    }

    /** @return array{ticket:string,consume_url:string} */
    public function createSsoTicket(array $payload, string $idempotencyKey): array
    {
        $result = $this->request('POST', '/sso-tickets', $payload, $idempotencyKey);
        $data = $result['data'] ?? [];
        if (! is_array($data) || ! is_string($data['ticket'] ?? null)
            || ! preg_match('/^[A-Za-z0-9]{64}$/', $data['ticket'])
            || ! is_string($data['consume_url'] ?? null)) {
            throw new RuntimeException('The ISP service returned an invalid SSO ticket response.');
        }
        $base = parse_url($this->baseUrl());
        $consume = parse_url($data['consume_url']);
        $expectedPath = rtrim((string) ($base['path'] ?? ''), '/').'/sso/consume';
        if (! $base || ! $consume || strtolower((string) ($base['scheme'] ?? '')) !== strtolower((string) ($consume['scheme'] ?? ''))
            || strtolower((string) ($base['host'] ?? '')) !== strtolower((string) ($consume['host'] ?? ''))
            || (int) ($base['port'] ?? 443) !== (int) ($consume['port'] ?? 443)
            || ($consume['path'] ?? '') !== $expectedPath || isset($consume['query']) || isset($consume['fragment'])
            || isset($consume['user']) || isset($consume['pass'])) {
            throw new RuntimeException('The ISP service returned an unsafe SSO destination.');
        }

        return ['ticket' => $data['ticket'], 'consume_url' => $data['consume_url']];
    }

    /**
     * Runtime-configurable base URL: admin-saved setting beats .env config,
     * then the documented same-host /isp mount (DEPLOYMENT.md) as the default.
     */
    public function baseUrl(): string
    {
        $runtime = trim((string) \App\Models\Setting::getValue('isp.base_url', ''));
        if ($runtime !== '') {
            return rtrim($runtime, '/');
        }
        $configured = trim((string) config('services.remitova_isp.base_url', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return rtrim((string) config('app.url', ''), '/').rtrim((string) config('app.isp_path', '/isp'), '/');
    }

    /** Runtime-configurable shared secret (stored encrypted in settings) with .env fallback. */
    public function sharedSecret(): string
    {
        $runtime = trim((string) \App\Models\Setting::getValue('isp.shared_secret', ''));
        if ($runtime !== '') {
            return $runtime;
        }

        return (string) config('services.remitova_isp.shared_secret', '');
    }

    public function isConfigured(): bool
    {
        return strlen($this->sharedSecret()) >= 32;
    }

    private function request(string $method, string $endpoint, array $payload = [], ?string $idempotencyKey = null): array
    {
        $baseUrl = $this->baseUrl();
        $secret = $this->sharedSecret();
        if ($baseUrl === '' || strlen($secret) < 32) {
            throw new RuntimeException('The ISP integration is not configured.');
        }
        if (! str_starts_with($baseUrl, 'https://') && ! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The ISP integration endpoint must use HTTPS.');
        }

        $path = self::API_PREFIX.$endpoint;
        $url = $baseUrl.$path;
        $body = $method === 'GET' ? '' : (json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $timestamp = (string) now()->timestamp;
        $canonical = $timestamp."\n".$method."\n".$path."\n".($idempotencyKey ?? '')."\n".$body;
        $headers = [
            'Accept' => 'application/json',
            'X-Remitova-Timestamp' => $timestamp,
            'X-Remitova-Signature' => hash_hmac('sha256', $canonical, $secret),
        ];
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        try {
            $pending = Http::withHeaders($headers)->timeout(8)->connectTimeout(3)->withOptions(['allow_redirects' => false]);
            $response = $method === 'GET'
                ? $pending->get($url)
                : $pending->withBody($body, 'application/json')->send($method, $url);
        } catch (Throwable $exception) {
            report($exception);
            throw new RuntimeException('The ISP service is temporarily unavailable. Retry safely; payment state has not been changed.');
        }

        $decoded = $response->json();
        if (! $response->successful() || ! is_array($decoded) || ($decoded['ok'] ?? false) !== true) {
            throw new RuntimeException('The ISP service rejected the request (HTTP '.$response->status().').');
        }

        return $decoded;
    }
}
