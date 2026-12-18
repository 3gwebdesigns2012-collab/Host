<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImpersonationLog;
use App\Models\ProfessionalKycRequirement;
use App\Models\ProfessionalPortalType;
use App\Models\ProfessionalProfile;
use App\Models\SeoSetting;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TrustBadgeTier;
use App\Models\User;
use App\Models\VerifiedDocument;
use App\Services\AdminSettingsAuditService;
use App\Services\VisitorStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Remitova administration for global search, technology partner profiles,
 * SEO metadata, tenant controls, and audited settings.
 */
class GrowthSettingsAdminController extends Controller
{
    public function __construct(
        protected AdminSettingsAuditService $audit,
        protected VisitorStatsService $visitorStats,
    ) {}

    // -------------------------------------------------------------------------
    // PART 24 & 26: Gated Contacts & Live Visitor Stats
    // -------------------------------------------------------------------------
    // -------------------------------------------------------------------------
    // PART 27: Admin Global Ctrl+K / Cmd+K Instant Cross-Entity & Deep Settings Search
    // -------------------------------------------------------------------------
    public function globalSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (strlen($q) < 2) {
            return response()->json(['query' => $q, 'count' => 0, 'results' => []]);
        }

        $user = $request->user();
        $isSupport = (bool) ($user && method_exists($user, 'isSupportStaff') && $user->isSupportStaff());
        $isGlobalSuper = (bool) ($user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin());
        $activeTenantId = app(\App\Services\TenantManager::class)->current()?->id;

        $like = "%{$q}%";
        $settingResults = [];
        $recordResults = [];

        // 1. Deep static catalog of every Admin module, settings console, inline group tab, tenant tab & section
        foreach (\App\Support\AdminSearchCatalog::search($q, $user, $activeTenantId, 16) as $hit) {
            $settingResults[] = $hit;
        }

