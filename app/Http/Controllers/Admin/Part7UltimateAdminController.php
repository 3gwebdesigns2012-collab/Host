<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiProvider;
use App\Models\ApiScope;
use App\Models\FeatureFlag;
use App\Models\IntegrationClient;
use App\Models\MobileAppConfig;
use App\Models\MobileDeviceToken;
use App\Services\AdminSettingsAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Ultimate Edition Part 7 (Parts 42–45) Admin Command Center.
 * Every state mutation is stored in DB, feature-flagged, and audit-logged.
 */
class Part7UltimateAdminController extends Controller
{
    public function __construct(protected AdminSettingsAuditService $audit) {}

    // ─── Feature Flags & Emergency Kill Switches (Global Rule + Pillar CI) ───

    public function featureFlags(Request $request): View
    {
        $pillar = trim((string) $request->query('pillar', ''));
        $query = FeatureFlag::query()->orderByDesc('is_kill_switch')->orderBy('pillar')->orderBy('key');
        if ($pillar !== '') {
            $query->where('pillar', $pillar);
        }

        $flags = $query->get();
        $killSwitches = $flags->where('is_kill_switch', true);
        $pillars = FeatureFlag::query()->select('pillar')->distinct()->orderBy('pillar')->pluck('pillar');

        return view('admin.part7.feature-flags', compact('flags', 'killSwitches', 'pillars', 'pillar'));
    }

    public function toggleFlag(Request $request, FeatureFlag $flag): RedirectResponse
    {
        $old = $flag->is_enabled ? 'enabled' : 'disabled';
        $next = $request->has('is_enabled') ? $request->boolean('is_enabled') : ! $flag->is_enabled;
        $rollout = $request->filled('rollout_percent') ? max(0, min(100, (int) $request->input('rollout_percent'))) : $flag->rollout_percent;

        $flag->update([
            'is_enabled' => $next,
            'rollout_percent' => $rollout,
            'updated_by' => $request->user()?->id,
        ]);
        FeatureFlag::clearCache();

        $new = $next ? 'enabled' : 'disabled';
        $this->audit->logCustom('feature_flags', "flag.{$flag->key}", 'toggled', $old, "{$new} ({$rollout}%)");

        return back()->with('success', "Feature flag \"{$flag->name}\" is now ".strtoupper($new).'.');
    }

