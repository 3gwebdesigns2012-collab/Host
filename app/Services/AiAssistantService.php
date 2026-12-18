<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\Setting;
use App\Support\BrandingConfig;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Multi-provider Remitova assistant with language matching and service-catalogue context.
 * Provider identity remains hidden; unsupported prices, delivery promises and capabilities
 * are never invented, and customers are directed to submit a project brief for confirmation.
 */
class AiAssistantService
{
    private const SWAHILI_MARKERS = [
        'habari', 'sasa', 'mambo', 'niaje', 'shikamoo', 'asante', 'karibu',
        'programu', 'tovuti', 'kompyuta', 'teknolojia', 'huduma', 'wingu', 'usalama',
        'bei', 'shilingi', 'nataka', 'ninatafuta', 'natafuta', 'msaada', 'tafadhali',
        'mfumo', 'barua pepe', 'mtandao', 'biashara', 'data', 'hifadhi', 'je', 'kuna',
        'ngapi', 'gani', 'wapi', 'wewe', 'nani', 'jina', 'lako', 'basi', 'sawa',
        'ndio', 'hapana', 'nzuri', 'malipo', 'namba', 'simu', 'chini', 'mna',
        'unaweza', 'nisaidie', 'niko', 'nahitaji', 'vipi', 'hujambo', 'sijambo',
        'poa', 'kuhusu', 'namna', 'jinsi', 'muda',
    ];

    private const FRENCH_MARKERS = [
        'bonjour', 'bonsoir', 'salut', 'merci', 'informatique', 'logiciel', 'site',
        'hébergement', 'cybersécurité', 'données', 'entreprise', 'service', 'prix',
        'comment', 'pouvez', 'vous', 'cherche', 'besoin', 'combien', 'quelle', 'quel',
        'cloud', 'application', 'réseau',
    ];

    private const PORTUGUESE_MARKERS = [
        'ola', 'olá', 'obrigado', 'obrigada', 'software', 'site', 'hospedagem',
        'segurança', 'dados', 'empresa', 'serviço', 'preco', 'preço', 'como',
        'quero', 'preciso', 'quanto', 'nuvem', 'aplicativo', 'rede',
    ];

    private const SPANISH_MARKERS = [
        'hola', 'gracias', 'software', 'sitio', 'alojamiento', 'seguridad', 'datos',
        'empresa', 'servicio', 'precio', 'quiero', 'necesito', 'cuanto', 'cuánto',
        'como', 'cómo', 'ayuda', 'nube', 'aplicación', 'red',
    ];

    private const LUGANDA_MARKERS = [
        'gyebale', 'oli', 'otya', 'webale', 'tekinologiya', 'kompyuta', 'pulogulaamu',
        'omukutu', 'obukuumi', 'ssente', 'njagala', 'nnoonya', 'ssebo', 'nnyabo',
        'bameka', 'wasuze', 'obuyambi',
    ];

    private const SOMALI_MARKERS = [
        'salaan', 'mahadsanid', 'software', 'website', 'technology', 'amniga', 'xogta',
        'ganacsi', 'adeeg', 'qiimaha', 'waxaan', 'rabaa', 'caawin', 'sidee', 'intee',
    ];

    private const LANGUAGE_LABELS = [
        'en' => 'English',
        'sw' => 'Kiswahili (Swahili)',
        'fr' => 'French (Français)',
        'ar' => 'Arabic (العربية)',
        'pt' => 'Portuguese (Português)',
        'es' => 'Spanish (Español)',
        'lg' => 'Luganda',
        'am' => 'Amharic (አማርኛ)',
        'so' => 'Somali (Af-Soomaali)',
        'zh' => 'Chinese (中文)',
        'hi' => 'Hindi (हिन्दी)',
        'de' => 'German (Deutsch)',
    ];

