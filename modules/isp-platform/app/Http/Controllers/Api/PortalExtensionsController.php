<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\FeatureService;
use App\Services\Platform\PlatformSettings;
use App\Services\Routeros\RouterProvisioner;
use App\Support\HotspotTemplates;
use App\Support\MiniPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Captive-portal and public feature endpoints (131–170, 220–240): portal info (announcements, maintenance,
 * languages, feature switches), page-view tracking, A/B assignment, coupon quotes, speed tests, guest passes,
 * walled-garden pages, cookie consent, status page, knowledge base, changelog, customer session extras
 * (live usage, top-up, receipt PDF, notifications, referral).
 */
final class PortalExtensionsController extends Controller
{
    private function reseller(string $slug): object
    {
        [$r] = \App\Support\PortalSlug::resolve($slug); abort_unless($r && in_array($r->status, ['active', 'trial'], true), 404);
        return $r;
    }

    private function session(Request $request)
    {
        $token = (string)$request->bearerToken(); abort_if($token === '' || strlen($token) > 512, 401);
        $s = DB::table('client_sessions as s')->join('isp_clients as c', 'c.id', '=', 's.isp_client_id')->where('s.session_token_hash', hash('sha256', $token))->whereColumn('c.reseller_id', 's.reseller_id')
            ->select('s.id', 's.reseller_id', 's.isp_client_id', 's.status', 's.paid_until', 's.bytes_in', 's.bytes_out', 's.mac_address', 's.ip_address', 's.created_at', 's.last_accounting_at', 's.interim_interval', 'c.name as client_name', 'c.phone as client_phone', 'c.email as client_email', 'c.account_credit_minor', 'c.referral_code', 'c.marketing_opt_in')->first();
        abort_unless($s, 401, 'Invalid client session');
        return $s;
    }

    private static function device(string $ua): string
    {
        $ua = strtolower($ua);
        return str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone') ? (str_contains($ua, 'tablet') || str_contains($ua, 'ipad') ? 'tablet' : 'phone') : (str_contains($ua, 'bot') ? 'bot' : 'desktop');
    }

    private static function language(?string $accept, string $default = 'en'): string
    {
        $supported = array_values(array_filter(array_map('trim', (array)PlatformSettings::value('localisation', 'supported_languages', ['en', 'sw']))));
        if (! $accept) { return $default; }
        preg_match_all('/([a-z]{2,3}(?:-[a-z]{2})?)\s*(?:;\s*q=([0-9.]+))?/i', $accept, $m, PREG_SET_ORDER);
        $best = null; $bestQ = -1.0;
        foreach ($m as $entry) { $q = isset($entry[2]) ? (float)$entry[2] : 1.0; $tag = strtolower($entry[1]); $base = explode('-', $tag)[0]; if ($q > $bestQ && (in_array($tag, $supported, true) || in_array($base, $supported, true))) { $best = in_array($tag, $supported, true) ? $tag : $base; $bestQ = $q; } }
        return $best ?? $default;
    }

    /** Multilingual portal strings for the active theme version (falls back to English). */
    private static function strings(int $resellerId, string $lang): array
    {
        $version = DB::table('theme_versions')->where('reseller_id', $resellerId)->where('active', true)->orderByDesc('id')->value('strings');
        $all = json_decode((string)($version ?? 'null'), true) ?: [];
        $en = $all['en'] ?? ['welcome' => 'Get online in seconds', 'choose' => 'Choose a bundle', 'pay' => 'Pay and connect', 'voucher' => 'Redeem a voucher', 'support' => 'Need help?'];
        return ['language' => $lang, 'available' => array_values(array_unique(array_merge(['en'], array_keys($all)))), 'strings' => ($all[$lang] ?? []) + $en];
    }

