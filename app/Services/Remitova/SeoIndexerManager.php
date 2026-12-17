<?php

namespace App\Services\Remitova;

use App\Models\IntegrationConfig;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SeoIndexerManager
{
    private const PROVIDERS = ['speedyindex', 'seolinkindexer'];

    public function providers(): array
    {
        return self::PROVIDERS;
    }

    public function enabled(string $provider, ?int $tenantId): bool
    {
        return $this->configuration($provider, $tenantId) !== null;
    }

    public function verify(string $provider, ?int $tenantId): void
    {
        $credentials = $this->credentials($provider, $tenantId, false);
        if ($provider === 'speedyindex') {
            $response = Http::acceptJson()->withHeaders(['Authorization' => $credentials['api_key']])
                ->connectTimeout(8)->timeout(20)->get('https://api.speedyindex.com/v2/account');
            if (! $response->successful() || (int) $response->json('code', -1) !== 0
                || ! is_array($response->json('balance'))) {
                throw new RuntimeException('SpeedyIndex API verification failed. Check the API key and account access.');
            }
            return;
        }

        $response = Http::acceptJson()->asForm()->connectTimeout(8)->timeout(20)
            ->post('https://seolinkindexer.com/api/v1', ['action' => 'balance', 'key' => $credentials['api_key']]);
        if (! $response->successful() || ! is_array($response->json('data')) || ! empty($response->json('error'))) {
            throw new RuntimeException('SEO Link Indexer API verification failed. Check the API key and account access.');
        }
    }

    /** Submit only operator-recorded backlink placement URLs; provider acceptance is not proof of indexing. */
    public function submit(string $provider, ?int $tenantId, int $seoOrderId, array $urls): array
    {
        $credentials = $this->credentials($provider, $tenantId);
        $urls = array_values(array_unique(array_filter(array_map('trim', $urls))));
        if ($urls === [] || count($urls) > 100) {
            throw new RuntimeException('The indexing request must contain between one and 100 campaign URLs.');
        }
        foreach ($urls as $url) {
            $parts = parse_url($url);
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
                || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                || empty($parts['host'])) {
                throw new RuntimeException('The campaign contains an invalid HTTP(S) URL; indexing was not submitted.');
            }
        }

        if ($provider === 'speedyindex') {
            $response = Http::acceptJson()->withHeaders(['Authorization' => $credentials['api_key']])
                ->connectTimeout(8)->timeout(35)->post('https://api.speedyindex.com/v2/task/google/indexer/create', [
                    'title' => 'Remitova SEO campaign '.$seoOrderId,
                    'urls' => $urls,
                    'pay_per_indexed' => true,
                ]);
            if (! $response->successful() || (int) $response->json('code', -1) !== 0) {
                throw new RuntimeException('SpeedyIndex did not accept the campaign URL submission. Check the provider account balance and task limits.');
            }
            $taskId = $response->json('result.id') ?? $response->json('result.task_id')
                ?? $response->json('task_id') ?? $response->json('id');
            return [
                'provider' => 'speedyindex',
                'submission_status' => 'accepted',
                'task_id' => is_scalar($taskId) ? mb_substr((string) $taskId, 0, 120) : null,
                'url_count' => count($urls),
                'note' => 'Provider accepted the Google indexing task; this is not confirmation that any URL is indexed.',
            ];
        }

        if ($provider === 'seolinkindexer') {
            $response = Http::acceptJson()->asForm()->connectTimeout(8)->timeout(35)->post('https://seolinkindexer.com/api/v1', [
                'action' => 'url-submit',
                'key' => $credentials['api_key'],
                'name' => 'Remitova SEO campaign '.$seoOrderId,
                'dripfeed_days' => 1,
                'links' => implode("\n", $urls),
            ]);
            if (! $response->successful() || ! is_scalar($response->json('success')) || ! empty($response->json('error'))) {
                throw new RuntimeException('SEO Link Indexer did not accept the campaign URL submission. Check provider account credits and URL limits.');
            }
            return [
                'provider' => 'seolinkindexer',
                'submission_status' => 'accepted',
                'task_id' => null,
                'url_count' => count($urls),
                'note' => 'Provider acknowledged the indexing request; this is not confirmation that any URL is indexed.',
            ];
        }

        throw new RuntimeException('Unsupported SEO indexing provider.');
    }

    /** Retrieve provider-reported task progress and per-URL outcome without treating it as independent verification. */
    public function refresh(string $provider, ?int $tenantId, int $seoOrderId, ?string $taskId): array
    {
        $credentials = $this->credentials($provider, $tenantId);
        if ($provider === 'speedyindex') {
            if (! $taskId) throw new RuntimeException('The indexer task ID is missing; no status report can be retrieved.');
            $headers = ['Authorization' => $credentials['api_key']];
            $statusResponse = Http::acceptJson()->withHeaders($headers)->connectTimeout(8)->timeout(25)
                ->post('https://api.speedyindex.com/v2/task/google/indexer/status', ['task_ids' => [$taskId]]);
            if (! $statusResponse->successful() || (int) $statusResponse->json('code', -1) !== 0) {
                throw new RuntimeException('SpeedyIndex could not return the task status.');
            }
            $task = collect((array) $statusResponse->json('result', []))->first(
                fn ($item) => is_array($item) && (string) ($item['id'] ?? '') === $taskId
            );
            if (! is_array($task)) throw new RuntimeException('SpeedyIndex did not return the requested task.');
            $result = [
                'provider' => 'speedyindex', 'state' => ! empty($task['is_completed']) ? 'completed' : 'processing',
                'task_id' => $taskId, 'size' => (int) ($task['size'] ?? 0),
                'processed_count' => (int) ($task['processed_count'] ?? 0),
                'indexed_count' => (int) ($task['indexed_count'] ?? 0),
                'source' => 'Status reported by SpeedyIndex; not an independent index check.',
            ];
            if ($result['state'] === 'completed') {
                $reportResponse = Http::acceptJson()->withHeaders($headers)->connectTimeout(8)->timeout(35)
                    ->post('https://api.speedyindex.com/v2/task/google/indexer/fullreport', ['task_id' => $taskId]);
                if (! $reportResponse->successful() || (int) $reportResponse->json('code', -1) !== 0
                    || ! is_array($reportResponse->json('result'))) {
                    throw new RuntimeException('SpeedyIndex marked the task complete but did not return a full report.');
                }
                $report = (array) $reportResponse->json('result');
                $result['indexed_links'] = $this->safeLinks((array) ($report['indexed_links'] ?? []));
                $result['unindexed_links'] = $this->safeLinks((array) ($report['unindexed_links'] ?? []), true);
                $result['processed_count'] = (int) ($report['processed_count'] ?? $result['processed_count']);
                $result['size'] = (int) ($report['size'] ?? $result['size']);
                $result['indexed_count'] = count($result['indexed_links']);
                $result['unindexed_count'] = count($result['unindexed_links']);
            }
            return $result;
        }

        if ($provider === 'seolinkindexer') {
            $response = Http::acceptJson()->asForm()->connectTimeout(8)->timeout(30)
                ->post('https://seolinkindexer.com/api/v1', ['action' => 'indexing-list', 'key' => $credentials['api_key']]);
            if (! $response->successful() || ! is_array($response->json('data')) || ! empty($response->json('error'))) {
                throw new RuntimeException('SEO Link Indexer could not return the campaign status.');
            }
            $batchName = 'Remitova SEO campaign '.$seoOrderId;
            $batch = collect((array) $response->json('data'))->first(
                fn ($item) => is_array($item) && (string) ($item['name'] ?? '') === $batchName
            );
            if (! is_array($batch)) throw new RuntimeException('SEO Link Indexer has not listed this campaign batch yet.');
            $links = $this->safeLinks((array) ($batch['links'] ?? []), true);
            $indexedCount = count(array_filter($links, fn ($link) => ($link['status'] ?? '') === 'indexed'));
            return [
                'provider' => 'seolinkindexer',
                'state' => $links !== [] && $indexedCount === count($links) ? 'completed' : 'processing',
                'batch_id' => isset($batch['id']) && is_scalar($batch['id']) ? mb_substr((string) $batch['id'], 0, 120) : null,
                'size' => count($links), 'processed_count' => $indexedCount, 'indexed_count' => $indexedCount,
                'links' => $links,
                'source' => 'Per-URL status reported by SEO Link Indexer; not an independent index check.',
            ];
        }

        throw new RuntimeException('Unsupported SEO indexing provider.');
    }

    private function safeLinks(array $links, bool $includeStatus = false): array
    {
        $safe = [];
        foreach ($links as $link) {
            if (! is_array($link)) continue;
            $url = trim((string) ($link['url'] ?? ''));
            $parts = parse_url($url);
            if (! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
                || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
                || empty($parts['host'])) continue;
            $item = ['url' => mb_substr($url, 0, 2048)];
            if ($includeStatus && isset($link['status']) && is_scalar($link['status'])) {
                $item['status'] = mb_substr((string) $link['status'], 0, 32);
            }
            if (isset($link['error_code']) && is_numeric($link['error_code'])) $item['error_code'] = (int) $link['error_code'];
            if (isset($link['indexed_at']) && is_scalar($link['indexed_at'])) $item['indexed_at'] = mb_substr((string) $link['indexed_at'], 0, 40);
            $safe[] = $item;
            if (count($safe) >= 100) break;
        }
        return $safe;
    }

    private function configuration(string $provider, ?int $tenantId, bool $requireEnabled = true): ?array
    {
        if (! in_array($provider, self::PROVIDERS, true)) return null;
        $query = IntegrationConfig::query()->where('provider', $provider);
        if ($tenantId) {
            $query->where(fn ($q) => $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id'))
                ->orderByRaw('CASE WHEN tenant_id = ? THEN 0 ELSE 1 END', [$tenantId]);
        } else {
            $query->whereNull('tenant_id');
        }
        $record = $query->first();
        if (! $record || ($requireEnabled && ! $record->is_enabled)) return null;
        $secrets = is_array($record->secrets) ? $record->secrets : (json_decode((string) $record->secrets, true) ?: []);
        $apiKey = trim((string) ($secrets['api_key'] ?? ''));
        return $apiKey !== '' ? ['api_key' => $apiKey] : null;
    }

    private function credentials(string $provider, ?int $tenantId, bool $requireEnabled = true): array
    {
        $credentials = $this->configuration($provider, $tenantId, $requireEnabled);
        if (! $credentials) throw new RuntimeException('The selected SEO indexing provider is not verified and enabled.');
        return $credentials;
    }
}
