<?php
namespace App\Services\Routeros;

use RuntimeException;

/** Talks to a real router over the RouterOS API using credentials decrypted by the caller. */
final class SocketRouterGateway implements RouterGateway
{
    private RouterOsClient $client;

    /** @param array{username?:string,password?:string,host?:string,port?:int,timeout?:int} $credentials */
    public function __construct(private readonly string $host, private readonly int $port, private readonly array $credentials)
    {
        $username = (string)($credentials['username'] ?? '');
        $password = (string)($credentials['password'] ?? '');
        if ($username === '' || $password === '') { throw new RuntimeException('Router API credentials are incomplete (username and password required).'); }
        $this->client = new RouterOsClient($credentials['host'] ?? $host, $username, $password, (int)($credentials['port'] ?? $port), (int)($credentials['timeout'] ?? 4));
    }

    public function comm(string $command, array $words = []): array { return $this->client->comm($command, $words); }
    public function print(string $path, array $filters = []): array { return $this->client->print($path, $filters); }
    public function name(): string { return $this->host; }

    public function export(bool $hideSensitive = true): string
    {
        $result = $this->client->comm('/export', $hideSensitive ? ['hide-sensitive'] : []);
        if (! empty($result['trap'])) { throw new RuntimeException('Router export failed: '.$result['trap']); }
        return RouterExportText::join($result['replies']);
    }
}
