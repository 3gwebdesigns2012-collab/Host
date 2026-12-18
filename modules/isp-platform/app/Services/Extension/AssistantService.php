<?php
namespace App\Services\Extension;

use App\Services\Platform\AuditHashChain;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The assistant resellers ask questions to ("how do I connect my router?", "why is my router offline?").
 *
 * It answers from one source of truth on the server: resources/ai/reseller-guide.txt, written from the platform's
 * own documentation, plus the extra guide text the administrator adds in the console. The question is matched
 * against the guide's sections; when an AI provider is activated and the administrator allows it, the matching
 * sections are sent to that provider as the only allowed context. Without a provider the matching sections are
 * returned as they are. Every question is logged for the administrator to review.
 */
final class AssistantService
{
    private const GUIDE = 'resources/ai/reseller-guide.txt';

    private const STOP = ['the', 'a', 'an', 'is', 'are', 'was', 'were', 'to', 'of', 'and', 'or', 'in', 'on', 'for', 'my', 'i', 'can', 'do', 'does', 'how', 'what', 'where', 'when', 'why', 'with', 'me', 'we', 'you', 'it', 'this', 'that', 'be', 'have', 'has', 'please', 'help', 'need', 'want', 'from', 'at', 'by', 'as', 'if', 'so', 'get', 'got', 'there', 'here', 'about', 'into', 'your', 'our', 'they', 'them', 'then', 'than', 'will', 'would', 'should', 'could', 'am', 'not', 'no', 'yes', 'ok', 'okay', 'hi', 'hello', 'thanks', 'thank', 'which', 'who', 'whose', 'any', 'all', 'some', 'more', 'most', 'very', 'just', 'also', 'its', 'it\'s', 'im', 'i\'m'];