        // 2. Live DB settings rows, feature flags, custom code snippets, payment gateways & AI providers (full admins only)
        if (! $isSupport) {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                    $dbSettings = Setting::query()
                        ->where(static function ($sub) use ($like) {
                            $sub->where('key', 'like', $like)
                                ->orWhere('label', 'like', $like)
                                ->orWhere('description', 'like', $like)
                                ->orWhere('group', 'like', $like);
                        })
                        ->limit(8)
                        ->get(['group', 'key', 'label', 'description']);

                    foreach ($dbSettings as $st) {
                        $grpKey = (string) ($st->group ?: 'general');
                        $grpLbl = \App\Support\AdminSearchCatalog::inlineGroupLabel($grpKey);
                        $dispTitle = trim((string) ($st->label ?: $st->key));
                        $crumb = "7. Branding, Menus & Settings › All DB Settings › {$grpLbl} tab";
                        $settingResults[] = [
                            'group' => 'DB Settings',
                            'kind' => 'setting',
                            'badge' => 'DB Key',
                            'sidebar_group' => '7. Branding, Menus & Settings',
                            'breadcrumb' => $crumb,
                            'icon' => '🔧',
                            'title' => $dispTitle,
                            'subtitle' => $crumb.' · key: '.$st->key,
                            'url' => route('admin.settings.index', ['group' => $grpKey, 'hl' => $dispTitle], false),
                            'score' => 52,
                        ];
                    }
                }
            } catch (\Throwable) {
            }

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('feature_flags')) {
                    $flags = \App\Models\FeatureFlag::query()
                        ->where(static function ($sub) use ($like) {
                            $sub->where('key', 'like', $like)
                                ->orWhere('name', 'like', $like)
                                ->orWhere('description', 'like', $like);
                        })
                        ->limit(5)
                        ->get(['key', 'name', 'pillar', 'is_enabled']);

                    foreach ($flags as $fl) {
                        $pillarLabel = $fl->pillar ? "Pillar {$fl->pillar}" : 'All Flags';
                        $crumb = "9. Ultimate Suite (Part 7) › Feature Flags & Kill Switch › {$pillarLabel}";
                        $settingResults[] = [
                            'group' => 'Feature Flags',
                            'kind' => 'setting',
                            'badge' => $fl->is_enabled ? 'Flag: ON' : 'Flag: OFF',
                            'sidebar_group' => '9. Ultimate Suite (Part 7)',
                            'breadcrumb' => $crumb,
                            'icon' => '🚩',
                            'title' => $fl->name ?: $fl->key,
                            'subtitle' => $crumb.' · '.$fl->key,
                            'url' => route('admin.part7.flags', array_filter(['pillar' => $fl->pillar ?: null, 'hl' => $fl->name ?: $fl->key]), false),
                            'score' => 48,
                        ];
                    }
                }
            } catch (\Throwable) {
            }

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('custom_code_snippets')) {
                    $snips = \App\Models\CustomCodeSnippet::query()
                        ->where(static function ($sub) use ($like) {
                            $sub->where('name', 'like', $like)
                                ->orWhere('slug', 'like', $like)
                                ->orWhere('placement', 'like', $like)
                                ->orWhere('provider_template', 'like', $like);
                        })
                        ->limit(5)
                        ->get(['name', 'placement', 'page_scope', 'is_active']);

                    foreach ($snips as $sn) {
                        $crumb = '7. Branding, Menus & Settings › Custom Code (Head & Footer) › Page-Scoped Snippets';
                        $settingResults[] = [
                            'group' => 'Custom Code',
                            'kind' => 'setting',
                            'badge' => strtoupper((string) $sn->placement),
                            'sidebar_group' => '7. Branding, Menus & Settings',
                            'breadcrumb' => $crumb,
                            'icon' => '🧩',
                            'title' => $sn->name,
                            'subtitle' => $crumb.' · scope: '.$sn->page_scope.' · '.($sn->is_active ? 'Active' : 'Paused'),
                            'url' => route('admin.settings.custom-code', ['hl' => $sn->name], false).'#snippets',
                            'score' => 54,
                        ];
                    }
                }
            } catch (\Throwable) {
            }

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('payment_gateways')) {
                    $gws = \App\Models\PaymentGateway::query()
                        ->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('provider', 'like', $like)
                        ->limit(4)
                        ->get(['name', 'slug', 'environment', 'is_active']);

                    foreach ($gws as $gw) {
                        $crumb = '4. BI, Finance & CRM › Payments & SnapCashPay › '.$gw->name;
                        $settingResults[] = [
                            'group' => 'Settings & Tabs',
                            'kind' => 'setting',
                            'badge' => $gw->is_active ? 'Gateway ON' : 'Gateway OFF',
                            'sidebar_group' => '4. BI, Finance & CRM',
                            'breadcrumb' => $crumb,
                            'icon' => '💳',
                            'title' => $gw->name.' Gateway Settings',
                            'subtitle' => $crumb.' · '.strtoupper((string) $gw->environment),
                            'url' => route('admin.settings.payments', [], false).'#gw-'.$gw->slug,
                            'score' => 60,
                        ];
                    }
                }
            } catch (\Throwable) {
            }

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('ai_providers')) {
                    $ais = \App\Models\AiProvider::query()
                        ->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('default_model', 'like', $like)
                        ->limit(4)
                        ->get(['name', 'default_model', 'is_active']);

                    foreach ($ais as $ai) {
                        $crumb = '8. AI, API, Taxonomies & Cron › AI Providers (26+ / 143)';
                        $settingResults[] = [
                            'group' => 'Settings & Tabs',
                            'kind' => 'setting',
                            'badge' => $ai->is_active ? 'AI ON' : 'AI OFF',
                            'sidebar_group' => '8. AI, API, Taxonomies & Cron',
                            'breadcrumb' => $crumb,
                            'icon' => '🧠',
                            'title' => $ai->name.' AI Provider',
                            'subtitle' => $crumb.($ai->default_model ? ' · '.$ai->default_model : ''),
                            'url' => route('admin.settings.ai.hub', ['hl' => $ai->name], false),
                            'score' => 50,
                        ];
                    }
                }
            } catch (\Throwable) {
            }
        }

        // 3. Country Tenants quick switch (Global Super Admins only)
        if ($isGlobalSuper) {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('tenants')) {
                    $matchedTenants = \App\Models\Tenant::query()
                        ->with('country:code,flag_emoji')
                        ->where(static function ($sub) use ($like) {
                            $sub->where('name', 'like', $like)
                                ->orWhere('country_name', 'like', $like)
                                ->orWhere('country_code', 'like', $like)
                                ->orWhere('primary_domain', 'like', $like)
                                ->orWhere('slug', 'like', $like);
                        })
                        ->limit(5)
                        ->get(['id', 'name', 'slug', 'country_code', 'country_name', 'primary_domain', 'status']);

                    foreach ($matchedTenants as $mt) {
                        $flag = \App\Services\TenantManager::flagEmojiFor($mt->country_code, $mt->country?->flag_emoji);
                        $settingResults[] = [
                            'group' => 'Country Tenants',
                            'kind' => 'setting',
                            'badge' => 'Switch Dashboard',
                            'sidebar_group' => '0. Multi-Country Tenants',
                            'breadcrumb' => '0. Multi-Country Tenants › Switch Country › '.$mt->country_name,
                            'icon' => $flag,
                            'title' => $mt->name.' ('.$mt->country_name.' Dashboard)',
                            'subtitle' => 'Click to switch directly to '.$mt->primary_domain.' Admin Dashboard',
                            'url' => '/admin/tenants/switch?tenant='.urlencode($mt->slug),
                            'score' => 70,
                        ];
                    }
                }
            } catch (\Throwable) {
            }
        }

        // 4. Search active Remitova users and service orders, not retired marketplace inventory.
        foreach (User::query()->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)->limit(5)->get() as $u) {
            $roleLabel = $u->isOrganization() ? 'organization' : str_replace('_', ' ', (string) $u->role);
            $recordResults[] = [
                'group' => 'Users & Organizations',
                'kind' => 'record',
                'badge' => strtoupper($roleLabel),
                'icon' => $u->isOrganization() ? '🏢' : '👤',
                'title' => $u->name.' ('.ucwords($roleLabel).')',
                'subtitle' => $u->email.($u->phone ? ' · '.$u->phone : ''),
                'url' => route('admin.users.index', ['q' => $u->email], false),
                'can_impersonate' => ! $u->isAdmin() && (int) $u->id !== (int) auth()->id(),
                'user_id' => $u->id,
            ];
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('remitova_orders')) {
            $orders = DB::table('remitova_orders as o')
                ->leftJoin('users', 'users.id', '=', 'o.user_id')
                ->leftJoin('services', 'services.id', '=', 'o.service_id')
                ->where(static function ($query) use ($like): void {
                    $query->where('o.number', 'like', $like)
                        ->orWhere('users.email', 'like', $like)
                        ->orWhere('services.name', 'like', $like);
                })
                ->limit(5)
                ->get(['o.number', 'o.status', 'o.total', 'o.currency', 'users.email', 'services.name as service_name']);

            foreach ($orders as $order) {
                $recordResults[] = [
                    'group' => 'Service Orders',
                    'kind' => 'record',
                    'badge' => strtoupper((string) $order->status),
                    'icon' => '🧩',
                    'title' => $order->number.' · '.($order->service_name ?: 'Digital service'),
                    'subtitle' => strtoupper((string) $order->status).' · '.strtoupper((string) $order->currency).' '.number_format((float) $order->total, 2).($order->email ? ' · '.$order->email : ''),
                    'url' => route('admin.remitova.operations', [], false),
                ];
            }
        }

        if (! $isSupport) {
            foreach (Transaction::query()->where('reference', 'like', $like)->orWhere('payer_name', 'like', $like)->orWhere('payer_email', 'like', $like)->limit(5)->get() as $tx) {
                $recordResults[] = [
                    'group' => 'Transactions',
                    'kind' => 'record',
                    'badge' => strtoupper((string) $tx->status),
                    'icon' => '💳',
                    'title' => $tx->reference.' · '.strtoupper($tx->gateway),
                    'subtitle' => strtoupper($tx->status).' · '.$tx->currency.' '.number_format((float) $tx->amount),
                    'url' => route('admin.settings.payments', ['q' => $tx->reference], false),
                ];
            }

            foreach (VerifiedDocument::query()->where('verification_code', 'like', $like)->orWhere('reference_number', 'like', $like)->orWhere('holder_name', 'like', $like)->limit(4)->get() as $d) {
                $recordResults[] = [
                    'group' => 'Verified Docs',
                    'kind' => 'record',
                    'badge' => strtoupper((string) $d->status),
                    'icon' => '🔐',
                    'title' => $d->verification_code,
                    'subtitle' => $d->title.' · '.strtoupper($d->status),
                    'url' => route('admin.documents.registry', ['q' => $d->verification_code], false),
                ];
            }





            foreach (ProfessionalProfile::query()->where('full_name', 'like', $like)->orWhere('headline', 'like', $like)->limit(4)->get() as $pp) {
                $recordResults[] = [
                    'group' => 'Professionals',
                    'kind' => 'record',
                    'badge' => 'Pro',
                    'icon' => '🧰',
                    'title' => $pp->full_name,
                    'subtitle' => ($pp->headline ?: 'Pro').' · '.$pp->points.' pts',
                    'url' => route('professionals.show', $pp->slug, false),
                ];
            }

        }

        // Deduplicate settings hits by title+url, sort by relevance score
        $seen = [];
        $uniqueSettings = [];
        usort($settingResults, static fn ($a, $b) => (($b['score'] ?? 0) <=> ($a['score'] ?? 0)));
        foreach ($settingResults as $sr) {
            $dedupKey = strtolower(($sr['url'] ?? '').'|'.($sr['title'] ?? ''));
            if (isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;
            unset($sr['score']);
            $uniqueSettings[] = $sr;
            if (count($uniqueSettings) >= 22) {
                break;
            }
        }

        // If data records matched and NO settings matched (e.g. searching dealer/person/email/plate),
        // records naturally appear first. When settings matched strongly, list settings & tabs right up front
        // so admins immediately see exact group › page › tab trails alongside matching records.
        $results = array_merge($uniqueSettings, $recordResults);

        return response()->json([
            'query' => $q,
            'count' => count($results),
            'settings_count' => count($uniqueSettings),
            'records_count' => count($recordResults),
            'results' => $results,
        ]);
    }

    // -------------------------------------------------------------------------
    // IT specialist profiles, verification requirements and trust settings (/admin/settings/professionals)
    // -------------------------------------------------------------------------
    public function professionals(): View
    {
        $types = ProfessionalPortalType::query()->withCount('profiles')->orderBy('sort_order')->get();
        $kycRules = ProfessionalKycRequirement::query()->orderBy('sort_order')->get();
        $tiers = TrustBadgeTier::query()->orderBy('min_points')->get();
        $profiles = ProfessionalProfile::query()->with('portalType')->latest('id')->paginate(15);

        return view('admin.settings.professionals', compact('types', 'kycRules', 'tiers', 'profiles'));
    }

    public function updatePortalType(Request $request, ProfessionalPortalType $type): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'commission_percent' => 'required|numeric|min:0|max:50',
        ]);
        $type->update([
            'name' => $data['name'],
            'commission_percent' => $data['commission_percent'],
            'requires_kyc' => $request->boolean('requires_kyc'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Portal type \"{$type->name}\" updated.");
    }

    public function updateBadgeTier(Request $request, TrustBadgeTier $tier): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'min_points' => 'required|integer|min:0|max:1000000',
            'commission_discount_percent' => 'required|numeric|min:0|max:25',
            'perks' => 'nullable|string|max:300',
        ]);
        $tier->update($data);

        return back()->with('success', "Badge tier \"{$tier->name}\" saved.");
    }

    public function reviewProfessional(Request $request, ProfessionalProfile $profile): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:verify,reject,award_points',
            'points_delta' => 'nullable|integer|min:-5000|max:50000',
            'reason' => 'nullable|string|max:200',
        ]);

        if ($data['action'] === 'verify') {
            $wasVerified = $profile->kyc_status === 'verified';
            $profile->update(['kyc_status' => 'verified', 'is_published' => true]);
            if (! $wasVerified) {
                $bonus = (int) Setting::getValue('professionals.points_kyc_approved', 100);
                $profile->awardPoints($bonus, 'KYC documents approved by Admin', auth()->id());
            }
            $this->audit->logCustom('professionals', "profile.{$profile->slug}", 'verified', 'pending', 'verified');

            return back()->with('success', "{$profile->full_name} verified & trust points awarded!");
        }

        if ($data['action'] === 'reject') {
            $profile->update(['kyc_status' => 'rejected', 'admin_notes' => ($data['reason'] ?? '') ?: null]);

            return back()->with('success', "{$profile->full_name} marked rejected.");
        }

        $delta = (int) ($data['points_delta'] ?? 0);
        if ($delta !== 0) {
            $profile->awardPoints($delta, ($data['reason'] ?? '') ?: 'Admin point adjustment', auth()->id());
        }

        return back()->with('success', "Adjusted {$profile->full_name} trust points by {$delta} (total: {$profile->fresh()->points}).");
    }

    // -------------------------------------------------------------------------
    // PART 29: SEO, OpenGraph, Schema & robots.txt Editor (/admin/settings/seo)
    // -------------------------------------------------------------------------
    public function seo(): View
    {
        $pages = SeoSetting::query()->orderBy('id')->get();
        $brandTrade = \App\Support\SeoMetaResolver::safeBrandName();
        $resolvedHome = \App\Support\SeoMetaResolver::resolveHomeMeta($pages->firstWhere('key', 'home'));
        $defaultHandle = '@'.(preg_replace('/[^a-z0-9]/i', '', explode('.', \App\Support\SiteUrl::host())[0] ?? '') ?: 'remitova');
        $global = [
            'default_title' => $resolvedHome['title'],
            'default_description' => $resolvedHome['description'],
            'site_title_suffix' => (string) Setting::getValue('seo.site_title_suffix', ' | '.$brandTrade),
            'default_og_image' => (string) Setting::getValue('seo.default_og_image', '/images/remitova-og.jpg'),
            'twitter_handle' => (string) Setting::getValue('seo.twitter_handle', $defaultHandle),
            'google_verification' => (string) Setting::getValue('seo.google_verification', ''),
            'bing_verification' => (string) Setting::getValue('seo.bing_verification', ''),
            'schema_enabled' => (bool) Setting::getValue('seo.schema_enabled', true),
            'block_ai_scrapers' => (bool) Setting::getValue('seo.block_ai_scrapers', true),
            'crawl_delay' => (int) Setting::getValue('seo.crawl_delay', 2),
            'robots_txt' => (string) Setting::getValue('seo.robots_txt', ''),
        ];

        return view('admin.settings.seo', compact('pages', 'global'));
    }

    public function saveSeoGlobal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_title' => 'nullable|string|max:190',
            'default_description' => 'nullable|string|max:320',
            'site_title_suffix' => 'nullable|string|max:80',
            'twitter_handle' => 'nullable|string|max:60',
            'google_verification' => 'nullable|string|max:120',
            'bing_verification' => 'nullable|string|max:120',
            'crawl_delay' => 'required|integer|min:0|max:60',
            'robots_txt' => 'nullable|string|max:10000',
            'og_image_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $prevDefaultTitle = trim((string) Setting::getValue('seo.default_title', ''));
        $prevDefaultDesc = trim((string) Setting::getValue('seo.default_description', ''));

        if ($request->hasFile('og_image_file')) {
            $dir = public_path('uploads/seo');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $file = $request->file('og_image_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $safe = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';
            $fname = 'og-default-'.date('YmdHis').'.'.$safe;
            $file->move($dir, $fname);
            $this->audit->setSetting('seo.default_og_image', '/uploads/seo/'.$fname, 'seo', 'string');
        }

        $syncTitle = null;
        $syncDesc = null;
        if ($request->has('default_title')) {
            $newTitle = trim((string) ($data['default_title'] ?? ''));
            $this->audit->setSetting('seo.default_title', $newTitle, 'seo', 'string');
            if ($newTitle !== '' && ($newTitle !== $prevDefaultTitle || ! \App\Support\SeoMetaResolver::isFactoryDefaultTitle($newTitle))) {
                $syncTitle = $newTitle;
            }
        }
        if ($request->has('default_description')) {
            $newDesc = trim((string) ($data['default_description'] ?? ''));
            $this->audit->setSetting('seo.default_description', $newDesc, 'seo', 'text');
            if ($newDesc !== '' && ($newDesc !== $prevDefaultDesc || ! \App\Support\SeoMetaResolver::isFactoryDefaultDescription($newDesc))) {
                $syncDesc = $newDesc;
            }
        }

        $this->audit->setSetting('seo.site_title_suffix', (string) ($data['site_title_suffix'] ?? ''), 'seo', 'string');
        $this->audit->setSetting('seo.twitter_handle', (string) ($data['twitter_handle'] ?? ''), 'seo', 'string');
        $this->audit->setSetting('seo.google_verification', (string) ($data['google_verification'] ?? ''), 'seo', 'string');
        $this->audit->setSetting('seo.bing_verification', (string) ($data['bing_verification'] ?? ''), 'seo', 'string');
        $this->audit->setSetting('seo.crawl_delay', (string) $data['crawl_delay'], 'seo', 'integer');
        $this->audit->setSetting('seo.schema_enabled', $request->boolean('schema_enabled') ? '1' : '0', 'seo', 'boolean');
        $this->audit->setSetting('seo.block_ai_scrapers', $request->boolean('block_ai_scrapers') ? '1' : '0', 'seo', 'boolean');
        $this->audit->setSetting('seo.robots_txt', (string) ($data['robots_txt'] ?? ''), 'seo', 'text');

        \App\Support\SeoMetaResolver::syncSavedMeta($syncTitle, $syncDesc, null, true, auth()->id());

        return back()->with('success', 'Global SEO, OpenGraph & robots.txt saved!');
    }

    public function saveSeoPage(Request $request, SeoSetting $seoPage): RedirectResponse
    {
        $data = $request->validate([
            'meta_title' => 'required|string|max:190',
            'meta_description' => 'required|string|max:320',
            'meta_keywords' => 'nullable|string|max:255',
            'og_title' => 'nullable|string|max:190',
            'og_description' => 'nullable|string|max:320',
            'og_image' => 'nullable|string|max:255',
            'robots' => 'nullable|string|max:60',
            'schema_type' => 'nullable|string|max:60',
            'og_image_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        $payload = [
            'meta_title' => $data['meta_title'],
            'meta_description' => $data['meta_description'],
            'meta_keywords' => ($data['meta_keywords'] ?? '') ?: null,
            'og_title' => ($data['og_title'] ?? '') ?: $data['meta_title'],
            'og_description' => ($data['og_description'] ?? '') ?: $data['meta_description'],
            'robots' => ($data['robots'] ?? '') ?: 'index, follow',
            'schema_type' => ($data['schema_type'] ?? '') ?: 'WebPage',
        ];

        if ($request->filled('og_image')) {
            $payload['og_image'] = trim((string) $data['og_image']);
        }

        if ($request->hasFile('og_image_file')) {
            $dir = public_path('uploads/seo');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $file = $request->file('og_image_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $safe = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';
            $fname = 'og-'.Str::slug($seoPage->key).'-'.date('YmdHis').'.'.$safe;
            $file->move($dir, $fname);
            $payload['og_image'] = '/uploads/seo/'.$fname;
        }

        $seoPage->update($payload);
        if ($seoPage->key === 'home') {
            \App\Support\SeoMetaResolver::syncSavedMeta(
                $payload['meta_title'],
                $payload['meta_description'],
                null,
                false,
                auth()->id(),
                $payload['og_title'],
                $payload['og_description']
            );
        } else {
            \App\Support\SeoMetaResolver::forgetCaches();
        }
        \App\Support\SeoMetaResolver::flushCache();
        $this->audit->logCustom('seo', "seo_page.{$seoPage->key}", 'updated', null, $seoPage->meta_title);

        return back()->with('success', "SEO metadata for \"{$seoPage->label}\" saved.");
    }
}
