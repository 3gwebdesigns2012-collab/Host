<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Extension\AiGateway;
use App\Services\Extension\PortalDiscoveryService;
use App\Services\Extension\PublicTrust;
use App\Services\Extension\ProductEvents;
use App\Services\Extension\SessionLifecycleService;
use App\Services\Extension\WebPush;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\PlatformSettings;
use App\Services\Routeros\RouterProvisioner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Client-portal extensions (extended feature specification AJ.01-AJ.75): the "/ext" surface the captive portal
 * (hotspot-ext.js) and the customer account panel call. Everything here is read-mostly; the few writes are the
 * customer's own data (feedback, NPS, trusted devices, family members, pause/resume, schedules, push subscriptions)
 * and are always scoped to the client behind the bearer token. Prices are never computed here and nothing in this
 * controller can grant access without a succeeded payment - the only free minutes are the reseller's explicit,
 * bounded grace offer (one per session).
 */
final class PortalExtensionController extends Controller
{
    /** Portal switches that are OFF until the reseller turns them on (every other switch defaults to on). */
    private const OFF_BY_DEFAULT = ['previews_enabled' => 1, 'session_pause_enabled' => 1, 'grace_offer_enabled' => 1, 'chat_widget_enabled' => 1, 'splash_enabled' => 1, 'nfc_promo_enabled' => 1, 'family_plan_enabled' => 1, 'rollover_enabled' => 1, 'scheduled_purchases_enabled' => 1, 'upgrades_enabled' => 1, 'multi_currency_enabled' => 1, 'loyalty_enabled' => 1];
    private const SWITCHES = ['recommendations_enabled', 'compare_enabled', 'filters_enabled', 'unit_pricing_enabled', 'countdown_enabled', 'stock_enabled', 'greeting_enabled', 'faq_enabled', 'previews_enabled', 'social_proof_enabled', 'compatibility_enabled', 'method_status_enabled', 'method_memory_enabled', 'success_animation_enabled', 'progress_enabled', 'usage_meter_enabled', 'share_receipt_enabled', 'device_management_enabled', 'session_pause_enabled', 'renewal_reminder_enabled', 'grace_offer_enabled', 'a11y_controls_enabled', 'offline_page_enabled', 'troubleshooting_enabled', 'chat_widget_enabled', 'splash_enabled', 'nfc_promo_enabled', 'family_plan_enabled', 'rollover_enabled', 'usage_insights_enabled', 'offers_enabled', 'gifting_enabled', 'scheduled_purchases_enabled', 'upgrades_enabled', 'multi_currency_enabled', 'skeleton_enabled', 'timeout_fallback_enabled', 'loyalty_enabled', 'feedback_widget_enabled', 'product_analytics_enabled'];
    private const PUBLIC_SWITCH_KEYS = ['recommendations_enabled', 'compare_enabled', 'filters_enabled', 'unit_pricing_enabled', 'countdown_enabled', 'stock_enabled', 'greeting_enabled', 'faq_enabled', 'previews_enabled', 'social_proof_enabled', 'compatibility_enabled', 'method_status_enabled', 'method_memory_enabled', 'success_animation_enabled', 'progress_enabled', 'usage_meter_enabled', 'share_receipt_enabled', 'device_management_enabled', 'session_pause_enabled', 'renewal_reminder_enabled', 'grace_offer_enabled', 'a11y_controls_enabled', 'offline_page_enabled', 'troubleshooting_enabled', 'chat_widget_enabled', 'splash_enabled', 'nfc_promo_enabled', 'family_plan_enabled', 'rollover_enabled', 'usage_insights_enabled', 'offers_enabled', 'gifting_enabled', 'scheduled_purchases_enabled', 'upgrades_enabled', 'multi_currency_enabled', 'skeleton_enabled', 'timeout_fallback_enabled', 'loyalty_enabled', 'feedback_widget_enabled', 'product_analytics_enabled'];

    /** @var array<int, object|null> reseller id => portal_experience_settings row (one read per request) */
    private static array $settings = [];

    // ---------------------------------------------------------------------------------------------- helpers
    private function reseller(string $slug): object
    {
        [$r] = \App\Support\PortalSlug::resolve($slug); abort_unless($r && in_array($r->status, ['active', 'trial'], true), 404);
        return $r;
    }

    private function client(Request $request)
    {
        $token = (string) $request->bearerToken(); abort_if($token === '' || strlen($token) > 512, 401);
        $s = DB::table('client_sessions as s')->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.session_token_hash', hash('sha256', $token))->whereColumn('c.reseller_id', 's.reseller_id')
            ->select('s.id', 's.reseller_id', 's.isp_client_id', 's.isp_router_id', 's.billing_payment_id', 's.status', 's.paid_until', 's.paused_at', 's.pause_remaining_minutes', 's.rollover_mb', 's.bytes_in', 's.bytes_out', 's.mac_address', 's.ip_address', 's.device_fingerprint', 's.created_at', 's.last_accounting_at',
                'c.name as client_name', 'c.phone as client_phone', 'c.email as client_email', 'c.account_credit_minor', 'c.referral_code', 'c.loyalty_points', 'c.wallet_balance_minor', 'c.rollover_balance_mb')->first();
        abort_unless($s, 401, 'Invalid client session');
        return $s;
    }

    private static function settings(int $resellerId): ?object
    {
        if (! array_key_exists($resellerId, self::$settings)) {
            try { self::$settings[$resellerId] = DB::table('portal_experience_settings')->where('reseller_id', $resellerId)->whereNull('deleted_at')->orderByDesc('id')->first(); }
            catch (\Throwable) { self::$settings[$resellerId] = null; }
        }
        return self::$settings[$resellerId];
    }

    private static function on(int $resellerId, string $key): bool
    {
        $row = self::settings($resellerId);
        return (bool) ($row ? ($row->{$key} ?? ! isset(self::OFF_BY_DEFAULT[$key])) : ! isset(self::OFF_BY_DEFAULT[$key]));
    }

    private static function setting(int $resellerId, string $key, mixed $default = null): mixed
    {
        $row = self::settings($resellerId);
        $v = $row ? ($row->{$key} ?? null) : null;
        return ($v === null || $v === '') ? $default : $v;
    }

    private static function switches(int $resellerId, array $keys = self::PUBLIC_SWITCH_KEYS): array
    {
        $out = []; foreach ($keys as $k) { $out[$k] = self::on($resellerId, $k); } return $out;
    }

    private static function maskMac(string $mac): string { $m = self::normalizeMac($mac); return strlen($m) === 12 ? strtoupper(substr($m, 0, 4)).'…'.strtoupper(substr($m, 10)) : '—'; }
    private static function maskPhone(string $phone): string { $d = preg_replace('/\D/', '', $phone) ?: ''; return strlen($d) <= 5 ? str_repeat('*', strlen($d)) : substr($d, 0, 4).str_repeat('*', max(0, strlen($d) - 7)).substr($d, -3); }
    private static function digits(string $phone): string { return preg_replace('/\D/', '', $phone) ?: ''; }
    private static function normalizeMac(string $mac): string { return strtolower(preg_replace('/[^0-9a-f]/i', '', $mac) ?: ''); }

