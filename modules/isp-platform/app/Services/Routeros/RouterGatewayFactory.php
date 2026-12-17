<?php
namespace App\Services\Routeros;

use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/** Creates gateways for router rows; swap in tests to avoid network I/O. */
class RouterGatewayFactory
{
    /**
     * Decrypt the router's API credentials. Accepts {username,password} or {user,pass}; never logs the values.
     * @return array{username?:string,password?:string,host?:string,port?:int,timeout?:int,services?:string,login_url?:string}
     */
    public function credentials(object $router): array
    {
        if (empty($router->credentials_encrypted)) { return []; }
        try { $decoded = json_decode(Crypt::decryptString((string)$router->credentials_encrypted), true); } catch (\Throwable) { return []; }
        $credentials = is_array($decoded) ? $decoded : [];
        if (!isset($credentials['username']) && isset($credentials['user'])) { $credentials['username'] = $credentials['user']; }
        if (!isset($credentials['password']) && isset($credentials['pass'])) { $credentials['password'] = $credentials['pass']; }
        return $credentials;
    }

    public function forRouter(object $router): RouterGateway
    {
        $credentials = $this->credentials($router);
        if (empty($credentials['username']) || empty($credentials['password'])) {
            throw new RuntimeException('Router API credentials are not configured.');
        }
        return new SocketRouterGateway((string)$router->host, (int)($router->api_port ?? 8728), $credentials);
    }

    /** Which account types to manage on this router: hotspot users always, PPPoE secrets when credentials.services lists "pppoe". @return string[] */
    public function services(object $router): array
    {
        $services = ['hotspot'];
        $configured = array_filter(array_map('trim', explode(',', (string)($this->credentials($router)['services'] ?? ''))));
        foreach ($configured as $service) { if (in_array($service, ['hotspot', 'pppoe'], true) && !in_array($service, $services, true)) { $services[] = $service; } }
        return $services;
    }

    /** Browser URL of the hotspot login endpoint, overridden by credentials.login_url for routers behind NAT or non-standard ports. */
    public function loginUrl(object $router): string
    {
        $override = trim((string)($this->credentials($router)['login_url'] ?? ''));
        if ($override !== '' && preg_match('~^https?://[^\s/]+(?::\d+)?(?:/\S*)?$~i', $override)) { return $override; }
        return 'http://' . (string)$router->host . '/login';
    }
}