    public function info(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $lang = self::language($request->header('Accept-Language'), (string)PlatformSettings::value('localisation', 'default_language', 'en'));
        $branding = \App\Support\PortalSlug::branding($slug) ?? [];
        $brand = HotspotTemplates::resolveBrand($branding);
        $speed = FeatureService::flag('speed_test', (int)$r->id) || DB::table('feature_flags')->where('key', 'speed_test')->doesntExist();
        return response()->json([
            'reseller' => $r->name, 'language' => $lang, 'device' => self::device((string)$request->userAgent()),
            'strings' => self::strings((int)$r->id, $lang),
            'announcements' => FeatureService::activeAnnouncements('customers'),
            'maintenance' => ($w = FeatureService::activeMaintenance()) ? ['title' => $w->title, 'description' => $w->description, 'starts_at' => $w->starts_at, 'ends_at' => $w->ends_at, 'status' => $w->status] : null,
            'features' => ['coupons' => DB::table('coupon_codes')->where('reseller_id', $r->id)->where('enabled', true)->exists(), 'guest_pass' => true, 'speed_test' => $speed, 'whatsapp' => ! empty($brand['whatsapp']), 'referral' => DB::table('referral_links')->where('reseller_id', $r->id)->where('status', 'active')->exists(), 'tracking' => true],
            'support' => ['phone' => $brand['phone'] ?? '', 'whatsapp' => $brand['whatsapp'] ?? '', 'email' => $brand['email'] ?? ''],
            'terms_url' => $brand['terms_url'] ?? '/terms', 'privacy_url' => '/privacy', 'cookie_consent' => true,
            'dark_mode' => (bool)($branding['dark_mode'] ?? true), 'sandbox' => (bool)$r->sandbox_mode,
            'walled_garden' => DB::table('walled_garden_pages')->where('reseller_id', $r->id)->where('enabled', true)->where(static fn($q) => $q->whereNull('sales_point_id')->orWhere('sales_point_id', DB::table('sales_points')->where('slug', $slug)->value('id')))->get(['slug', 'title'])->map(static fn($p) => ['slug' => $p->slug, 'title' => $p->title])->all(),
        ]);
    }