    /** Reseller-scoped client lookup by phone (last 9 digits, the Kenyan convention) - never crosses tenants. */
    private static function clientByPhone(int $resellerId, string $phone): ?object
    {
        $d = self::digits($phone); if (strlen($d) < 7) { return null; }
        return DB::table('isp_clients')->where('reseller_id', $resellerId)->where('phone', 'like', '%'.substr($d, -9))->orderByDesc('id')->first();
    }

    private static function package(int $resellerId, int $id): ?object
    {
        return DB::table('internet_packages')->where('id', $id)->where('reseller_id', $resellerId)->where('enabled', true)->whereNull('deleted_at')->first();
    }

    private static function clientRow(int $resellerId, int $clientId): ?object
    {
        return DB::table('isp_clients')->where('id', $clientId)->where('reseller_id', $resellerId)->first();
    }

    private static function audit(int $resellerId, string $event, string $subjectType, int $subjectId, array $meta = []): void
    {
        try { AuditHashChain::record(['reseller_id' => $resellerId, 'event' => $event, 'subject_type' => $subjectType, 'subject_id' => (string) $subjectId, 'metadata' => json_encode($meta)]); } catch (\Throwable) {}
    }

    private function rule(string $table, int $resellerId): ?object
    {
        try { return DB::table($table)->where('reseller_id', $resellerId)->whereNull('deleted_at')->orderByDesc('id')->first(); } catch (\Throwable) { return null; }
    }

    // ---------------------------------------------------------------------------------------------- public (no token)
    /** Trust-center facts for the public pages and the API (AM.168 privacy / trust centre, AM.170 security.txt). Built by PublicTrust. */
    public function publicInfo()
    {
        return response()->json(PublicTrust::document());
    }

    /** Published terms/privacy text by kind (tos_versions: terms, privacy, acceptable_use, dpa, sla, refunds). */
    public function legal(string $kind)
    {
        $row = PublicTrust::legal($kind);
        abort_unless($row, 404, 'No published document of that kind.');
        return response()->json(['kind' => $kind, 'version' => (string) $row->version, 'title' => (string) $row->title, 'body' => (string) $row->body, 'forced' => (bool) $row->forced, 'effective_at' => $row->published_at, 'updated_at' => $row->updated_at]);
    }

