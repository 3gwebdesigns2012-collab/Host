<?php
namespace Tests\Support;

use App\Services\Routeros\RouterGateway;
use App\Services\Routeros\RouterUnreachableException;
use RuntimeException;

/** In-memory stand-in for a MikroTik: supports print/add/set/remove on any path, exact ?attribute filters, and traps. */
final class FakeRouterGateway implements RouterGateway
{
    /** @var array<string, array<int, array<string,string>>> */
    public array $tables = [];
    /** @var array<int, array{command:string,words:array}> */
    public array $calls = [];
    /** Paths that answer with a trap, e.g. /ppp/* on a router without the PPP package. @var string[] */
    public array $unsupported = [];
    public bool $unreachable = false;
    /** Text `/export` returns (null → the fake answers with a trap, like a router without the export permission). @var string|null */
    public ?string $export = null;
    private int $sequence = 0;

    /** @param array<int, array<string,string>> $rows */
    public function seed(string $path, array $rows): void
    {
        foreach ($rows as $row) { $this->tables[$path][] = ['.id' => '*'.(++$this->sequence)] + $row; }
    }

    public function comm(string $command, array $words = []): array
    {
        $this->calls[] = ['command' => $command, 'words' => $words];
        if ($this->unreachable) { throw new RouterUnreachableException('fake router unreachable'); }
        $done = ['replies' => [], 'trap' => null, 'done' => true];
        if (str_ends_with($command, '/print')) {
            $path = substr($command, 0, -6);
            if (in_array($path, $this->unsupported, true)) { return ['replies' => [], 'trap' => 'no such command', 'done' => false]; }
            $rows = $this->tables[$path] ?? [];
            foreach ($words as $key => $value) {
                if (str_starts_with((string)$key, '?')) {
                    $attribute = substr((string)$key, 1);
                    $rows = array_values(array_filter($rows, static fn(array $row) => ($row[$attribute] ?? null) === (string)$value));
                }
            }
            return ['replies' => $rows, 'trap' => null, 'done' => true];
        }
        $slash = strrpos($command, '/');
        $path = substr($command, 0, $slash);
        $verb = substr($command, $slash + 1);
        if (in_array($path, $this->unsupported, true)) { return ['replies' => [], 'trap' => 'no such command', 'done' => false]; }
        $this->tables[$path] ??= [];
        $attributes = array_filter($words, static fn($key) => !is_int($key), ARRAY_FILTER_USE_KEY);
        $id = $words['.id'] ?? $words['numbers'] ?? null;   // RouterOS accepts either word for the item id
        switch ($verb) {
            case 'add':
                $this->tables[$path][] = ['.id' => '*'.(++$this->sequence)] + $attributes;
                return $done;
            case 'set':
                foreach ($this->tables[$path] as &$row) { if ($row['.id'] === $id) { $row = array_merge($row, array_diff_key($attributes, ['.id' => true])); } }
                unset($row);
                return $done;
            case 'export':
                if ($this->export === null) { return ['replies' => [], 'trap' => 'no such command', 'done' => false]; }
                $chunks = str_split($this->export, 1024);
                return ['replies' => array_map(static fn(string $chunk) => ['ret' => $chunk], $chunks ?: ['']), 'trap' => null, 'done' => true];
            case 'remove':
                $this->tables[$path] = array_values(array_filter($this->tables[$path], static fn(array $row) => $row['.id'] !== $id));
                return $done;
            case 'reset-counters':
                foreach ($this->tables[$path] as &$row) { if ($row['.id'] === $id) { $row['uptime'] = '0s'; } }
                unset($row);
                return $done;
        }
        return ['replies' => [], 'trap' => 'no such command', 'done' => false];
    }

    public function print(string $path, array $filters = []): array
    {
        $words = [];
        foreach ($filters as $key => $value) { $words['?'.$key] = (string)$value; }
        $result = $this->comm($path.'/print', $words);
        if (!empty($result['trap'])) { throw new RuntimeException('Router print failed: '.$result['trap']); }
        return $result['replies'];
    }

    /** @return array<int, array<string,string>> */
    public function rows(string $path): array { return $this->tables[$path] ?? []; }

    /** @return string[] */
    public function commands(): array { return array_map(static fn(array $call) => $call['command'], $this->calls); }

    public function name(): string { return 'fake-router.test'; }

    public function export(bool $hideSensitive = true): string
    {
        $result = $this->comm('/export', $hideSensitive ? ['hide-sensitive'] : []);
        if (! empty($result['trap']) || empty($result['replies'])) { throw new RuntimeException('Router export failed: '.($result['trap'] ?? 'empty')); }
        return \App\Services\Routeros\RouterExportText::join($result['replies']);
    }
}
