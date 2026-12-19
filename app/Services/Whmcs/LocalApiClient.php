<?php

namespace App\Services\Whmcs;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * WHMCS Local API client (server-to-server, format=json).
 *
 * The Local API is the sanctioned way for Laravel to drive WHMCS actions
 * (GetClients, UpdateClient, SingleSignOn, ...) without touching ionCube
 * core files. Every call fails soft (null) when WHMCS is disabled, the
 * credentials are absent, or the request errors — Laravel pages must keep
 * working before/without the WHMCS install (ownership map §5).
 */
class LocalApiClient
{
    /**
     * Perform a Local API action.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null  decoded response, or null on any failure
     */
    public function call(string $action, array $params = []): ?array
    {
        if (! config('whmcs.enabled', false)) {
            return null;
        }

        $identifier = (string) config('whmcs.api_identifier', '');
        $accessHash = (string) config('whmcs.api_access_hash', '');
        $systemUrl = (string) config('whmcs.system_url', '');

        if ($identifier === '' || $accessHash === '' || $systemUrl === '') {
            return null;
        }

        try {
            $response = $this->request()
                ->asForm()
                ->post(rtrim($systemUrl, '/').'/includes/api.php', array_merge([
                    'action' => $action,
                    'identifier' => $identifier,
                    'accesshash' => $accessHash,
                    'format' => 'json',
                ], $params));

            if ($response->failed()) {
                Log::warning('WHMCS Local API HTTP failure', ['action' => $action, 'status' => $response->status()]);

                return null;
            }

            $body = $response->json();
            if (! is_array($body)) {
                return null;
            }

            if (($body['result'] ?? null) === 'error') {
                Log::warning('WHMCS Local API error', ['action' => $action, 'message' => $body['message'] ?? 'unknown']);

                return null;
            }

            return $body;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Push an updated client record (identity fields, password when the
     * caller has the plaintext). Null when WHMCS is unreachable.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateClient(int $clientId, array $fields): ?array
    {
        return $this->call('UpdateClient', array_merge(['clientid' => $clientId], $fields));
    }

    protected function request(): PendingRequest
    {
        return Http::timeout(15)->connectTimeout(5)->withOptions(['verify' => true]);
    }
}