    /** Public data-subject request form (AM.169): stored for the admin DSR queue; optional reseller scoping by slug. */
    public function dsrRequest(Request $request)
    {
        $d = $request->validate(['type' => 'required|in:access_export,rectification,erasure,restriction,objection,portability', 'name' => 'required|string|min:2|max:120', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|min:7|max:32',
            'reseller_slug' => 'nullable|string|max:80', 'details' => 'required|string|min:10|max:2000', 'consent' => 'accepted']);
        $resellerId = 0;
        if (! empty($d['reseller_slug'])) { try { [$r] = \App\Support\PortalSlug::resolve($d['reseller_slug']); $resellerId = (int) ($r?->id ?? 0); } catch (\Throwable) {} }
        $reference = 'DSR-'.strtoupper(Str::random(6));
        $id = DB::table('dsr_requests')->insertGetId(['reseller_id' => $resellerId ?: null, 'type' => $d['type'], 'name' => $d['name'], 'email' => mb_substr($d['email'], 0, 190), 'phone' => isset($d['phone']) ? self::digits($d['phone']) : null,
            'details' => $d['details'], 'status' => 'received', 'reference' => $reference, 'ip_hash' => hash('sha256', (string) $request->ip()), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 250), 'created_at' => now(), 'updated_at' => now()]);
        try {
            $title = 'New data-subject request '.$reference; $body = $d['type'].' from '.$d['name'].' ('.$d['email'].')';
            if ($resellerId > 0) { \App\Services\Platform\FeatureService::notifyReseller($resellerId, 'info', $title, $body, '/reseller/compliance-tracker'); }
            foreach (DB::table('users')->where('role', 'main_admin')->pluck('id') as $uid) { \App\Services\Platform\FeatureService::notify(null, (int) $uid, 'info', $title, $body, '/admin'); }
        } catch (\Throwable) {}
        return response()->json(['received' => true, 'id' => $id, 'reference' => $reference, 'message' => 'We received your request. Data-protection law gives us 30 days to answer; most requests close within a week.'], 201);
    }

    /** Shareable investor / partner view (AP.230): read-only takings and growth, no client personal data. Built by PublicTrust. */
    public function investor(string $token)
    {
        return response()->json(PublicTrust::investor($token));
    }

    // ---------------------------------------------------------------------------------------------- portal (slug, no token)
    /** "Best for you" (AJ.01): ranked packages for this reseller, personalised when ?phone= is a known customer. */
    public function recommendations(string $slug, Request $request)
    {
        $r = $this->reseller($slug); $rid = (int) $r->id;
        abort_unless(self::on($rid, 'recommendations_enabled'), 404);
        $client = $request->query('phone') ? self::clientByPhone($rid, (string) $request->query('phone')) : null;
        $packages = DB::table('internet_packages')->where('reseller_id', $rid)->where('enabled', true)->whereNull('deleted_at')->where(static fn ($q) => $q->whereNull('visible_from')->orWhere('visible_from', '<=', now()))->where(static fn ($q) => $q->whereNull('visible_until')->orWhere('visible_until', '>', now()))
            ->when(self::on($rid, 'stock_enabled'), static fn ($q) => $q->where(static fn ($w) => $w->whereNull('stock_limit')->orWhereColumn('stock_sold', '<', 'stock_limit')))->orderBy('price_minor')->limit(40)->get()->all();
        $result = PortalDiscoveryService::recommend($rid, array_map(static fn ($p) => (array) $p, $packages), $client ? ['id' => (int) $client->id, 'phone' => (string) $client->phone] : null);
        $result['enabled'] = true; $result['personalised'] = $client !== null; $result['switches'] = self::switches($rid);
        return response()->json($result);
    }

    /** Switches and limits hotspot-ext.js needs before it decorates the shop (AJ.01-AJ.63). Public: no secrets. */
    public function info(string $slug)
    {
        $r = $this->reseller($slug); $rid = (int) $r->id;
        $languages = array_values(array_filter(array_map('trim', explode(',', (string) self::setting($rid, 'languages', 'en,sw')))));
        return response()->json(['switches' => self::switches($rid), 'languages' => $languages ?: ['en', 'sw'],
            'limits' => ['max_pauses_per_day' => (int) self::setting($rid, 'max_pauses_per_day', 2), 'renewal_reminder_minutes' => (int) self::setting($rid, 'renewal_reminder_minutes', 1), 'grace_minutes_free' => (int) self::setting($rid, 'grace_minutes_free', 10), 'grace_window_minutes' => (int) self::setting($rid, 'grace_window_minutes', 30), 'data_alert_percent' => (int) self::setting($rid, 'data_alert_percent', 80), 'time_alert_minutes' => (int) self::setting($rid, 'time_alert_minutes', 5)],
            'recommended_method' => (string) self::setting($rid, 'recommended_method', ''), 'chat_widget_url' => self::on($rid, 'chat_widget_enabled') ? (string) self::setting($rid, 'chat_widget_url', '') : '',
            'splash' => self::on($rid, 'splash_enabled') ? ['html' => strip_tags((string) self::setting($rid, 'splash_html', ''), '<p><br><b><strong><i><em><ul><ol><li><h2><h3><span><img><a>'), 'seconds' => max(2, min(30, (int) self::setting($rid, 'splash_seconds', 5)))] : null,
            'nfc_promo_text' => self::on($rid, 'nfc_promo_enabled') ? (string) self::setting($rid, 'nfc_promo_text', '') : '',
            'currencies' => self::on($rid, 'multi_currency_enabled') ? DB::table('currency_rates')->where('enabled', true)->where('base', 'KES')->orderBy('quote')->get(['quote as code', 'rate'])->all() : [],
            'vapid_public_key' => (string) (getenv('VAPID_PUBLIC_KEY') ?: ($_ENV['VAPID_PUBLIC_KEY'] ?? '')),
            'loyalty' => ['enabled' => self::on($rid, 'loyalty_enabled') && (bool) ($this->rule('loyalty_rules', $rid)?->enabled ?? false)],
            'push_enabled' => (string) (getenv('VAPID_PUBLIC_KEY') ?: ($_ENV['VAPID_PUBLIC_KEY'] ?? '')) !== '']);
    }

    /** Reseller FAQ (AJ.57): faq_entries, enabled first, newest first. */
    public function faq(string $slug)
    {
        $r = $this->reseller($slug);
        return response()->json(['enabled' => self::on((int) $r->id, 'faq_enabled'), 'entries' => DB::table('faq_entries')->where('reseller_id', $r->id)->whereNull('deleted_at')->where('enabled', true)->orderByDesc('id')->limit(50)->get(['question', 'answer', 'category', 'updated_at'])->all()]);
    }

    /** Chat widget (AJ.56 / AN.184): knowledge-base answer first, provider answer when configured, honest fallback. */
    public function chat(string $slug, Request $request)
    {
        $r = $this->reseller($slug); $rid = (int) $r->id;
        $cfg = $this->rule('chatbot_settings', $rid); abort_unless($cfg && $cfg->enabled, 404, 'Chat is not enabled on this network.');
        $d = $request->validate(['message' => 'required|string|min:2|max:500', 'phone' => 'nullable|string|min:7|max:32']);
        $question = trim($d['message']); $knowledge = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($cfg->knowledge ?? '')) ?: [])));
        $answer = ''; $matched = false; $score = 0;
        foreach ($knowledge as $line) {
            [$q, $a] = array_pad(explode('|', $line, 2), 2, ''); $q = trim($q); $a = trim($a);
            if ($q === '' || $a === '') { continue; }
            similar_text(mb_strtolower($q), mb_strtolower($question), $pct);
            if ($pct > $score && $pct >= 45) { $score = $pct; $answer = $a; $matched = true; }
        }
        $ai = null;
        if (! $matched) {
            $ai = AiGateway::call('reseller_ai', "You are the support assistant for {$r->name}, a Kenyan Wi-Fi/hotspot provider. Answer in one or two short sentences, plain text, using only the facts below. If the answer is not in the facts, say so and suggest contacting support.\nFacts:\n".implode("\n", $knowledge ?: ['Plans are bought on the captive portal with M-Pesa.'])."\n\nCustomer: {$question}");
            if ($ai['ok']) { $answer = mb_substr(trim($ai['text']), 0, 600); $matched = false; }
            else { $answer = (string) ($cfg->fallback ?: 'I could not find that in our help notes. Please contact support.'); }
        }
        try { DB::table('chatbot_turns')->insert(['reseller_id' => $rid, 'question' => mb_substr($question, 0, 500), 'answer' => mb_substr($answer, 0, 1000), 'matched' => $matched, 'created_at' => now(), 'updated_at' => now()]); } catch (\Throwable) {}
        return response()->json(['answer' => $answer, 'matched' => $matched, 'source' => $matched ? 'knowledge' : (($ai['ok'] ?? false) ? 'provider' : 'fallback'), 'explain' => $ai ? AiGateway::explain($ai) : 'Answered from the reseller help notes.',
            'escalate' => ['phone' => (string) ($cfg->escalate_to_phone ?? ''), 'whatsapp' => (string) ($cfg->escalate_to_whatsapp ?? '')]]);
    }

    /** NPS answer (AO.197): 0-10 plus an optional comment, tied to the phone when given. */
    public function nps(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['score' => 'required|integer|min:0|max:10', 'comment' => 'nullable|string|max:500', 'phone' => 'nullable|string|min:7|max:32', 'trigger' => 'nullable|string|max:40']);
        $survey = $this->rule('client_nps_surveys', (int) $r->id);
        DB::table('client_nps_responses')->insert(['reseller_id' => $r->id, 'client_phone' => isset($d['phone']) ? self::digits($d['phone']) : null, 'score' => (int) $d['score'], 'comment' => mb_substr((string) ($d['comment'] ?? ''), 0, 500), 'created_at' => now(), 'updated_at' => now()]);
        if ($survey && mb_strlen(trim((string) $d['comment'] ?? '')) >= 3) { try { DB::table('complaints')->insertGetId(['reseller_id' => $r->id, 'client_phone' => isset($d['phone']) ? self::digits($d['phone']) : null, 'subject' => 'NPS '.(int) $d['score'], 'details' => $d['comment'], 'priority' => (int) $d['score'] <= 6 ? 'high' : 'normal', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]); } catch (\Throwable) {} }
        return response()->json(['recorded' => true, 'question' => (string) ($survey?->question ?? 'How likely are you to recommend us?')], 201);
    }

    /** Thumbs-up / rating after a session (AJ.75 / AO.198). */
    public function feedback(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['rating' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:500', 'phone' => 'nullable|string|min:7|max:32', 'session_id' => 'nullable|integer']);
        $id = DB::table('session_feedback')->insertGetId(['reseller_id' => $r->id, 'client_phone' => isset($d['phone']) ? self::digits($d['phone']) : null, 'rating' => (int) $d['rating'], 'comment' => mb_substr((string) ($d['comment'] ?? ''), 0, 500), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['recorded' => true, 'id' => $id, 'message' => 'Thank you - your rating helps this network improve.'], 201);
    }

    /** Product analytics from the portal (AJ.03 etc.): feature + event + path, rate limited, no personal data. */
    public function track(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['feature' => 'required|string|max:60', 'event' => 'required|string|max:60', 'path' => 'nullable|string|max:190']);
        // Product analytics (AM.112 / AJ product analytics) honour the reseller's own switch: off means no beacon is stored.
        if (! self::on((int) $r->id, 'product_analytics_enabled')) { return response()->json(['tracked' => false]); }
        ProductEvents::track((int) $r->id, 'portal', $d['feature'], $d['event'], (string) ($d['path'] ?? ''));
        return response()->json(['tracked' => true]);
    }

    /** Usage insights line (AJ.71): same numbers as /portal/ext/usage, but reachable from the slug URL. Needs the session token. */
    public function insights(string $slug, Request $request)
    {
        $s = $this->client($request); abort_unless($s->reseller_id === (int) $this->reseller($slug)->id && self::on((int) $s->reseller_id, 'usage_insights_enabled'), 404);
        return response()->json(PortalDiscoveryService::usageInsights((int) $s->reseller_id, (int) $s->isp_client_id, max(7, min(90, (int) $request->query('days', 30)))));
    }

    /** Grace offer banner (AJ.45): whether this network grants a few free minutes at the end of a bundle. */
    public function graceOffer(string $slug, Request $request)
    {
        $r = $this->reseller($slug); $rid = (int) $r->id;
        $out = ['enabled' => self::on($rid, 'grace_offer_enabled'), 'minutes_free' => (int) self::setting($rid, 'grace_minutes_free', 10), 'window_minutes' => (int) self::setting($rid, 'grace_window_minutes', 30), 'eligible' => false];
        if ($out['enabled'] && $request->query('phone')) {
            $c = self::clientByPhone($rid, (string) $request->query('phone'));
            $out['eligible'] = $c !== null && DB::table('billing_payments')->where('reseller_id', $rid)->where('isp_client_id', $c->id)->where('status', 'succeeded')->where('created_at', '>=', now()->subMinutes($out['window_minutes']))->exists();
        }
        return response()->json($out);
    }

    /** Upgrade quote (AJ.38): credit for the unused part of the current bundle towards a bigger one. Quote only - checkout decides. */
    public function upgradeQuote(string $slug, Request $request)
    {
        $r = $this->reseller($slug); $rid = (int) $r->id;
        abort_unless(self::on($rid, 'upgrades_enabled'), 404);
        $from = self::package($rid, (int) $request->query('from', 0)); $to = self::package($rid, (int) $request->query('to', 0));
        abort_unless($from && $to && (int) $to->price_minor > (int) $from->price_minor, 422, 'Choose a bigger bundle to upgrade to.');
        $credit = null; $fraction = null;
        if ($request->bearerToken()) {
            $s = $this->client($request); abort_unless((int) $s->reseller_id === $rid, 403);
            $paid = DB::table('billing_payments')->where('id', $s->billing_payment_id)->where('reseller_id', $rid)->where('status', 'succeeded')->first();
            $validity = max(1, (int) ($from->validity_minutes ?: 60));
            if ($paid && $s->paid_until) { $total = max(1, strtotime((string) $s->paid_until) - strtotime((string) $paid->created_at)); $fraction = round(max(0, min(1, (strtotime((string) $s->paid_until) - time()) / $total)), 2); $credit = intdiv((int) $paid->amount_minor * (int) round($fraction * 100), 100); }
        }
        return response()->json(['from' => ['id' => (int) $from->id, 'name' => $from->name, 'price_minor' => (int) $from->price_minor], 'to' => ['id' => (int) $to->id, 'name' => $to->name, 'price_minor' => (int) $to->price_minor],
            'unused_fraction' => $fraction, 'credit_minor' => $credit, 'pay_minor' => $credit === null ? null : max(0, (int) $to->price_minor - $credit), 'currency' => (string) $to->currency, 'note' => 'Credit is confirmed at checkout from the active session.']);
    }

    /** Paybill / manual M-Pesa check (AJ.28): did a matching successful payment arrive for this number in the last 24 h? */
    public function paybillVerify(string $slug, Request $request)
    {
        $r = $this->reseller($slug); $rid = (int) $r->id;
        $d = $request->validate(['phone' => 'required|string|min:7|max:32', 'amount_minor' => 'required|integer|min:1']);
        $c = self::clientByPhone($rid, $d['phone']);
        $p = $c ? DB::table('billing_payments')->where('reseller_id', $rid)->where('isp_client_id', $c->id)->where('status', 'succeeded')->where('amount_minor', (int) $d['amount_minor'])->where('provider', 'like', '%mpesa%')->where('created_at', '>=', now()->subDay())->orderByDesc('id')->first() : null;
        return response()->json(['found' => $p !== null, 'reference' => $p ? substr((string) $p->reference, 0, 4).'…'.substr((string) $p->reference, -4) : null, 'paid_at' => $p?->created_at,
            'active' => $p ? DB::table('client_sessions')->where('reseller_id', $rid)->where('billing_payment_id', $p->id)->where('status', 'active')->where('paid_until', '>', now())->exists() : false]);
    }

    // ---------------------------------------------------------------------------------------------- customer (bearer token)
    /** The session document hotspot-ext.js renders: time, data, pause, loyalty, wallet, family, alerts. */
    public function session(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        $paid = DB::table('billing_payments as p')->leftJoin('internet_packages as k', 'k.id', '=', 'p.internet_package_id')->where('p.id', $s->billing_payment_id)->select('k.id as package_id', 'k.name', 'k.speed_mbps', 'k.data_cap_mb', 'k.validity_minutes', 'k.device_limit', 'p.reference', 'p.amount_minor', 'p.currency', 'p.provider', 'p.created_at as paid_at')->first();
        $left = $s->paid_until ? max(0, strtotime((string) $s->paid_until) - time()) : 0;
        $cap = $paid?->data_cap_mb ? (int) $paid->data_cap_mb : null; $usedMb = round(((int) $s->bytes_in + (int) $s->bytes_out) / 1048576, 2);
        $pauseRules = $this->rule('session_pause_rules', $rid); $loyalty = $this->rule('loyalty_rules', $rid);
        $wallet = DB::table('client_wallets')->where('reseller_id', $rid)->where('client_phone', 'like', '%'.substr(self::digits((string) $s->client_phone), -9))->whereNull('deleted_at')->orderByDesc('id')->first();
        $familyCount = (int) DB::table('family_members')->where('reseller_id', $rid)->where('owner_phone', 'like', '%'.substr(self::digits((string) $s->client_phone), -9))->where('status', 'active')->count();
        // Alerts (AO.199 session alerts): data/time thresholds from portal-experience, logged once per session and type.
        $alerts = []; $dataPct = (int) self::setting($rid, 'data_alert_percent', 80); $timeMin = (int) self::setting($rid, 'time_alert_minutes', 5);
        $logged = static fn (string $type) => DB::table('session_alert_log')->where('reseller_id', $rid)->where('session_id', $s->id)->where('type', $type)->exists();
        $log = static function (string $type) use ($rid, $s): void { try { DB::table('session_alert_log')->insert(['reseller_id' => $rid, 'type' => $type, 'session_id' => (int) $s->id, 'client_phone' => self::digits((string) $s->client_phone), 'created_at' => now(), 'updated_at' => now()]); } catch (\Throwable) {} };
        if ($cap > 0 && $dataPct > 0 && ($usedMb / $cap) * 100 >= $dataPct) { $alerts[] = ['type' => 'data', 'used_mb' => $usedMb, 'cap_mb' => $cap]; if (! $logged('data')) { $log('data'); $alerts[count($alerts) - 1]['new'] = true; } }
        if ($timeMin > 0 && $left <= $timeMin * 60 && ! $s->paused_at) { $alerts[] = ['type' => 'time', 'minutes_left' => intdiv($left, 60)]; if (! $logged('time')) { $log('time'); $alerts[count($alerts) - 1]['new'] = true; } }
        return response()->json([
            'session' => ['id' => (int) $s->id, 'status' => $s->status, 'paid_until' => $s->paid_until, 'seconds_left' => $left, 'paused' => ! empty($s->paused_at), 'pause_remaining_minutes' => (int) ($s->pause_remaining_minutes ?? 0), 'rollover_mb' => $s->rollover_mb, 'bytes_in' => (int) $s->bytes_in, 'bytes_out' => (int) $s->bytes_out, 'used_mb' => $usedMb, 'data_cap_mb' => $cap,
                'ip_address' => $s->ip_address, 'mac_masked' => self::maskMac((string) $s->mac_address), 'device_fingerprint' => $s->device_fingerprint, 'created_at' => $s->created_at, 'last_accounting_at' => $s->last_accounting_at],
            'package' => $paid, 'client' => ['name' => $s->client_name, 'phone_masked' => self::maskPhone((string) $s->client_phone), 'email' => $s->client_email, 'credit_minor' => (int) ($s->account_credit_minor ?? 0), 'rollover_balance_mb' => $s->rollover_balance_mb, 'loyalty_points' => (int) ($s->loyalty_points ?? 0)],
            'switches' => self::switches($rid, ['session_pause_enabled', 'device_management_enabled', 'renewal_reminder_enabled', 'grace_offer_enabled', 'usage_meter_enabled', 'rollover_enabled', 'loyalty_enabled', 'family_plan_enabled', 'offers_enabled', 'share_receipt_enabled', 'usage_insights_enabled', 'upgrades_enabled', 'gifting_enabled', 'feedback_widget_enabled']),
            'pause' => ['enabled' => self::on($rid, 'session_pause_enabled') && (bool) ($pauseRules?->enabled ?? true), 'max_pauses_per_day' => (int) ($pauseRules?->max_pauses_per_day ?? self::setting($rid, 'max_pauses_per_day', 2)), 'max_paused_hours' => (int) ($pauseRules?->max_paused_hours ?? 4)],
            'renewal_reminder' => ['enabled' => self::on($rid, 'renewal_reminder_enabled'), 'minutes' => (int) self::setting($rid, 'renewal_reminder_minutes', 1), 'due' => $left > 0 && $left <= (int) self::setting($rid, 'renewal_reminder_minutes', 1) * 60],
            'grace' => ['enabled' => self::on($rid, 'grace_offer_enabled'), 'minutes_free' => (int) self::setting($rid, 'grace_minutes_free', 10), 'used' => $logged('grace')],
            'loyalty' => ['enabled' => self::on($rid, 'loyalty_enabled') && (bool) ($loyalty?->enabled ?? false), 'points' => (int) ($s->loyalty_points ?? 0), 'points_per_100' => (int) ($loyalty?->points_per_100 ?? 5), 'minor_per_point' => (int) ($loyalty?->minor_per_point ?? 100), 'min_redemption_points' => (int) ($loyalty?->min_redemption_points ?? 20)],
            'wallet' => ['balance_minor' => (int) ($wallet?->balance_minor ?? 0), 'currency' => (string) ($wallet?->currency ?? 'KES'), 'frozen' => ($wallet?->status ?? 'active') === 'frozen'],
            'family' => ['enabled' => self::on($rid, 'family_plan_enabled'), 'members' => $familyCount],
            'alerts' => $alerts,
        ]);
    }

    /** Pause (AJ.43): the bundle clock stops; the router account is removed so the device cannot connect until resume. */
    public function pause(Request $request, RouterProvisioner $provisioner)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        abort_unless(self::on($rid, 'session_pause_enabled'), 409, 'Pausing is not offered on this network.');
        $rules = $this->rule('session_pause_rules', $rid); abort_if($rules && ! $rules->enabled, 409, 'Pausing is switched off on this network.');
        abort_if($s->status !== 'active' || empty($s->paid_until) || strtotime((string) $s->paid_until) <= time(), 409, 'This bundle has already ended. Buy another bundle to continue.');
        $maxPerDay = (int) ($rules?->max_pauses_per_day ?? self::setting($rid, 'max_pauses_per_day', 2));
        $pausesToday = (int) DB::table('session_alert_log')->where('reseller_id', $rid)->where('session_id', $s->id)->where('type', 'paused')->whereDate('created_at', now()->toDateString())->count();
        if ($pausesToday >= $maxPerDay) { return response()->json(['paused' => false, 'reason' => 'daily_pause_limit', 'limit' => $maxPerDay], 409); }
        $eligible = (string) ($rules?->eligible_packages ?? ''); if (trim($eligible) !== '' && $s->billing_payment_id) {
            $pkgId = (int) DB::table('billing_payments')->where('id', $s->billing_payment_id)->value('internet_package_id'); $ids = array_map('intval', array_filter(preg_split('/\D+/', $eligible) ?: []));
            if ($ids !== [] && ! in_array($pkgId, $ids, true)) { return response()->json(['paused' => false, 'reason' => 'package_not_eligible'], 409); }
        }
        $r = SessionLifecycleService::pause($rid, (int) $s->id, PHP_INT_MAX, max(1, (int) ($rules?->max_paused_hours ?? 4)));
        if (! ($r['ok'] ?? false)) { return response()->json(['paused' => false, 'reason' => $r['reason'] ?? 'not_paused'], 409); }
        try { DB::table('session_alert_log')->insert(['reseller_id' => $rid, 'type' => 'paused', 'session_id' => (int) $s->id, 'client_phone' => self::digits((string) $s->client_phone), 'created_at' => now(), 'updated_at' => now()]); } catch (\Throwable) {}
        self::audit($rid, 'client.session_paused', 'client_session', (int) $s->id, ['remaining_minutes' => $r['remaining_minutes']]);
        $provisioned = 'skipped'; try { $provisioned = $provisioner->syncSession((int) $s->id); } catch (\Throwable) {}
        $kicked = $s->isp_router_id && $s->mac_address ? SessionLifecycleService::kick((int) $s->isp_router_id, [(string) $s->mac_address], [(int) $s->id]) : 0;
        return response()->json(['paused' => true, 'remaining_minutes' => (int) $r['remaining_minutes'], 'max_paused_hours' => (int) $r['max_paused_hours'], 'router' => $provisioned, 'kicked' => $kicked]);
    }

    public function resume(Request $request, RouterProvisioner $provisioner)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        $r = SessionLifecycleService::resume($rid, (int) $s->id);
        if (! ($r['ok'] ?? false)) { return response()->json(['resumed' => false, 'reason' => $r['reason'] ?? 'not_resumed'], 409); }
        if (empty($r['already'])) { self::audit($rid, 'client.session_resumed', 'client_session', (int) $s->id); }
        $provisioned = 'skipped'; try { $provisioned = $provisioner->syncSession((int) $s->id); } catch (\Throwable) {}
        return response()->json(['resumed' => true, 'already' => ! empty($r['already']), 'paid_until' => $r['paid_until'], 'router' => $provisioned]);
    }

    /** "Few more minutes" (AJ.45): the reseller's bounded, once-per-session grace offer. Never a payment bypass: it only runs when the bundle is inside its final window. */
    public function extend(Request $request, RouterProvisioner $provisioner)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        abort_unless(self::on($rid, 'grace_offer_enabled'), 409, 'grace_not_offered');
        abort_unless($s->status === 'active' && $s->paid_until, 409, 'This bundle has already ended. Buy another bundle to continue.');
        $free = max(1, min(60, (int) self::setting($rid, 'grace_minutes_free', 10))); $window = max(5, (int) self::setting($rid, 'grace_window_minutes', 30));
        abort_if(strtotime((string) $s->paid_until) - time() > $window * 60, 409, 'too_early');
        abort_if(DB::table('session_alert_log')->where('reseller_id', $rid)->where('session_id', $s->id)->where('type', 'grace')->exists(), 409, 'grace_already_used');
        $r = SessionLifecycleService::extend($rid, (int) $s->id, $free, 'grace_offer');
        try { DB::table('session_alert_log')->insert(['reseller_id' => $rid, 'type' => 'grace', 'session_id' => (int) $s->id, 'client_phone' => self::digits((string) $s->client_phone), 'created_at' => now(), 'updated_at' => now()]); } catch (\Throwable) {}
        self::audit($rid, 'client.grace_granted', 'client_session', (int) $s->id, ['minutes' => $free]);
        try { $provisioner->syncSession((int) $s->id); } catch (\Throwable) {}
        return response()->json(['extended' => true, 'added_minutes' => $free, 'paid_until' => $r['paid_until']]);
    }

    /** Loyalty balance and history (AJ.64). */
    public function loyalty(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $rules = $this->rule('loyalty_rules', $rid);
        $phone = substr(self::digits((string) $s->client_phone), -9);
        return response()->json(['enabled' => self::on($rid, 'loyalty_enabled') && (bool) ($rules?->enabled ?? false), 'points' => (int) ($s->loyalty_points ?? 0),
            'rules' => ['points_per_100' => (int) ($rules?->points_per_100 ?? 5), 'minor_per_point' => (int) ($rules?->minor_per_point ?? 100), 'min_redemption_points' => (int) ($rules?->min_redemption_points ?? 20), 'bonus_points_for_signup' => (int) ($rules?->bonus_points_for_signup ?? 0)],
            'history' => DB::table('loyalty_ledger')->where('reseller_id', $rid)->whereNull('deleted_at')->where('client_phone', 'like', '%'.$phone)->orderByDesc('id')->limit(20)->get(['points', 'reason', 'reference', 'created_at'])->all()]);
    }

    /** Redeem points into account credit (AJ.64): credit is applied by the normal checkout, never here. */
    public function redeemPoints(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $rules = $this->rule('loyalty_rules', $rid);
        abort_unless(self::on($rid, 'loyalty_enabled') && $rules && $rules->enabled, 409, 'Loyalty is not active on this network.');
        $d = $request->validate(['points' => 'required|integer|min:1|max:100000']);
        $min = (int) ($rules->min_redemption_points ?? 20); abort_if((int) $d['points'] < $min, 422, "Redeem at least {$min} points.");
        $credit = (int) $d['points'] * max(0, (int) ($rules->minor_per_point ?? 0)); abort_if($credit <= 0, 422, 'Points cannot be converted to credit yet.');
        $out = DB::transaction(static function () use ($s, $rid, $d, $credit, $rules) {
            $c = DB::table('isp_clients')->where('id', $s->isp_client_id)->where('reseller_id', $rid)->lockForUpdate()->first(); abort_unless($c, 404);
            if ((int) ($c->loyalty_points ?? 0) < (int) $d['points']) { return ['ok' => false, 'reason' => 'insufficient_points', 'points' => (int) ($c->loyalty_points ?? 0)]; }
            $left = (int) $c->loyalty_points - (int) $d['points'];
            DB::table('isp_clients')->where('id', $c->id)->update(['loyalty_points' => $left, 'account_credit_minor' => (int) ($c->account_credit_minor ?? 0) + $credit, 'updated_at' => now()]);
            DB::table('loyalty_ledger')->insert(['reseller_id' => $rid, 'client_phone' => $c->phone, 'points' => -(int) $d['points'], 'reason' => 'redeem', 'reference' => 'session:'.$s->id, 'created_at' => now(), 'updated_at' => now()]);
            return ['ok' => true, 'points' => $left, 'credit_minor' => $credit, 'credit_balance_minor' => (int) ($c->account_credit_minor ?? 0) + $credit];
        });
        if (! $out['ok']) { return response()->json(['redeemed' => false, 'reason' => $out['reason'], 'points' => $out['points']], 409); }
        self::audit($rid, 'client.loyalty_redeemed', 'isp_client', (int) $s->isp_client_id, ['points' => (int) $d['points'], 'credit_minor' => $credit]);
        return response()->json(['redeemed' => true] + $out);
    }

    /** Wallet (AO.201): stored value and ledger for this number. */
    public function wallet(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $phone = substr(self::digits((string) $s->client_phone), -9);
        $w = DB::table('client_wallets')->where('reseller_id', $rid)->whereNull('deleted_at')->where('client_phone', 'like', '%'.$phone)->orderByDesc('id')->first();
        return response()->json(['balance_minor' => (int) ($w?->balance_minor ?? 0), 'currency' => (string) ($w?->currency ?? 'KES'), 'status' => (string) ($w?->status ?? 'active'), 'credit_minor' => (int) ($s->account_credit_minor ?? 0), 'stored_minor' => (int) ($s->wallet_balance_minor ?? 0),
            'ledger' => DB::table('wallet_ledger')->where('reseller_id', $rid)->whereNull('deleted_at')->where('client_phone', 'like', '%'.$phone)->orderByDesc('id')->limit(20)->get(['amount_minor', 'reason', 'reference', 'created_at'])->all()]);
    }

    /** Family plan members (AJ.69): phone numbers masked, owner-scoped. */
    public function family(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $phone = substr(self::digits((string) $s->client_phone), -9);
        return response()->json(['enabled' => self::on($rid, 'family_plan_enabled'), 'max_members' => 5, 'members' => DB::table('family_members')->where('reseller_id', $rid)->whereNull('deleted_at')->where('owner_phone', 'like', '%'.$phone)->where('status', 'active')->orderBy('id')->get(['id', 'member_phone', 'label', 'status', 'created_at'])->map(static fn ($m) => ['id' => (int) $m->id, 'phone_masked' => self::maskPhone((string) $m->member_phone), 'label' => (string) $m->label, 'status' => $m->status, 'added_at' => $m->created_at])->all()]);
    }

    public function addFamilyMember(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; abort_unless(self::on($rid, 'family_plan_enabled'), 409, 'Family plans are not offered on this network.');
        $d = $request->validate(['member_phone' => 'required|string|min:7|max:32', 'label' => 'nullable|string|max:40']);
        $phone = self::digits($d['member_phone']); abort_unless(strlen($phone) >= 9, 422, 'Enter a valid phone number.');
        $owner = substr(self::digits((string) $s->client_phone), -9); abort_if(substr($phone, -9) === $owner, 422, 'That is already your own number.');
        $q = DB::table('family_members')->where('reseller_id', $rid)->whereNull('deleted_at')->where('owner_phone', 'like', '%'.$owner);
        abort_if((clone $q)->where('status', 'active')->count() >= 5, 409, 'family_full');
        abort_if((clone $q)->where('member_phone', 'like', '%'.substr($phone, -9))->where('status', 'active')->exists(), 409, 'already_a_member');
        $id = DB::table('family_members')->insertGetId(['reseller_id' => $rid, 'owner_phone' => $owner, 'member_phone' => $phone, 'label' => mb_substr((string) ($d['label'] ?? ''), 0, 40) ?: 'Member', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        self::audit($rid, 'client.family_member_added', 'isp_client', (int) $s->isp_client_id, ['member' => self::maskPhone($phone)]);
        return response()->json(['added' => true, 'id' => $id, 'phone_masked' => self::maskPhone($phone)], 201);
    }

    public function removeFamilyMember(Request $request, int $id)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $owner = substr(self::digits((string) $s->client_phone), -9);
        $updated = DB::table('family_members')->where('id', $id)->where('reseller_id', $rid)->whereNull('deleted_at')->where('owner_phone', 'like', '%'.$owner)->where('status', 'active')->update(['status' => 'removed', 'updated_at' => now()]);
        abort_unless($updated, 404);
        self::audit($rid, 'client.family_member_removed', 'isp_client', (int) $s->isp_client_id, ['member_id' => $id]);
        return response()->json(['removed' => true, 'id' => $id]);
    }

    /** Devices seen on this account (AJ.41) plus the trusted-device list the reseller sees on Device whitelist. */
    public function devices(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $phone = substr(self::digits((string) $s->client_phone), -9);
        $rows = DB::table('client_sessions')->where('reseller_id', $rid)->where('isp_client_id', $s->isp_client_id)->orderByDesc('id')->limit(60)->get(['id', 'mac_address', 'device_fingerprint', 'ip_address', 'status', 'paid_until', 'bytes_in', 'bytes_out', 'created_at', 'last_accounting_at']);
        $devices = [];
        foreach ($rows as $row) {
            $key = self::normalizeMac((string) ($row->mac_address ?? '')) ?: (string) ($row->device_fingerprint ?? 'unknown');
            if (! isset($devices[$key])) { $devices[$key] = ['key' => $key, 'mac_masked' => $row->mac_address ? self::maskMac((string) $row->mac_address) : null, 'fingerprint' => $row->device_fingerprint, 'ip_address' => $row->ip_address, 'sessions' => 0, 'last_seen' => $row->last_accounting_at ?: $row->created_at, 'status' => $row->status, 'latest_session_id' => (int) $row->id, 'used_mb' => 0.0, 'current' => (int) $row->id === (int) $s->id]; }
            $devices[$key]['sessions']++; $devices[$key]['used_mb'] = round($devices[$key]['used_mb'] + ((int) $row->bytes_in + (int) $row->bytes_out) / 1048576, 1);
            if ($row->status === 'active' && $row->paid_until && strtotime((string) $row->paid_until) > time()) { $devices[$key]['status'] = 'active'; $devices[$key]['latest_session_id'] = (int) $row->id; }
        }
        $trusted = DB::table('mac_allowlist_ext')->where('reseller_id', $rid)->whereNull('deleted_at')->where('client_phone', 'like', '%'.$phone)->get(['mac_address', 'label', 'enabled'])->all();
        foreach ($trusted as $t) { $k = self::normalizeMac((string) $t->mac_address); if ($k !== '' && isset($devices[$k])) { $devices[$k]['trusted'] = (bool) $t->enabled; $devices[$k]['label'] = (string) $t->label; } }
        return response()->json(['enabled' => self::on($rid, 'device_management_enabled'), 'current_key' => self::normalizeMac((string) ($s->mac_address ?? '')), 'devices' => array_values($devices), 'trusted' => count(array_filter($trusted, static fn ($t) => $t->enabled))]);
    }

    public function trustDevice(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; abort_unless(self::on($rid, 'device_management_enabled'), 409, 'Device management is not offered on this network.');
        $d = $request->validate(['mac_address' => ['required', 'regex:/^([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}$/'], 'label' => 'nullable|string|max:40']);
        $mac = self::normalizeMac($d['mac_address']); $phone = substr(self::digits((string) $s->client_phone), -9);
        $owned = DB::table('client_sessions')->where('reseller_id', $rid)->where('isp_client_id', $s->isp_client_id)->whereRaw("LOWER(REPLACE(REPLACE(mac_address, ':', ''), '-', '')) = ?", [$mac])->exists(); abort_unless($owned, 422, 'Only a device that has connected on this account can be trusted.');
        $existing = DB::table('mac_allowlist_ext')->where('reseller_id', $rid)->whereNull('deleted_at')->where('client_phone', 'like', '%'.$phone)->get()->first(static fn ($r) => self::normalizeMac((string) $r->mac_address) === $mac);
        if ($existing) { DB::table('mac_allowlist_ext')->where('id', $existing->id)->update(['enabled' => true, 'label' => $d['label'] ?? $existing->label, 'updated_at' => now()]); $id = (int) $existing->id; }
        else { $id = DB::table('mac_allowlist_ext')->insertGetId(['reseller_id' => $rid, 'client_phone' => $phone, 'mac_address' => $mac, 'label' => mb_substr((string) ($d['label'] ?? 'My device'), 0, 40), 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]); }
        self::audit($rid, 'client.device_trusted', 'isp_client', (int) $s->isp_client_id, ['mac' => self::maskMac($mac)]);
        return response()->json(['trusted' => true, 'id' => $id, 'mac_masked' => self::maskMac($mac)], 201);
    }

    /** Sign another device out (AJ.41): ends that session on the platform and kicks it from the router. */
    public function revokeDevice(Request $request, int $id)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        abort_if((int) $id === (int) $s->id, 422, 'This is the device you are using. Use Sign out instead.');
        $row = DB::table('client_sessions')->where('id', $id)->where('reseller_id', $rid)->where('isp_client_id', $s->isp_client_id)->first(); abort_unless($row, 404);
        $result = SessionLifecycleService::end([$row], 'client_device_revoked', 0, $rid);
        if ($row->mac_address) { $mac = self::normalizeMac((string) $row->mac_address); DB::table('mac_allowlist_ext')->where('reseller_id', $rid)->whereNull('deleted_at')->get()->each(static function ($t) use ($mac, $rid) { if (self::normalizeMac((string) $t->mac_address) === $mac) { DB::table('mac_allowlist_ext')->where('id', $t->id)->update(['enabled' => false, 'updated_at' => now()]); } }); }
        self::audit($rid, 'client.device_revoked', 'isp_client', (int) $s->isp_client_id, ['session_id' => (int) $id]);
        return response()->json(['revoked' => true, 'id' => (int) $id, 'router_kicks' => (int) $result['router_kicks']]);
    }

    /** Web Push subscription (AO.211): endpoint + keys only, scoped to this number. */
    public function pushSubscribe(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        $d = $request->validate(['endpoint' => 'required|url|max:600', 'keys' => 'required|array', 'keys.p256dh' => 'required|string|max:500', 'keys.auth' => 'required|string|max:200', 'topic' => 'nullable|string|max:40']);
        abort_unless(str_starts_with($d['endpoint'], 'https://'), 422, 'Push endpoints must be https.');
        $phone = substr(self::digits((string) $s->client_phone), -9);
        DB::table('client_push_subscriptions')->where('endpoint', mb_substr($d['endpoint'], 0, 600))->delete();
        $id = DB::table('client_push_subscriptions')->insertGetId(['reseller_id' => $rid, 'client_phone' => $phone, 'endpoint' => mb_substr($d['endpoint'], 0, 600), 'p256dh' => mb_substr($d['keys']['p256dh'], 0, 500), 'auth' => mb_substr($d['keys']['auth'], 0, 200), 'topic' => mb_substr((string) ($d['topic'] ?? 'all'), 0, 40), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['subscribed' => true, 'id' => $id, 'vapid_public_key' => (string) (getenv('VAPID_PUBLIC_KEY') ?: ($_ENV['VAPID_PUBLIC_KEY'] ?? ''))], 201);
    }

    public function pushTest(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        $d = $request->validate(['title' => 'required|string|max:80', 'body' => 'required|string|max:200']);
        $subs = DB::table('client_push_subscriptions')->where('reseller_id', $rid)->where('client_phone', substr(self::digits((string) $s->client_phone), -9))->get();
        $sent = 0; $failed = 0; $reason = null;
        foreach ($subs as $sub) { $r = WebPush::send((string) $sub->endpoint, (string) $sub->p256dh, (string) $sub->auth, ['title' => $d['title'], 'body' => $d['body'], 'url' => '/connect']); if ($r['ok']) { $sent++; } else { $failed++; $reason ??= $r['reason']; if (($r['reason'] ?? '') === 'gone') { DB::table('client_push_subscriptions')->where('id', $sub->id)->delete(); } } }
        return response()->json(['sent' => $sent, 'failed' => $failed, 'subscriptions' => count($subs), 'reason' => $reason, 'explain' => $sent === 0 && $failed === 0 ? 'This device has no push subscription yet.' : ($reason === 'vapid_not_configured' ? 'Push delivery needs VAPID keys on the server (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY).' : null)]);
    }

    /** Scheduled purchase reminder (AJ.67): the customer asks to be reminded to buy a bundle at a given time. Payment still happens at checkout then. */
    public function schedulePurchase(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; abort_unless(self::on($rid, 'scheduled_purchases_enabled'), 409, 'Scheduled purchases are not offered on this network.');
        $d = $request->validate(['package_id' => 'required|integer', 'start_at' => 'required|date_format:Y-m-d H:i', 'method' => 'nullable|string|max:40', 'note' => 'nullable|string|max:120']);
        $pkg = self::package($rid, (int) $d['package_id']); abort_unless($pkg, 404, 'That bundle is no longer available.');
        $at = \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i', $d['start_at'], config('app.timezone'));
        abort_unless($at->timestamp > time() + 900 && $at->timestamp <= time() + 7 * 86400, 422, 'Pick a time between 15 minutes and 7 days from now.');
        abort_if(DB::table('scheduled_purchases')->where('reseller_id', $rid)->where('isp_client_id', $s->isp_client_id)->where('status', 'scheduled')->count() >= 5, 409, 'schedule_full');
        $id = DB::table('scheduled_purchases')->insertGetId(['reseller_id' => $rid, 'isp_client_id' => (int) $s->isp_client_id, 'package_id' => (int) $pkg->id, 'start_at' => $at, 'method' => mb_substr((string) ($d['method'] ?? ''), 0, 40) ?: null, 'note' => mb_substr((string) ($d['note'] ?? ''), 0, 120), 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['scheduled' => true, 'id' => $id, 'start_at' => $at->toIso8601String(), 'package' => ['id' => (int) $pkg->id, 'name' => $pkg->name, 'price_minor' => (int) $pkg->price_minor, 'currency' => $pkg->currency]], 201);
    }

    public function schedules(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id;
        $rows = DB::table('scheduled_purchases as sp')->leftJoin('internet_packages as k', 'k.id', '=', 'sp.package_id')->where('sp.reseller_id', $rid)->where('sp.isp_client_id', $s->isp_client_id)->where('sp.status', 'scheduled')->orderBy('sp.start_at')->get(['sp.id', 'sp.start_at', 'sp.method', 'sp.note', 'sp.status', 'k.name as package', 'k.price_minor', 'k.currency']);
        return response()->json(['enabled' => self::on($rid, 'scheduled_purchases_enabled'), 'rows' => $rows->map(static fn ($r) => ['id' => (int) $r->id, 'start_at' => $r->start_at, 'due' => strtotime((string) $r->start_at) <= time(), 'package' => $r->package, 'price_minor' => $r->price_minor, 'currency' => $r->currency, 'method' => $r->method, 'note' => $r->note])->all()]);
    }

    public function cancelSchedule(Request $request, int $id)
    {
        $s = $this->client($request);
        $updated = DB::table('scheduled_purchases')->where('id', $id)->where('reseller_id', $s->reseller_id)->where('isp_client_id', $s->isp_client_id)->where('status', 'scheduled')->update(['status' => 'cancelled', 'updated_at' => now()]);
        abort_unless($updated, 404);
        return response()->json(['cancelled' => true, 'id' => $id]);
    }

    /** Usage history (AJ.71): sessions, data, peak hour, from this customer's own past sessions. */
    public function usage(Request $request)
    {
        $s = $this->client($request);
        return response()->json(PortalDiscoveryService::usageInsights((int) $s->reseller_id, (int) $s->isp_client_id, max(7, min(90, (int) $request->query('days', 30)))));
    }

    /** Rewards waiting for this number (AJ.72): active client_rewards rows (gift credit, discounts, bonus minutes). */
    public function offers(Request $request)
    {
        $s = $this->client($request); $rid = (int) $s->reseller_id; $phone = substr(self::digits((string) $s->client_phone), -9);
        $rows = DB::table('client_rewards')->where('reseller_id', $rid)->whereNull('deleted_at')->where('client_phone', 'like', '%'.$phone)->where('status', 'active')->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderBy('expires_at')->limit(20)->get(['id', 'kind', 'reward_type', 'value', 'expires_at', 'created_at']);
        return response()->json(['enabled' => self::on($rid, 'offers_enabled'), 'offers' => $rows->map(static fn ($o) => ['id' => (int) $o->id, 'kind' => $o->kind, 'reward_type' => $o->reward_type, 'value' => $o->value, 'expires_at' => $o->expires_at])->all()]);
    }
}
