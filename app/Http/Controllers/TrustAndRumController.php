<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\DsarRequest;
use App\Models\SecurityAuditLog;
use App\Models\TenantComplianceProfile;
use App\Models\TenantPerformanceBudget;
use App\Models\TenantSecurityPolicy;
use App\Support\BrandingConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public Trust & Compliance Center (Part 70 Pillar EC),
 * Authenticated Self-Service DSAR Privacy Portal,
 * & Core Web Vitals Real User Monitoring (RUM) Collector (Part 72).
 */
class TrustAndRumController extends Controller
{
    public function trustCenter(): View
    {
        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        $brand = BrandingConfig::site();
        $compliance = TenantComplianceProfile::query()->where('tenant_id', $tid)->first()
            ?? new TenantComplianceProfile([
                'primary_law_code' => 'KDPA',
                'primary_law_name' => 'Data Protection Act',
                'regulator_name' => 'National Data Protection Commissioner',
                'dsar_sla_days' => 30,
                'breach_notify_hours' => 72,
                'minimum_user_age' => 18,
            ]);
        $policy = TenantSecurityPolicy::query()->where('tenant_id', $tid)->first();
        $budget = TenantPerformanceBudget::query()->where('tenant_id', $tid)->first();

        $publishSecurityTxt = true;
        $showSecurityTxtLink = false;
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tenant_settings')) {
                $tPub = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $tid)
                    ->where('group', 'security')
                    ->where('key', 'publish_security_txt')
                    ->value('value');
                if ($tPub !== null && $tPub !== '') {
                    $publishSecurityTxt = filter_var($tPub, FILTER_VALIDATE_BOOLEAN);
                }
                $tShow = \App\Models\TenantSetting::query()
                    ->where('tenant_id', $tid)
                    ->where('group', 'security')
                    ->where('key', 'show_security_txt_on_trust_center')
                    ->value('value');
                if ($tShow !== null && $tShow !== '') {
                    $showSecurityTxtLink = $publishSecurityTxt && filter_var($tShow, FILTER_VALIDATE_BOOLEAN);
                }
            }
        } catch (\Throwable) {
        }

        return view('trust.center', compact('brand', 'compliance', 'policy', 'budget', 'publishSecurityTxt', 'showSecurityTxtLink'));
    }

    public function dsarIndex(): View
    {
        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        $compliance = TenantComplianceProfile::query()->where('tenant_id', $tid)->first();
        $requests = DsarRequest::query()->where('user_id', auth()->id())->latest('id')->get();

        return view('account.compliance-dsar', compact('compliance', 'requests'));
    }

    public function dsarStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'request_type' => 'required|string|in:export,deletion,rectification,restriction',
            'reason' => 'nullable|string|max:1500',
        ]);

        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        $slaDays = (int) (TenantComplianceProfile::query()->where('tenant_id', $tid)->value('dsar_sla_days') ?? 30);
        $ref = 'DSAR-'.date('Y').'-'.strtoupper(Str::random(6));

        DsarRequest::query()->create([
            'tenant_id' => $tid,
            'user_id' => auth()->id(),
            'reference' => $ref,
            'request_type' => $data['request_type'],
            'reason' => isset($data['reason']) ? strip_tags(trim((string) $data['reason'])) : null,
            'status' => 'pending',
            'due_at' => now()->addDays(max(7, $slaDays)),
        ]);

        SecurityAuditLog::record('privacy.dsar.submitted', 'info', 'dsar', $ref, null, ['type' => $data['request_type']]);

        return back()->with('success', "Privacy request {$ref} logged. Our Data Protection Office responds within {$slaDays} days.");
    }

    public function dsarExportMyData(): StreamedResponse
    {
        $user = auth()->user();
        $bundle = [
            'exported_at' => now()->toIso8601String(),
            'profile' => $user->only(['id', 'name', 'email', 'phone', 'county', 'role', 'created_at']),
            'dsar_requests' => DsarRequest::query()->where('user_id', $user->id)->get(['reference', 'request_type', 'status', 'created_at']),
        ];
        SecurityAuditLog::record('privacy.data_exported', 'info', 'user', (string) $user->id);

        return response()->streamDownload(static function () use ($bundle) {
            echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, 'my-personal-data-'.date('Ymd').'.json', ['Content-Type' => 'application/json']);
    }

    public function collectRum(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => 'required|string|max:200',
            'connection_type' => 'nullable|string|max:16',
            'device_class' => 'nullable|string|in:mobile,tablet,desktop',
            'ttfb_ms' => 'nullable|integer|min:0|max:60000',
            'fcp_ms' => 'nullable|integer|min:0|max:60000',
            'lcp_ms' => 'nullable|integer|min:0|max:60000',
            'cls_score' => 'nullable|numeric|min:0|max:10',
            'inp_ms' => 'nullable|integer|min:0|max:60000',
        ]);

        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        DB::table('performance_rum_samples')->insert([
            'tenant_id' => $tid,
            'path' => mb_substr($data['path'], 0, 200),
            'connection_type' => $data['connection_type'] ?? null,
            'device_class' => $data['device_class'] ?? 'mobile',
            'ttfb_ms' => $data['ttfb_ms'] ?? null,
            'fcp_ms' => $data['fcp_ms'] ?? null,
            'lcp_ms' => $data['lcp_ms'] ?? null,
            'cls_score' => $data['cls_score'] ?? null,
            'inp_ms' => $data['inp_ms'] ?? null,
            'recorded_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }
}
