<?php
namespace Tests\Support;

use App\Services\Routeros\RouterGateway;
use App\Services\Routeros\RouterGatewayFactory;

/** Hands out one shared FakeRouterGateway so tests can inspect what the provisioner did. */
final class FakeRouterGatewayFactory extends RouterGatewayFactory
{
    public FakeRouterGateway $gateway;
    /** @var array<int, string[]> router id => services (default hotspot only) */
    public array $servicesByRouter = [];

    public function __construct(?FakeRouterGateway $gateway = null) { $this->gateway = $gateway ?? new FakeRouterGateway(); }

    public function credentials(object $router): array { return ['username' => 'admin', 'password' => 'secret']; }
    public function forRouter(object $router): RouterGateway { return $this->gateway; }
    public function services(object $router): array { return $this->servicesByRouter[(int)$router->id] ?? ['hotspot']; }
}
