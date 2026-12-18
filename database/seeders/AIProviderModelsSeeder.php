<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder 47 (Part 44 — Pillar CM): 105+ AI Models routed through `ai_providers`.
 * ALL seeded models are inactive by default (is_active = false, is_default = false).
 * NOTE: Public AI chat strictly hides underlying provider/model identities.
 */
class AIProviderModelsSeeder extends Seeder
{
    public function run(): void
    {
        // Groups: [prefix, vendorLabel, driver, baseUrl, category, supportsVision, models[[modelId, label, ctx, inCost, outCost]]]
        $groups = [
            ['oai', 'OpenAI', 'openai_compatible', 'https://api.openai.com/v1', 'llm', true, [
                ['gpt-5.2', 'GPT-5.2 Flagship', 256000, 0.005, 0.015],
                ['gpt-5.1', 'GPT-5.1 General', 256000, 0.004, 0.012],
                ['gpt-5-mini', 'GPT-5 Mini Fast', 128000, 0.0004, 0.0016],
                ['gpt-5-nano', 'GPT-5 Nano Ultra-Lite', 128000, 0.0001, 0.0004],
                ['gpt-4.1', 'GPT-4.1 Precision', 1000000, 0.002, 0.008],
                ['gpt-4.1-mini', 'GPT-4.1 Mini', 1000000, 0.0004, 0.0016],
                ['gpt-4.1-nano', 'GPT-4.1 Nano', 1000000, 0.0001, 0.0004],
                ['gpt-4o', 'GPT-4o Multimodal', 128000, 0.0025, 0.010],
                ['gpt-4o-mini', 'GPT-4o Mini', 128000, 0.00015, 0.0006],
                ['o3', 'OpenAI o3 Reasoning', 200000, 0.010, 0.040],
                ['o3-mini', 'OpenAI o3-mini Reasoning', 200000, 0.0011, 0.0044],
                ['o4-mini', 'OpenAI o4-mini Reasoning', 200000, 0.0011, 0.0044],
            ]],
            ['oai-aux', 'OpenAI Media/Embed', 'openai_compatible', 'https://api.openai.com/v1', 'embedding', false, [
                ['text-embedding-3-large', 'Embedding 3 Large', 8192, 0.00013, 0.0],
                ['text-embedding-3-small', 'Embedding 3 Small', 8192, 0.00002, 0.0],
                ['whisper-1', 'Whisper v1 Speech-to-Text', 30000, 0.006, 0.0],
                ['gpt-4o-transcribe', 'GPT-4o Transcribe', 32000, 0.006, 0.0],
                ['tts-1-hd', 'TTS-1 HD Voice', 4096, 0.030, 0.0],
                ['gpt-image-1', 'GPT Image 1 Studio', 4096, 0.040, 0.0],
                ['omni-moderation-latest', 'Omni Moderation Guard', 32000, 0.0, 0.0],
            ]],
            ['ant', 'Anthropic', 'anthropic', 'https://api.anthropic.com/v1', 'llm', true, [
                ['claude-opus-4-1', 'Claude Opus 4.1', 200000, 0.015, 0.075],
                ['claude-opus-4', 'Claude Opus 4', 200000, 0.015, 0.075],
                ['claude-sonnet-4-5', 'Claude Sonnet 4.5', 200000, 0.003, 0.015],
                ['claude-sonnet-4', 'Claude Sonnet 4', 200000, 0.003, 0.015],
                ['claude-3-7-sonnet-latest', 'Claude 3.7 Sonnet', 200000, 0.003, 0.015],
                ['claude-3-5-sonnet-latest', 'Claude 3.5 Sonnet', 200000, 0.003, 0.015],
                ['claude-3-5-haiku-latest', 'Claude 3.5 Haiku', 200000, 0.0008, 0.004],
                ['claude-haiku-4-5', 'Claude Haiku 4.5', 200000, 0.001, 0.005],
            ]],
            ['gem', 'Google Gemini', 'gemini', 'https://generativelanguage.googleapis.com/v1beta', 'llm', true, [
                ['gemini-2.5-pro', 'Gemini 2.5 Pro', 1000000, 0.00125, 0.010],
                ['gemini-2.5-flash', 'Gemini 2.5 Flash', 1000000, 0.00015, 0.0006],
                ['gemini-2.5-flash-lite', 'Gemini 2.5 Flash-Lite', 1000000, 0.00008, 0.0003],
                ['gemini-2.0-flash', 'Gemini 2.0 Flash', 1000000, 0.0001, 0.0004],
                ['gemini-2.0-flash-lite', 'Gemini 2.0 Flash-Lite', 1000000, 0.00007, 0.0003],
                ['gemini-1.5-pro', 'Gemini 1.5 Pro', 2000000, 0.00125, 0.005],
                ['gemini-1.5-flash', 'Gemini 1.5 Flash', 1000000, 0.000075, 0.0003],
                ['text-embedding-004', 'Gemini Text Embedding 004', 2048, 0.00002, 0.0],
                ['imagen-3.0-generate-002', 'Imagen 3 Studio', 4096, 0.030, 0.0],
            ]],
            ['meta', 'Meta Llama', 'openai_compatible', 'https://api.together.xyz/v1', 'llm', false, [
                ['meta-llama/Llama-4-Maverick-17B-128E', 'Llama 4 Maverick', 256000, 0.00027, 0.00085],
                ['meta-llama/Llama-4-Scout-17B-16E', 'Llama 4 Scout', 512000, 0.00018, 0.00059],
                ['meta-llama/Llama-3.3-70B-Instruct', 'Llama 3.3 70B Instruct', 128000, 0.00059, 0.00079],
                ['meta-llama/Llama-3.2-90B-Vision', 'Llama 3.2 90B Vision', 128000, 0.0012, 0.0012],
                ['meta-llama/Llama-3.2-11B-Vision', 'Llama 3.2 11B Vision', 128000, 0.00018, 0.00018],
                ['meta-llama/Llama-3.2-3B-Instruct', 'Llama 3.2 3B Edge', 128000, 0.00006, 0.00006],
                ['meta-llama/Llama-3.1-405B-Instruct', 'Llama 3.1 405B', 128000, 0.0035, 0.0035],
                ['meta-llama/Llama-3.1-8B-Instruct', 'Llama 3.1 8B Fast', 128000, 0.00018, 0.00018],
                ['meta-llama/Llama-Guard-3-8B', 'Llama Guard 3 Safety', 8192, 0.0002, 0.0002],
            ]],
            ['mis', 'Mistral AI', 'openai_compatible', 'https://api.mistral.ai/v1', 'llm', false, [
                ['mistral-large-latest', 'Mistral Large 2', 128000, 0.002, 0.006],
                ['mistral-medium-latest', 'Mistral Medium 3', 128000, 0.0004, 0.002],
                ['mistral-small-latest', 'Mistral Small 3.1', 128000, 0.0001, 0.0003],
                ['ministral-8b-latest', 'Ministral 8B', 128000, 0.0001, 0.0001],
                ['ministral-3b-latest', 'Ministral 3B', 128000, 0.00004, 0.00004],
                ['pixtral-large-latest', 'Pixtral Large Vision', 128000, 0.002, 0.006],
                ['pixtral-12b-2409', 'Pixtral 12B Vision', 128000, 0.00015, 0.00015],
                ['codestral-latest', 'Codestral Code', 256000, 0.0003, 0.0009],
                ['mistral-embed', 'Mistral Embed', 8192, 0.0001, 0.0],
                ['mistral-ocr-latest', 'Mistral Document OCR', 32000, 0.001, 0.0],
            ]],
            ['dsk', 'DeepSeek', 'openai_compatible', 'https://api.deepseek.com/v1', 'llm', false, [
                ['deepseek-chat', 'DeepSeek V3 Chat', 128000, 0.00027, 0.0011],
                ['deepseek-reasoner', 'DeepSeek R1 Reasoner', 128000, 0.00055, 0.00219],
                ['deepseek-coder-v2', 'DeepSeek Coder V2', 128000, 0.00014, 0.00028],
                ['deepseek-vl2', 'DeepSeek VL2 Vision', 32000, 0.0002, 0.0006],
            ]],
            ['qwn', 'Alibaba Qwen', 'openai_compatible', 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1', 'llm', false, [
                ['qwen3-235b-a22b', 'Qwen 3 235B MoE', 128000, 0.0006, 0.0024],
                ['qwen3-32b', 'Qwen 3 32B', 128000, 0.0002, 0.0008],
                ['qwen3-14b', 'Qwen 3 14B', 128000, 0.0001, 0.0004],
                ['qwen-max', 'Qwen 2.5 Max', 128000, 0.0016, 0.0064],
                ['qwen-plus', 'Qwen 2.5 Plus', 128000, 0.0004, 0.0012],
                ['qwen-turbo', 'Qwen 2.5 Turbo', 1000000, 0.00005, 0.0002],
                ['qwen-vl-max', 'Qwen 2.5 VL Max Vision', 32000, 0.0008, 0.0032],
                ['qwen-2.5-coder-32b', 'Qwen 2.5 Coder 32B', 128000, 0.0002, 0.0006],
                ['qwq-32b', 'QwQ 32B Reasoning', 128000, 0.0002, 0.0006],
            ]],
            ['xai', 'xAI Grok', 'openai_compatible', 'https://api.x.ai/v1', 'llm', true, [
                ['grok-3', 'Grok 3 Flagship', 131072, 0.003, 0.015],
                ['grok-3-mini', 'Grok 3 Mini Fast', 131072, 0.0003, 0.0005],
                ['grok-2-vision', 'Grok 2 Vision', 32768, 0.002, 0.010],
                ['grok-2-image', 'Grok 2 Image Gen', 4096, 0.070, 0.0],
            ]],
            ['coh', 'Cohere', 'cohere', 'https://api.cohere.com/v2', 'llm', false, [
                ['command-a-03-2025', 'Command A Enterprise', 256000, 0.0025, 0.010],
                ['command-r-plus', 'Command R+ RAG', 128000, 0.0025, 0.010],
                ['command-r', 'Command R RAG', 128000, 0.00015, 0.0006],
                ['embed-multilingual-v3.0', 'Embed Multilingual v3 (EN/SW)', 512, 0.0001, 0.0],
                ['rerank-v3.5', 'Rerank v3.5 Search', 4096, 0.002, 0.0],
            ]],
            ['ppx', 'Perplexity Sonar', 'openai_compatible', 'https://api.perplexity.ai', 'analytics', false, [
                ['sonar-pro', 'Sonar Pro Market Lookup', 200000, 0.003, 0.015],
                ['sonar', 'Sonar Fast Web Lookup', 128000, 0.001, 0.001],
                ['sonar-reasoning-pro', 'Sonar Reasoning Pro', 128000, 0.002, 0.008],
            ]],
            ['grq', 'Groq LPU Fast', 'openai_compatible', 'https://api.groq.com/openai/v1', 'llm', false, [
                ['llama-3.3-70b-versatile', 'Groq Llama 3.3 70B', 128000, 0.00059, 0.00079],
                ['llama-3.1-8b-instant', 'Groq Llama 3.1 8B Instant', 128000, 0.00005, 0.00008],
                ['gemma2-9b-it', 'Groq Gemma 2 9B', 8192, 0.0002, 0.0002],
                ['whisper-large-v3-turbo', 'Groq Whisper v3 Turbo', 30000, 0.00004, 0.0],
                ['mixtral-8x7b-32768', 'Groq Mixtral 8x7B', 32768, 0.00024, 0.00024],
            ]],
            ['afr', 'African & Swahili NLP', 'huggingface', 'https://api-inference.huggingface.co/models', 'translation', false, [
                ['lelapa/InkubaLM-0.4B', 'InkubaLM Swahili/African', 2048, 0.0, 0.0],
                ['facebook/nllb-200-distilled-600M', 'NLLB-200 EN↔SW Translator', 1024, 0.0, 0.0],
                ['Jacaranda/UlizaLlama', 'UlizaLlama East Africa', 4096, 0.0, 0.0],
                ['masakhane/m2m100_418M_en_sw', 'Masakhane EN→SW', 1024, 0.0, 0.0],
                ['Rogendo/swahili-whisper-small', 'Swahili Whisper ASR', 30000, 0.0, 0.0],
            ]],
            ['vis', 'Vision / Image / Video', 'replicate', 'https://api.replicate.com/v1', 'vision', true, [
                ['black-forest-labs/flux-1.1-pro', 'FLUX 1.1 Pro Studio', 4096, 0.04, 0.0],
                ['black-forest-labs/flux-schnell', 'FLUX Schnell Fast', 4096, 0.003, 0.0],
                ['stability-ai/sdxl', 'Stable Diffusion XL', 4096, 0.01, 0.0],
                ['bria/remove-background', 'BRIA Image Background Remover', 4096, 0.015, 0.0],
                ['nightmareai/real-esrgan', 'Real-ESRGAN 4x Upscaler', 4096, 0.005, 0.0],
                ['cjwbw/rembg', 'RemBG Image Background Remover', 4096, 0.004, 0.0],
                ['openai/clip-vit-large', 'CLIP Visual Similarity', 77, 0.001, 0.0],
                ['ideogram-ai/ideogram-v2', 'Ideogram v2 Ad Banner', 4096, 0.05, 0.0],
            ]],
            ['oll', 'Ollama / Self-Hosted', 'ollama', 'http://127.0.0.1:11434/api', 'llm', false, [
                ['llama3.3:70b', 'Local Llama 3.3 70B', 128000, 0.0, 0.0],
                ['qwen2.5:14b', 'Local Qwen 2.5 14B', 128000, 0.0, 0.0],
                ['phi4:14b', 'Local Microsoft Phi-4 14B', 16384, 0.0, 0.0],
                ['gemma3:12b', 'Local Google Gemma 3 12B', 128000, 0.0, 0.0],
                ['mistral:7b', 'Local Mistral 7B', 32768, 0.0, 0.0],
                ['nomic-embed-text', 'Local Nomic Embed Text', 8192, 0.0, 0.0],
                ['llava:13b', 'Local LLaVA 13B Vision', 8192, 0.0, 0.0],
            ]],
            ['aud', 'Enterprise Cloud / Bedrock / Azure', 'openai_compatible', 'https://openrouter.ai/api/v1', 'llm', false, [
                ['amazon/nova-pro-v1', 'Amazon Nova Pro', 300000, 0.0008, 0.0032],
                ['amazon/nova-lite-v1', 'Amazon Nova Lite', 300000, 0.00006, 0.00024],
                ['amazon/nova-micro-v1', 'Amazon Nova Micro', 128000, 0.000035, 0.00014],
                ['nvidia/llama-3.1-nemotron-70b', 'NVIDIA Nemotron 70B', 128000, 0.00035, 0.0004],
                ['microsoft/phi-4-multimodal', 'Microsoft Phi-4 Multimodal', 128000, 0.0001, 0.0003],
                ['ai21/jamba-1.6-large', 'AI21 Jamba 1.6 Large', 256000, 0.002, 0.008],
                ['ibm-granite/granite-3.2-8b', 'IBM Granite 3.2 8B', 128000, 0.0001, 0.0002],
                ['writer/palmyra-x-004', 'Writer Palmyra X 004', 128000, 0.005, 0.012],
                ['elevenlabs/eleven-multilingual-v2', 'ElevenLabs Voice v2', 5000, 0.030, 0.0],
                ['deepgram/nova-3', 'Deepgram Nova-3 STT', 30000, 0.0043, 0.0],
            ]],
        ];

