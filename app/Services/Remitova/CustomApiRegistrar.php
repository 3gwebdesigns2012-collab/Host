<?php

namespace App\Services\Remitova;

use App\Models\IntegrationConfig;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Adapter for a registrar/reseller implementing RemitOva's documented JSON action envelope. */
class CustomApiRegistrar
{
    public function testConnection(?int $tenantId = null): array
    {
        $result = $this->call('GetTldPricing', ['tld' => 'com'], $tenantId);

        return ['ok' => true, 'message' => 'Registrar API accepted GetTldPricing; '.count($result['data'] ?? []).' data field(s) returned.'];
    }

    /** @return array{data:array<string,mixed>,message:string} */
    public function registerDomain(object $request, object $order, object $user, int $years): array
    {
        $contact = $this->decryptContact((string) $request->registrant_contact);
        $params = [
            'domainid' => (int) $request->id,
            'domainname' => strtolower((string) $request->domain),
            'regperiod' => max(1, min(10, $years)),
            'nameservers' => [],
            'dnsmanagement' => false,
            'emailforwarding' => false,
            'idprotection' => false,
            'contactdetails' => $contact,
            'client' => ['id' => (int) $user->id, 'email' => (string) $user->email],
            'idempotency_key' => hash('sha256', 'remitova-domain-order-'.$order->id),
        ];

        $tenantId = $request->tenant_id ? (int) $request->tenant_id : null;
        $result = $this->call('RegisterDomain', $params, $tenantId);
        $config = $this->configuration($tenantId);
        $settings = is_array($config->settings) ? $config->settings : [];
        $result['data']['registrar'] ??= trim((string) ($settings['registrar_name'] ?? 'Custom API')) ?: 'Custom API';

        return $result;
    }

    /** @param array<string,mixed> $params @return array{data:array<string,mixed>,message:string} */
    public function call(string $action, array $params, ?int $tenantId = null): array
    {
        if (! preg_match('/^[A-Z][A-Za-z]{1,39}$/', $action)) {
            throw new RuntimeException('Unsupported registrar action name.');
        }

        $config = $this->configuration($tenantId);
        $settings = is_array($config->settings) ? $config->settings : [];
        $secrets = json_decode((string) $config->secrets, true) ?: [];
        $url = trim((string) ($settings['base_url'] ?? ''));
        $apiKey = trim((string) ($secrets['api_key'] ?? ''));
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('/[\r\n\t]/', $url) || $apiKey === '') {
            throw new RuntimeException('Configure an HTTPS registrar API endpoint and API key first.');
        }

        try {
            $response = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(25)
                ->post($url, ['api_key' => $apiKey, 'action' => $action, 'params' => $params]);
        } catch (\Throwable) {
            throw new RuntimeException('Registrar API request failed; verify HTTPS, network access and endpoint configuration.');
        }

        $body = $response->json();
        if (! $response->successful() || ! is_array($body)
            || strtolower((string) ($body['status'] ?? '')) !== 'success') {
            $message = is_array($body) ? (string) data_get($body, 'message', 'Registrar rejected the request.') : 'Registrar returned an invalid response.';
            $message = str_replace($apiKey, '[redacted]', $message);
            throw new RuntimeException('Registrar '.$action.' failed: '.Str::limit($message, 350));
        }

        $data = $body['data'] ?? [];
        if (! is_array($data)) $data = (array) $data;

        $message = str_replace($apiKey, '[redacted]', (string) ($body['message'] ?? 'Registrar action completed.'));

        return ['data' => $data, 'message' => Str::limit($message, 250)];
    }

    private function configuration(?int $tenantId): IntegrationConfig
    {
        $query = IntegrationConfig::query()->where('provider', 'custom_registrar')->where('is_enabled', true);
        $config = $tenantId ? (clone $query)->where('tenant_id', $tenantId)->first() : null;
        $config ??= $query->whereNull('tenant_id')->first();
        if (! $config) throw new RuntimeException('No enabled custom registrar API is configured for this tenant.');

        return $config;
    }

    /** @return array<string,string> */
    private function decryptContact(string $encrypted): array
    {
        try {
            $contact = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($encrypted), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw new RuntimeException('Registrant contact details are unavailable. Ask the client to update the order before registration.');
        }
        if (! is_array($contact) || empty($contact['email']) || empty($contact['name'])) {
            throw new RuntimeException('Registrant contact details are incomplete.');
        }

        return $contact;
    }
}