    public function track(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['path' => 'required|string|max:190', 'variant' => 'nullable|string|max:40', 'session_id' => 'nullable|string|max:64']);
        $ua = (string)$request->userAgent();
        DB::table('portal_page_views')->insert(['reseller_id' => $r->id, 'sales_point_id' => DB::table('sales_points')->where('slug', $slug)->value('id'), 'path' => mb_substr($d['path'], 0, 190), 'device' => self::device($ua), 'language' => self::language($request->header('Accept-Language')), 'variant' => $d['variant'] ?? null, 'created_at' => now()]);
        return response()->json(['tracked' => true]);
    }

    public function ab(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['subject' => 'required|in:checkout,portal_template,package,sms', 'visitor' => 'required|string|max:64']);
        return response()->json(FeatureService::abAssign((int)$r->id, $d['subject'], $d['visitor']));
    }

    public function abConvert(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['visitor' => 'required|string|max:64']);
        FeatureService::abConvert((int)$r->id, $d['visitor']);
        return response()->json(['converted' => true]);
    }

    public function couponQuote(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['code' => 'required|string|max:40', 'package_id' => 'required|integer']);
        $package = DB::table('internet_packages')->where('id', $d['package_id'])->where('reseller_id', $r->id)->where('enabled', true)->first(); abort_unless($package, 404);
        $q = FeatureService::couponPrice((int)$r->id, $d['code'], $package);
        $tax = FeatureService::taxFor($q['amount_minor']);
        return response()->json(['valid' => true, 'list_minor' => (int)$package->price_minor, 'discount_minor' => $q['discount_minor'], 'amount_minor' => $q['amount_minor'], 'tax_minor' => $tax['tax_minor'], 'total_minor' => $q['amount_minor'] + $tax['tax_minor'], 'currency' => $package->currency, 'kind' => $q['coupon']->kind, 'value' => (int)$q['coupon']->value]);
    }

    public function speedTest(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['download_kbps' => 'required|integer|min:0|max:10000000', 'upload_kbps' => 'nullable|integer|min:0|max:10000000', 'latency_ms' => 'nullable|integer|min:0|max:10000', 'jitter_ms' => 'nullable|integer|min:0|max:10000', 'device' => 'nullable|string|max:40', 'session_token' => 'nullable|string|max:512']);
        $clientId = null;
        if (! empty($d['session_token'])) { $clientId = DB::table('client_sessions')->where('session_token_hash', hash('sha256', $d['session_token']))->where('reseller_id', $r->id)->value('isp_client_id'); }
        $id = DB::table('speed_tests')->insertGetId(['reseller_id' => $r->id, 'isp_client_id' => $clientId, 'sales_point_id' => DB::table('sales_points')->where('slug', $slug)->value('id'), 'download_kbps' => (int)$d['download_kbps'], 'upload_kbps' => (int)($d['upload_kbps'] ?? 0), 'latency_ms' => isset($d['latency_ms']) ? (int)$d['latency_ms'] : null, 'jitter_ms' => isset($d['jitter_ms']) ? (int)$d['jitter_ms'] : null, 'device' => $d['device'] ?? self::device((string)$request->userAgent()), 'created_at' => now()]);
        return response()->json(['id' => $id, 'recorded' => true], 201);
    }

    /** Upload probe for the portal speed test: accepts any body size and answers immediately (the browser measures the round trip). */
    public function speedProbe(string $slug, Request $request)
    {
        $this->reseller($slug);
        return response()->json(['ok' => true, 'bytes' => (int)$request->header('Content-Length', 0)]);
    }

    public function speedTests(string $slug, Request $request)
    {
        $r = $this->reseller($slug);
        return response()->json(['rows' => DB::table('speed_tests')->where('reseller_id', $r->id)->orderByDesc('id')->limit(20)->get(['download_kbps', 'upload_kbps', 'latency_ms', 'device', 'created_at'])->all(),
            'average' => ['download_kbps' => (int)DB::table('speed_tests')->where('reseller_id', $r->id)->where('created_at', '>=', now()->subDays(7))->avg('download_kbps'), 'upload_kbps' => (int)DB::table('speed_tests')->where('reseller_id', $r->id)->where('created_at', '>=', now()->subDays(7))->avg('upload_kbps'), 'latency_ms' => (int)DB::table('speed_tests')->where('reseller_id', $r->id)->where('created_at', '>=', now()->subDays(7))->avg('latency_ms')]]);
    }

    public function guestPassRedeem(string $slug, Request $request, RouterProvisioner $provisioner)
    {
        $r = $this->reseller($slug);
        $d = $request->validate(['code' => 'required|string|max:24', 'phone' => 'required|string|min:7|max:32', 'name' => 'nullable|string|max:120', 'mac_address' => 'nullable|regex:/^[0-9a-fA-F]{2}(:[0-9a-fA-F]{2}){5}$/']);
        $result = DB::transaction(static fn() => FeatureService::redeemGuestPass($r, $d['code'], $d['phone'], $d['mac_address'] ?? null, $d['name'] ?? null));
        try { $provisioner->syncSession((int)$result['session_id']); } catch (\Throwable) {}
        return response()->json(['status' => 'active', 'session_token' => $result['session_token'], 'reference' => $result['reference'], 'paid_until' => $result['paid_until'], 'minutes' => $result['minutes']], 201);
    }

    public function page(string $slug, string $page)
    {
        $r = $this->reseller($slug);
        $row = DB::table('walled_garden_pages')->where('reseller_id', $r->id)->where('slug', $page)->where('enabled', true)->where(static fn($q) => $q->whereNull('sales_point_id')->orWhere('sales_point_id', DB::table('sales_points')->where('slug', $slug)->value('id')))->first(); abort_unless($row, 404);
        return response()->json(['slug' => $row->slug, 'title' => $row->title, 'html' => strip_tags((string)$row->body_html, '<p><br><h1><h2><h3><ul><ol><li><a><b><strong><i><em><table><tr><td><th><img><span><div>'), 'updated_at' => $row->updated_at]);
    }

    public function cookieConsent(Request $request)
    {
        $d = $request->validate(['session_id' => 'required|string|max:64', 'categories' => 'present|array', 'categories.*' => 'string|max:40']);
        DB::table('cookie_consents')->insert(['session_id' => hash('sha256', $d['session_id']), 'ip_hash' => hash('sha256', (string)$request->ip()), 'categories' => json_encode(array_values(array_unique(array_map('strval', $d['categories'])))), 'user_agent' => mb_substr((string)$request->userAgent(), 0, 250), 'created_at' => now()]);
        return response()->json(['recorded' => true]);
    }

    // ------------------------------------------------------------------------------ public: status page, KB, changelog
    public function statusData(bool $admin = false): array
    {
        $services = DB::table('status_services')->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'status', 'description', 'updated_at'])->all();
        $incidents = DB::table('status_incidents')->where(static fn($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', now()->subDays(14)))->orderByDesc('started_at')->limit(20)->get()->map(static fn($i) => ['id' => (int)$i->id, 'title' => $i->title, 'service' => $i->service, 'status' => $i->status, 'severity' => $i->severity, 'started_at' => $i->started_at, 'resolved_at' => $i->resolved_at, 'updates' => json_decode((string)($i->updates ?? 'null'), true) ?: []])->all();
        $maintenance = DB::table('maintenance_windows')->whereIn('status', ['planned', 'in_progress'])->orderBy('starts_at')->limit(10)->get(['id', 'title', 'description', 'status', 'starts_at', 'ends_at'])->all();
        $live = ['database' => 'ok', 'queue' => 'ok', 'time' => now()->toIso8601String()];
        if (PlatformSettings::value('status_page', 'auto_checks', true)) {
            try { DB::connection()->getPdo(); } catch (\Throwable) { $live['database'] = 'down'; }
            $live['failed_jobs'] = DB::table('failed_jobs')->count(); $live['queue'] = $live['failed_jobs'] > 50 ? 'degraded' : 'ok';
            $live['offline_routers'] = (int)DB::table('isp_routers')->where('health', 'offline')->count();
        }
        $unresolved = count(array_filter($incidents, static fn($i) => empty($i['resolved_at'])));
        $overall = $live['database'] === 'down' ? 'major' : ($unresolved > 0 ? 'degraded' : 'operational');
        return ['enabled' => (bool)PlatformSettings::value('status_page', 'enabled', true), 'title' => (string)PlatformSettings::value('status_page', 'title', 'Platform status'), 'note' => (string)PlatformSettings::value('status_page', 'note', ''),
            'overall' => $overall, 'services' => $services, 'incidents' => $incidents, 'maintenance' => $maintenance, 'live' => $admin ? $live : array_intersect_key($live, ['database' => 1, 'queue' => 1, 'time' => 1]), 'checked_at' => now()->toIso8601String()];
    }

    public function status(Request $request) { return response()->json($this->statusData(false)); }

    public function kb(Request $request)
    {
        $q = DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers']);
        if ($s = trim((string)$request->query('q', ''))) { $q->where(static fn($w) => $w->where('title', 'like', '%'.$s.'%')->orWhere('body', 'like', '%'.$s.'%')); }
        if ($c = $request->query('category')) { $q->where('category', $c); }
        return response()->json(['articles' => $q->orderBy('sort_order')->orderBy('title')->get(['slug', 'title', 'category', 'audience', 'updated_at'])->all(), 'categories' => DB::table('kb_articles')->where('published', true)->distinct()->pluck('category')->sort()->values()->all()]);
    }

    public function kbArticle(string $slug)
    {
        $a = DB::table('kb_articles')->where('slug', $slug)->where('published', true)->whereIn('audience', ['public', 'customers'])->first(); abort_unless($a, 404);
        return response()->json(['slug' => $a->slug, 'title' => $a->title, 'category' => $a->category, 'body' => $a->body, 'updated_at' => $a->updated_at]);
    }

    public function changelog()
    {
        return response()->json(['entries' => DB::table('changelog_entries')->where('published', true)->orderByDesc('published_at')->orderByDesc('id')->limit(50)->get(['version', 'title', 'body', 'published_at'])->all()]);
    }

    // ------------------------------------------------------------------------------ customer (portal token) extras
    public function live(Request $request)
    {
        $s = $this->session($request);
        $left = $s->paid_until ? max(0, strtotime((string)$s->paid_until) - time()) : 0;
        $package = DB::table('client_sessions')->where('id', $s->id)->value('billing_payment_id');
        $pkg = $package ? DB::table('billing_payments as p')->leftJoin('internet_packages as k', 'k.id', '=', 'p.internet_package_id')->where('p.id', $package)->select('k.name', 'k.speed_mbps', 'k.speed_up_mbps', 'k.data_cap_mb', 'k.validity_minutes', 'k.device_limit', 'p.reference', 'p.amount_minor', 'p.currency', 'p.provider', 'p.created_at as paid_at')->first() : null;
        return response()->json(['session' => ['id' => (int)$s->id, 'status' => $s->status, 'paid_until' => $s->paid_until, 'seconds_left' => $left, 'bytes_in' => (int)$s->bytes_in, 'bytes_out' => (int)$s->bytes_out, 'last_accounting_at' => $s->last_accounting_at, 'interim_interval' => $s->interim_interval, 'ip_address' => $s->ip_address, 'mac_address' => $s->mac_address],
            'package' => $pkg, 'data_cap_mb' => $pkg?->data_cap_mb, 'used_mb' => round(((int)$s->bytes_in + (int)$s->bytes_out) / 1048576, 1), 'credit_minor' => (int)($s->account_credit_minor ?? 0), 'referral_code' => $s->referral_code]);
    }

    /** Top-up: a new checkout for this customer's phone with the chosen bundle (returns the same shape as checkout). */
    public function topup(Request $request)
    {
        $s = $this->session($request);
        $d = $request->validate(['package_id' => 'required|integer', 'method' => 'required|string|max:40', 'channel' => 'nullable|in:mpesa,airtel,telkom', 'coupon_code' => 'nullable|string|max:40']);
        $slug = (string)DB::table('resellers')->where('id', $s->reseller_id)->value('slug'); abort_unless($slug !== '', 404);
        $public = $request->duplicate(); $public->headers->set('Idempotency-Key', (string)Str::uuid()); $public->merge(['phone' => (string)$s->client_phone, 'name' => $s->client_name, 'email' => $s->client_email, 'referral_code' => null]);
        return app(PublicCheckoutController::class)->checkout($public, $slug, app(\App\Services\Billing\TenantLimitService::class), app(\App\Services\Payments\MpesaDarajaService::class));
    }

    public function receiptPdf(Request $request, string $reference)
    {
        $s = $this->session($request);
        $p = DB::table('billing_payments as p')->leftJoin('internet_packages as k', 'k.id', '=', 'p.internet_package_id')->join('resellers as r', 'r.id', '=', 'p.reseller_id')->where('p.reference', $reference)->where('p.reseller_id', $s->reseller_id)->where('p.isp_client_id', $s->isp_client_id)->select('p.reference', 'p.amount_minor', 'p.currency', 'p.status', 'p.provider', 'p.created_at', 'k.name as package', 'k.validity_minutes', 'r.name as reseller')->first(); abort_unless($p, 404);
        $pdf = new MiniPdf(297.64, 595.28); // A7-ish receipt
        $y = 30;
        $pdf->text(20, $y, (string)$p->reseller, 13, 'F1', [0.03, 0.33, 0.91]); $y += 8;
        $pdf->text(20, $y, 'Payment receipt', 9, 'F1', [0.4, 0.45, 0.55]); $y += 18;
        foreach ([['Receipt', $p->reference], ['Date', (string)$p->created_at], ['Package', (string)($p->package ?? 'Bundle')], ['Validity', ($p->validity_minutes ? $p->validity_minutes.' minutes' : '—')], ['Method', strtoupper((string)$p->provider)], ['Status', strtoupper((string)$p->status)]] as [$k, $v]) { $pdf->text(20, $y, $k, 8, 'F1', [0.4, 0.45, 0.55]); $pdf->text(95, $y, (string)$v, 9, 'F1'); $y += 13; }
        $y += 4; $pdf->line(20, $y, 277, $y, 0.5, [0.85, 0.88, 0.94]); $y += 14;
        $pdf->text(20, $y, 'Amount', 9, 'F1'); $pdf->text(95, $y, $p->currency.' '.number_format(((int)$p->amount_minor) / 100, 2), 11, 'F1', [0.03, 0.33, 0.91]); $y += 24;
        $pdf->text(20, $y, 'Thank you. Powered by RemitOva Kenya.', 7, 'F1', [0.5, 0.55, 0.65]);
        return response($pdf->render(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="receipt-'.preg_replace('/[^A-Za-z0-9]/', '', (string)$p->reference).'.pdf"']);
    }

    public function notifications(Request $request)
    {
        $s = $this->session($request);
        $rows = DB::table('notifications')->where('audience', 'customer')->where(static fn($q) => $q->whereNull('reseller_id')->orWhere('reseller_id', $s->reseller_id))->orderByDesc('id')->limit(50)->get(['id', 'title', 'body', 'link', 'level', 'read_at', 'created_at']);
        return response()->json(['rows' => $rows->all(), 'unread' => $rows->whereNull('read_at')->count(), 'announcements' => FeatureService::activeAnnouncements('customers')]);
    }

    public function referral(Request $request)
    {
        $s = $this->session($request);
        $code = (string)($s->referral_code ?? '');
        if ($code === '') { $code = strtoupper(Str::random(6)); DB::table('isp_clients')->where('id', $s->isp_client_id)->update(['referral_code' => $code]); }
        $slug = (string)DB::table('resellers')->where('id', $s->reseller_id)->value('slug');
        $rewards = DB::table('referral_rewards')->where('referee_client_id', $s->isp_client_id)->count();
        return response()->json(['code' => $code, 'link' => '/connect/'.($slug ?? '').'?ref='.$code, 'credit_minor' => (int)($s->account_credit_minor ?? 0), 'referrals' => $rewards]);
    }

    public function updateMarketing(Request $request)
    {
        $s = $this->session($request);
        $d = $request->validate(['marketing_opt_in' => 'required|boolean', 'preferred_language' => 'nullable|string|max:10']);
        DB::table('isp_clients')->where('id', $s->isp_client_id)->update(array_filter(['marketing_opt_in' => (bool)$d['marketing_opt_in'], 'preferred_language' => $d['preferred_language'] ?? null], static fn($v) => $v !== null) + ['updated_at' => now()]);
        AuditHashChain::record(['reseller_id' => (int)$s->reseller_id, 'event' => 'client.marketing_preference', 'subject_type' => 'isp_client', 'subject_id' => (string)$s->isp_client_id, 'metadata' => json_encode($d)]);
        return response()->json(['ok' => true]);
    }

    public function markRead(Request $request, int $id)
    {
        $this->session($request);
        DB::table('notifications')->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['read' => $id]);
    }
}
