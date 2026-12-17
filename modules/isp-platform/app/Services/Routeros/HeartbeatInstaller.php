<?php
namespace App\Services\Routeros;

use App\Support\RouterHeartbeatAgent;
use RuntimeException;

/**
 * Installs (or replaces) the platform heartbeat agent on a router over the RouterOS API, so that the console can
 * bring a router online without anyone pasting a script into the router's terminal.
 */
class HeartbeatInstaller
{
    public function __construct(private readonly RouterGatewayFactory $gateways)
    {
    }

    /**
     * @return array{installed:bool, steps:array<int,string>}
     * @throws RouterUnreachableException when the router cannot be reached or the login is refused
     * @throws RuntimeException when the router answers a command with a trap
     */
    public function install(object $router, string $token, string $baseUrl): array
    {
        $gateway = $this->gateways->forRouter($router);
        $steps = [];
        foreach (['/system/script', '/system/scheduler'] as $path) {
            foreach ($gateway->print($path, ['name' => RouterHeartbeatAgent::NAME]) as $row) {
                if (empty($row['.id'])) { continue; }
                $this->check($gateway->comm($path.'/remove', ['.id' => (string) $row['.id']]), 'remove the existing '.$path.' entry');
                $steps[] = 'removed '.$path.' '.$row['.id'];
            }
        }
        foreach (RouterHeartbeatAgent::installCommands((int) $router->id, $token, $baseUrl) as $step) {
            $this->check($gateway->comm($step['command'], $step['words']), 'run '.$step['command']);
            $steps[] = 'ran '.$step['command'];
        }
        return ['installed' => true, 'steps' => $steps];
    }

    /** @param array{trap?:?string} $result */
    private function check(array $result, string $what): void
    {
        if (! empty($result['trap'])) { throw new RuntimeException('The router refused to '.$what.': '.$result['trap']); }
    }
}
