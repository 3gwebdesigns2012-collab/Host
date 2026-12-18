<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Advertisement;
use App\Models\CustomCodeSnippet;
use App\Models\Tenant;
use App\Models\TenantSeoConfig;
use App\Models\TenantSetting;
use App\Services\AdminSettingsAuditService;
use App\Services\TenantManager;
use App\Services\VisitorStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Part 22 (Pillars BB–BC): Banner/AdSense Advertising Slots, Impression/Click Tracking,
 * Custom Code Snippets (GA4/GTM/Meta/TikTok/X/Hotjar/Clarity/Crisp/Tawk) with Revision History,
 * plus Part 26 Public Live Visitor Stats JSON endpoint.
 */
class AdvertisingAdminController extends Controller
{
    public const SLOTS = [
        'home_hero_below' => 'Homepage — Below Hero Bar',
        'home_mid' => 'Homepage — Mid Showcase Banner',
        'services_top' => 'Services — Top Banner',
        'services_inline' => 'Services — Inline Feature Slot',
        'service_sidebar' => 'Service Detail — Related Service Card',
        'blog_sidebar' => 'Blog — Sidebar Widget',
        'footer_above' => 'Site-Wide — Above Footer Strip',
    ];

    public function __construct(
        protected AdminSettingsAuditService $audit,
        protected VisitorStatsService $visitorStats,
    ) {}

    public function index(): View
    {
        $ads = Advertisement::query()->orderBy('slot')->orderByDesc('priority')->get();
        $snippets = CustomCodeSnippet::query()->orderBy('placement')->orderBy('sort_order')->get();
        $slots = self::SLOTS;

        return view('admin.settings.advertising', compact('ads', 'snippets', 'slots'));
    }

    /**
     * Dedicated Header (<head>), Body Start & Footer (</body>) Custom Code console.
     * Unified interface managing direct per-tenant code boxes (`tenant_seo_configs`)
     * alongside reusable page-scoped snippets (`custom_code_snippets`).
     */
    public function customCode(Request $request): View
    {
        $tm = app(TenantManager::class);
        $user = $request->user();
        $isGlobal = $user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin();

        $tenants = Schema::hasTable('tenants')
            ? Tenant::query()->with('country:code,flag_emoji')->orderByDesc('is_primary')->orderBy('name')->get()
            : collect();

        $requestedTid = (int) $request->query('tenant_id', 0);
        if (! $isGlobal && $user && ! empty($user->tenant_id)) {
            $tid = (int) $user->tenant_id;
            $tenants = $tenants->where('id', $tid)->values();
        } elseif ($requestedTid > 0 && $tenants->contains('id', $requestedTid)) {
            $tid = $requestedTid;
        } else {
            $tid = (int) ($tm->current()?->id ?: ($tenants->first()?->id ?: 1));
        }

        $activeTenant = $tenants->firstWhere('id', $tid) ?? $tenants->first();
        $tid = $activeTenant ? (int) $activeTenant->id : 1;

        $seoCfg = TenantSeoConfig::forTenant($tid);

        $ccFlags = Schema::hasTable('tenant_settings')
            ? TenantSetting::query()
                ->where('tenant_id', $tid)
                ->where('group', 'custom_code')
                ->whereIn('key', ['enabled', 'inject_in_portals'])
                ->pluck('value', 'key')
            : collect();

        $customCodeEnabled = $ccFlags->has('enabled')
            ? filter_var($ccFlags->get('enabled'), FILTER_VALIDATE_BOOLEAN)
            : true;
        $injectInPortals = $ccFlags->has('inject_in_portals')
            ? filter_var($ccFlags->get('inject_in_portals'), FILTER_VALIDATE_BOOLEAN)
            : false;

        $snippets = Schema::hasTable('custom_code_snippets')
            ? CustomCodeSnippet::withoutGlobalScopes()
                ->when(Schema::hasColumn('custom_code_snippets', 'tenant_id'), static fn ($q) => $q->where(static function ($inner) use ($tid) {
                    $inner->where('tenant_id', $tid);
                    if ($tid === 1) {
                        $inner->orWhereNull('tenant_id');
                    }
                }))
                ->orderBy('placement')
                ->orderBy('sort_order')
                ->get()
            : collect();

        return view('admin.settings.custom-code', compact(
            'tenants',
            'activeTenant',
            'tid',
            'seoCfg',
            'snippets',
            'customCodeEnabled',
            'injectInPortals'
        ));
    }