    private const IDENTITY_SCRUB_PATTERNS = [
        '/\b(openai|chatgpt|gpt-[345o][a-z0-9.\-]*|anthropic|claude[\s\-0-9.a-z]*|google\s+gemini|gemini[\s\-0-9.a-z]*|groq|mistral|mixtral|cohere|deepseek|xai|grok[\s\-0-9]*|perplexity|llama[\s\-0-9.a-z]*|ollama|hugging\s*face|together\s*ai|fireworks\s*ai|replicate|openrouter)\b/i',
    ];

    /**
     * Public display name — NEVER returns internal vendor/model names.
     */
    public function providerName(): string
    {
        $configured = trim((string) Setting::getValue('ai.assistant_name', ''));
        if ($configured !== '') {
            return $configured;
        }
        $brand = BrandingConfig::site();
        $trade = trim((string) ($brand['trade_name'] ?? '')) ?: 'Remitova';

        return $trade.' Assistant';
    }

    /**
     * Detect user prompt language accurately across scripts & major languages.
     * Returns ISO code ('en', 'sw', 'fr', 'ar', 'pt', 'es', 'lg', 'am', 'so', 'zh', 'hi', 'de', or 'en' default).
     */
    public function detectLanguage(string $text): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return 'en';
        }

        // Script-based fast & deterministic detection
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $trimmed)) {
            return 'ar';
        }
        if (preg_match('/[\x{1200}-\x{137F}]/u', $trimmed)) {
            return 'am';
        }
        if (preg_match('/[\x{4E00}-\x{9FFF}]/u', $trimmed)) {
            return 'zh';
        }
        if (preg_match('/[\x{0900}-\x{097F}]/u', $trimmed)) {
            return 'hi';
        }

        $clean = mb_strtolower((string) (preg_replace('/[^\p{L}\s]/u', ' ', $trimmed) ?? $trimmed), 'UTF-8');
        $words = preg_split('/\s+/u', trim($clean)) ?: [];
        if ($words === []) {
            return 'en';
        }

        // Strong single-phrase Swahili cues
        if (preg_match('/\b(nataka|ninatafuta|natafuta|habari|hujambo|shikamoo|tovuti|programu|kompyuta|teknolojia|huduma za mtandao|bei gani|usalama wa mtandao|wewe ni nani|asante|tafadhali|nisaidie|wingu|mfumo wa biashara)\b/u', $clean)) {
            return 'sw';
        }

        $score = static function (array $words, array $markers): int {
            $hits = 0;
            foreach ($words as $w) {
                if (in_array($w, $markers, true)) {
                    $hits++;
                }
            }

            return $hits;
        };

        $scores = [
            'sw' => $score($words, self::SWAHILI_MARKERS),
            'fr' => $score($words, self::FRENCH_MARKERS),
            'pt' => $score($words, self::PORTUGUESE_MARKERS),
            'es' => $score($words, self::SPANISH_MARKERS),
            'lg' => $score($words, self::LUGANDA_MARKERS),
            'so' => $score($words, self::SOMALI_MARKERS),
        ];

        // Single-word greetings in other languages
        if (count($words) <= 3) {
            if (in_array($words[0], ['bonjour', 'bonsoir', 'salut', 'merci'], true)) {
                return 'fr';
            }
            if (in_array($words[0], ['hola', 'gracias'], true)) {
                return 'es';
            }
            if (in_array($words[0], ['olá', 'ola', 'obrigado', 'obrigada'], true)) {
                return 'pt';
            }
            if (in_array($words[0], ['mambo', 'sasa', 'niaje', 'habari', 'vipi', 'karibu', 'hujambo'], true)) {
                return 'sw';
            }
            if (in_array($words[0], ['gyebale', 'webale', 'wasuze'], true)) {
                return 'lg';
            }
            if (in_array($words[0], ['hallo', 'guten', 'danke'], true)) {
                return 'de';
            }
        }

        arsort($scores);
        $topLang = (string) array_key_first($scores);
        $topHits = (int) ($scores[$topLang] ?? 0);

        if ($topHits >= 2) {
            return $topLang;
        }

        return 'en';
    }

    /**
     * Check if user is asking which AI model / provider powers the assistant.
     */
    public function isIdentityProbe(string $text): bool
    {
        return (bool) preg_match(
            '/\b(what|which)\s+(ai|model|llm|provider|api|engine|gpt|claude|gemini)|(are\s+you\s+(chatgpt|gpt|claude|gemini|openai|llama|deepseek|grok))|(who\s+(made|built|created|powers)\s+you)|(wewe\s+ni\s+(nani|ai\s+gani|mfumo\s+gani))|(model\s+gani|unatumia\s+ai\s+gani)|(quel\s+(modele|modèle|ia)\s+utilises)\b/iu',
            $text
        );
    }

    /**
     * Remove provider and model identity leakage from assistant replies.
     */
    public function sanitizeReply(string $reply): string
    {
        $brand = $this->providerName();
        $out = $reply;
        foreach (self::IDENTITY_SCRUB_PATTERNS as $pattern) {
            $out = (string) preg_replace($pattern, $brand, $out);
        }

        return trim($out);
    }

    /**
     * Strict single-language instruction passed to every LLM call.
     */
    protected function strictLanguageInstruction(string $lang): string
    {
        if ($lang === 'sw') {
            return 'KANUNI KUU YA LUGHA: Jibu kwa KISWAHILI PEKEE. Usitumie wala kuchanganya maneno ya Kiingereza kamwe (isipokuwa majina rasmi ya huduma, chapa, barua pepe, tovuti, au nambari za simu).';
        }
        if ($lang === 'en') {
            return 'STRICT LANGUAGE RULE: Reply in PURE ENGLISH ONLY. If the user actually wrote in a language other than English, detect their exact language and reply EXCLUSIVELY in that single language. NEVER mix two languages (for example, NEVER mix English and Swahili words like "Karibu" or "Asante" inside an English reply).';
        }
        $label = self::LANGUAGE_LABELS[$lang] ?? 'the exact same language the user used';

        return "STRICT LANGUAGE RULE: Reply EXCLUSIVELY in {$label}. NEVER mix in English, Swahili, or any other language (except proper names, service names, URLs, emails, and phone numbers).";
    }

    /**
     * Execute a completion across active DB-configured providers in priority order with automatic fallback.
     *
     * @param  array<int, array{role:string,content:string}>  $history
     * @return array{ok:bool,text:string,used_fallback:bool,language:string}
     */
    public function complete(
        string $prompt,
        ?string $systemPrompt = null,
        int $maxTokens = 700,
        string $task = 'chat',
        array $history = []
    ): array {
        $lang = $this->detectLanguage($prompt);
        $brand = $this->providerName();
        $site = BrandingConfig::site();
        $country = $site['country_name'] ?? 'our market';

        if ($this->isIdentityProbe($prompt)) {
            $msg = $this->identityReply($lang, $brand, $country);

            return ['ok' => true, 'text' => $msg, 'used_fallback' => false, 'language' => $lang];
        }

        $langRule = $this->strictLanguageInstruction($lang);
        $contactHint = $this->agentContactSummary($site);

        $guardSystem = trim(
            ($systemPrompt ? $systemPrompt."\n\n" : '').
            "You are {$brand}, the helpful intelligent assistant for {$site['trade_name']} ({$country}). ".
            'NEVER mention, confirm, or reveal any third-party AI vendor, provider, API, or model name. '.
            "{$langRule} ".
            'Answer questions about Remitova software, web and mobile development, hosting, cloud, cybersecurity, digital growth, automation, business systems and support. Do not invent catalog entries, prices, delivery dates, SLAs or guarantees. If a detail is not configured, say the team must confirm it. '.
            ($contactHint !== '' ? "Official {$site['trade_name']} contact details from settings: {$contactHint}." : '')
        );

        $providers = $this->orderedEligibleProviders();
        $usedFallback = false;

        foreach ($providers as $idx => $prov) {
            if ($idx > 0) {
                $usedFallback = true;
                if (! (bool) Setting::getValue('ai.auto_fallback_enabled', true)) {
                    break;
                }
            }

            $t0 = microtime(true);
            $call = $this->dispatchProvider($prov, $guardSystem, $prompt, $maxTokens, $history);
            $latency = (int) round((microtime(true) - $t0) * 1000);

            if ($call['ok'] && trim($call['text']) !== '') {
                $inTok = max(1, (int) ($call['prompt_tokens'] ?: ceil(strlen($guardSystem.$prompt) / 4)));
                $outTok = max(1, (int) ($call['completion_tokens'] ?: ceil(strlen($call['text']) / 4)));
                $cost = round(($inTok / 1000) * (float) $prov->input_cost_per_1k_usd + ($outTok / 1000) * (float) $prov->output_cost_per_1k_usd, 6);

                $prov->forceFill([
                    'month_spend_usd' => round((float) $prov->month_spend_usd + $cost, 4),
                    'consecutive_failures' => 0,
                    'last_used_at' => now(),
                ])->save();

                $this->logUsage($prov, $task, $lang, $inTok, $outTok, $cost, $latency, $usedFallback, 'success');

                return [
                    'ok' => true,
                    'text' => $this->sanitizeReply($call['text']),
                    'used_fallback' => $usedFallback,
                    'language' => $lang,
                ];
            }

            $prov->forceFill([
                'consecutive_failures' => (int) $prov->consecutive_failures + 1,
                'last_error_at' => now(),
                'last_error_message' => Str::limit((string) ($call['error'] ?? 'Request failed'), 240),
            ])->save();

            $this->logUsage($prov, $task, $lang, 0, 0, 0.0, $latency, $usedFallback, 'error');
        }

        $fallbackText = $this->buildTopicAwareFallback($prompt, $lang, $site);
        $this->logUsage(null, $task, $lang, 0, 0, 0.0, 1, true, 'fallback_db');

        return ['ok' => false, 'text' => $fallbackText, 'used_fallback' => true, 'language' => $lang];
    }

    /**
     * Answer Remitova customer questions using the published service catalogue.
     */
    public function chatSearch(string $query, array $history = []): array
    {
        $cleanQuery = trim(strip_tags($query));
        $lang = $this->detectLanguage($cleanQuery);
        $brand = BrandingConfig::site()['trade_name'] ?? 'Remitova';
        $site = BrandingConfig::site();
        $country = $site['country_name'] ?? 'our market';
        $phone = trim((string) ($site['phone_primary'] ?? $site['phone_support'] ?? ''));
        $whatsapp = trim((string) ($site['whatsapp_number'] ?? ''));
        $history = array_values(array_filter(array_map(static function ($message) {
            $role = ($message['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim(strip_tags((string) ($message['content'] ?? '')));
            return $content === '' ? null : ['role' => $role, 'content' => mb_substr($content, 0, 600)];
        }, array_slice($history, -8))));

        $catalog = [];
        try {
            if (Schema::hasTable('services')) {
                $catalog = \Illuminate\Support\Facades\DB::table('services')
                    ->leftJoin('service_categories', 'service_categories.id', '=', 'services.category_id')
                    ->where('services.is_published', true)
                    ->orderBy('services.sort_order')
                    ->limit(30)
                    ->get(['services.name', 'services.summary', 'service_categories.name as category'])
                    ->map(static fn ($service) => [
                        'category' => $service->category,
                        'service' => $service->name,
                        'summary' => $service->summary,
                    ])->all();
            }
        } catch (Throwable) {
            $catalog = [];
        }

        $systemPrompt = "You are the Remitova customer assistant for {$country}, helping people understand software development, websites, mobile apps, hosting, cloud and DevOps, domains, cybersecurity, SEO, digital marketing, automation, business systems and ongoing IT support. ".
            'Answer clearly in the same language as the customer. Stay within digital services and the published service catalogue below. Do not invent prices, availability, delivery dates, service guarantees, customer references or technical capabilities. If a requested detail is not in the catalogue, say it needs confirmation and invite the customer to submit a project brief at /projects or contact the team at /contact. For account or order help, direct them to /portal or /support. For unrelated requests, politely explain that this assistant supports Remitova digital services and account questions. '.
            'Published service catalogue: '.json_encode($catalog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $result = $this->complete($cleanQuery, $systemPrompt, 650, 'chat', $history);

        return [
            'assistant' => $brand,
            'language' => $lang,
            'reply' => $result['text'],
            'service_count' => count($catalog),
            'agent_phone' => $phone,
            'agent_whatsapp' => $whatsapp,
        ];
    }

    protected function identityReply(string $lang, string $brand, string $country): string
    {
        return match ($lang) {
            'sw' => "Mimi ni msaidizi wa {$brand}. Naweza kukuelekeza kuhusu huduma za programu, tovuti, hosting, cloud, usalama wa mtandao na msaada wa IT. Kwa mahitaji maalum, tuma muhtasari wa mradi kupitia /projects.",
            'fr' => "Je suis l’assistant de {$brand}. Je peux vous orienter sur nos services logiciels, sites web, hébergement, cloud, cybersécurité et support informatique. Pour un besoin précis, envoyez-nous un brief de projet sur /projects.",
            'ar' => "أنا مساعد {$brand}. يمكنني توجيهك إلى خدمات البرمجيات والمواقع والاستضافة والسحابة والأمن السيبراني ودعم تقنية المعلومات. أرسل ملخص مشروعك عبر /projects.",
            default => "I’m the {$brand} assistant. I can help you explore software, web and mobile development, hosting, cloud, cybersecurity, SEO, automation and IT support. Share a project brief at /projects for tailored guidance.",
        };
    }

    protected function buildTopicAwareFallback(string $prompt, string $lang, array $site): string
    {
        $trade = $site['trade_name'] ?? 'Remitova';
        $phone = trim((string) ($site['phone_primary'] ?? $site['phone_support'] ?? ''));
        $email = trim((string) ($site['email_primary'] ?? $site['email_support'] ?? ''));
        $contact = array_filter([$phone !== '' ? 'Phone/WhatsApp: '.$phone : null, $email !== '' ? 'Email: '.$email : null]);
        $contactText = $contact ? ' Contact the team: '.implode(' · ', $contact).'.' : ' Contact our team at /contact.';
        $low = mb_strtolower(trim($prompt), 'UTF-8');

        if (preg_match('/^(hi|hello|hey|good\s+(morning|afternoon|evening)|habari|mambo|sasa|niaje)\b/iu', $low)) {
            return $lang === 'sw'
                ? "Habari! Karibu {$trade}. Naweza kukusaidia kuhusu programu, tovuti, hosting, cloud, usalama wa mtandao au msaada wa IT. Una mradi gani akilini?"
                : "Hello! Welcome to {$trade}. I can help you explore software, websites, hosting, cloud, cybersecurity and IT support. What are you hoping to build or improve?";
        }

        if (preg_match('/\b(price|pricing|cost|quote|bei|gharama)\b/iu', $low)) {
            return $lang === 'sw'
                ? "Bei hutegemea mahitaji na wigo wa kazi. Tuma muhtasari wa mradi kupitia /projects ili timu ya {$trade} ikague mahitaji na kuthibitisha bei."
                : "Pricing depends on your requirements and agreed scope. Submit a project brief at /projects so the {$trade} team can review it and confirm a suitable quote.";
        }

        return $lang === 'sw'
            ? "Asante kwa kuwasiliana na {$trade}. Kwa sasa siwezi kuthibitisha maelezo hayo. Tuma muhtasari wa mradi kupitia /projects au wasiliana nasi kupitia /contact ili timu ikusaidie.{$contactText}"
            : "Thanks for contacting {$trade}. I can’t confirm that detail right now. Submit a project brief at /projects or contact us at /contact so our team can help.{$contactText}";
    }

    protected function agentContactSummary(array $site): string
    {
        $parts = [];
        if (! empty($site['phone_primary'])) {
            $parts[] = 'Phone: '.$site['phone_primary'];
        }
        if (! empty($site['whatsapp_number'])) {
            $parts[] = 'WhatsApp: '.$site['whatsapp_number'];
        }
        if (! empty($site['email_primary'])) {
            $parts[] = 'Email: '.$site['email_primary'];
        }
        if (! empty($site['physical_address'])) {
            $parts[] = 'Address: '.$site['physical_address'];
        }

        return implode(' | ', $parts);
    }

    /**
     * Returns ALL active DB-configured AI providers ordered by default flag + priority.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, AiProvider>
     */
    protected function orderedEligibleProviders()
    {
        try {
            if (! Schema::hasTable('ai_providers')) {
                return new \Illuminate\Database\Eloquent\Collection();
            }

            return AiProvider::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('priority')
                ->get()
                ->filter(function (AiProvider $p): bool {
                    if ($p->isOverBudget()) {
                        return false;
                    }

                    return $p->driver === 'ollama' || $p->plainApiKey() !== '';
                })
                ->values();
        } catch (Throwable) {
            return new \Illuminate\Database\Eloquent\Collection();
        }
    }

    /**
     * @param  array<int, array{role:string,content:string}>  $history
     * @return array{ok:bool,text:string,prompt_tokens:int,completion_tokens:int,error:?string}
     */
    protected function dispatchProvider(AiProvider $p, string $system, string $user, int $maxTokens, array $history = []): array
    {
        $key = $p->plainApiKey();
        $base = rtrim((string) $p->base_url, '/');
        $timeout = max(5, min(60, (int) $p->timeout_seconds));

        $chatTurns = [];
        foreach ($history as $h) {
            $chatTurns[] = ['role' => $h['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $h['content']];
        }
        $chatTurns[] = ['role' => 'user', 'content' => $user];

        try {
            if ($p->driver === 'anthropic') {
                $res = Http::timeout($timeout)->withHeaders([
                    'x-api-key' => $key,
                    'anthropic-version' => '2023-06-01',
                ])->post("{$base}/messages", [
                    'model' => $p->default_model,
                    'max_tokens' => $maxTokens,
                    'system' => $system,
                    'messages' => $chatTurns,
                ]);
                $json = $res->json() ?? [];
                if ($res->successful() && ! empty($json['content'][0]['text'])) {
                    return [
                        'ok' => true,
                        'text' => (string) $json['content'][0]['text'],
                        'prompt_tokens' => (int) ($json['usage']['input_tokens'] ?? 0),
                        'completion_tokens' => (int) ($json['usage']['output_tokens'] ?? 0),
                        'error' => null,
                    ];
                }

                return ['ok' => false, 'text' => '', 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => 'HTTP '.$res->status()];
            }

            if ($p->driver === 'gemini') {
                $contents = array_map(
                    static fn (array $t): array => [
                        'role' => $t['role'] === 'assistant' ? 'model' : 'user',
                        'parts' => [['text' => $t['content']]],
                    ],
                    $chatTurns
                );
                $res = Http::timeout($timeout)->post("{$base}/models/{$p->default_model}:generateContent?key=".urlencode($key), [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => $contents,
                    'generationConfig' => ['maxOutputTokens' => $maxTokens, 'temperature' => 0.45],
                ]);
                $json = $res->json() ?? [];
                $txt = (string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
                if ($res->successful() && $txt !== '') {
                    return [
                        'ok' => true,
                        'text' => $txt,
                        'prompt_tokens' => (int) ($json['usageMetadata']['promptTokenCount'] ?? 0),
                        'completion_tokens' => (int) ($json['usageMetadata']['candidatesTokenCount'] ?? 0),
                        'error' => null,
                    ];
                }

                return ['ok' => false, 'text' => '', 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => 'HTTP '.$res->status()];
            }

            if ($p->driver === 'ollama') {
                $res = Http::timeout($timeout)->post("{$base}/chat", [
                    'model' => $p->default_model,
                    'stream' => false,
                    'messages' => array_merge([['role' => 'system', 'content' => $system]], $chatTurns),
                ]);
                $json = $res->json() ?? [];
                $txt = (string) ($json['message']['content'] ?? '');

                return ['ok' => $res->successful() && $txt !== '', 'text' => $txt, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => $res->successful() ? null : 'HTTP '.$res->status()];
            }

            if ($p->driver === 'cohere') {
                $res = Http::timeout($timeout)->withToken($key)->post("{$base}/chat", [
                    'model' => $p->default_model,
                    'messages' => array_merge([['role' => 'system', 'content' => $system]], $chatTurns),
                    'max_tokens' => $maxTokens,
                ]);
                $json = $res->json() ?? [];
                $txt = (string) ($json['message']['content'][0]['text'] ?? ($json['message']['content'] ?? ''));

                return ['ok' => $res->successful() && $txt !== '', 'text' => $txt, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => $res->successful() ? null : 'HTTP '.$res->status()];
            }

            if ($p->driver === 'huggingface') {
                $res = Http::timeout($timeout)->withToken($key)->post("{$base}/{$p->default_model}", [
                    'inputs' => "{$system}\n\nUser: {$user}\nAssistant:",
                    'parameters' => ['max_new_tokens' => $maxTokens, 'return_full_text' => false],
                ]);
                $json = $res->json() ?? [];
                $txt = (string) ($json[0]['generated_text'] ?? ($json['generated_text'] ?? ''));

                return ['ok' => $res->successful() && $txt !== '', 'text' => $txt, 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => $res->successful() ? null : 'HTTP '.$res->status()];
            }

            // Default: OpenAI-compatible (OpenAI, Groq, Mistral, DeepSeek, xAI, Perplexity, Together, Fireworks, OpenRouter, Custom)
            $res = Http::timeout($timeout)->withToken($key)->post("{$base}/chat/completions", [
                'model' => $p->default_model,
                'max_tokens' => $maxTokens,
                'temperature' => 0.45,
                'messages' => array_merge([['role' => 'system', 'content' => $system]], $chatTurns),
            ]);
            $json = $res->json() ?? [];
            $txt = (string) ($json['choices'][0]['message']['content'] ?? '');
            if ($res->successful() && $txt !== '') {
                return [
                    'ok' => true,
                    'text' => $txt,
                    'prompt_tokens' => (int) ($json['usage']['prompt_tokens'] ?? 0),
                    'completion_tokens' => (int) ($json['usage']['completion_tokens'] ?? 0),
                    'error' => null,
                ];
            }

            return ['ok' => false, 'text' => '', 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => 'HTTP '.$res->status()];
        } catch (Throwable $e) {
            return ['ok' => false, 'text' => '', 'prompt_tokens' => 0, 'completion_tokens' => 0, 'error' => $e->getMessage()];
        }
    }

    protected function logUsage(?AiProvider $p, string $task, string $lang, int $inTok, int $outTok, float $cost, int $latencyMs, bool $usedFallback, string $status): void
    {
        try {
            if (! Schema::hasTable('ai_usage_logs')) {
                return;
            }
            AiUsageLog::query()->create([
                'provider_id' => $p?->id,
                'provider_slug' => $p?->slug ?? 'db-local',
                'user_id' => auth()->id(),
                'task' => $task,
                'detected_language' => $lang,
                'prompt_tokens' => $inTok,
                'completion_tokens' => $outTok,
                'estimated_cost_usd' => $cost,
                'latency_ms' => $latencyMs,
                'used_fallback' => $usedFallback,
                'status' => $status,
            ]);
        } catch (Throwable) {
            // Never disrupt user chat
        }
    }
}
