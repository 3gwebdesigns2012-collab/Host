<?php

namespace App\Services\Extension;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * One door to every AI provider (AK.92 model registry). Callers ask for a *feature* ("copy", "translate", "extract",
 * "reseller_ai", "assistant", "explain") and never see a key. The providers the administrator activated under
 * Configuration → AI providers (App\Services\Extension\AiProviders) answer in priority order; a model registered for
 * the feature in `ai_models` is tried first. Without an activated provider the gateway answers honestly
 * ("no provider configured") and the caller falls back to the local generator. Every call is logged in ai_call_log
 * for the model_usage insight.
 *
 * @return array{ok:bool, text:string, provider:string, model:string, honest:bool, reason:string, latency_ms:int}
 */
final class AiGateway
{
    /** Registry rows for a feature that may be used (enabled and not in honest mode), oldest first. */
    private static function registry(string $feature): array
    {
        try {
            if (! Schema::hasTable('ai_models')) { return []; }
            return DB::table('ai_models')->whereNull('deleted_at')->where('feature', $feature)->where('enabled', true)->where('honest_mode', false)->orderBy('id')->get()->all();
        } catch (Throwable) { return []; }
    }

    /**
     * Providers to try for a feature: first the models registered for it (their key comes from the activated provider
     * of the same name, or from the environment variable the registry names), then every other activated provider.
     * @return array<int,array{provider:string,model:string,key:string,base_url:string,max_tokens:int}>
     */
    public static function candidates(string $feature): array
    {
        $out = [];
        $seen = [];
        $rows = AiProviders::rows();
        // A configured feature in honest mode or disabled must not fall through to a provider.
        $configured = self::model($feature);
        if ($configured && (! $configured->enabled || $configured->honest_mode)) { return []; }
        foreach (self::registry($feature) as $row) {
            $provider = strtolower(trim((string) $row->provider));
            if (! isset(AiProviders::DRIVERS[$provider]) || isset($seen[$provider])) { continue; }
            if (isset($rows[$provider]) && ! $rows[$provider]->enabled) { continue; }
            $key = AiProviders::key($provider);
            if ($key === '') {
                $env = trim((string) ($row->api_key_env ?? ''));
                $key = $env !== '' ? (string) (getenv($env) ?: ($_ENV[$env] ?? '')) : '';
            }
            if ($key === '') { continue; }
            $out[] = ['provider' => $provider, 'model' => (string) ($row->model ?: ($rows[$provider]->model ?? '')), 'key' => $key,
                'base_url' => (string) ($rows[$provider]->base_url ?? ''), 'max_tokens' => (int) ($row->max_tokens ?: 700)];
            $seen[$provider] = true;
        }
        foreach (AiProviders::active() as $p) {
            if (! isset($seen[$p['provider']])) { $out[] = $p; $seen[$p['provider']] = true; }
        }
        return $out;
    }

    public static function call(string $feature, string $prompt, array $opts = []): array
    {
        $started = microtime(true);
        $candidates = self::candidates($feature);
        if ($candidates === []) { return self::answer(false, '', 'none', '', true, self::whyNone($feature), $started, $feature); }
        $tried = 0;
        $last = ['provider' => $candidates[0]['provider'], 'model' => $candidates[0]['model'], 'reason' => 'no_candidate'];
        foreach ($candidates as $candidate) {
            if ($tried >= 3) { break; }
            $tried++;
            if (! empty($opts['model'])) { $candidate['model'] = (string) $opts['model']; }
            $r = AiProviders::request($candidate, $prompt, $opts);
            if ($r['ok']) {
                return self::answer(true, mb_substr($r['text'], 0, (int) ($opts['max_chars'] ?? 6000)), $candidate['provider'], $candidate['model'], false, '', $started, $feature);
            }
            $last = ['provider' => $candidate['provider'], 'model' => $candidate['model'], 'reason' => $r['reason']];
        }
        return self::answer(false, '', $last['provider'], $last['model'], false, 'provider_error:'.$last['reason'], $started, $feature);
    }

    /** Why no provider could be tried (honest reasons only; never a key). */
    private static function whyNone(string $feature): string
    {
        $registry = self::registry($feature);
        if ($registry !== []) {
            foreach ($registry as $row) {
                $env = trim((string) ($row->api_key_env ?? ''));
                if ($env !== '' && ! (getenv($env) ?: ($_ENV[$env] ?? ''))) { return 'key_missing:'.$env; }
            }
            return 'key_missing';
        }
        if (AiProviders::rows() !== []) { return 'no_active_provider'; }
        return 'no_model_configured';
    }

    /** True when at least one provider is activated; the consoles use it to show or hide AI actions. */
    public static function status(): array
    {
        $active = AiProviders::active();
        return ['active' => $active !== [], 'providers' => array_map(static fn ($p) => $p['provider'], $active), 'model' => $active[0]['model'] ?? ''];
    }

    private static function answer(bool $ok, string $text, string $provider, string $model, bool $honest, string $reason, float $started, string $feature): array
    {
        $ms = (int) round((microtime(true) - $started) * 1000);
        try { if (Schema::hasTable('ai_call_log')) { DB::table('ai_call_log')->insert(['feature' => $feature, 'provider' => $provider ?: 'none', 'ok' => $ok, 'latency_ms' => $ms, 'tokens' => $ok ? (int) ceil(mb_strlen($text) / 4) : 0, 'cost_minor' => 0, 'created_at' => now(), 'updated_at' => now()]); } } catch (Throwable) {}
        return ['ok' => $ok, 'text' => $text, 'provider' => $provider, 'model' => $model, 'honest' => $honest, 'reason' => $reason, 'latency_ms' => $ms];
    }

    /** The registry row for a feature (first enabled row, else first row, else null). Never returns the key. */
    public static function model(string $feature): ?object
    {
        try {
            if (! Schema::hasTable('ai_models')) { return null; }
            $rows = DB::table('ai_models')->whereNull('deleted_at')->where('feature', $feature)->orderByDesc('enabled')->orderBy('id')->get();
            return $rows->first();
        } catch (Throwable) { return null; }
    }

    /** Plain, provider-neutral sentence for the UI. Individual features describe their own fallback. */
    public static function explain(array $r): string
    {
        if ($r['ok']) { return 'AI assistance completed in '.(int) ($r['latency_ms'] ?? 0).' ms.'; }
        $reason = (string) ($r['reason'] ?? '');
        if (in_array($reason, ['no_model_configured', 'no_active_provider'], true) || str_starts_with($reason, 'key_missing') || $reason === 'model_disabled_or_honest_mode') {
            return 'AI assistance is not currently available for this feature.';
        }
        return 'AI assistance could not complete this request just now.';
    }
}