    /**
     * Save direct Header (<head>), Body Start, and Footer (before </body>) code blocks for a tenant.
     */
    public function saveGlobalCustomCode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'required|integer|min:1',
            'custom_head_code' => 'nullable|string|max:65535',
            'custom_body_start_code' => 'nullable|string|max:65535',
            'custom_body_end_code' => 'nullable|string|max:65535',
        ]);

        $user = $request->user();
        $isGlobal = $user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin();
        $tid = (! $isGlobal && $user && ! empty($user->tenant_id))
            ? (int) $user->tenant_id
            : (int) $data['tenant_id'];

        $cfg = TenantSeoConfig::forTenant($tid);
        $oldLengths = [
            'head' => strlen((string) $cfg->custom_head_code),
            'body_start' => strlen((string) $cfg->custom_body_start_code),
            'footer' => strlen((string) $cfg->custom_body_end_code),
        ];

        $cfg->fill([
            'custom_head_code' => (string) ($data['custom_head_code'] ?? ''),
            'custom_body_start_code' => (string) ($data['custom_body_start_code'] ?? ''),
            'custom_body_end_code' => (string) ($data['custom_body_end_code'] ?? ''),
            'updated_by' => auth()->id(),
        ])->save();

        $enabled = $request->boolean('custom_code_enabled');
        $injectInPortals = $request->boolean('inject_in_portals');

        if (Schema::hasTable('tenant_settings')) {
            foreach ([
                'enabled' => $enabled ? '1' : '0',
                'inject_in_portals' => $injectInPortals ? '1' : '0',
            ] as $key => $val) {
                TenantSetting::query()->updateOrCreate(
                    ['tenant_id' => $tid, 'group' => 'custom_code', 'key' => $key],
                    ['value' => $val, 'type' => 'boolean', 'inherit_from_primary' => false, 'updated_by' => auth()->id()]
                );
            }
        }

        $this->clearSnippetCache($tid);

        $newLengths = [
            'head' => strlen((string) $cfg->custom_head_code),
            'body_start' => strlen((string) $cfg->custom_body_start_code),
            'footer' => strlen((string) $cfg->custom_body_end_code),
            'enabled' => $enabled,
            'portals' => $injectInPortals,
        ];
        $this->audit->logCustom('custom_code', "tenant_{$tid}.header_footer", 'updated', json_encode($oldLengths), json_encode($newLengths));

        return redirect()
            ->route('admin.settings.custom-code', ['tenant_id' => $tid])
            ->with('success', 'Header & Footer custom code saved and live cache refreshed.');
    }

    public function storeAd(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'slot' => 'required|string|max:60',
            'ad_type' => 'required|in:banner,adsense,html,house',
            'headline' => 'nullable|string|max:180',
            'cta_text' => 'nullable|string|max:60',
            'target_url' => 'nullable|string|max:500',
            'code_snippet' => 'nullable|string|max:20000',
            'device_scope' => 'nullable|in:all,desktop,mobile',
            'priority' => 'nullable|integer|min:1|max:999',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'banner_file' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|max:4096',
        ]);

        $imagePath = null;
        if ($request->hasFile('banner_file')) {
            $imagePath = $this->uploadBanner($request->file('banner_file'));
        }

        $ad = Advertisement::query()->create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
            'slot' => $data['slot'],
            'ad_type' => $data['ad_type'],
            'image_path' => $imagePath,
            'headline' => ($data['headline'] ?? '') ?: null,
            'cta_text' => ($data['cta_text'] ?? '') ?: null,
            'target_url' => ($data['target_url'] ?? '') ?: null,
            'open_in_new_tab' => $request->boolean('open_in_new_tab', true),
            'code_snippet' => ($data['code_snippet'] ?? '') ?: null,
            'device_scope' => ($data['device_scope'] ?? '') ?: 'all',
            'page_scope' => 'all',
            'priority' => (int) (($data['priority'] ?? 0) ?: 10),
            'starts_at' => ($data['starts_at'] ?? '') ?: null,
            'ends_at' => ($data['ends_at'] ?? '') ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->audit->logCustom('advertising', "ad.{$ad->slug}", 'created', null, $ad->slot);

        return back()->with('success', "Advertisement \"{$ad->name}\" created.");
    }

    public function updateAd(Request $request, Advertisement $ad): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'slot' => 'required|string|max:60',
            'ad_type' => 'required|in:banner,adsense,html,house',
            'headline' => 'nullable|string|max:180',
            'cta_text' => 'nullable|string|max:60',
            'target_url' => 'nullable|string|max:500',
            'code_snippet' => 'nullable|string|max:20000',
            'priority' => 'nullable|integer|min:1|max:999',
            'banner_file' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|max:4096',
        ]);

        $payload = [
            'name' => $data['name'],
            'slot' => $data['slot'],
            'ad_type' => $data['ad_type'],
            'headline' => ($data['headline'] ?? '') ?: null,
            'cta_text' => ($data['cta_text'] ?? '') ?: null,
            'target_url' => ($data['target_url'] ?? '') ?: null,
            'code_snippet' => ($data['code_snippet'] ?? '') ?: null,
            'priority' => (int) (($data['priority'] ?? 0) ?: $ad->priority),
            'open_in_new_tab' => $request->boolean('open_in_new_tab'),
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->hasFile('banner_file')) {
            $payload['image_path'] = $this->uploadBanner($request->file('banner_file'));
        }

        $ad->update($payload);
        $this->audit->logCustom('advertising', "ad.{$ad->slug}", 'updated', null, $ad->is_active ? 'active' : 'paused');

        return back()->with('success', "Advertisement \"{$ad->name}\" saved.");
    }

    public function destroyAd(Advertisement $ad): RedirectResponse
    {
        $slug = $ad->slug;
        $ad->delete();
        $this->audit->logCustom('advertising', "ad.{$slug}", 'deleted', 'exists', 'deleted');

        return back()->with('success', 'Advertisement removed.');
    }

    public function storeSnippet(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:150',
            'provider_template' => 'nullable|string|max:50',
            'placement' => 'required|in:head,body_start,body_end,footer',
            'page_scope' => 'required|string|max:60',
            'code' => 'nullable|string|max:40000',
        ]);

        $user = $request->user();
        $isGlobal = $user && method_exists($user, 'isGlobalSuperAdmin') && $user->isGlobalSuperAdmin();
        $targetTid = ($isGlobal && ! empty($data['tenant_id']))
            ? (int) $data['tenant_id']
            : (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);

        $snippetPayload = [
            'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(4)),
            'name' => $data['name'],
            'provider_template' => ($data['provider_template'] ?? '') ?: 'custom',
            'placement' => $data['placement'],
            'page_scope' => $data['page_scope'],
            'code' => (string) ($data['code'] ?? ''),
            'history_json' => [[
                'saved_at' => now()->toDateTimeString(),
                'by' => auth()->user()?->email ?? 'admin',
                'length' => strlen((string) ($data['code'] ?? '')),
            ]],
            'sort_order' => (int) CustomCodeSnippet::query()->max('sort_order') + 1,
            'is_active' => $request->boolean('is_active'),
            'updated_by' => auth()->id(),
        ];
        if (Schema::hasColumn('custom_code_snippets', 'tenant_id')) {
            $snippetPayload['tenant_id'] = $targetTid;
        }

        $snippet = CustomCodeSnippet::query()->create($snippetPayload);

        $this->clearSnippetCache($snippet->tenant_id ? (int) $snippet->tenant_id : null);
        $this->audit->logCustom('advertising', "snippet.{$snippet->slug}", 'created', null, $snippet->placement);

        return back()->with('success', "Custom code snippet \"{$snippet->name}\" created.");
    }

    public function updateSnippet(Request $request, CustomCodeSnippet $snippet): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'placement' => 'required|in:head,body_start,body_end,footer',
            'page_scope' => 'required|string|max:60',
            'code' => 'nullable|string|max:40000',
        ]);

        $history = is_array($snippet->history_json) ? $snippet->history_json : [];
        if ((string) $snippet->code !== (string) ($data['code'] ?? '')) {
            array_unshift($history, [
                'saved_at' => now()->toDateTimeString(),
                'by' => auth()->user()?->email ?? 'admin',
                'prev_excerpt' => Str::limit((string) $snippet->code, 160),
            ]);
            $history = array_slice($history, 0, 10);
        }

        $snippet->update([
            'name' => $data['name'],
            'placement' => $data['placement'],
            'page_scope' => $data['page_scope'],
            'code' => (string) ($data['code'] ?? ''),
            'history_json' => $history,
            'is_active' => $request->boolean('is_active'),
            'updated_by' => auth()->id(),
        ]);

        $this->clearSnippetCache($snippet->tenant_id ? (int) $snippet->tenant_id : null);
        $this->audit->logCustom('advertising', "snippet.{$snippet->slug}", 'updated', null, $snippet->is_active ? 'active' : 'disabled');

        return back()->with('success', "Snippet \"{$snippet->name}\" updated (history saved).");
    }

    public function destroySnippet(CustomCodeSnippet $snippet): RedirectResponse
    {
        $name = $snippet->name;
        $slug = $snippet->slug;
        $tid = $snippet->tenant_id ? (int) $snippet->tenant_id : null;
        $snippet->delete();

        $this->clearSnippetCache($tid);
        $this->audit->logCustom('advertising', "snippet.{$slug}", 'deleted', 'exists', 'deleted');

        return back()->with('success', "Custom code snippet \"{$name}\" removed.");
    }

    protected function clearSnippetCache(?int $tenantId = null): void
    {
        $tid = $tenantId ?: (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);
        Cache::forget("tenant:{$tid}:active_code_snippets_v1");
        Cache::forget("tenant:{$tid}:seo_cfg_v1");
        Cache::forget("tenant:{$tid}:custom_code_flags_v1");
        Cache::forget('kad_active_code_snippets_v1');
    }

    /** Public click tracker redirect */
    public function trackClick(Advertisement $ad): RedirectResponse
    {
        $ad->increment('clicks');
        $target = trim((string) $ad->target_url);
        if ($target === '') {
            return redirect()->route('home');
        }
        if (str_starts_with($target, 'http://') || str_starts_with($target, 'https://')) {
            return redirect()->away($target);
        }

        return redirect($target);
    }

    /** Public impression pixel/beacon */
    public function trackImpression(Advertisement $ad): JsonResponse
    {
        $ad->increment('impressions');

        return response()->json(['ok' => true, 'impressions' => $ad->fresh()->impressions]);
    }

    /** Part 26: Live visitor stats JSON endpoint */
    public function publicVisitorStats(): JsonResponse
    {
        return response()->json($this->visitorStats->summary());
    }

    protected function uploadBanner(\Illuminate\Http\UploadedFile $file): string
    {
        $dir = public_path('uploads/ads');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $safeExt = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $ext : 'png';
        $name = 'ad-'.date('YmdHis').'-'.Str::lower(Str::random(5)).'.'.$safeExt;
        $file->move($dir, $name);

        return '/uploads/ads/'.$name;
    }
}
