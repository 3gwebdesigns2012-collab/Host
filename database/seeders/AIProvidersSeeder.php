<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\AiProvider;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Seeder 23: Complete 23-Model / Multi-Provider AI Assistant Registry (Encrypted Keys + Routing & Budget Alerts) */
class AIProvidersSeeder extends Seeder
{
    public function run(): void
    {
        $providers = [
            ['openai', 'OpenAI GPT-4o Mini', 'openai_compatible', 'https://api.openai.com/v1', 'gpt-4o-mini', 0.00015, 0.00060, 1, true],
            ['openai-gpt4o', 'OpenAI GPT-4o (Flagship)', 'openai_compatible', 'https://api.openai.com/v1', 'gpt-4o', 0.00250, 0.01000, 2, true],
            ['openai-o3-mini', 'OpenAI o3-mini (Reasoning)', 'openai_compatible', 'https://api.openai.com/v1', 'o3-mini', 0.00110, 0.00440, 3, false],
            ['anthropic', 'Anthropic Claude 3.5 Haiku', 'anthropic', 'https://api.anthropic.com/v1', 'claude-3-5-haiku-latest', 0.00080, 0.00400, 4, true],
            ['anthropic-sonnet', 'Anthropic Claude Sonnet 4', 'anthropic', 'https://api.anthropic.com/v1', 'claude-sonnet-4-20250514', 0.00300, 0.01500, 5, true],
            ['gemini', 'Google Gemini 2.0 Flash', 'gemini', 'https://generativelanguage.googleapis.com/v1beta', 'gemini-2.0-flash', 0.00010, 0.00040, 6, true],
            ['gemini-pro', 'Google Gemini 2.5 Pro', 'gemini', 'https://generativelanguage.googleapis.com/v1beta', 'gemini-2.5-pro-preview-05-06', 0.00125, 0.01000, 7, true],
            ['groq', 'Groq Cloud Llama 3.3 70B', 'openai_compatible', 'https://api.groq.com/openai/v1', 'llama-3.3-70b-versatile', 0.00006, 0.00008, 8, false],
            ['mistral', 'Mistral Small Latest', 'openai_compatible', 'https://api.mistral.ai/v1', 'mistral-small-latest', 0.00020, 0.00060, 9, false],
            ['mistral-large', 'Mistral Large Latest', 'openai_compatible', 'https://api.mistral.ai/v1', 'mistral-large-latest', 0.00200, 0.00600, 10, false],
            ['cohere', 'Cohere Command R+', 'cohere', 'https://api.cohere.com/v2', 'command-r-plus', 0.00250, 0.01000, 11, false],
            ['deepseek', 'DeepSeek V3 Chat', 'openai_compatible', 'https://api.deepseek.com/v1', 'deepseek-chat', 0.00014, 0.00028, 12, false],
            ['deepseek-r1', 'DeepSeek R1 Reasoner', 'openai_compatible', 'https://api.deepseek.com/v1', 'deepseek-reasoner', 0.00055, 0.00219, 13, false],
            ['xai', 'xAI Grok 2 / 3', 'openai_compatible', 'https://api.x.ai/v1', 'grok-2-latest', 0.00200, 0.01000, 14, false],
            ['perplexity', 'Perplexity Sonar', 'openai_compatible', 'https://api.perplexity.ai', 'sonar', 0.00100, 0.00100, 15, false],
            ['together', 'Together AI Llama 3.3', 'openai_compatible', 'https://api.together.xyz/v1', 'meta-llama/Llama-3.3-70B-Instruct-Turbo', 0.00088, 0.00088, 16, false],
            ['fireworks', 'Fireworks AI Llama 3.3', 'openai_compatible', 'https://api.fireworks.ai/inference/v1', 'accounts/fireworks/models/llama-v3p3-70b-instruct', 0.00090, 0.00090, 17, false],
            ['openrouter', 'OpenRouter Multi-Model Hub', 'openai_compatible', 'https://openrouter.ai/api/v1', 'openai/gpt-4o-mini', 0.00015, 0.00060, 18, true],
            ['qwen', 'Alibaba Qwen Plus (DashScope)', 'openai_compatible', 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1', 'qwen-plus', 0.00040, 0.00120, 19, false],
            ['nvidia-nim', 'NVIDIA NIM Nemotron', 'openai_compatible', 'https://integrate.api.nvidia.com/v1', 'nvidia/llama-3.1-nemotron-70b-instruct', 0.00035, 0.00070, 20, false],
            ['ai21', 'AI21 Labs Jamba 1.5', 'openai_compatible', 'https://api.ai21.com/studio/v1', 'jamba-1.5-large', 0.00200, 0.00800, 21, false],
            ['azure-openai', 'Azure OpenAI Service', 'openai_compatible', 'https://your-resource.openai.azure.com/openai/v1', 'gpt-4o-mini', 0.00015, 0.00060, 22, true],
            ['replicate', 'Replicate Cloud', 'replicate', 'https://api.replicate.com/v1', 'meta/meta-llama-3-70b-instruct', 0.00065, 0.00275, 23, true],
            ['huggingface', 'Hugging Face Inference', 'huggingface', 'https://api-inference.huggingface.co/models', 'mistralai/Mistral-7B-Instruct-v0.3', 0.00010, 0.00020, 24, false],
            ['local-llama', 'Local Llama / Ollama', 'ollama', 'http://127.0.0.1:11434/api', 'llama3.2', 0.00000, 0.00000, 25, false],
            ['custom', 'Custom OpenAI-Compatible Endpoint', 'openai_compatible', 'https://your-endpoint.example/v1', 'custom-model', 0.00000, 0.00000, 26, false],
        ];

        foreach ($providers as [$slug, $name, $driver, $baseUrl, $model, $inCost, $outCost, $priority, $vision]) {
            AiProvider::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'driver' => $driver,
                    'base_url' => $baseUrl,
                    'default_model' => $model,
                    'input_cost_per_1k_usd' => $inCost,
                    'output_cost_per_1k_usd' => $outCost,
                    'monthly_budget_usd' => 50.00,
                    'priority' => $priority,
                    'is_active' => false,
                    'is_default' => $slug === 'openai',
                    'supports_vision' => $vision,
                    'supports_streaming' => true,
                    'timeout_seconds' => 25,
                ]
            );
        }

        $defaults = [
            ['ai.assistant_enabled', '1', 'ai', 'boolean'],
            ['ai.assistant_name', 'Remitova Assistant', 'ai', 'string'],
            ['ai.auto_fallback_enabled', '1', 'ai', 'boolean'],
            ['ai.strict_single_language', '1', 'ai', 'boolean'],
            ['ai.strict_db_inventory_only', '1', 'ai', 'boolean'],
            ['ai.hide_provider_identity', '1', 'ai', 'boolean'],
            ['ai.budget_alert_percent', '80', 'ai', 'integer'],
            ['ai.rate_limit_per_min', '20', 'ai', 'integer'],
        ];
        foreach ($defaults as [$k, $v, $g, $t]) {
            $setting = Setting::query()->where('key', $k)->first();
            if (! $setting) {
                Setting::setValue($k, $v, $g, $t);
            } elseif ($k === 'ai.assistant_name' && str_contains(strtolower((string) ($setting->decrypted_value ?? $setting->value)), 'auto deals')) {
                Setting::setValue($k, $v, $g, $t);
            }
        }
    }
}
