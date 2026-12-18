<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\CaptchaSetting;
use App\Models\EditorSetting;
use App\Models\ImageEnhancementLog;
use App\Models\ImageEnhancementSetting;
use App\Models\SecurityBlockedIp;
use App\Models\SecurityWafLog;
use App\Models\Setting;
use App\Services\AdminSettingsAuditService;
use App\Services\AiAssistantService;
use App\Services\AiImageEnhancementService;
use App\Services\CaptchaService;
use App\Services\DeploymentUpgradeService;
use Database\Seeders\AIProviderModelsSeeder;
use Database\Seeders\AIProvidersSeeder;
use Database\Seeders\ImageEnhancementSettingsSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Admin settings hubs for Parts 20 (AI Image Enhancement), 25 (15-Provider AI Assistant),
 * 30 (Self-Hosted TinyMCE Editor), and 31 (TOTP 2FA / Password Policy / CAPTCHA / WAF Security).
 */
class AiSecuritySettingsController extends Controller
{
    public function __construct(
        protected AdminSettingsAuditService $audit,
    ) {}

    /* ===================== PART 20: AI IMAGE ENHANCEMENT ===================== */
    public function images(): View
    {
        $cfg = ImageEnhancementSetting::current();
        $logs = ImageEnhancementLog::query()->latest()->limit(20)->get();

        return view('admin.settings.images', compact('cfg', 'logs'));
    }