    /** word => related words that count as a match (a customer's wording, not the manual's). */
    private const SYNONYMS = [
        'mikrotik' => ['router', 'routeros', 'hotspot', 'api'], 'router' => ['mikrotik', 'routeros', 'hotspot', 'api', 'register'], 'routers' => ['router', 'mikrotik', 'register'],
        'tenda' => ['other', 'tp-link', 'router'], 'tp-link' => ['other', 'tenda', 'router'], 'tplink' => ['other', 'tenda', 'router'], 'unifi' => ['other', 'router'], 'openwrt' => ['other', 'router'],
        'hotspot' => ['wifi', 'portal', 'router', 'login', 'setup'], 'wifi' => ['hotspot', 'portal', 'wi-fi'], 'wi-fi' => ['wifi', 'hotspot'],
        'connect' => ['connecting', 'connection', 'router', 'setup', 'install', 'step'], 'connected' => ['connect', 'router'], 'internet' => ['hotspot', 'router', 'setup', 'start'],
        'pay' => ['payment', 'mpesa', 'm-pesa', 'snapcashpay', 'paystack'], 'payment' => ['pay', 'mpesa', 'm-pesa', 'methods', 'gateway'], 'payments' => ['payment', 'methods'],
        'mpesa' => ['m-pesa', 'daraja', 'payment', 'paybill', 'stk'], 'm-pesa' => ['mpesa', 'daraja', 'payment', 'paybill'], 'daraja' => ['mpesa', 'm-pesa', 'payment'], 'paybill' => ['mpesa', 'm-pesa', 'payment'],
        'snapcashpay' => ['payment', 'snapcash'], 'snapcash' => ['snapcashpay', 'payment'], 'paystack' => ['payment', 'aggregators'], 'paypal' => ['payment', 'aggregators'], 'payhero' => ['payment', 'aggregators'],
        'package' => ['bundle', 'packages', 'price'], 'packages' => ['package', 'bundle', 'price'], 'bundle' => ['package', 'packages', 'price'], 'price' => ['package', 'bundle'], 'pricing' => ['package', 'bundle'],
        'voucher' => ['vouchers', 'code'], 'vouchers' => ['voucher', 'code'], 'portal' => ['hotspot', 'login', 'design', 'captive', 'templates'], 'design' => ['portal', 'templates'], 'template' => ['portal', 'design'], 'templates' => ['portal', 'design'],
        'site' => ['sites', 'sales', 'point', 'step'], 'sites' => ['site', 'sales', 'point'], 'offline' => ['troubleshooting', 'unreachable', 'heartbeat', 'health'], 'fail' => ['troubleshooting', 'failed', 'error'],
        'failed' => ['troubleshooting', 'fail', 'error'], 'error' => ['troubleshooting', 'failed'], 'problem' => ['troubleshooting'], 'issue' => ['troubleshooting'], 'stuck' => ['troubleshooting', 'payment'],
        'sms' => ['notification', 'whatsapp', 'message'], 'whatsapp' => ['sms', 'notification'], 'notification' => ['sms', 'whatsapp', 'message'], 'message' => ['sms', 'notification'],
        '2fa' => ['security', 'two-factor', 'password', 'account'], 'password' => ['security', 'account', 'two-factor'], 'security' => ['account', 'password', 'two-factor', '2fa'], 'login' => ['security', 'account', 'portal', 'hotspot'],
        'pppoe' => ['router', 'ppp', 'services'], 'team' => ['roles', 'staff', 'users'], 'staff' => ['team', 'roles'], 'roles' => ['team', 'staff'],
        'report' => ['reports', 'export', 'analytics'], 'reports' => ['report', 'export', 'analytics'], 'export' => ['report', 'csv'], 'domain' => ['custom', 'domains'], 'domains' => ['domain', 'custom'],
        'static' => ['ip', 'binding', 'clients'], 'limit' => ['speed', 'cap', 'fair', 'usage'], 'speed' => ['package', 'limit', 'cap'], 'cap' => ['limit', 'fair', 'usage', 'package'],
        'setup' => ['step', 'install', 'connect', 'start'], 'install' => ['setup', 'step', 'heartbeat', 'agent'], 'start' => ['step', 'setup', 'requirements'], 'begin' => ['step', 'setup', 'requirements'],
        'heartbeat' => ['router', 'agent', 'install', 'offline'], 'api' => ['router', 'mikrotik', 'port', '8728'], 'port' => ['api', 'router', '8728', 'forward'], 'firewall' => ['api', 'router', 'port'],
        'client' => ['clients', 'suspend', 'sessions'], 'clients' => ['client', 'suspend', 'sessions'], 'suspend' => ['clients', 'sessions'], 'disconnect' => ['clients', 'sessions'],
        'subscription' => ['billing', 'package', 'pay'], 'billing' => ['subscription', 'pay', 'package'], 'invoice' => ['billing', 'subscription'],
    ];

    public static function settings(): array
    {
        try { $row = DB::table('assistant_settings')->where('id', 1)->first(); } catch (Throwable) { $row = null; }
        return [
            'enabled' => (bool) ($row->enabled ?? true),
            'allow_provider' => (bool) ($row->allow_provider ?? true),
            'greeting' => (string) (($row->greeting ?? null) ?: 'Ask me anything about connecting your router, setting up your portal and running your business.'),
            'extra_guide' => (string) ($row->extra_guide ?? ''),
            'guide_override' => (string) ($row->guide_override ?? ''),
            'updated_at' => $row->updated_at ?? null,
        ];
    }

    public static function saveSettings(array $input, ?int $actorId = null): array
    {
        $current = self::settings();
        $next = [
            'enabled' => array_key_exists('enabled', $input) ? (bool) $input['enabled'] : $current['enabled'],
            'allow_provider' => array_key_exists('allow_provider', $input) ? (bool) $input['allow_provider'] : $current['allow_provider'],
            'greeting' => array_key_exists('greeting', $input) ? mb_substr(trim((string) $input['greeting']), 0, 255) : $current['greeting'],
            'extra_guide' => array_key_exists('extra_guide', $input) ? mb_substr(trim((string) $input['extra_guide']), 0, 20000) : $current['extra_guide'],
            'guide_override' => array_key_exists('guide_override', $input) ? trim((string) $input['guide_override']) : $current['guide_override'],
        ];
        DB::table('assistant_settings')->updateOrInsert(['id' => 1], $next + ['updated_by' => $actorId, 'updated_at' => now(), 'created_at' => now()]);
        AuditHashChain::record(['actor_id' => $actorId, 'event' => 'platform.assistant_settings_updated', 'subject_type' => 'assistant_settings', 'subject_id' => '1',
            'metadata' => json_encode(['enabled' => $next['enabled'], 'allow_provider' => $next['allow_provider'], 'extra_guide_chars' => strlen($next['extra_guide'])])]);
        return self::settings();
    }

