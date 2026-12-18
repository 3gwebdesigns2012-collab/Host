<?php

namespace App\Services\Remitova;

use App\Models\IntegrationConfig;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DataForSeoClient
{
    private const BASE_URL = 'https://api.dataforseo.com';

    public function configuration(?int $tenantId): ?array
    {
        $query = IntegrationConfig::query()->where('provider', 'dataforseo');
        if ($tenantId) {
            $query->where(function ($q) use ($tenantId) {
                $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
            })->orderByRaw('CASE WHEN tenant_id = ? THEN 0 ELSE 1 END', [$tenantId]);
        } else {
            $query->whereNull('tenant_id');
        }
        $config = $query->first();
        $secrets = is_array($config?->secrets) ? $config->secrets : (json_decode((string) ($config?->secrets ?? ''), true) ?: []);
        if (! $config || ! $config->is_enabled) return null;
        $login = trim((string) ($secrets['login'] ?? ''));
        $password = trim((string) ($secrets['password'] ?? ''));
        return $login !== '' && $password !== '' ? ['login' => $login, 'password' => $password] : null;
    }

    public function verify(?int $tenantId): void
    {
        $credentials = $this->credentialsForVerification($tenantId);
        $response = Http::acceptJson()->withBasicAuth($credentials['login'], $credentials['password'])
            ->connectTimeout(8)->timeout(20)->get(self::BASE_URL.'/v3/appendix/user_data');
        if (! $response->successful() || (int) $response->json('status_code', 0) !== 20000
            || (int) $response->json('tasks.0.status_code', 20000) !== 20000) {
            throw new RuntimeException('DataForSEO credential verification failed. Check the API login and password.');
        }
    }

    public function liveRankings(?int $tenantId, string $domain, string $keyword, string $locationName = 'Kenya', string $languageCode = 'en'): array
    {
        $credentials = $this->configuration($tenantId);
        if (! $credentials) throw new RuntimeException('The DataForSEO integration is not enabled for this workspace.');
        $response = Http::acceptJson()->withBasicAuth($credentials['login'], $credentials['password'])
            ->connectTimeout(8)->timeout(35)->post(self::BASE_URL.'/v3/serp/google/organic/live/advanced', [[
                'keyword' => $keyword,
                'location_name' => $locationName,
                'language_code' => $languageCode,
                'device' => 'desktop',
                'os' => 'windows',
                'depth' => 100,
            ]]);
        if (! $response->successful() || (int) $response->json('status_code', 0) !== 20000
            || (int) $response->json('tasks.0.status_code', 20000) !== 20000) {
            throw new RuntimeException('The SEO data provider could not complete this ranking check. Try again later.');
        }
        $items = array_values(array_filter((array) $response->json('tasks.0.result.0.items', []),
            fn ($item) => is_array($item) && ($item['type'] ?? '') === 'organic'));
        $found = null;
        foreach ($items as $item) {
            $url = strtolower($this->safeResultUrl($item['url'] ?? ''));
            $host = strtolower((string) ($item['domain'] ?? parse_url($url, PHP_URL_HOST) ?? ''));
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                $found = [
                    'position' => isset($item['rank_group']) ? (int) $item['rank_group'] : null,
                    'url' => $url,
                    'title' => mb_substr(strip_tags((string) ($item['title'] ?? '')), 0, 240),
                ];
                break;
            }
        }
        return [
            'provider' => 'Remitova live SEO',
            'keyword' => $keyword,
            'location' => $locationName,
            'checked_at' => now()->toIso8601String(),
            'position' => $found['position'] ?? null,
            'results_examined' => count($items),
            'result_url' => $found['url'] ?? null,
            'result_title' => $found['title'] ?? null,
            'source' => 'Live Google organic SERP results, first 100 positions',
        ];
    }

    public function liveSerpReport(?int $tenantId, string $domain, string $keyword, string $locationName = 'Kenya'): array
    {
        $credentials = $this->configuration($tenantId);
        if (! $credentials) throw new RuntimeException('The DataForSEO integration is not enabled for this workspace.');
        $response = Http::acceptJson()->withBasicAuth($credentials['login'], $credentials['password'])
            ->connectTimeout(8)->timeout(35)->post(self::BASE_URL.'/v3/serp/google/organic/live/advanced', [[
                'keyword' => $keyword,
                'location_name' => $locationName,
                'language_code' => 'en',
                'device' => 'desktop',
                'os' => 'windows',
                'depth' => 100,
            ]]);
        if (! $response->successful() || (int) $response->json('status_code', 0) !== 20000
            || (int) $response->json('tasks.0.status_code', 20000) !== 20000) {
            throw new RuntimeException('The SEO data provider could not complete this report. Try again later.');
        }

        $organic = [];
        $targetPosition = null;
        foreach ((array) $response->json('tasks.0.result.0.items', []) as $item) {
            if (! is_array($item) || ($item['type'] ?? '') !== 'organic') continue;
            $url = $this->safeResultUrl($item['url'] ?? '');
            $host = strtolower((string) ($item['domain'] ?? parse_url($url, PHP_URL_HOST) ?? ''));
            $rank = isset($item['rank_group']) ? (int) $item['rank_group'] : null;
            if ($targetPosition === null && $rank && ($host === $domain || str_ends_with($host, '.'.$domain))) {
                $targetPosition = $rank;
            }
            $organic[] = [
                'position' => $rank,
                'title' => mb_substr(strip_tags((string) ($item['title'] ?? '')), 0, 240),
                'url' => mb_substr($url, 0, 2048),
                'domain' => mb_substr($host, 0, 253),
                'snippet' => mb_substr(strip_tags((string) ($item['description'] ?? '')), 0, 600),
            ];
            if (count($organic) >= 100) break;
        }

        return [
            'provider' => 'Remitova SEO', 'type' => 'google_organic_serp',
            'keyword' => $keyword, 'location' => $locationName, 'target_domain' => $domain,
            'target_position' => $targetPosition, 'results' => $organic,
            'results_count' => count($organic), 'checked_at' => now()->toIso8601String(),
            'source' => 'Live Google organic search results; first 100 organic results.',
        ];
    }

    public function liveBacklinkSummary(?int $tenantId, string $domain): array
    {
        $credentials = $this->configuration($tenantId);
        if (! $credentials) throw new RuntimeException('The SEO data service is not enabled for this workspace.');
        $response = Http::acceptJson()->withBasicAuth($credentials['login'], $credentials['password'])
            ->connectTimeout(8)->timeout(35)->post(self::BASE_URL.'/v3/backlinks/summary/live', [[
                'target' => $domain,
                'include_subdomains' => true,
                'exclude_internal_backlinks' => true,
                'backlinks_status_type' => 'live',
                'rank_scale' => 'one_hundred',
            ]]);
        if (! $response->successful() || (int) $response->json('status_code', 0) !== 20000
            || (int) $response->json('tasks.0.status_code', 20000) !== 20000) {
            throw new RuntimeException('The SEO data service could not complete this backlink summary. Try again later.');
        }
        $summary = $response->json('tasks.0.result.0.items.0');
        if (! is_array($summary)) throw new RuntimeException('The SEO data service returned no backlink summary data.');

        $metricKeys = [
            'backlinks', 'dofollow_backlinks', 'referring_domains', 'referring_main_domains',
            'referring_ips', 'referring_subnets', 'rank', 'main_domain_rank',
            'backlinks_spam_score', 'broken_backlinks', 'broken_pages', 'referring_pages',
        ];
        $metrics = [];
        foreach ($metricKeys as $key) {
            if (array_key_exists($key, $summary) && is_scalar($summary[$key])) $metrics[$key] = $summary[$key];
        }
        return [
            'provider' => 'Remitova SEO', 'type' => 'google_backlink_summary',
            'target_domain' => $domain, 'include_subdomains' => true,
            'checked_at' => now()->toIso8601String(), 'metrics' => $metrics,
            'source' => 'Live backlink summary for this domain, including subdomains.',
        ];
    }

    private function safeResultUrl(mixed $value): string
    {
        $url = trim((string) $value);
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])) return '';
        return mb_substr($url, 0, 2048);
    }

    private function credentialsForVerification(?int $tenantId): array
    {
        $query = IntegrationConfig::query()->where('provider', 'dataforseo');
        if ($tenantId) $query->where('tenant_id', $tenantId);
        else $query->whereNull('tenant_id');
        $config = $query->first();
        $secrets = is_array($config?->secrets) ? $config->secrets : (json_decode((string) ($config?->secrets ?? ''), true) ?: []);
        $login = trim((string) ($secrets['login'] ?? ''));
        $password = trim((string) ($secrets['password'] ?? ''));
        if ($login === '' || $password === '') throw new RuntimeException('Enter both DataForSEO API credentials before verification.');
        return compact('login', 'password');
    }
}