    public function saveImages(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => 'required|in:gd,replicate,openai,cloudinary',
            'api_key' => 'nullable|string|max:500',
            'endpoint_url' => 'nullable|string|max:255',
            'cloud_name' => 'nullable|string|max:120',
            'webp_quality' => 'required|integer|min:50|max:98',
            'watermark_opacity' => 'required|integer|min:20|max:100',
            'max_width_px' => 'required|integer|min:640|max:3840',
        ]);

        $cfg = ImageEnhancementSetting::current();
        $cfg->fill([
            'provider' => $data['provider'],
            'endpoint_url' => ($data['endpoint_url'] ?? '') ?: null,
            'cloud_name' => ($data['cloud_name'] ?? '') ?: null,
            'is_enabled' => $request->boolean('is_enabled'),
            'auto_enhance_on_upload' => $request->boolean('auto_enhance_on_upload'),
            'auto_orient_strip_exif' => $request->boolean('auto_orient_strip_exif'),
            'auto_tone_balance' => $request->boolean('auto_tone_balance'),
            'denoise_enabled' => $request->boolean('denoise_enabled'),
            'sharpen_enabled' => $request->boolean('sharpen_enabled'),
            'apply_bottom_left_watermark' => $request->boolean('apply_bottom_left_watermark'),
            'convert_to_webp' => $request->boolean('convert_to_webp'),
            'webp_quality' => (int) $data['webp_quality'],
            'watermark_opacity' => (int) $data['watermark_opacity'],
            'max_width_px' => (int) $data['max_width_px'],
        ]);
        if (! empty($data['api_key'])) {
            $cfg->setPlainApiKey($data['api_key']);
        }
        $cfg->save();

        $this->audit->logCustom('images', 'images.provider', 'updated', null, $cfg->provider, false);

        return back()->with('success', 'AI Image Enhancement settings saved.');
    }

    public function testEnhanceImage(Request $request, AiImageEnhancementService $enhancer): RedirectResponse
    {
        $request->validate([
            'sample_image' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240',
        ]);

        $log = $enhancer->enhanceUploadedFile($request->file('sample_image'), $request->user()?->id);

        return back()->with('success', 'Image enhanced (Log #'.$log->id.' · '.implode(', ', $log->operations_json ?? []).'). Compare before/after below or click Revert.');
    }

    public function revertEnhancedImage(ImageEnhancementLog $log, AiImageEnhancementService $enhancer): RedirectResponse
    {
        $enhancer->revert($log);

        return back()->with('success', 'Reverted image log #'.$log->id.' back to original backup.');
    }

    /* ===================== PART 25, 32 & 44: 26+ CORE / 143-MODEL AI ASSISTANT ===================== */
    public function ai(Request $request): View
    {
        DeploymentUpgradeService::ensureAiProviders();

        if (AiProvider::query()->count() < 26) {
            app(AIProvidersSeeder::class)->run();
        }

        $allProviders = AiProvider::query()->orderBy('priority')->orderBy('id')->get();
        $scope = (string) $request->query('scope', 'core');
        if (! in_array($scope, ['core', 'all', 'active', 'part7'], true)) {
            $scope = 'core';
        }
        $q = trim((string) $request->query('q', ''));
        $driverFilter = trim((string) $request->query('driver', ''));

        $coreCount = $allProviders->filter(fn ($p) => ! str_starts_with((string) $p->slug, 'p7-'))->count();
        $part7Count = $allProviders->filter(fn ($p) => str_starts_with((string) $p->slug, 'p7-'))->count();
        $totalCount = $allProviders->count();
        $activeCount = $allProviders->where('is_active', true)->count();
        $drivers = $allProviders->pluck('driver')->filter()->unique()->sort()->values();

        $providers = $allProviders->filter(function ($p) use ($scope, $q, $driverFilter) {
            $isPart7 = str_starts_with((string) $p->slug, 'p7-');
            if ($scope === 'core' && $isPart7) {
                return false;
            }
            if ($scope === 'part7' && ! $isPart7) {
                return false;
            }
            if ($scope === 'active' && ! $p->is_active) {
                return false;
            }
            if ($driverFilter !== '' && (string) $p->driver !== $driverFilter) {
                return false;
            }
            if ($q !== '') {
                $needle = mb_strtolower($q);
                $hay = mb_strtolower("{$p->name} {$p->slug} {$p->driver} {$p->default_model} {$p->base_url}");
                if (! str_contains($hay, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $logs = AiUsageLog::query()->latest()->limit(30)->get();
        $monthSpend = (float) $allProviders->sum('month_spend_usd');
        $monthTokens = (int) AiUsageLog::query()
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('COALESCE(SUM(prompt_tokens + completion_tokens), 0) as total')
            ->value('total');
        $alertPct = (int) Setting::getValue('ai.budget_alert_percent', 80);
        $budgetAlerts = $allProviders->filter(fn ($p) => $p->budgetUtilizationPercent() >= $alertPct);

        return view('admin.settings.ai', compact(
            'providers',
            'logs',
            'monthSpend',
            'monthTokens',
            'alertPct',
            'budgetAlerts',
            'scope',
            'q',
            'driverFilter',
            'drivers',
            'coreCount',
            'part7Count',
            'totalCount',
            'activeCount'
        ));
    }

    public function syncAiProviders(): RedirectResponse
    {
        app(AIProvidersSeeder::class)->run();
        if (class_exists(AIProviderModelsSeeder::class)) {
            app(AIProviderModelsSeeder::class)->run();
        }
        $total = AiProvider::query()->count();
        $core = AiProvider::query()->where('slug', 'not like', 'p7-%')->count();
        $this->audit->logCustom('ai', 'ai.providers.sync', 'synced', null, "{$core} core / {$total} total models", false);

        return back()->with('success', "AI Providers synced non-destructively! {$core} core providers + ".max(0, $total - $core)." catalog models ({$total} total) are ready.");
    }

    public function saveAiGlobal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'assistant_name' => 'required|string|max:120',
            'budget_alert_percent' => 'required|integer|min:10|max:100',
            'rate_limit_per_min' => 'required|integer|min:2|max:240',
        ]);

        Setting::setValue('ai.assistant_enabled', $request->boolean('assistant_enabled') ? '1' : '0', 'ai', 'boolean');
        Setting::setValue('ai.assistant_name', $data['assistant_name'], 'ai', 'string');
        Setting::setValue('ai.auto_fallback_enabled', $request->boolean('auto_fallback_enabled') ? '1' : '0', 'ai', 'boolean');
        Setting::setValue('ai.strict_single_language', '1', 'ai', 'boolean');
        Setting::setValue('ai.strict_db_inventory_only', '1', 'ai', 'boolean');
        Setting::setValue('ai.hide_provider_identity', '1', 'ai', 'boolean');
        Setting::setValue('ai.budget_alert_percent', (string) $data['budget_alert_percent'], 'ai', 'integer');
        Setting::setValue('ai.rate_limit_per_min', (string) $data['rate_limit_per_min'], 'ai', 'integer');

        $this->audit->logCustom('ai', 'ai.global', 'updated', null, $data['assistant_name'], false);

        return back()->with('success', 'AI Assistant global settings saved.');
    }

    public function updateAiProvider(Request $request, AiProvider $provider): RedirectResponse
    {
        $data = $request->validate([
            'base_url' => 'nullable|string|max:255',
            'default_model' => 'required|string|max:120',
            'api_key' => 'nullable|string|max:1000',
            'priority' => 'required|integer|min:1|max:999',
            'monthly_budget_usd' => 'required|numeric|min:0|max:100000',
            'input_cost_per_1k_usd' => 'required|numeric|min:0|max:10',
            'output_cost_per_1k_usd' => 'required|numeric|min:0|max:10',
            'timeout_seconds' => 'required|integer|min:5|max:120',
        ]);

        $provider->fill([
            'base_url' => ($data['base_url'] ?? '') ?: $provider->base_url,
            'default_model' => $data['default_model'],
            'priority' => (int) $data['priority'],
            'monthly_budget_usd' => (float) $data['monthly_budget_usd'],
            'input_cost_per_1k_usd' => (float) $data['input_cost_per_1k_usd'],
            'output_cost_per_1k_usd' => (float) $data['output_cost_per_1k_usd'],
            'timeout_seconds' => (int) $data['timeout_seconds'],
            'is_active' => $request->boolean('is_active'),
        ]);
        if (! empty($data['api_key'])) {
            $provider->setPlainApiKey($data['api_key']);
        }
        $provider->save();

        if ($request->boolean('make_default')) {
            AiProvider::query()->where('id', '!=', $provider->id)->update(['is_default' => false]);
            $provider->update(['is_default' => true]);
        }

        $this->audit->logCustom('ai', 'ai.provider.'.$provider->slug, 'updated', null, $provider->default_model, ! empty($data['api_key']));

        return back()->with('success', $provider->name.' configuration updated.');
    }

    public function testAiChat(Request $request, AiAssistantService $ai): RedirectResponse
    {
        $data = $request->validate(['prompt' => 'required|string|max:400']);
        $res = $ai->chatSearch($data['prompt']);

        return back()->with('ai_test_result', $res);
    }

    /* ===================== PART 30: SELF-HOSTED TINYMCE EDITOR ===================== */
    public function editor(): View
    {
        $cfg = EditorSetting::current();
        $localScriptExists = is_file(public_path(ltrim($cfg->script_path, '/')));

        return view('admin.settings.editor', compact('cfg', 'localScriptExists'));
    }

    public function saveEditor(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => 'required|in:self_hosted,fallback_simple',
            'script_path' => 'required|string|max:255',
            'skin' => 'required|string|max:40',
            'default_height_px' => 'required|integer|min:160|max:1200',
            'toolbar_preset' => 'required|in:minimal,standard,full',
            'custom_toolbar' => 'nullable|string|max:1000',
            'plugins' => 'required|string|max:400',
            'max_upload_kb' => 'required|integer|min:128|max:51200',
            'allowed_image_mimes' => 'required|string|max:120',
            'allowed_file_mimes' => 'required|string|max:160',
        ]);

        $cfg = EditorSetting::current();
        $cfg->update([
            'mode' => $data['mode'],
            'script_path' => $data['script_path'],
            'skin' => $data['skin'],
            'default_height_px' => (int) $data['default_height_px'],
            'toolbar_preset' => $data['toolbar_preset'],
            'custom_toolbar' => ($data['custom_toolbar'] ?? '') ?: null,
            'plugins' => $data['plugins'],
            'allow_image_upload' => $request->boolean('allow_image_upload'),
            'allow_file_upload' => $request->boolean('allow_file_upload'),
            'allow_external_urls' => false, // Strictly upload-button only per policy
            'max_upload_kb' => (int) $data['max_upload_kb'],
            'allowed_image_mimes' => $data['allowed_image_mimes'],
            'allowed_file_mimes' => $data['allowed_file_mimes'],
            'watermark_uploaded_images' => $request->boolean('watermark_uploaded_images'),
        ]);

        $this->audit->logCustom('editor', 'editor.settings', 'updated', null, $cfg->toolbar_preset, false);

        return back()->with('success', 'Self-hosted TinyMCE editor settings saved (upload-button only enforced).');
    }

    /* ===================== PART 31: SECURITY, 2FA, PASSWORD, CAPTCHA & WAF ===================== */
    public function security(): View
    {
        app(CaptchaService::class)->ensureAllFormsSeeded();
        $captchas = CaptchaSetting::query()->orderBy('id')->get();
        $methods = CaptchaService::METHODS;
        $wafLogs = Schema::hasTable('security_waf_logs') ? SecurityWafLog::query()->latest()->limit(30)->get() : collect();
        $blockedIps = Schema::hasTable('security_blocked_ips') ? SecurityBlockedIp::query()->latest()->limit(50)->get() : collect();

        return view('admin.settings.security', compact('captchas', 'methods', 'wafLogs', 'blockedIps'));
    }

    public function saveSecurity(Request $request): RedirectResponse
    {
        // Safety delegation: if a cached /admin/settings?group=security form posts `settings[...]` here,
        // route cleanly to SettingsController::saveGroup('security') instead of failing on password_min_length.
        if ($request->has('settings') && ! $request->has('password_min_length') && ! $request->has('forms')) {
            return app(SettingsController::class)->saveGroup($request, 'security');
        }

        if ($request->boolean('disable_all_captcha')) {
            app(CaptchaService::class)->ensureAllFormsSeeded();
            CaptchaSetting::query()->update([
                'method' => 'none',
                'is_enabled' => false,
            ]);
            $this->audit->logCustom('security', 'security.captcha_disable_all', 'updated', null, 'disabled', false);

            return back()->with('success', 'All CAPTCHA widgets disabled across every form on the site.');
        }

        $data = $request->validate([
            'password_min_length' => 'nullable|integer|min:6|max:64',
            'password_history_count' => 'nullable|integer|min:0|max:24',
            'captcha_recaptcha_site_key' => 'nullable|string|max:255',
            'captcha_recaptcha_secret_key' => 'nullable|string|max:255',
            'captcha_hcaptcha_site_key' => 'nullable|string|max:255',
            'captcha_hcaptcha_secret_key' => 'nullable|string|max:255',
            'captcha_turnstile_site_key' => 'nullable|string|max:255',
            'captcha_turnstile_secret_key' => 'nullable|string|max:255',
            'providers' => 'nullable|array',
            'forms' => 'nullable|array',
        ]);

        $bools = [
            'require_2fa_admin', '2fa_allow_email_fallback',
            '2fa_allow_sms_fallback', 'password_require_upper', 'password_require_number',
            'password_require_symbol', 'password_hibp_check', 'waf_enabled',
        ];
        foreach ($bools as $bk) {
            Setting::setValue("security.{$bk}", $request->boolean($bk) ? '1' : '0', 'security', 'boolean');
        }
        $organizationTwoFactor = $request->has('require_2fa_organization')
            ? $request->boolean('require_2fa_organization')
            : $request->boolean('require_2fa_dealer');
        Setting::setValue('security.require_2fa_organization', $organizationTwoFactor ? '1' : '0', 'security', 'boolean');
        // Mirror the legacy key for older integrations while the admin UI uses organization terminology.
        Setting::setValue('security.require_2fa_dealer', $organizationTwoFactor ? '1' : '0', 'security', 'boolean');

        $minLen = (int) ($data['password_min_length'] ?? Setting::getValue('security.password_min_length', 8) ?: 8);
        $histCount = (int) ($data['password_history_count'] ?? Setting::getValue('security.password_history_count', 5) ?: 5);
        Setting::setValue('security.password_min_length', (string) $minLen, 'security', 'integer');
        Setting::setValue('security.password_history_count', (string) $histCount, 'security', 'integer');

        // Backwards-compatible flat keys for recaptcha, hcaptcha, turnstile
        foreach (['recaptcha', 'hcaptcha', 'turnstile'] as $prov) {
            $site = trim((string) ($data["captcha_{$prov}_site_key"] ?? ''));
            $sec = trim((string) ($data["captcha_{$prov}_secret_key"] ?? ''));
            if ($site !== '') {
                Setting::setValue("security.captcha_{$prov}_site_key", $site, 'security', 'string');
            }
            if ($sec !== '') {
                Setting::setValue("security.captcha_{$prov}_secret_key", $sec, 'security', 'secret', true);
            }
        }

        // All 12 API-keyed CAPTCHA providers (Google reCAPTCHA + 11 external providers)
        foreach ((array) ($data['providers'] ?? []) as $slug => $row) {
            if (! array_key_exists($slug, CaptchaService::EXTERNAL_PROVIDERS) || ! is_array($row)) {
                continue;
            }
            if (array_key_exists('site_key', $row)) {
                Setting::setValue("security.captcha_{$slug}_site_key", trim((string) ($row['site_key'] ?? '')), 'security', 'string');
            }
            if (filled($row['secret_key'] ?? null)) {
                Setting::setValue("security.captcha_{$slug}_secret_key", trim((string) $row['secret_key']), 'security', 'secret', true);
            }
            if (! empty($row['clear_secret'])) {
                Setting::setValue("security.captcha_{$slug}_secret_key", '', 'security', 'secret', true);
            }
            if (array_key_exists('endpoint', $row)) {
                Setting::setValue("security.captcha_{$slug}_endpoint", trim((string) ($row['endpoint'] ?? '')), 'security', 'string');
            }
        }

        app(CaptchaService::class)->ensureAllFormsSeeded();
        $allowedMethods = array_keys(CaptchaService::METHODS);
        $bulkMethod = trim((string) $request->input('bulk_captcha_method', ''));
        if ($bulkMethod !== '' && in_array($bulkMethod, $allowedMethods, true)) {
            CaptchaSetting::query()->update([
                'method' => $bulkMethod,
                'is_enabled' => $bulkMethod !== 'none',
            ]);
        } else {
            foreach (($data['forms'] ?? []) as $id => $row) {
                $cap = CaptchaSetting::query()->find((int) $id);
                if (! $cap) {
                    continue;
                }
                $method = in_array((string) ($row['method'] ?? ''), $allowedMethods, true) ? (string) $row['method'] : 'none';
                $cap->update([
                    'method' => $method,
                    'min_submit_seconds' => max(1, min(30, (int) ($row['min_submit_seconds'] ?? 2))),
                    'v3_score_threshold' => max(0.1, min(0.95, (float) ($row['v3_score_threshold'] ?? 0.5))),
                    'is_enabled' => $method === 'none' ? false : ! empty($row['is_enabled']),
                ]);
            }
        }

        $this->audit->logCustom('security', 'security.policy', 'updated', null, 'updated', false);

        return back()->with('success', 'Security, 2FA, password policy & CAPTCHA provider settings saved.');
    }

    public function blockIp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ip_address' => 'required|ip',
            'reason' => 'required|string|max:200',
            'hours' => 'nullable|integer|min:1|max:87600',
        ]);

        SecurityBlockedIp::query()->updateOrCreate(
            ['ip_address' => $data['ip_address']],
            [
                'reason' => $data['reason'],
                'is_active' => true,
                'expires_at' => ! empty($data['hours']) ? now()->addHours((int) $data['hours']) : null,
                'blocked_by' => $request->user()?->id,
            ]
        );

        return back()->with('success', 'Blocked IP '.$data['ip_address'].'.');
    }

    public function unblockIp(SecurityBlockedIp $blockedIp): RedirectResponse
    {
        $ip = $blockedIp->ip_address;
        $blockedIp->delete();

        return back()->with('success', 'Unblocked IP '.$ip.'.');
    }
}