    public function storeFlag(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => 'required|string|max:95|regex:/^[a-z0-9._-]+$/|unique:feature_flags,key',
            'pillar' => 'required|in:CE,CF,CG,CH,CI,CJ,CK,CL,CM,CORE',
            'name' => 'required|string|max:140',
            'description' => 'nullable|string|max:255',
            'rollout_percent' => 'nullable|integer|min:0|max:100',
        ]);

        $flag = FeatureFlag::query()->create([
            'key' => $data['key'],
            'pillar' => $data['pillar'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_enabled' => $request->boolean('is_enabled', false),
            'is_kill_switch' => $request->boolean('is_kill_switch', false),
            'rollout_percent' => (int) ($data['rollout_percent'] ?? 100),
            'updated_by' => $request->user()?->id,
        ]);
        FeatureFlag::clearCache();

        $this->audit->logCustom('feature_flags', "flag.{$flag->key}", 'created', null, $flag->is_enabled ? 'enabled' : 'disabled');

        return back()->with('success', "Created feature flag `{$flag->key}`.");
    }

    // ─── Pillar CJ: Mobile App Config & Deep Links ───

    public function mobileApp(): View
    {
        $configs = MobileAppConfig::query()->orderBy('platform')->get();
        $devices = MobileDeviceToken::query()->with('user:id,name,email')->latest('id')->limit(30)->get();
        $moduleEnabled = FeatureFlag::enabled('mobile_app.enabled', false);

        return view('admin.part7.mobile-app', compact('configs', 'devices', 'moduleEnabled'));
    }

    public function updateMobileConfig(Request $request, MobileAppConfig $config): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => 'required|string|max:120',
            'bundle_id' => 'nullable|string|max:120',
            'latest_version' => 'required|string|max:24',
            'min_supported_version' => 'required|string|max:24',
            'store_url' => 'nullable|string|max:255',
            'deep_link_scheme' => 'required|string|max:64',
            'apple_team_id' => 'nullable|string|max:32',
            'android_sha256_cert' => 'nullable|string|max:191',
            'release_notes' => 'nullable|string|max:255',
            'offline_cache_ttl_minutes' => 'required|integer|min:5|max:10080',
        ]);

        $config->update(array_merge($data, [
            'force_update' => $request->boolean('force_update'),
            'is_active' => $request->boolean('is_active'),
        ]));
        $this->audit->logCustom('mobile_app', "mobile.{$config->platform}", 'updated', null, "v{$config->latest_version} active=".($config->is_active ? 'yes' : 'no'));

        return back()->with('success', strtoupper($config->platform).' mobile app configuration saved.');
    }

    // ─── Pillar CL: 150+ External Integrations Hub ───

    public function integrations(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $cat = trim((string) $request->query('category', ''));
        $region = trim((string) $request->query('region', ''));

        $query = IntegrationClient::query()->orderByDesc('is_active')->orderBy('category')->orderBy('sort_order');
        if ($q !== '') {
            $query->where(fn ($sub) => $sub->where('name', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%"));
        }
        if ($cat !== '') {
            $query->where('category', $cat);
        }
        if ($region !== '') {
            $query->where('region', $region);
        }

        $clients = $query->paginate(30)->withQueryString();
        $categories = IntegrationClient::query()->select('category', DB::raw('COUNT(*) as total'))->groupBy('category')->orderBy('category')->get();
        $stats = [
            'total' => IntegrationClient::query()->count(),
            'active' => IntegrationClient::query()->where('is_active', true)->count(),
            'configured' => IntegrationClient::query()->whereNotNull('credentials_encrypted')->count(),
        ];

        return view('admin.part7.integrations', compact('clients', 'categories', 'stats', 'q', 'cat', 'region'));
    }

    public function updateIntegration(Request $request, IntegrationClient $client): RedirectResponse
    {
        $data = $request->validate([
            'base_url' => 'nullable|string|max:255',
            'webhook_url' => 'nullable|string|max:255',
            'api_key' => 'nullable|string|max:500',
            'api_secret' => 'nullable|string|max:500',
        ]);

        $old = $client->is_active ? 'active' : 'inactive';
        $client->base_url = ($data['base_url'] ?? '') !== '' ? $data['base_url'] : $client->base_url;
        $client->webhook_url = ($data['webhook_url'] ?? '') !== '' ? $data['webhook_url'] : $client->webhook_url;
        $client->is_active = $request->boolean('is_active');
        $client->is_sandbox = $request->boolean('is_sandbox', true);

        if (! empty($data['api_key']) || ! empty($data['api_secret'])) {
            $creds = $client->getCredentialsArray();
            if (! empty($data['api_key'])) {
                $creds['api_key'] = trim($data['api_key']);
            }
            if (! empty($data['api_secret'])) {
                $creds['api_secret'] = trim($data['api_secret']);
            }
            $client->setCredentialsArray($creds);
            $client->health_status = 'healthy';
        }
        $client->save();

        $this->audit->logCustom('integrations', "integration.{$client->slug}", 'updated', $old, $client->is_active ? 'active' : 'inactive');

        return back()->with('success', "Integration \"{$client->name}\" saved (".($client->is_active ? 'ACTIVE' : 'INACTIVE').').');
    }

    // ─── Pillar CM: 100+ AI Models Directory (`ai_providers`) ───

    public function aiModels(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $cat = trim((string) $request->query('category', ''));

        $query = AiProvider::query()->orderByDesc('is_active')->orderBy('priority')->orderBy('name');
        if ($q !== '') {
            $query->where(fn ($sub) => $sub->where('name', 'like', "%{$q}%")->orWhere('default_model', 'like', "%{$q}%")->orWhere('driver', 'like', "%{$q}%"));
        }
        if ($cat !== '' && Schema::hasColumn('ai_providers', 'category')) {
            $query->where('category', $cat);
        }

        $models = $query->paginate(30)->withQueryString();
        $stats = [
            'total' => AiProvider::query()->count(),
            'active' => AiProvider::query()->where('is_active', true)->count(),
            'vision' => AiProvider::query()->where('supports_vision', true)->count(),
        ];
        $categories = Schema::hasColumn('ai_providers', 'category')
            ? AiProvider::query()->select('category')->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')
            : collect();

        return view('admin.part7.ai-models', compact('models', 'stats', 'categories', 'q', 'cat'));
    }

    public function toggleAiModel(Request $request, AiProvider $provider): RedirectResponse
    {
        $old = $provider->is_active ? 'active' : 'inactive';
        $provider->is_active = $request->has('is_active') ? $request->boolean('is_active') : ! $provider->is_active;
        if ($request->filled('priority')) {
            $provider->priority = max(1, min(9999, (int) $request->input('priority')));
        }
        if ($request->filled('api_key')) {
            $provider->api_key_encrypted = Crypt::encryptString(trim((string) $request->input('api_key')));
        }
        $provider->save();

        $this->audit->logCustom('ai_models', "ai.{$provider->slug}", 'updated', $old, $provider->is_active ? 'active' : 'inactive');

        return back()->with('success', "AI model \"{$provider->name}\" is now ".($provider->is_active ? 'ACTIVE' : 'INACTIVE').'.');
    }

    // ─── Pillar CL: Granular API Scopes & Active Sessions Console (Pillar CI) ───

    public function apiScopes(): View
    {
        $scopes = ApiScope::query()->orderBy('group_name')->orderBy('scope')->get();
        $grouped = $scopes->groupBy('group_name');

        return view('admin.part7.api-scopes', compact('scopes', 'grouped'));
    }

    public function toggleApiScope(ApiScope $scope): RedirectResponse
    {
        $old = $scope->is_active ? 'active' : 'inactive';
        $scope->update(['is_active' => ! $scope->is_active]);
        $this->audit->logCustom('api_scopes', "scope.{$scope->scope}", 'toggled', $old, $scope->is_active ? 'active' : 'inactive');

        return back()->with('success', "Scope `{$scope->scope}` updated.");
    }

    public function sessionsConsole(): View
    {
        $sessions = collect();
        if (Schema::hasTable('sessions')) {
            $sessions = DB::table('sessions')
                ->leftJoin('users', 'sessions.user_id', '=', 'users.id')
                ->select('sessions.id', 'sessions.user_id', 'sessions.ip_address', 'sessions.user_agent', 'sessions.last_activity', 'users.name', 'users.email', 'users.role')
                ->orderByDesc('sessions.last_activity')
                ->limit(60)
                ->get();
        }
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $queuedJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;

        return view('admin.part7.sessions', compact('sessions', 'failedJobs', 'queuedJobs'));
    }

    public function revokeSession(Request $request, string $sessionId): RedirectResponse
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('id', $sessionId)->delete();
            $this->audit->logCustom('sessions', 'session.revoke', 'deleted', substr($sessionId, 0, 12), 'revoked');
        }

        return back()->with('success', 'Session terminated successfully.');
    }
}
