<?php
namespace App\Services\Extension;

use App\Services\Platform\AuditHashChain;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The AI providers the platform administrator activates, with their API keys (AK.92 model registry, console-managed).
 *
 * One row per provider in `ai_providers`. The key is stored encrypted and is never returned to the browser. A
 * provider takes part in AI features only when it is switched on and has a key; every AI service of the platform
 * asks AiGateway, which asks the activated providers in priority order. With none activated the services keep
 * answering from the platform's own data and say so.
 *
 * @return array{ok:bool,text:string,status:int,reason:string}
 */
final class AiProviders
{
    /** driver => how to call it. `models` are suggestions; the administrator may type any model name. */
    public const DRIVERS = [
        'openai' => ['label' => 'OpenAI', 'endpoint' => 'https://api.openai.com/v1/chat/completions', 'models' => ['gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1'], 'key_hint' => 'Starts with sk-', 'where' => 'platform.openai.com → API keys'],
        'anthropic' => ['label' => 'Anthropic Claude', 'endpoint' => 'https://api.anthropic.com/v1/messages', 'models' => ['claude-3-5-haiku-latest', 'claude-3-5-sonnet-latest', 'claude-3-7-sonnet-latest'], 'key_hint' => 'Starts with sk-ant-', 'where' => 'console.anthropic.com → API keys'],
        'gemini' => ['label' => 'Google Gemini', 'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent', 'models' => ['gemini-2.0-flash', 'gemini-2.5-flash', 'gemini-1.5-flash'], 'key_hint' => 'Starts with AIza', 'where' => 'aistudio.google.com → Get API key'],
        'groq' => ['label' => 'Groq', 'endpoint' => 'https://api.groq.com/openai/v1/chat/completions', 'models' => ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant'], 'key_hint' => 'Starts with gsk_', 'where' => 'console.groq.com → API keys'],
        'deepseek' => ['label' => 'DeepSeek', 'endpoint' => 'https://api.deepseek.com/chat/completions', 'models' => ['deepseek-chat', 'deepseek-reasoner'], 'key_hint' => 'Starts with sk-', 'where' => 'platform.deepseek.com → API keys'],
        'mistral' => ['label' => 'Mistral', 'endpoint' => 'https://api.mistral.ai/v1/chat/completions', 'models' => ['mistral-small-latest', 'open-mistral-nemo', 'mistral-large-latest'], 'key_hint' => 'A Mistral API key', 'where' => 'console.mistral.ai → API keys'],
        'openrouter' => ['label' => 'OpenRouter', 'endpoint' => 'https://openrouter.ai/api/v1/chat/completions', 'models' => ['openai/gpt-4o-mini', 'anthropic/claude-3.5-haiku', 'google/gemini-2.0-flash-001'], 'key_hint' => 'Starts with sk-or-', 'where' => 'openrouter.ai → Keys'],
        'xai' => ['label' => 'xAI Grok', 'endpoint' => 'https://api.x.ai/v1/chat/completions', 'models' => ['grok-2-latest', 'grok-2-mini'], 'key_hint' => 'Starts with xai-', 'where' => 'console.x.ai → API keys'],
        'openai-compatible' => ['label' => 'Other (OpenAI-compatible)', 'endpoint' => '{base_url}/chat/completions', 'models' => [], 'key_hint' => 'The bearer token of that service', 'where' => 'Any service that speaks the OpenAI chat-completions API (base URL required)'],
    ];

    private static ?array $rows = null;

    /** @return array<string,object> provider => row */
    public static function rows(): array
    {
        if (self::$rows !== null) { return self::$rows; }
        try { $rows = DB::table('ai_providers')->get()->keyBy('provider')->all(); } catch (Throwable) { $rows = []; }
        return self::$rows = $rows;
    }

    public static function flush(): void
    {
        self::$rows = null;
    }

    /** The decrypted key of a provider, or '' when none is stored. */
    public static function key(string $provider): string
    {
        $row = self::rows()[$provider] ?? null;
        if (! $row || empty($row->api_key_encrypted)) { return ''; }
        try { return Crypt::decryptString((string) $row->api_key_encrypted); } catch (Throwable) { return ''; }
    }

    /**
     * Activated providers in the order they are tried: switched on, with a key, lowest priority number first.
     * @return array<int,array{provider:string,model:string,key:string,base_url:string,max_tokens:int}>
     */
    public static function active(): array
    {
        $out = [];
        $rows = self::rows();
        uasort($rows, static fn ($a, $b) => ((int) $a->priority <=> (int) $b->priority) ?: ((int) $a->id <=> (int) $b->id));
        foreach ($rows as $provider => $row) {
            if (! $row->enabled || ! isset(self::DRIVERS[$provider])) { continue; }
            $key = self::key($provider);
            if ($key === '') { continue; }
            $out[] = ['provider' => $provider, 'model' => (string) ($row->model ?: (self::DRIVERS[$provider]['models'][0] ?? '')), 'key' => $key,
                'base_url' => (string) ($row->base_url ?? ''), 'max_tokens' => 700];
        }
        return $out;
    }

    /** The console view: every driver with its state. Secrets are reported as set / not set only. */
    public static function describe(): array
    {
        $rows = self::rows();
        $out = [];
        foreach (self::DRIVERS as $provider => $meta) {
            $row = $rows[$provider] ?? null;
            $out[] = [
                'provider' => $provider,
                'label' => $meta['label'],
                'endpoint' => $meta['endpoint'],
                'models' => $meta['models'],
                'key_hint' => $meta['key_hint'],
                'where' => $meta['where'],
                'needs_base_url' => $provider === 'openai-compatible',
                'enabled' => (bool) ($row->enabled ?? false),
                'key_set' => ! empty($row->api_key_encrypted),
                'model' => (string) ($row->model ?? ''),
                'base_url' => (string) ($row->base_url ?? ''),
                'priority' => (int) ($row->priority ?? 100),
                'last_test_at' => $row->last_test_at ?? null,
                'last_test_result' => $row->last_test_result ?? null,
                'updated_at' => $row->updated_at ?? null,
            ];
        }
        $active = self::active();
        return ['providers' => $out, 'active' => array_map(static fn ($p) => ['provider' => $p['provider'], 'model' => $p['model']], $active)];
    }

    /**
     * Save one provider. A blank key keeps the stored one; `clear_key` removes it.
     */
    public static function save(string $provider, array $input, ?int $actorId = null): array
    {
        abort_unless(isset(self::DRIVERS[$provider]), 404, 'Unknown AI provider.');
        $rows = self::rows();
        $row = $rows[$provider] ?? null;
        $key = $row->api_key_encrypted ?? null;
        if (! empty($input['clear_key'])) {
            $key = null;
        } elseif (isset($input['api_key']) && trim((string) $input['api_key']) !== '') {
            $key = Crypt::encryptString(trim((string) $input['api_key']));
        }
        $enabled = array_key_exists('enabled', $input) ? (bool) $input['enabled'] : (bool) ($row->enabled ?? false);
        $model = array_key_exists('model', $input) ? mb_substr(trim((string) $input['model']), 0, 80) : (string) ($row->model ?? '');
        $baseUrl = array_key_exists('base_url', $input) ? rtrim(trim((string) $input['base_url']), '/') : (string) ($row->base_url ?? '');
        $priority = array_key_exists('priority', $input) ? max(1, min(999, (int) $input['priority'])) : (int) ($row->priority ?? 100);
        if ($baseUrl !== '') {
            $parts = parse_url($baseUrl);
            abort_unless(is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ! empty($parts['host']) && empty($parts['user']) && empty($parts['pass']), 422, 'The base URL must be an https:// address without a user name or password.');
        }
        if ($provider === 'openai-compatible' && $baseUrl === '') { abort(422, 'This provider needs the base URL of the service.'); }
        if ($enabled && $key === null) { abort(422, 'Add the API key before switching this provider on.'); }

        DB::table('ai_providers')->updateOrInsert(['provider' => $provider], [
            'api_key_encrypted' => $key,
            'base_url' => $baseUrl !== '' ? $baseUrl : null,
            'model' => $model !== '' ? $model : null,
            'enabled' => $enabled,
            'priority' => $priority,
            'updated_by' => $actorId,
            'updated_at' => now(),
            'created_at' => now(),
        ]);
        AuditHashChain::record(['actor_id' => $actorId, 'event' => 'platform.ai_provider_saved', 'subject_type' => 'ai_provider', 'subject_id' => $provider,
            'metadata' => json_encode(['enabled' => $enabled, 'model' => $model, 'key_changed' => $key !== ($row->api_key_encrypted ?? null)])]);
        self::flush();
        return self::describe();
    }

    /**
     * One chat completion. $p is a row of active() (provider, model, key, base_url, max_tokens).
     * @return array{ok:bool,text:string,status:int,reason:string}
     */
    public static function request(array $p, string $prompt, array $opts = []): array
    {
        $provider = (string) $p['provider'];
        $meta = self::DRIVERS[$provider] ?? null;
        if ($meta === null) { return ['ok' => false, 'text' => '', 'status' => 0, 'reason' => 'unknown_provider']; }
        $model = (string) ($opts['model'] ?? $p['model'] ?? '');
        if ($model === '') { return ['ok' => false, 'text' => '', 'status' => 0, 'reason' => 'no_model']; }
        $key = (string) ($p['key'] ?? '');
        $maxTokens = (int) ($opts['max_tokens'] ?? $p['max_tokens'] ?? 700);
        $timeout = (int) ($opts['timeout'] ?? 20);
        $system = (string) ($opts['system'] ?? 'You are a careful assistant for an ISP billing platform. Answer with plain text only.');
        try {
            if ($provider === 'anthropic') {
                $res = Http::timeout($timeout)->connectTimeout(5)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->acceptJson()
                    ->post($meta['endpoint'], ['model' => $model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $prompt]]]);
                $text = trim((string) ($res->json('content.0.text') ?? ''));
            } elseif ($provider === 'gemini') {
                $res = Http::timeout($timeout)->connectTimeout(5)->withHeaders(['x-goog-api-key' => $key])->acceptJson()
                    ->post(str_replace('{model}', rawurlencode($model), $meta['endpoint']), ['contents' => [['parts' => [['text' => $prompt]]]], 'systemInstruction' => ['parts' => [['text' => $system]]], 'generationConfig' => ['maxOutputTokens' => $maxTokens]]);
                $text = trim((string) ($res->json('candidates.0.content.parts.0.text') ?? ''));
            } else {
                $url = $provider === 'openai-compatible' ? rtrim((string) ($p['base_url'] ?? ''), '/').'/chat/completions' : $meta['endpoint'];
                if (! str_starts_with($url, 'https://')) { return ['ok' => false, 'text' => '', 'status' => 0, 'reason' => 'no_base_url']; }
                $res = Http::timeout($timeout)->connectTimeout(5)->withToken($key)->acceptJson()
                    ->post($url, ['model' => $model, 'max_tokens' => $maxTokens, 'temperature' => (float) ($opts['temperature'] ?? 0.3), 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]]]);
                $text = trim((string) ($res->json('choices.0.message.content') ?? ''));
            }
            if ($res->successful() && $text !== '') { return ['ok' => true, 'text' => $text, 'status' => $res->status(), 'reason' => '']; }
            $why = (string) ($res->json('error.message') ?? $res->json('message') ?? '');
            return ['ok' => false, 'text' => '', 'status' => $res->status(), 'reason' => 'HTTP '.$res->status().($why !== '' ? ': '.mb_substr($why, 0, 160) : '')];
        } catch (Throwable $e) {
            return ['ok' => false, 'text' => '', 'status' => 0, 'reason' => 'unreachable: '.mb_substr($e->getMessage() ?: class_basename($e), 0, 160)];
        }
    }

    /** Try one provider with a short prompt and remember the outcome (shown on the console page). */
    public static function test(string $provider, ?int $actorId = null): array
    {
        abort_unless(isset(self::DRIVERS[$provider]), 404, 'Unknown AI provider.');
        $key = self::key($provider);
        if ($key === '') { abort(422, 'No API key is stored for this provider.'); }
        $row = self::rows()[$provider] ?? null;
        $p = ['provider' => $provider, 'model' => (string) ($row->model ?: (self::DRIVERS[$provider]['models'][0] ?? '')), 'key' => $key, 'base_url' => (string) ($row->base_url ?? ''), 'max_tokens' => 256];
        $r = self::request($p, 'Reply with the single word: ready.', ['timeout' => 15]);
        $result = $r['ok'] ? 'ok: '.mb_substr($r['text'], 0, 60) : 'failed: '.$r['reason'];
        try {
            DB::table('ai_providers')->where('provider', $provider)->update(['last_test_at' => now(), 'last_test_result' => mb_substr($result, 0, 250), 'updated_at' => now()]);
            self::flush();
        } catch (Throwable) {}
        return ['ok' => $r['ok'], 'result' => $result, 'provider' => $provider, 'model' => $p['model']];
    }
}
