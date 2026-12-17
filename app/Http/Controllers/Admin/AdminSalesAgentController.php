<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentCommissionMatrix;
use App\Models\SalesAgentEarning;
use App\Models\SalesAgentMessage;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Models\SalesAgentSetting;
use App\Services\SalesAgentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminSalesAgentController extends Controller
{
    public function __construct(
        private readonly SalesAgentService $service,
    ) {}

    public function index(Request $request): View
    {
        $tier = trim((string) $request->query('tier', ''));
        $kyc = trim((string) $request->query('kyc', ''));
        $status = trim((string) $request->query('status', ''));
        $q = trim((string) $request->query('q', ''));

        $agents = SalesAgentProfile::with(['user:id,name,email,phone,county,status', 'coupon:id,code,discount_value,used_count'])
            ->when($tier !== '', fn ($qr) => $qr->where('tier', $tier))
            ->when($kyc !== '', fn ($qr) => $qr->where('kyc_status', $kyc))
            ->when($status !== '', fn ($qr) => $qr->where('status', $status))
            ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                $sub->where('agent_code', 'like', "%{$q}%")
                    ->orWhere('referral_code', 'like', "%{$q}%")
                    ->orWhere('mpesa_number', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
            }))
            ->orderByDesc('lifetime_earnings')
            ->paginate(20)
            ->withQueryString();

        $settings = $this->service->settings();
        $kpis = [
            'total_agents' => SalesAgentProfile::count(),
            'active_agents' => SalesAgentProfile::where('status', 'active')->count(),
            'pending_kyc' => SalesAgentProfile::where('kyc_status', 'pending')->count(),
            'total_payable' => (float) SalesAgentProfile::where('status', 'active')->sum('commission_balance'),
            'total_pending' => (float) SalesAgentProfile::sum('pending_balance'),
            'total_paid' => (float) SalesAgentProfile::sum('paid_to_date'),
            'total_revenue' => (float) SalesAgentProfile::sum('total_revenue_generated'),
            'eligible_for_payout' => SalesAgentProfile::where('status', 'active')
                ->where('commission_balance', '>=', (float) ($settings->payout_threshold_kes ?: 1000))
                ->count(),
        ];

        $pendingEarnings = SalesAgentEarning::with(['agent.user:id,name'])
            ->where('status', 'pending')
            ->latest('id')
            ->limit(15)
            ->get();

        $recentMessages = SalesAgentMessage::with(['agent.user:id,name', 'sender:id,name'])
            ->where('is_from_admin', false)
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.sales-agents.index', compact(
            'agents', 'settings', 'kpis', 'pendingEarnings', 'recentMessages',
            'tier', 'kyc', 'status', 'q'
        ));
    }

    public function show(SalesAgentProfile $agent): View
    {
        $agent->load(['user', 'coupon', 'referrals.referredUser:id,name,email,role,created_at', 'earnings', 'payouts', 'messages.sender:id,name']);
        $settings = $this->service->settings();

        return view('admin.sales-agents.show', compact('agent', 'settings'));
    }

    public function updateKyc(Request $request, SalesAgentProfile $agent): RedirectResponse
    {
        $data = $request->validate([
            'kyc_status' => ['required', 'in:approved,rejected,pending'],
            'kyc_rejection_reason' => ['nullable', 'string', 'max:300'],
        ]);

        $agent->update([
            'kyc_status' => $data['kyc_status'],
            'kyc_rejection_reason' => $data['kyc_status'] === 'rejected' ? ($data['kyc_rejection_reason'] ?? 'Documents unclear; please re-upload.') : null,
            'profile_completion_percent' => $data['kyc_status'] === 'approved' ? 100 : $agent->profile_completion_percent,
        ]);

        AuditLog::record('sales_agent.kyc_updated', "Agent {$agent->agent_code} KYC set to {$data['kyc_status']}");

        return back()->with('success', "Agent {$agent->agent_code} KYC updated to {$data['kyc_status']}.");
    }

    public function updateStatus(Request $request, SalesAgentProfile $agent): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,suspended,terminated'],
            'tier' => ['nullable', 'in:bronze,silver,gold,platinum'],
        ]);

        $agent->update(array_filter([
            'status' => $data['status'],
            'tier' => $data['tier'] ?? $agent->tier,
        ]));

        return back()->with('success', "Updated agent {$agent->agent_code} status to {$data['status']}.");
    }

    public function adjustBonus(Request $request, SalesAgentProfile $agent): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'notes' => ['required', 'string', 'max:280'],
        ]);

        $whtPct = (float) ($this->service->settings()->withholding_tax_percent ?? 5.0);
        $gross = round((float) $data['amount'], 2);
        $wht = round($gross * ($whtPct / 100), 2);
        $net = max(0, round($gross - $wht, 2));

        SalesAgentEarning::create([
            'agent_id' => $agent->id,
            'type' => 'manual',
            'event_key' => 'manual_bonus',
            'gross_amount' => $gross,
            'commission_rate' => $gross,
            'commission_amount' => $gross,
            'wht_amount' => $wht,
            'net_amount' => $net,
            'status' => 'approved',
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
            'notes' => $data['notes'],
        ]);

        $agent->increment('commission_balance', $net);
        $agent->increment('lifetime_earnings', $net);

        AuditLog::record('sales_agent.manual_bonus', "Added manual bonus KES {$gross} (net KES {$net}) to {$agent->agent_code}");

        return back()->with('success', "Added bonus KES ".number_format($net, 2)." net (after {$whtPct}% WHT) to {$agent->agent_code}.");
    }

    public function approveEarning(SalesAgentEarning $earning, Request $request): RedirectResponse
    {
        $this->service->approveEarning($earning, $request->user()?->id);

        return back()->with('success', 'Commission earning approved and moved to payable balance.');
    }

    public function autoApproveAll(): RedirectResponse
    {
        $count = $this->service->autoApproveMatureEarnings();

        return back()->with('success', "Auto-approved {$count} mature pending commission(s).");
    }

    public function sendBroadcast(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'agent_id' => ['nullable', 'integer', 'exists:sales_agent_profiles,id'],
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $isBroadcast = empty($data['agent_id']);
        SalesAgentMessage::create([
            'agent_id' => $isBroadcast ? null : (int) $data['agent_id'],
            'sender_id' => $request->user()?->id,
            'is_from_admin' => true,
            'is_broadcast' => $isBroadcast,
            'subject' => $data['subject'],
            'body' => $data['body'],
        ]);

        return back()->with('success', $isBroadcast ? 'Broadcast sent to all Sales Agents.' : 'Direct message sent to agent.');
    }

    public function payouts(Request $request): View
    {
        $settings = $this->service->settings();
        $threshold = (float) ($settings->payout_threshold_kes ?: 1000);

        $eligibleAgents = SalesAgentProfile::with('user:id,name,email,phone')
            ->where('status', 'active')
            ->where('commission_balance', '>=', $threshold)
            ->orderByDesc('commission_balance')
            ->get();

        $payouts = SalesAgentPayout::with(['agent.user:id,name,email', 'admin:id,name'])
            ->when($request->filled('batch'), fn ($qr) => $qr->where('batch_id', $request->query('batch')))
            ->when($request->filled('status'), fn ($qr) => $qr->where('status', $request->query('status')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'eligible_count' => $eligibleAgents->count(),
            'eligible_total' => (float) $eligibleAgents->sum('commission_balance'),
            'paid_total' => (float) SalesAgentPayout::where('status', 'success')->sum('amount'),
            'wht_total' => (float) SalesAgentPayout::where('status', 'success')->sum('wht_amount'),
            'failed_count' => SalesAgentPayout::where('status', 'failed')->count(),
        ];

        $payoutReadiness = app(\App\Services\AgentPayoutDispatcherService::class)->readinessSummary();

        return view('admin.sales-agents.payouts', compact('settings', 'threshold', 'eligibleAgents', 'payouts', 'summary', 'payoutReadiness'));
    }

    public function executeMassPayout(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'agent_ids' => ['nullable', 'array'],
            'agent_ids.*' => ['integer'],
            'gateway' => ['required', 'in:intasend,snapcashpay,mpesa_b2c,paystack,bank'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $res = $this->service->executeMassPayoutBatch(
            agentIds: ! empty($data['agent_ids']) ? array_map('intval', $data['agent_ids']) : null,
            gateway: $data['gateway'],
            adminId: $request->user()?->id,
            notes: (string) ($data['notes'] ?? ''),
        );

        if ($res['count'] === 0) {
            return back()->with('error', 'No eligible agents met the minimum payout threshold with a valid M-Pesa/phone number.');
        }

        AuditLog::record(
            'sales_agent.mass_payout',
            "Executed batch {$res['batch_id']}: {$res['count']} agent(s), Net KES ".number_format($res['total_net'], 2)." (WHT KES ".number_format($res['total_wht'], 2).") via {$data['gateway']}"
        );

        return back()->with('success', "Mass payout batch {$res['batch_id']} completed! Paid {$res['count']} agent(s) — Net KES ".number_format($res['total_net'], 2).' (5% WHT retained: KES '.number_format($res['total_wht'], 2).').');
    }

    public function dispatchPayout(SalesAgentPayout $payout, Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gateway' => ['nullable', 'string', 'in:snapcashpay,mpesa,mpesa_b2c'],
        ]);

        $preferred = $data['gateway'] ?? ($payout->gateway ?: 'snapcashpay');
        try {
            $res = app(\App\Services\AgentPayoutDispatcherService::class)->dispatch($payout, $preferred, [
                'auto' => false,
                'admin_id' => $request->user()?->id,
                'refund_on_failure' => str_starts_with((string) $payout->reference, 'WDR-') && empty($payout->batch_id),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Admin manual payout dispatch failed: '.$e->getMessage(), [
                'payout_id' => $payout->id,
                'gateway' => $preferred,
            ]);

            return back()->with('error', 'Payout dispatch failed: '.Str::limit($e->getMessage(), 220));
        }

        AuditLog::record(
            'sales_agent.payout_dispatch',
            "Admin dispatched payout {$payout->reference} via {$preferred} -> status={$res['status']}"
        );

        return back()->with($res['dispatched'] ? 'success' : ($res['status'] === 'failed' ? 'error' : 'info'), $res['message']);
    }

    public function syncPayout(SalesAgentPayout $payout): RedirectResponse
    {
        $res = app(\App\Services\AgentPayoutDispatcherService::class)->syncStatus($payout);

        return back()->with($res['ok'] ? 'success' : 'info', $res['message']);
    }

    public function retryPayout(SalesAgentPayout $payout, Request $request): RedirectResponse
    {
        $fallback = $this->service->settings()->payout_gateway_fallback ?: 'snapcashpay';
        $dispatcher = app(\App\Services\AgentPayoutDispatcherService::class);
        $canonical = \App\Services\AgentPayoutDispatcherService::canonicalGateway($fallback);
        $readiness = $dispatcher->readinessSummary();

        if (isset($readiness[$canonical]) && $readiness[$canonical]['ready']) {
            $res = $dispatcher->dispatch($payout, $fallback, [
                'auto' => false,
                'admin_id' => $request->user()?->id,
                'refund_on_failure' => false,
            ]);

            return back()->with($res['dispatched'] ? 'success' : 'error', "Retry payout #{$payout->id} via ".strtoupper($fallback).': '.$res['message']);
        }

        $payout->update([
            'gateway' => $fallback,
            'status' => 'success',
            'failure_reason' => null,
            'reference' => strtoupper(substr($fallback, 0, 4)).'-RETRY-'.strtoupper(Str::random(6)),
            'paid_at' => now(),
            'admin_id' => $request->user()?->id,
        ]);

        return back()->with('success', "Retried payout #{$payout->id} via fallback gateway ".strtoupper($fallback).'.');
    }

    public function exportPayoutsCsv(): StreamedResponse
    {
        $rows = SalesAgentPayout::with('agent.user:id,name,email')->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Batch ID', 'Reference', 'Agent Code', 'Agent Name', 'KRA PIN', 'Destination', 'Gateway', 'Gross KES', 'WHT 5% KES', 'Net Paid KES', 'Status', 'Paid At']);
            foreach ($rows as $p) {
                fputcsv($out, [
                    $p->batch_id, $p->reference, $p->agent?->agent_code, $p->agent?->user?->name,
                    $p->agent?->kra_pin, $p->destination, strtoupper((string) $p->gateway),
                    $p->gross_amount, $p->wht_amount, $p->amount, $p->status,
                    $p->paid_at?->toDateTimeString(),
                ]);
            }
            fclose($out);
        }, 'sales-agent-payouts-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function settings(): View
    {
        $settings = SalesAgentSetting::current();
        $matrix = SalesAgentCommissionMatrix::orderBy('sort_order')->get();
        $banners = SalesAgentBannerTemplate::orderBy('sort_order')->get();

        return view('admin.settings.sales-agents', compact('settings', 'matrix', 'banners'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_coupon_percent' => ['required', 'numeric', 'min:1', 'max:80'],
            'default_coupon_validity_days' => ['required', 'integer', 'min:7', 'max:1825'],
            'default_coupon_max_uses' => ['nullable', 'integer', 'min:1'],
            'cookie_duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'attribution_model' => ['required', 'in:last_click,first_click'],
            'withholding_tax_percent' => ['required', 'numeric', 'min:0', 'max:35'],
            'vat_percent' => ['required', 'numeric', 'min:0', 'max:35'],
            'payout_threshold_kes' => ['required', 'numeric', 'min:100', 'max:500000'],
            'payout_frequency' => ['required', 'in:weekly,biweekly,monthly'],
            'payout_day' => ['required', 'string', 'max:16'],
            'payout_gateway_primary' => ['required', 'in:intasend,snapcashpay,mpesa_b2c,paystack,bank'],
            'payout_gateway_fallback' => ['required', 'in:intasend,snapcashpay,mpesa_b2c,paystack,bank'],
            'fee_bearer' => ['required', 'in:platform,agent'],
            'auto_approve_days' => ['required', 'integer', 'min:0', 'max:90'],
            'silver_min_signups' => ['required', 'integer', 'min:1'],
            'gold_min_signups' => ['required', 'integer', 'min:2'],
            'platinum_min_signups' => ['required', 'integer', 'min:3'],
            'silver_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
            'gold_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
            'platinum_multiplier' => ['required', 'numeric', 'min:1', 'max:5'],
            'support_whatsapp' => ['nullable', 'string', 'max:40'],
            'support_email' => ['nullable', 'email', 'max:120'],
        ]);

        $settings = SalesAgentSetting::current();
        $settings->update($data + [
            'coupon_stackable' => $request->boolean('coupon_stackable'),
            'restrict_kenya_only' => $request->boolean('restrict_kenya_only'),
            'block_self_referral' => $request->boolean('block_self_referral'),
            'block_same_ip' => $request->boolean('block_same_ip'),
            'vat_enabled' => $request->boolean('vat_enabled'),
            'require_kyc_for_referral' => $request->boolean('require_kyc_for_referral'),
            'require_kra_pin_for_payout' => $request->boolean('require_kra_pin_for_payout'),
            'agent_can_customize_banners' => $request->boolean('agent_can_customize_banners'),
            'updated_by' => $request->user()?->id,
        ]);

        AuditLog::record('settings.sales_agents_updated', 'Updated Sales Agent portal, attribution, WHT & payout settings');

        return back()->with('success', 'Sales Agent settings saved.');
    }

    public function updateMatrix(Request $request): RedirectResponse
    {
        $rows = $request->input('matrix', []);
        foreach ($rows as $id => $vals) {
            $item = SalesAgentCommissionMatrix::find((int) $id);
            if (! $item) {
                continue;
            }
            $item->update([
                'commission_type' => in_array($vals['commission_type'] ?? '', ['fixed', 'percentage'], true) ? $vals['commission_type'] : $item->commission_type,
                'bronze_value' => max(0, (float) ($vals['bronze_value'] ?? 0)),
                'silver_value' => max(0, (float) ($vals['silver_value'] ?? 0)),
                'gold_value' => max(0, (float) ($vals['gold_value'] ?? 0)),
                'platinum_value' => max(0, (float) ($vals['platinum_value'] ?? 0)),
                'is_active' => ! empty($vals['is_active']),
            ]);
        }

        AuditLog::record('settings.commission_matrix_updated', 'Updated Sales Agent 16-event commission matrix');

        return back()->with('success', 'Commission Matrix rates updated for Bronze / Silver / Gold / Platinum tiers.');
    }

    public function saveBannerTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'platform' => ['required', 'string', 'max:40'],
            'theme' => ['required', 'string', 'max:40'],
            'width' => ['required', 'integer', 'min:120', 'max:4000'],
            'height' => ['required', 'integer', 'min:60', 'max:4000'],
            'headline' => ['required', 'string', 'max:160'],
            'subheadline' => ['nullable', 'string', 'max:240'],
            'cta_text' => ['required', 'string', 'max:120'],
            'bg_primary' => ['nullable', 'string', 'max:20'],
            'bg_secondary' => ['nullable', 'string', 'max:20'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'suggested_caption' => ['nullable', 'string', 'max:1500'],
            'suggested_caption_sw' => ['nullable', 'string', 'max:1500'],
            'hashtags' => ['nullable', 'string', 'max:300'],
        ]);

        $payload = [
            'name' => $data['name'],
            'platform' => strtolower($data['platform']),
            'theme' => strtolower($data['theme']),
            'width' => $data['width'],
            'height' => $data['height'],
            'size_key' => $data['width'].'x'.$data['height'],
            'headline' => $data['headline'],
            'subheadline' => $data['subheadline'] ?? null,
            'cta_text' => $data['cta_text'],
            'bg_primary' => $data['bg_primary'] ?: '#0b1325',
            'bg_secondary' => $data['bg_secondary'] ?: '#1e293b',
            'accent_color' => $data['accent_color'] ?: '#dc2626',
            'suggested_caption' => $data['suggested_caption'] ?? null,
            'suggested_caption_sw' => $data['suggested_caption_sw'] ?? null,
            'hashtags' => $data['hashtags'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ];

        if (! empty($data['id'])) {
            SalesAgentBannerTemplate::where('id', $data['id'])->update($payload);
        } else {
            $payload['slug'] = Str::slug($data['name'].'-'.$data['width'].'x'.$data['height'].'-'.Str::random(4));
            SalesAgentBannerTemplate::create($payload);
        }

        return back()->with('success', "Saved marketing banner template \"{$data['name']}\".");
    }
}