    /** Replace the guide's brand and site tokens for the current installation. */
    private static function interpolateGuide(string $text): string
    {
        $brand = trim((string) PlatformSettings::value('brand', 'name', 'RemitOva')) ?: 'RemitOva';
        $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost() ?: 'your-platform-domain');
        return str_replace(['{{brand}}', '{{site}}'], [$brand, $host], $text);
    }

    /** The guide as sections: [['title' => string, 'body' => string], ...]. */
    public static function sections(): array
    {
        $text = '';
        try { $text = (string) file_get_contents(base_path(self::GUIDE)); } catch (Throwable) {}
        $settings = self::settings();
        if ($settings['guide_override'] !== '') { $text = $settings['guide_override']; }
        $extra = trim($settings['extra_guide']);
        if ($extra !== '') { $text .= "\n\n".(str_starts_with($extra, '## ') ? $extra : "## Notes from the administrator\n\n".$extra); }
        $text = self::interpolateGuide($text);
        $out = [];
        foreach (preg_split('/^##\s+/m', $text) ?: [] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '' || str_starts_with($chunk, '# ')) { continue; }
            $parts = preg_split('/\R/', $chunk, 2) ?: [];
            $title = trim((string) ($parts[0] ?? ''));
            $body = trim((string) ($parts[1] ?? ''));
            if ($title !== '' && $body !== '') { $out[] = ['title' => $title, 'body' => $body]; }
        }
        return $out;
    }

    /** @return string[] */
    private static function tokens(string $text): array
    {
        $words = preg_split('/[^a-z0-9\-\']+/u', mb_strtolower($text)) ?: [];
        return array_values(array_filter($words, static fn ($w) => $w !== '' && mb_strlen($w) >= 2 && ! in_array($w, self::STOP, true)));
    }

    /**
     * The sections that best match a question, best first.
     * @return array<int,array{title:string,body:string,score:float}>
     */
    public static function retrieve(string $question, int $limit = 3): array
    {
        $q = self::tokens($question);
        $wanted = [];
        foreach ($q as $word) {
            $wanted[$word] = ($wanted[$word] ?? 0) + 1.0;
            foreach (self::SYNONYMS[$word] ?? [] as $syn) { $wanted[$syn] = ($wanted[$syn] ?? 0) + 0.6; }
            if (str_ends_with($word, 's') && mb_strlen($word) > 3) { $wanted[mb_substr($word, 0, -1)] = ($wanted[mb_substr($word, 0, -1)] ?? 0) + 0.5; }
        }
        $scored = [];
        foreach (self::sections() as $section) {
            $titleTokens = self::tokens($section['title']);
            $bodyTokens = self::tokens($section['body']);
            $score = 0.0;
            foreach ($titleTokens as $t) { if (isset($wanted[$t])) { $score += 3.0 * $wanted[$t]; } }
            $hits = array_count_values($bodyTokens);
            foreach ($hits as $t => $n) { if (isset($wanted[$t])) { $score += min(3, $n) * $wanted[$t]; } }
            if ($score > 0) { $scored[] = ['title' => $section['title'], 'body' => $section['body'], 'score' => $score / sqrt(max(1, count($bodyTokens) / 40))]; }
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice(array_values(array_filter($scored, static fn ($s) => $s['score'] >= 1.0)), 0, $limit);
    }

    public static function suggestions(): array
    {
        return [
            'How do I connect my MikroTik router step by step?',
            'Can I use a Tenda or TP-Link router?',
            'How do I set up the hotspot login page and walled garden?',
            'How do I add M-Pesa or SnapCashPay so customers can pay?',
            'How do I create packages and prices?',
            'My router shows offline — what should I check?',
            'How do vouchers work?',
            'How do I add my staff and what can each role do?',
        ];
    }

    /** What the reseller console shows when the assistant page opens. */
    public static function status(): array
    {
        $settings = self::settings();
        $ai = AiGateway::status();
        return [
            'enabled' => $settings['enabled'],
            'greeting' => $settings['greeting'],
            'suggestions' => self::suggestions(),
            'ai_active' => $ai['active'] && $settings['allow_provider'],
            'guide_sections' => count(self::sections()),
        ];
    }

    /**
     * Answer a question. Always returns an `answer`; `source` is guide | provider | none. Provider identifiers stay internal.
     */
    public static function answer(string $question, ?int $resellerId = null, ?int $userId = null): array
    {
        $settings = self::settings();
        $matched = self::retrieve($question);
        $titles = array_map(static fn ($s) => $s['title'], $matched);
        $guideAnswer = '';
        if ($matched !== []) {
            $guideAnswer = "From the {$titles[0]} guide:\n\n".$matched[0]['body'];
            foreach (array_slice($matched, 1) as $section) { $guideAnswer .= "\n\n— ".$section['title']." —\n".$section['body']; }
        }
        $source = $matched !== [] ? 'guide' : 'none';
        $provider = null; $model = null; $explain = '';
        $answer = $guideAnswer;

        if ($settings['allow_provider'] && AiGateway::status()['active']) {
            $context = '';
            foreach ($matched as $section) { $context .= "## ".$section['title']."\n".$section['body']."\n\n"; }
            if ($context === '') { $context = "(No section of the guide matches this question.)\n"; }
            $brand = (string) PlatformSettings::value('brand', 'name', config('app.name'));
            $system = "You are the {$brand} setup assistant inside the reseller console of an ISP billing platform. Answer ONLY from the GUIDE below. "
                ."If the guide does not contain the answer, say that you do not know and suggest contacting {$brand} support; never guess. "
                ."Give short numbered steps, keep RouterOS commands exactly as written, never invent menu names, URLs or prices. Plain text, no markdown headings.";
            $prompt = "GUIDE\n".mb_substr($context, 0, 6000)."QUESTION\n".$question;
            $ai = AiGateway::call('assistant', $prompt, ['system' => $system, 'max_tokens' => 650, 'timeout' => 7, 'temperature' => 0.2]);
            $explain = AiGateway::explain($ai);
            if ($ai['ok']) {
                $answer = $ai['text']; $source = 'provider'; $provider = $ai['provider']; $model = $ai['model'];
            } elseif ($guideAnswer === '') {
                $answer = 'I could not get an AI-assisted answer, and the guide has no section that matches this question.';
            }
        }
        if ($answer === '') {
            $answer = "I do not have that in my guide yet. I can help with connecting routers, the hotspot login page, packages and prices, payments, vouchers, clients, SMS, reports, team roles and account security. For anything else, contact support.";
            $explain = $explain !== '' ? $explain : 'No section of the guide matches this question.';
        }
        try {
            DB::table('assistant_questions')->insert(['reseller_id' => $resellerId, 'user_id' => $userId, 'question' => mb_substr($question, 0, 1000), 'source' => $source,
                'provider' => $provider, 'matched' => mb_substr(implode(' | ', $titles), 0, 250), 'created_at' => now(), 'updated_at' => now()]);
        } catch (Throwable) {}
        return ['answer' => $answer, 'source' => $source, 'sections' => $titles, 'explain' => $explain];
    }

    /** The administrator's view: settings, guide size and the latest questions resellers asked. */
    public static function describe(): array
    {
        $sections = self::sections();
        $recent = [];
        try {
            $recent = DB::table('assistant_questions as q')->leftJoin('resellers as r', 'r.id', '=', 'q.reseller_id')
                ->orderByDesc('q.id')->limit(25)->get(['q.id', 'q.question', 'q.source', 'q.provider', 'q.matched', 'q.created_at', 'r.name as reseller'])->map(static fn ($x) => (array) $x)->all();
        } catch (Throwable) {}
        return ['settings' => self::settings(), 'default_guide' => self::interpolateGuide((string) file_get_contents(base_path(self::GUIDE))), 'guide' => ['sections' => count($sections), 'characters' => array_sum(array_map(static fn ($s) => strlen($s['body']), $sections)), 'titles' => array_map(static fn ($s) => $s['title'], $sections)], 'recent' => $recent];
    }
}
