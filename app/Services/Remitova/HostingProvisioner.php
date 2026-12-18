<?php

namespace App\Services\Remitova;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HostingProvisioner
{
    /** Validate a cPanel/WHM token against the server's version endpoint. */
    public function test(object $server): array
    {
        if ($server->module === 'manual') return ['ok' => false, 'message' => 'This server uses manual provisioning.'];
        if ($server->module === 'hostinger') {
            $response = $this->hostingerRequest($server, 'GET', '/api/hosting/v1/orders', ['per_page' => 1]);
            return ['ok' => true, 'message' => 'Hostinger API authenticated; existing Web/Cloud hosting orders are accessible.'];
        }
        if ($server->module === 'cyberpanel') {
            try {
                $this->cyberpanelRequest($server, 'getUsers', []);
            } catch (Throwable $e) {
                return ['ok' => false, 'message' => Str::limit($e->getMessage(), 250)];
            }
            return ['ok' => true, 'message' => 'CyberPanel API authenticated; panel users are accessible.'];
        }
        if ($server->module === 'custom_api') {
            $result = $this->customRequest($server, 'TestConnection', []);
            return ['ok' => true, 'message' => Str::limit((string) ($result['message'] ?? 'Custom reseller API reachable.'), 250)];
        }
        if ($server->module !== 'cpanel') return ['ok' => false, 'message' => 'Unsupported hosting server module.'];
        $credentials = $this->credentials((string) $server->credentials);
        $response = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
            ->acceptJson()->timeout(12)->get($this->baseUrl($server).'/json-api/version', ['api.version' => 1]);
        $data = $response->json();
        $version = data_get($data, 'data.version');
        $ok = $response->successful() && is_string($version) && $version !== '';
        return ['ok' => $ok, 'message' => $ok ? 'WHM API reachable; version '.$version : 'WHM API check failed (HTTP '.$response->status().').'];
    }