        $now = now();
        $rows = [];
        $priority = 200;

        foreach ($groups as [$prefix, $vendor, $driver, $baseUrl, $category, $vision, $models]) {
            foreach ($models as $idx => [$modelId, $label, $ctx, $inCost, $outCost]) {
                $slug = substr('p7-'.$prefix.'-'.($idx + 1).'-'.preg_replace('/[^a-z0-9]+/', '-', strtolower($modelId)), 0, 58);
                $slug = rtrim($slug, '-');
                $rows[] = [
                    'slug' => $slug,
                    'name' => "{$vendor} — {$label}",
                    'driver' => $driver,
                    'base_url' => $baseUrl,
                    'default_model' => $modelId,
                    'api_key_encrypted' => null,
                    'extra_config_json' => json_encode(['seeded_by' => 'part7', 'vendor' => $vendor]),
                    'input_cost_per_1k_usd' => $inCost,
                    'output_cost_per_1k_usd' => $outCost,
                    'monthly_budget_usd' => 50.00,
                    'month_spend_usd' => 0.0,
                    'priority' => $priority++,
                    'is_active' => false,
                    'is_default' => false,
                    'supports_vision' => $vision || str_contains(strtolower($label), 'vision') || str_contains(strtolower($label), 'ocr'),
                    'supports_streaming' => $category === 'llm',
                    'timeout_seconds' => 30,
                    'consecutive_failures' => 0,
                    'last_used_at' => null,
                    'last_error_at' => null,
                    'last_error_message' => null,
                    'category' => $category,
                    'context_window' => $ctx,
                    'capabilities_json' => json_encode([$category, $vision ? 'vision' : 'text']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 40) as $chunk) {
            DB::table('ai_providers')->insertOrIgnore($chunk);
        }

        DB::table('ai_providers')->where(function ($query): void {
            $query->where('name', 'like', '%Damage/Plate Detector%')
                ->orWhere('name', 'like', '%Plate & Logbook%')
                ->orWhere('name', 'like', '%Car BG Remover%');
        })->update([
            'name' => 'Retired legacy marketplace model',
            'default_model' => 'retired-legacy-specialized-model',
            'category' => 'retired',
            'is_active' => false,
            'is_default' => false,
            'updated_at' => $now,
        ]);
    }
}
