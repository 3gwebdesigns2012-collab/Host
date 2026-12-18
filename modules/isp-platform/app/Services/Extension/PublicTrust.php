<?php
namespace App\Services\Extension;

use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Public trust surface (extended feature specification AM.168-AM.170, AP.230): the privacy centre, the trust centre,
 * security.txt and the shareable investor view. One place builds the documents so the HTML pages (routes/web.php)
 * and the JSON endpoints (/api/public/ext/*, /api/investor/{token}) can never disagree. Everything here is readable
 * without a session, so it only exposes what is meant to be public: published policies, valid evidence, region
 * names, subprocessors, aggregate counts and a token-scoped investor summary without any client personal data.
 */
final class PublicTrust
{
    /** @return array<string, mixed> the whole trust document (platform, legal links, retention, compliance, regions, subprocessors) */
    public static function document(): array
    {
        $retention = DB::table('data_retention_policies')->whereNull('deleted_at')->where('enabled', true)->orderBy('data_type')->get(['data_type', 'retention_days', 'legal_basis', 'anonymize'])->all();
        $evidence = DB::table('compliance_evidence')->whereNull('deleted_at')->where('status', 'valid')->orderBy('framework')->limit(60)->get(['framework', 'control', 'evidence_type', 'expires_at'])->all();
        $regions = DB::table('region_deployments')->whereNull('deleted_at')->orderBy('region')->get(['region', 'provider', 'status'])->all();
        return [
            'platform' => ['name' => (string) config('app.name'), 'legal_name' => (string) PlatformSettings::value('platform', 'legal_name', 'RemitOva Kenya'), 'support_email' => (string) PlatformSettings::value('platform', 'support_email', 'hello@netbill.co.ke'), 'support_phone' => (string) PlatformSettings::value('platform', 'support_phone', ''), 'country' => 'KE', 'currency' => 'KES',
                'status_url' => url('/status'), 'security_txt' => url('/.well-known/security.txt'), 'privacy_center' => url('/privacy-center'), 'trust_center' => url('/trust-center'), 'dsr_form' => url('/privacy/request')],
            'legal' => ['terms' => url('/terms'), 'privacy' => url('/privacy'), 'acceptable_use' => url('/terms#acceptable-use'), 'dpa' => url('/terms#data-processing'), 'sla' => url('/terms#sla'), 'refunds' => url('/terms#refunds'), 'cookies' => url('/privacy#cookies')],
            'retention' => $retention, 'compliance' => $evidence, 'regions' => $regions,
            'subprocessors' => DB::table('regional_partner_directory')->whereNull('deleted_at')->where('partner_type', 'subprocessor')->orderBy('name')->limit(40)->get(['name', 'country', 'services'])->all(),
            'incidents_90d' => (int) DB::table('status_incidents')->where('started_at', '>=', now()->subDays(90))->count(),
            'updated_at' => now()->toIso8601String(),
        ];
    }

    /** Published terms/privacy text by kind (tos_versions: terms, privacy, acceptable_use, dpa, sla, refunds). */
    public static function legal(string $kind): ?object
    {
        $row = DB::table('tos_versions')->whereNull('deleted_at')->where('title', 'like', $kind.'%')->where('active', true)->orderByDesc('published_at')->orderByDesc('id')->first();
        if (! $row && in_array($kind, ['terms', 'privacy'], true)) {
            $row = DB::table('tos_versions')->whereNull('deleted_at')->where('active', true)->where(static fn ($q) => $q->where('title', 'like', 'Terms%')->orWhere('title', 'like', 'Privacy%'))->orderByDesc('published_at')->first();
        }
        return $row ?: null;
    }

    /** security.txt (RFC 9116): where to report a vulnerability. Expires one year out; the policy link is the trust centre. */
    public static function securityTxt(): string
    {
        $doc = self::document();
        $email = (string) PlatformSettings::value('security', 'disclosure_email', $doc['platform']['support_email']);
        $lines = ['Contact: mailto:'.$email, 'Expires: '.now()->addYear()->setTime(0, 0)->format('D, d M Y H:i:s \G\M\T'), 'Preferred-Languages: en, sw', 'Canonical: '.url('/.well-known/security.txt'), 'Policy: '.url('/trust-center#security')];
        if ($pgp = (string) PlatformSettings::value('security', 'disclosure_pgp_key', '')) { $lines[] = 'Encryption: '.(preg_match('#^https?://#i', $pgp) ? $pgp : url('/.well-known/pgp-key.txt')); }
        if ($hiring = (string) PlatformSettings::value('security', 'hiring_url', '')) { $lines[] = 'Hiring: '.$hiring; }
        return implode("\n", $lines)."\n";
    }

    /**
     * Shareable investor / partner view (AP.230): read-only takings and growth for one reseller, no client personal data.
     * The link is a random token (investor_links); it can be revoked or expire.
     *
     * @return array<string, mixed>
     */
    public static function investor(string $token): array
    {
        $link = DB::table('investor_links')->where('token', $token)->whereNull('deleted_at')->first();
        abort_unless($link && ! $link->revoked && (! $link->expires_at || strtotime((string) $link->expires_at) > time()), 404);
        $rid = (int) $link->reseller_id;
        DB::table('investor_links')->where('id', $link->id)->update(['last_viewed_at' => now()]);
        $since = now()->subDays(30); $prev = now()->subDays(60);
        $sum = static fn ($from, $to) => (int) DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->where('created_at', '>=', $from)->when($to, static fn ($q) => $q->where('created_at', '<', $to))->sum('amount_minor');
        $count = static fn ($from, $to) => (int) DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->where('created_at', '>=', $from)->when($to, static fn ($q) => $q->where('created_at', '<', $to))->count();
        $this30 = $sum($since, null); $last30 = $sum($prev, $since);
        $business = (string) (DB::table('resellers')->where('id', $rid)->value('business_name') ?: DB::table('resellers')->where('id', $rid)->value('name'));
        return ['link' => ['name' => $link->name, 'sections' => array_values(array_filter(array_map('trim', explode(',', (string) $link->sections)))), 'expires_at' => $link->expires_at], 'business' => $business,
            'period' => ['from' => $since->toDateString(), 'to' => now()->toDateString()],
            'takings_30d_minor' => $this30, 'takings_prev_30d_minor' => $last30, 'growth_bps' => $last30 > 0 ? intdiv(($this30 - $last30) * 10000, $last30) : ($this30 > 0 ? 10000 : 0),
            'payments_30d' => $count($since, null), 'payments_prev_30d' => $count($prev, $since), 'average_ticket_minor' => ($n = $count($since, null)) ? intdiv($this30, $n) : 0,
            'active_clients' => (int) DB::table('isp_clients')->where('reseller_id', $rid)->where('status', 'active')->count(), 'buyers_30d' => (int) DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->where('created_at', '>=', $since)->distinct()->count('isp_client_id'),
            'routers' => ['total' => (int) DB::table('isp_routers')->where('reseller_id', $rid)->where('enabled', true)->count(), 'online' => (int) DB::table('isp_routers')->where('reseller_id', $rid)->where('enabled', true)->where('health', '<>', 'offline')->count()],
            'by_day' => DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->where('created_at', '>=', $since)->selectRaw('DATE(created_at) as day, SUM(amount_minor) as minor, COUNT(*) as payments')->groupByRaw('DATE(created_at)')->orderBy('day')->get()->all(),
            'currency' => 'KES', 'generated_at' => now()->toIso8601String()];
    }

    /** Admin PWA manifest (AM.150 "mobile apps" for the console): lets the administrator add the console to a home screen. */
    public static function adminManifest(): array
    {
        return ['name' => 'RemitOva platform console', 'short_name' => 'Console', 'description' => 'Platform administration for RemitOva: resellers, payments, routers, insights and reports.',
            'start_url' => '/admin', 'scope' => '/admin', 'display' => 'standalone', 'orientation' => 'any', 'background_color' => '#f4f7ff', 'theme_color' => '#071b57', 'lang' => 'en',
            'icons' => [['src' => '/assets/remitova-logo.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable']]];
    }

    /** New random share token for investor links (16+ url-safe characters). */
    public static function newToken(): string
    {
        return Str::lower(Str::random(24));
    }
}