    /** Import plan identifiers from the hosting provider for exact product mapping. */
    public function packages(object $server): array
    {
        if ($server->module === 'hostinger') {
            $first = $this->hostingerRequest($server, 'GET', '/api/hosting/v1/orders', ['page' => 1, 'per_page' => 100]);
            $plans = is_array($first['data'] ?? null) ? $first['data'] : [];
            $total = min(200, max(0, (int) data_get($first, 'meta.total', count($plans))));
            $pages = min(2, (int) ceil($total / 100));
            for ($page = 2; $page <= $pages; $page++) {
                $next = $this->hostingerRequest($server, 'GET', '/api/hosting/v1/orders', ['page' => $page, 'per_page' => 100]);
                $plans = array_merge($plans, is_array($next['data'] ?? null) ? $next['data'] : []);
            }
            $plans = array_map(static fn (array $order): array => [
                'id' => (string) ($order['id'] ?? ''),
                'name' => trim((string) data_get($order, 'plan.name', 'Hostinger hosting order')).' · order '.($order['id'] ?? ''),
                'limits' => ['status' => $order['status'] ?? 'unknown', 'subscription_id' => $order['subscription_id'] ?? null],
            ], array_values(array_filter($plans, static fn ($order): bool => is_array($order)
                && strtolower((string) ($order['status'] ?? '')) === 'active'
                && ctype_digit((string) ($order['id'] ?? '')))));
        } elseif ($server->module === 'custom_api') {
            $result = $this->customRequest($server, 'ListPackages', []);
            $plans = $result['data']['packages'] ?? $result['data']['plans'] ?? [];
        } elseif ($server->module === 'cpanel') {
            $credentials = $this->credentials((string) $server->credentials);
            try {
                $response = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
                    ->acceptJson()->timeout(25)->get($this->baseUrl($server).'/json-api/listpkgs', ['api.version' => 1]);
            } catch (Throwable) {
                throw new RuntimeException('WHM package import failed; verify API connectivity and permissions.');
            }
            $plans = data_get($response->json(), 'data.pkg', []);
            if (! $response->successful() || ! is_array($plans)) throw new RuntimeException('WHM did not return a package list.');
        } elseif ($server->module === 'cyberpanel') {
            throw new RuntimeException('CyberPanel package import is not exposed by this adapter; map the provider package name manually on the catalog product.');
        } else {
            throw new RuntimeException('Package import is available for cPanel/WHM and custom API servers.');
        }

        if (! is_array($plans) || ! array_is_list($plans)) throw new RuntimeException('Hosting provider returned an invalid package list.');
        $normalized = [];
        foreach (array_slice($plans, 0, 200) as $plan) {
            if (is_string($plan)) $plan = ['id' => $plan, 'name' => $plan];
            if (! is_array($plan)) continue;
            $id = trim((string) ($plan['id'] ?? $plan['package_id'] ?? $plan['name'] ?? $plan['plan'] ?? ''));
            $name = trim((string) ($plan['name'] ?? $plan['label'] ?? $id));
            if ($id === '' || ! preg_match('/^[A-Za-z0-9_. -]{1,120}$/', $id) || $name === '') continue;
            $limits = [];
            foreach ((array) ($plan['limits'] ?? $plan) as $key => $value) {
                $key = (string) $key;
                if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,63}$/', $key)
                    || preg_match('/password|secret|token|credential|api[-_]?key/i', $key)
                    || (! is_scalar($value) && $value !== null)) continue;
                $limits[$key] = is_string($value) ? Str::limit($value, 180, '') : $value;
                if (count($limits) >= 30) break;
            }
            $normalized[$id] = [
                'provider_plan_id' => $id, 'name' => Str::limit($name, 191, ''), 'limits' => $limits,
            ];
        }

        if ($normalized === []) throw new RuntimeException('The provider returned no usable package identifiers.');

        return array_values($normalized);
    }

    /** List existing provider accounts for admin reconciliation; never return provider secrets. */
    public function accounts(object $server): array
    {
        if ($server->module === 'custom_api') {
            $result = $this->customRequest($server, 'ListAccounts', []);
            $accounts = $result['data']['accounts'] ?? [];
        } elseif ($server->module === 'cpanel') {
            $credentials = $this->credentials((string) $server->credentials);
            try {
                $response = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
                    ->acceptJson()->timeout(30)->get($this->baseUrl($server).'/json-api/listaccts', ['api.version' => 1]);
            } catch (Throwable) {
                throw new RuntimeException('WHM account synchronization failed; verify API connectivity and permissions.');
            }
            $accounts = data_get($response->json(), 'data.acct', []);
            if (! $response->successful() || ! is_array($accounts)) throw new RuntimeException('WHM did not return an account inventory.');
        } elseif ($server->module === 'cyberpanel') {
            $result = $this->cyberpanelRequest($server, 'getUsers', []);
            $raw = is_array($result['data'] ?? null) ? $result['data'] : [];
            $accounts = is_array($raw['result'] ?? null) ? $raw['result'] : (array_filter($raw, 'is_array'));
        } else {
            throw new RuntimeException('Account synchronization is supported only by cPanel/WHM, CyberPanel and custom API servers.');
        }

        if (! is_array($accounts) || ! array_is_list($accounts)) throw new RuntimeException('Hosting provider returned an invalid account inventory.');
        $normalized = [];
        foreach (array_slice($accounts, 0, 1000) as $account) {
            if (! is_array($account)) continue;
            $username = trim((string) ($account['username'] ?? $account['user'] ?? $account['panel_username'] ?? ''));
            $domain = strtolower(trim((string) ($account['domain'] ?? $account['main_domain'] ?? '')));
            $id = trim((string) ($account['id'] ?? $account['account_id'] ?? $account['site_id'] ?? $username));
            if ($id === '' || ! preg_match('/^[A-Za-z0-9_.:@-]{1,120}$/', $id)) continue;
            if ($username !== '' && ! preg_match('/^[A-Za-z0-9_.@-]{1,120}$/', $username)) $username = '';
            if ($domain !== '' && (strlen($domain) > 253 || ! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain))) $domain = '';
            $metadata = [];
            foreach (['ip', 'server_ip', 'diskused', 'disklimit', 'bwused', 'bwlimit', 'email', 'owner'] as $key) {
                $value = $account[$key] ?? null;
                if (is_scalar($value) && trim((string) $value) !== '') $metadata[$key] = Str::limit((string) $value, 180, '');
            }
            $suspended = filter_var($account['suspended'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $normalized[$id] = [
                'provider_account_id' => $id, 'domain' => $domain !== '' ? $domain : null,
                'username' => $username !== '' ? $username : null,
                'package_name' => Str::limit((string) ($account['plan'] ?? $account['package'] ?? ''), 120, '') ?: null,
                'provider_status' => $suspended ? 'suspended' : Str::limit((string) ($account['status'] ?? 'active'), 40, ''),
                'metadata' => $metadata,
            ];
        }

        return array_values($normalized);
    }

    /** Create one hosted account. The generated password is encrypted for a one-time customer reveal. */
    public function provision(object $server, object $instance, string $email): array
    {
        if (! in_array($server->module, ['cpanel', 'custom_api', 'hostinger', 'cyberpanel'], true)) throw new RuntimeException('Automatic provisioning is unavailable for this server module.');
        $configuration = json_decode((string) $instance->configuration, true) ?: [];
        $productType = (string) ($configuration['product_type'] ?? '');
        if (! HostingProductTypes::supports($productType)) throw new RuntimeException('Choose a supported hosting product type before provisioning.');
        if (in_array($server->module, ['cpanel', 'hostinger', 'cyberpanel'], true) && $productType !== 'hosting') {
            throw new RuntimeException('This provider adapter currently provisions shared hosting websites only.');
        }
        $planKey = in_array($server->module, ['cpanel', 'cyberpanel'], true) ? 'cpanel_plan' : 'reseller_plan';
        if (trim((string) ($configuration[$planKey] ?? '')) === '') {
            throw new RuntimeException('Map this catalog product to an exact provider plan before provisioning.');
        }
        if (in_array($server->module, ['cpanel', 'hostinger', 'cyberpanel'], true) && (! $instance->domain || ! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', (string) $instance->domain) || ($server->module === 'hostinger' && str_starts_with(strtolower((string) $instance->domain), 'www.')))) {
            throw new RuntimeException('A valid domain is required before provisioning this hosting website.');
        }
        if ($server->module === 'custom_api') return $this->provisionCustomApi($server, $instance, $email);
        if ($server->module === 'hostinger') return $this->provisionHostinger($server, $instance);
        if ($server->module === 'cyberpanel') return $this->provisionCyberpanel($server, $instance, $email);
        $credentials = $this->credentials((string) $server->credentials);
        $base = $this->baseUrl($server);
        $health = $this->test($server);
        if (! $health['ok']) throw new RuntimeException('The configured WHM server did not pass its health check.');

        $prefix = strtolower((string) Str::of((string) $instance->domain)->before('.')->replaceMatches('/[^a-z0-9]/', ''));
        if ($prefix === '' || ! preg_match('/^[a-z]/', $prefix)) $prefix = 'u'.$prefix;
        $prefix = substr($prefix, 0, 8);
        $stableSuffix = base_convert((string) hexdec(substr(hash('sha256', $server->id.':'.$instance->tenant_id.':'.$instance->id.':'.$instance->domain), 0, 8)), 10, 36);
        $username = $prefix.str_pad(substr($stableSuffix, 0, 7), 7, '0', STR_PAD_LEFT);
        $password = Str::password(28, true, true, true, false);
        $plan = trim((string) data_get(json_decode((string) $instance->configuration, true) ?: [], 'cpanel_plan', 'default'));
        $response = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
            ->acceptJson()->asForm()->timeout(30)->post($base.'/json-api/createacct', [
                'api.version' => 1, 'username' => $username, 'domain' => strtolower((string) $instance->domain),
                'password' => $password, 'contactemail' => $email, 'plan' => $plan,
            ]);
        $result = data_get($response->json(), 'data.result.0');
        if (! $response->successful() || (int) data_get($result, 'status', 0) !== 1) {
            throw new RuntimeException(Str::limit((string) (data_get($result, 'statusmsg') ?: 'WHM account creation failed (HTTP '.$response->status().').'), 300));
        }

        return [
            'username' => $username,
            'credential_ciphertext' => Crypt::encryptString(json_encode(['username' => $username, 'password' => $password, 'hostname' => (string) $server->hostname], JSON_UNESCAPED_SLASHES) ?: '{}'),
            'response' => ['status' => 'success', 'message' => Str::limit((string) data_get($result, 'statusmsg', 'Account created'), 250)],
        ];
    }

    /** Read Hostinger setup state for a paid hosting website order. */
    public function hostingerSetup(object $server, string $domain, string $orderId): array
    {
        if ($server->module !== 'hostinger' || ! ctype_digit($orderId)) {
            throw new RuntimeException('Invalid Hostinger server or hosting order mapping.');
        }
        $result = $this->hostingerRequest($server, 'GET', '/api/hosting/v1/onboardings', [
            'domain' => strtolower($domain), 'order_id' => (int) $orderId,
        ]);
        $setups = is_array($result) && array_is_list($result) ? $result : (array) ($result['data'] ?? []);
        foreach ($setups as $setup) {
            if (is_array($setup) && strtolower((string) ($setup['domain'] ?? '')) === strtolower($domain)) {
                return [
                    'status' => (string) ($setup['status'] ?? 'unknown'),
                    'username' => (string) ($setup['username'] ?? ''),
                    'domain' => strtolower((string) ($setup['domain'] ?? $domain)),
                    'type' => $setup['type'] ?? null,
                    'message' => Str::limit((string) data_get($setup, 'error.message', ''), 300),
                ];
            }
        }
        throw new RuntimeException('Hostinger has not returned a setup record for this domain yet.');
    }

    /** Request a one-time panel SSO URL without exposing panel credentials to the browser. */
    public function singleSignOn(object $server, object $instance): string
    {
        if ($server->module === 'hostinger') {
            throw new RuntimeException('The Hostinger hosting API does not expose a supported hPanel SSO action in this adapter.');
        }
        if ($server->module === 'cyberpanel') {
            throw new RuntimeException('CyberPanel does not expose a supported single sign-on action in this adapter; use the panel login URL instead.');
        }
        $maximumUsernameLength = $server->module === 'cpanel' ? 16 : 120;
        if (! $instance->username || ! preg_match('/^[a-z0-9]{1,'.$maximumUsernameLength.'}$/i', (string) $instance->username)) {
            throw new RuntimeException('The hosting account username is missing or invalid.');
        }

        if ($server->module === 'custom_api') {
            $configuration = json_decode((string) $instance->configuration, true) ?: [];
            $result = $this->customRequest($server, 'GetSSOUrl', [
                'service_id' => (int) $instance->id,
                'upstream_id' => (string) ($configuration['site_id'] ?? ''),
                'domain' => (string) $instance->domain,
                'username' => (string) $instance->username,
            ]);
            $url = (string) ($result['data']['sso_url'] ?? $result['data']['url'] ?? '');
        } elseif ($server->module === 'cpanel') {
            $credentials = $this->credentials((string) $server->credentials);
            try {
                $response = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
                    ->acceptJson()->timeout(20)->get($this->baseUrl($server).'/json-api/create_user_session', [
                        'api.version' => 1, 'user' => $instance->username, 'service' => 'cpaneld',
                    ]);
            } catch (Throwable) {
                throw new RuntimeException('WHM single sign-on request failed; verify API connectivity and permissions.');
            }
            $url = (string) data_get($response->json(), 'data.url', '');
            if (! $response->successful() || $url === '') {
                throw new RuntimeException('WHM did not return a one-time cPanel login URL.');
            }
        } else {
            throw new RuntimeException('Single sign-on is unavailable for manual hosting services.');
        }

        return $this->safePanelUrl($url, $server);
    }

    /** Fetch a normalized usage snapshot from the configured hosting provider. */
    public function usage(object $server, object $instance): array
    {
        if ($server->module === 'cpanel' && (! $instance->username || ! preg_match('/^[a-z0-9]{1,120}$/i', (string) $instance->username))) {
            throw new RuntimeException('The hosting account username is missing or invalid.');
        }
        if ($server->module === 'custom_api') {
            $configuration = json_decode((string) $instance->configuration, true) ?: [];
            $result = $this->customRequest($server, 'UsageUpdate', [
                'service_id' => (int) $instance->id,
                'upstream_id' => (string) ($configuration['site_id'] ?? ''),
                'domain' => (string) $instance->domain,
                'username' => (string) $instance->username,
            ]);
            $metrics = $result['data']['metrics'] ?? $result['data'];
        } elseif ($server->module === 'cpanel') {
            if (strlen((string) $instance->username) > 16) throw new RuntimeException('The cPanel username is invalid.');
            $credentials = $this->credentials((string) $server->credentials);
            try {
                $response = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
                    ->acceptJson()->timeout(20)->get($this->baseUrl($server).'/json-api/accountsummary', [
                        'api.version' => 1, 'user' => $instance->username,
                    ]);
            } catch (Throwable) {
                throw new RuntimeException('WHM usage request failed; verify API connectivity and permissions.');
            }
            $account = data_get($response->json(), 'data.acct.0');
            if (! $response->successful() || ! is_array($account)) throw new RuntimeException('WHM did not return a hosting usage summary.');
            $metrics = array_intersect_key($account, array_flip(['diskused', 'disklimit', 'bwused', 'bwlimit', 'ip', 'domain', 'suspended', 'maxaddon']));
        } elseif ($server->module === 'cyberpanel') {
            throw new RuntimeException('Usage reporting is unavailable for CyberPanel servers in this adapter.');
        } else {
            throw new RuntimeException('Usage reporting is unavailable for manual hosting services.');
        }

        if (! is_array($metrics)) throw new RuntimeException('Hosting provider returned an invalid usage response.');
        return $this->normalizeMetrics($metrics);
    }

    /** Perform a supported cPanel/WHM account lifecycle action on an existing service. */
    public function manage(object $server, object $instance, string $action, ?string $value = null, ?string $idempotencyKey = null): array
    {
        if ($server->module === 'hostinger') {
            throw new RuntimeException('Hostinger account lifecycle actions are not implemented because the documented adapter currently exposes website onboarding only.');
        }
        if ($action === 'change_package' && (trim((string) $value) === '' || ! preg_match('/^[A-Za-z0-9_. -]{1,120}$/', (string) $value))) {
            throw new RuntimeException('Enter a valid provider package identifier before changing the service.');
        }
        if ($server->module === 'custom_api') return $this->manageCustomApi($server, $instance, $action, $value, $idempotencyKey);
        if ($server->module === 'cyberpanel') return $this->manageCyberpanel($server, $instance, $action, $value);
        if ($server->module !== 'cpanel') throw new RuntimeException('Hosting lifecycle actions are currently available only for supported API modules.');
        if (! $instance->username || ! preg_match('/^[a-z0-9]{1,16}$/i', (string) $instance->username)) {
            throw new RuntimeException('The hosting account username is missing or invalid.');
        }

        $credentials = $this->credentials((string) $server->credentials);
        $base = $this->baseUrl($server);
        $password = null;
        [$command, $params] = match ($action) {
            'suspend' => ['suspendacct', ['user' => $instance->username, 'reason' => 'Remitova admin action']],
            'unsuspend' => ['unsuspendacct', ['user' => $instance->username]],
            'terminate' => ['removeacct', ['username' => $instance->username, 'keepdns' => 0]],
            'change_package' => ['changepackage', ['user' => $instance->username, 'pkg' => trim((string) $value)]],
            'change_password' => (function () use (&$password, $instance) {
                $password = Str::password(28, true, true, true, false);
                return ['passwd', ['user' => $instance->username, 'password' => $password]];
            })(),
            default => throw new RuntimeException('Unsupported cPanel account action.'),
        };
        $client = Http::withHeaders(['Authorization' => 'whm '.$credentials['username'].':'.$credentials['api_token']])
            ->acceptJson()->timeout(30);
        $response = $action === 'change_password'
            ? $client->asForm()->post($base.'/json-api/'.$command, $params + ['api.version' => 1])
            : $client->get($base.'/json-api/'.$command, $params + ['api.version' => 1]);
        $body = $response->json();
        $result = data_get($body, 'data.result.0');
        $ok = $response->successful() && (int) data_get($result, 'status', 0) === 1;
        if (! $ok) {
            throw new RuntimeException(Str::limit((string) (data_get($result, 'statusmsg') ?: 'WHM account action failed (HTTP '.$response->status().').'), 300));
        }

        return [
            'action' => $action,
            'credential_ciphertext' => $password === null ? null : Crypt::encryptString(json_encode([
                'username' => (string) $instance->username, 'password' => $password,
                'hostname' => (string) $server->hostname,
            ], JSON_UNESCAPED_SLASHES) ?: '{}'),
            'message' => Str::limit((string) data_get($result, 'statusmsg', 'WHM action completed'), 250),
        ];
    }

    private function provisionHostinger(object $server, object $instance): array
    {
        $configuration = json_decode((string) $instance->configuration, true) ?: [];
        $orderId = trim((string) data_get($configuration, 'reseller_plan', ''));
        if (! ctype_digit($orderId) || (int) $orderId < 1) {
            throw new RuntimeException('Map this product to an active Hostinger Web/Cloud order ID before provisioning.');
        }
        $settings = json_decode((string) $server->settings, true) ?: [];
        $domain = strtolower(trim((string) $instance->domain));

        // Check first so a timeout/retry cannot create a duplicate upstream website setup.
        try {
            $setup = $this->hostingerSetup($server, $domain, $orderId);
        } catch (RuntimeException $exception) {
            if (! str_contains($exception->getMessage(), 'has not returned a setup record')) throw $exception;
            $payload = ['domain' => $domain];
            if (! empty($settings['datacenter_code'])) $payload['datacenter_code'] = (string) $settings['datacenter_code'];
            try {
                $created = $this->hostingerRequest($server, 'POST', '/api/hosting/v1/orders/'.$orderId.'/onboardings', $payload);
            } catch (RuntimeException $createException) {
                // A 409 can mean the provider accepted an earlier request that is still running.
                if (! str_contains($createException->getMessage(), 'HTTP 409')) throw $createException;
                $setup = $this->hostingerSetup($server, $domain, $orderId);
                $created = $setup;
            }
            $setup = [
                'status' => (string) ($created['status'] ?? 'running'),
                'username' => (string) ($created['username'] ?? ''),
                'domain' => (string) ($created['domain'] ?? $domain),
                'type' => $created['type'] ?? null,
                'message' => (string) data_get($created, 'error.message', 'Hostinger accepted the website setup request.'),
            ];
        }

        if (($setup['status'] ?? '') === 'failed') {
            throw new RuntimeException('Hostinger website setup failed: '.Str::limit((string) ($setup['message'] ?? 'provider reported failed'), 250));
        }
        if (! in_array(($setup['status'] ?? ''), ['running', 'completed'], true)) {
            throw new RuntimeException('Hostinger returned an unrecognized website setup state.');
        }
        $isComplete = $setup['status'] === 'completed';
        $username = trim((string) ($setup['username'] ?? ''));
        if ($username !== '' && ! preg_match('/^[A-Za-z0-9_.@-]{1,120}$/', $username)) {
            throw new RuntimeException('Hostinger returned an invalid hosting account username.');
        }

        return [
            'username' => $username !== '' ? $username : null,
            'credential_ciphertext' => null,
            'response' => [
                'status' => $isComplete ? 'success' : 'provisioning',
                'hostinger_order_id' => (int) $orderId,
                'hostinger_setup_status' => $setup['status'],
                'hostinger_website_type' => $setup['type'],
                'message' => Str::limit((string) ($setup['message'] ?: ($isComplete ? 'Hostinger website setup completed.' : 'Hostinger is setting up the website.')), 250),
            ],
        ];
    }

    /** @param array<string,mixed> $parameters @return array<string,mixed> */
    private function hostingerRequest(object $server, string $method, string $path, array $parameters = []): array
    {
        $credentials = $this->credentials((string) $server->credentials);
        $apiKey = trim((string) ($credentials['api_key'] ?? $credentials['api_token'] ?? ''));
        if ($apiKey === '') throw new RuntimeException('A Hostinger API token is required.');
        if (! str_starts_with($path, '/api/hosting/v1/') || str_contains($path, '..') || preg_match('/[\\r\\n]/', $path)) {
            throw new RuntimeException('Invalid Hostinger API operation.');
        }
        try {
            $client = Http::withToken($apiKey)->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(25);
            $response = strtoupper($method) === 'POST'
                ? $client->post('https://developers.hostinger.com'.$path, $parameters)
                : $client->get('https://developers.hostinger.com'.$path, $parameters);
        } catch (Throwable) {
            throw new RuntimeException('Hostinger API request failed; verify network access and token permissions.');
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            $message = is_array($body) ? (string) data_get($body, 'message', data_get($body, 'error.message', '')) : '';
            $message = str_replace($apiKey, '[redacted]', $message);
            throw new RuntimeException('Hostinger API request failed (HTTP '.$response->status().')'.($message !== '' ? ': '.Str::limit($message, 250) : '.'));
        }
        return $body;
    }

    /** Create a CyberPanel website owner account via the panel REST API (unverified until the server passes Test Connection). */
    private function provisionCyberpanel(object $server, object $instance, string $email): array
    {
        $health = $this->test($server);
        if (! $health['ok']) throw new RuntimeException('The configured CyberPanel server did not pass its health check.');

        $prefix = strtolower((string) Str::of((string) $instance->domain)->before('.')->replaceMatches('/[^a-z0-9]/', ''));
        if ($prefix === '' || ! preg_match('/^[a-z]/', $prefix)) $prefix = 'u'.$prefix;
        $prefix = substr($prefix, 0, 8);
        $stableSuffix = base_convert((string) hexdec(substr(hash('sha256', $server->id.':'.$instance->tenant_id.':'.$instance->id.':'.$instance->domain), 0, 8)), 10, 36);
        $username = $prefix.str_pad(substr($stableSuffix, 0, 7), 7, '0', STR_PAD_LEFT);
        $password = Str::password(28, true, true, true, false);
        $plan = trim((string) data_get(json_decode((string) $instance->configuration, true) ?: [], 'cpanel_plan', 'default'));

        $result = $this->cyberpanelRequest($server, 'createCPUser', [
            'username' => $username,
            'password' => $password,
            'ownerEmail' => $email,
            'package' => $plan,
            'websites' => 0,
        ]);

        return [
            'username' => $username,
            'credential_ciphertext' => Crypt::encryptString(json_encode(['username' => $username, 'password' => $password, 'hostname' => (string) $server->hostname], JSON_UNESCAPED_SLASHES) ?: '{}'),
            'response' => ['status' => 'success', 'message' => Str::limit((string) ($result['message'] ?? 'CyberPanel account created'), 250)],
        ];
    }

    /** Suspend, unsuspend, terminate or rotate the password of a CyberPanel panel user. */
    private function manageCyberpanel(object $server, object $instance, string $action, ?string $value = null): array
    {
        if (! $instance->username || ! preg_match('/^[a-z0-9]{1,32}$/i', (string) $instance->username)) {
            throw new RuntimeException('The hosting account username is missing or invalid.');
        }
        if ($action === 'change_package') {
            throw new RuntimeException('Package changes are not supported for CyberPanel servers in this adapter.');
        }
        $command = match ($action) {
            'suspend' => 'suspendCPUser',
            'unsuspend' => 'unsuspendCPUser',
            'terminate' => 'deleteCPUser',
            'change_password' => 'changeCPUserPassword',
            default => throw new RuntimeException('Unsupported CyberPanel account action.'),
        };
        $params = ['username' => (string) $instance->username];
        $password = null;
        if ($action === 'change_password') {
            $password = Str::password(28, true, true, true, false);
            $params['newPass'] = $password;
        }

        $result = $this->cyberpanelRequest($server, $command, $params);

        return [
            'action' => $action,
            'credential_ciphertext' => $password === null ? null : Crypt::encryptString(json_encode([
                'username' => (string) $instance->username, 'password' => $password,
                'hostname' => (string) $server->hostname,
            ], JSON_UNESCAPED_SLASHES) ?: '{}'),
            'message' => Str::limit((string) ($result['message'] ?? 'CyberPanel action completed'), 250),
        ];
    }

    /**
     * POST a function to the CyberPanel REST API (https://host:8090/api/{function}).
     * The panel admin password travels in `adminPass` on every call.
     *
     * @param array<string,mixed> $params
     * @return array{data: array<string, mixed>, message: string}
     */
    private function cyberpanelRequest(object $server, string $function, array $params): array
    {
        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,60}$/', $function)) {
            throw new RuntimeException('Invalid CyberPanel API function name.');
        }
        $credentials = $this->credentials((string) $server->credentials);
        $adminPass = trim((string) ($credentials['api_token'] ?? ''));
        if ($adminPass === '') throw new RuntimeException('The CyberPanel admin password is required in the server API token field.');
        try {
            $response = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->post($this->baseUrl($server).'/api/'.$function, array_merge($params, ['adminPass' => $adminPass]));
        } catch (Throwable) {
            throw new RuntimeException('CyberPanel API request failed; verify HTTPS, port reachability and the panel version.');
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            throw new RuntimeException('CyberPanel returned an invalid response (HTTP '.$response->status().').');
        }
        $status = (int) ($body['status'] ?? 0);
        $error = trim((string) ($body['errorMessage'] ?? ''));
        if ($error === '') $error = trim((string) data_get($body, 'data.error', ''));
        if ($status !== 1 || $error !== '') {
            $message = $error !== '' ? $error : 'HTTP '.$response->status();
            throw new RuntimeException(Str::limit('CyberPanel '.$function.' failed: '.$message, 300));
        }

        return [
            'data' => is_array($body['data'] ?? null) ? $body['data'] : (is_array($body['result'] ?? null) ? $body['result'] : []),
            'message' => Str::limit((string) ($error === '' ? 'CyberPanel '.$function.' completed.' : $error), 250),
        ];
    }

    private function provisionCustomApi(object $server, object $instance, string $email): array
    {
        $configuration = json_decode((string) $instance->configuration, true) ?: [];
        $plan = trim((string) data_get($configuration, 'reseller_plan', 'default'));
        $result = $this->customRequest($server, 'CreateAccount', [
            'product_type' => (string) ($configuration['product_type'] ?? 'hosting'),
            'domain' => $instance->domain ? strtolower((string) $instance->domain) : null, 'plan' => $plan,
            'limits' => (array) ($configuration['hosting_limits'] ?? []),
            'client_email' => $email, 'order_id' => (int) ($instance->order_id ?? 0),
            'service_id' => (int) $instance->id,
            'idempotency_key' => hash('sha256', 'remitova-hosting-create-'.$instance->id),
        ]);
        $username = trim((string) ($result['data']['panel_username'] ?? $result['data']['username'] ?? ''));
        $siteId = trim((string) ($result['data']['site_id'] ?? $result['data']['service_id'] ?? ''));
        $panelUrl = $this->safePanelUrl((string) ($result['data']['sso_url'] ?? $result['data']['panel_url'] ?? ''), $server);
        $providerPassword = $result['data']['password'] ?? null;
        $ciphertext = null;
        if ($panelUrl !== '' || $username !== '' || is_string($providerPassword) && $providerPassword !== '') {
            $ciphertext = Crypt::encryptString(json_encode([
                'username' => $username, 'password' => is_string($providerPassword) ? $providerPassword : null,
                'site_id' => $siteId ?: null, 'panel_url' => $panelUrl ?: null,
            ], JSON_UNESCAPED_SLASHES) ?: '{}');
        }

        return [
            'username' => $username !== '' ? Str::limit($username, 120, '') : null,
            'credential_ciphertext' => $ciphertext,
            'response' => [
                'status' => 'success', 'site_id' => $siteId ?: null,
                'server_ip' => $result['data']['server_ip'] ?? null,
                'message' => Str::limit((string) ($result['message'] ?? 'Reseller service created.'), 250),
            ],
        ];
    }

    private function manageCustomApi(object $server, object $instance, string $action, ?string $value = null, ?string $idempotencyKey = null): array
    {
        $allowed = [
            'suspend' => 'SuspendAccount', 'unsuspend' => 'UnsuspendAccount', 'terminate' => 'TerminateAccount',
            'change_password' => 'ChangePassword', 'change_package' => 'ChangePackage',
        ];
        if (! isset($allowed[$action])) throw new RuntimeException('Unsupported custom reseller lifecycle action.');
        $configuration = json_decode((string) $instance->configuration, true) ?: [];
        $result = $this->customRequest($server, $allowed[$action], [
            'service_id' => (int) $instance->id,
            'upstream_id' => (string) ($configuration['site_id'] ?? ''),
            'domain' => (string) $instance->domain,
            'value' => $value,
            'package' => $action === 'change_package' ? trim((string) $value) : null,
            'limits' => $action === 'change_package' ? (array) ($configuration['hosting_limits'] ?? []) : null,
            'idempotency_key' => $idempotencyKey ?: hash('sha256', 'remitova-hosting-'.$action.'-'.$instance->id.'-'.now()->timestamp),
        ]);
        $panelUrl = $this->safePanelUrl((string) ($result['data']['sso_url'] ?? $result['data']['panel_url'] ?? ''), $server);
        $secret = $result['data']['password'] ?? null;

        return [
            'action' => $action,
            'credential_ciphertext' => ($panelUrl !== '' || is_string($secret) && $secret !== '')
                ? Crypt::encryptString(json_encode(['username' => $instance->username, 'password' => $secret, 'panel_url' => $panelUrl ?: null], JSON_UNESCAPED_SLASHES) ?: '{}')
                : null,
            'message' => Str::limit((string) ($result['message'] ?? 'Reseller lifecycle action completed.'), 250),
        ];
    }

    /** @param array<string,mixed> $params @return array{data:array<string,mixed>,message:string} */
    private function customRequest(object $server, string $action, array $params): array
    {
        $settings = json_decode((string) $server->settings, true) ?: [];
        $url = trim((string) ($settings['api_base_url'] ?? ''));
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\\r\\n\\t]/', $url)) {
            throw new RuntimeException('Configure a valid HTTPS reseller API endpoint.');
        }
        $credentials = $this->credentials((string) $server->credentials);
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        if ($apiKey === '') throw new RuntimeException('A reseller API key is required.');
        try {
            $response = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(30)
                ->post($url, ['api_key' => $apiKey, 'action' => $action, 'params' => $params]);
        } catch (Throwable) {
            throw new RuntimeException('Reseller API request failed; verify HTTPS, network access and endpoint configuration.');
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || strtolower((string) ($body['status'] ?? '')) !== 'success') {
            $message = is_array($body) ? (string) data_get($body, 'message', 'Reseller API rejected the request.') : 'Reseller API returned an invalid response.';
            throw new RuntimeException('Reseller API '.$action.' failed: '.Str::limit(str_replace($apiKey, '[redacted]', $message), 350));
        }
        $data = $body['data'] ?? [];

        $message = str_replace($apiKey, '[redacted]', (string) ($body['message'] ?? ''));

        return ['data' => is_array($data) ? $data : (array) $data, 'message' => Str::limit($message, 250)];
    }

    /** Keep provider snapshots small and scalar; never persist credentials or arbitrary nested payloads. */
    private function normalizeMetrics(array $metrics): array
    {
        $normalized = [];
        foreach (array_slice($metrics, 0, 50, true) as $key => $value) {
            $key = (string) $key;
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]{0,63}$/', $key)
                || preg_match('/password|secret|token|credential|api[-_]?key|authorization|cookie|session/i', $key)
                || (! is_scalar($value) && $value !== null)) continue;
            $normalized[$key] = is_string($value) ? Str::limit($value, 300, '') : $value;
        }

        return $normalized;
    }

    private function safePanelUrl(string $url, object $server): string
    {
        if ($url === '') return '';
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\\r\\n\\t]/', $url)) {
            throw new RuntimeException('Hosting provider returned an invalid or non-HTTPS panel URL.');
        }
        $panelHost = strtolower(rtrim((string) $parts['host'], '.'));
        $settings = json_decode((string) $server->settings, true) ?: [];
        $apiHost = (string) parse_url((string) ($settings['api_base_url'] ?? ''), PHP_URL_HOST);
        $allowedHosts = array_filter([
            strtolower(rtrim((string) $server->hostname, '.')),
            strtolower(rtrim($apiHost, '.')),
        ]);
        if (! in_array($panelHost, $allowedHosts, true)) {
            throw new RuntimeException('Hosting provider returned a panel URL outside the configured server/API hostnames.');
        }

        return $url;
    }

    private function credentials(string $ciphertext): array
    {
        try { $plain = Crypt::decryptString($ciphertext); }
        catch (Throwable) { throw new RuntimeException('Server credentials cannot be decrypted. Re-enter the API token in server settings.'); }
        $credentials = json_decode($plain, true);
        if (! is_array($credentials) || (empty($credentials['api_key']) && (empty($credentials['username']) || empty($credentials['api_token'])))) {
            throw new RuntimeException('Hosting API credentials are missing or incomplete.');
        }
        return $credentials;
    }

    private function baseUrl(object $server): string
    {
        $host = trim((string) $server->hostname);
        if (preg_match('#^https?://#i', $host) || str_contains($host, '/') || str_contains($host, '@')) {
            throw new RuntimeException('Server hostname must be a plain host name or IP address.');
        }
        $settings = json_decode((string) $server->settings, true) ?: [];
        if ($server->module === 'cyberpanel') {
            $port = (int) ($settings['whm_port'] ?? 8090);
            if (! in_array($port, [8090, 8091], true)) $port = 8090;

            return 'https://'.$host.':'.$port;
        }
        $port = (int) ($settings['whm_port'] ?? 2087);
        if (! in_array($port, [2087, 2086], true)) $port = 2087;
        return 'https://'.$host.':'.$port;
    }
}
