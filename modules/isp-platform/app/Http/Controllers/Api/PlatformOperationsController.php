<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\FeatureService;
use App\Services\Platform\PlatformSettings;
use App\Services\Platform\RetentionService;
use App\Support\CsvSanitizer;
use App\Support\HotspotTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Platform-owner feature pages (Admin 1–40): KYC review, ledger, commissions, SMS credit pool, leaderboard,
 * report runner, alert rules, onboarding progress, audit hash chain, bulk operations, security overview
 * (lockouts, sessions, API keys, allow-list, sandbox), refunds, theme marketplace, currency, status page,
 * e-mail previews, retention pruning. Main admin only (guard()).
 */
final class PlatformOperationsController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->user()?->role === 'main_admin' && PlatformSettings::admin2faSatisfied($request->user()->two_factor_enabled), 403, 'Main-administrator access is required.');
    }

    private function audit(Request $request, string $event, string $subjectType, $subjectId, array $meta = []): void
    {
        AuditHashChain::record(['actor_id' => $request->user()->id, 'event' => $event, 'subject_type' => $subjectType, 'subject_id' => (string)$subjectId, 'metadata' => json_encode($meta)]);
    }

    // ------------------------------------------------------------------------------ KYC
    public function kyc(Request $request)
    {
        $this->guard($request);
        $status = $request->query('status', '');
        $rows = DB::table('resellers')->when($status !== '', static fn($q) => $q->where('kyc_status', $status))->orderByRaw("FIELD(kyc_status,'submitted','not_submitted','request_changes','verified','rejected')")->orderBy('name')->get(['id', 'name', 'slug', 'status', 'kyc_status', 'kyc_submitted_at', 'kyc_reviewed_at', 'kyc_note', 'kyc_documents', 'contact_person', 'id_number', 'business_name']);
        return response()->json(['rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'name' => $r->name, 'slug' => $r->slug, 'status' => $r->status, 'kyc_status' => $r->kyc_status, 'kyc_submitted_at' => $r->kyc_submitted_at, 'kyc_reviewed_at' => $r->kyc_reviewed_at, 'kyc_note' => $r->kyc_note, 'documents' => json_decode((string)($r->kyc_documents ?? 'null'), true) ?: [], 'contact_person' => $r->contact_person, 'id_number' => $r->id_number, 'business_name' => $r->business_name])->all(),
            'counts' => ['not_submitted' => DB::table('resellers')->where('kyc_status', 'not_submitted')->count(), 'submitted' => DB::table('resellers')->where('kyc_status', 'submitted')->count(), 'verified' => DB::table('resellers')->where('kyc_status', 'verified')->count(), 'rejected' => DB::table('resellers')->where('kyc_status', 'rejected')->count()]]);
    }

    public function kycReview(Request $request, int $resellerId)
    {
        $this->guard($request);
        $d = $request->validate(['status' => 'required|in:verified,rejected,request_changes,not_submitted', 'note' => 'nullable|string|max:500']);
        $reseller = DB::table('resellers')->where('id', $resellerId)->first(); abort_unless($reseller, 404);
        DB::table('resellers')->where('id', $resellerId)->update(['kyc_status' => $d['status'], 'kyc_note' => $d['note'] ?? null, 'kyc_reviewed_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'reseller.kyc_reviewed', 'reseller', $resellerId, ['status' => $d['status']]);
        FeatureService::notifyReseller($resellerId, $d['status'] === 'verified' ? 'success' : 'warning', 'KYC review: '.str_replace('_', ' ', $d['status']), $d['note'] ?? null, '/reseller/account');
        return response()->json(['id' => $resellerId, 'kyc_status' => $d['status']]);
    }

    // ------------------------------------------------------------------------------ Ledger
    public function ledger(Request $request)
    {
        $this->guard($request);
        $resellerId = (int)$request->query('reseller_id', 0);
        $rows = DB::table('platform_ledger_entries')->when($resellerId, static fn($q) => $q->where('reseller_id', $resellerId))->orderByDesc('id')->limit(300)->get();
        $names = DB::table('resellers')->pluck('name', 'id');
        $balances = DB::table('platform_ledger_entries')->selectRaw('reseller_id, SUM(amount_minor) as balance')->groupBy('reseller_id')->pluck('balance', 'reseller_id');
        return response()->json(['rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'reseller_id' => (int)$r->reseller_id, 'reseller' => $names[$r->reseller_id] ?? ('#'.$r->reseller_id), 'kind' => $r->kind, 'amount_minor' => (int)$r->amount_minor, 'currency' => $r->currency, 'reference' => $r->reference, 'note' => $r->note, 'created_at' => $r->created_at])->all(),
            'resellers' => $names->map(static fn($n, $id) => ['id' => (int)$id, 'name' => $n, 'balance_minor' => (int)($balances[$id] ?? 0)])->values()->all()]);
    }

    public function ledgerStore(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['reseller_id' => 'required|integer', 'kind' => 'required|in:adjustment,credit,debit,fee,bonus', 'amount_minor' => 'required|integer', 'note' => 'nullable|string|max:500', 'reference' => 'nullable|string|max:120']);
        abort_unless(DB::table('resellers')->where('id', $d['reseller_id'])->exists(), 404);
        $id = FeatureService::ledgerEntry((int)$d['reseller_id'], $d['kind'], (int)$d['amount_minor'], $d['note'] ?? null, $d['reference'] ?? ('ADJ-'.strtoupper(Str::random(8))), (int)$request->user()->id);
        $this->audit($request, 'platform.ledger_entry', 'platform_ledger_entry', $id, $d);
        return response()->json(['id' => $id, 'message' => 'Ledger entry recorded.'], 201);
    }

    public function ledgerExport(Request $request)
    {
        $this->guard($request);
        $names = DB::table('resellers')->pluck('name', 'id');
        return response()->streamDownload(static function () use ($names) {
            $out = fopen('php://output', 'w'); fputcsv($out, ['id', 'reseller', 'kind', 'amount_minor', 'currency', 'reference', 'note', 'created_at']);
            foreach (DB::table('platform_ledger_entries')->orderBy('id')->cursor() as $r) { fputcsv($out, CsvSanitizer::row([$r->id, $names[$r->reseller_id] ?? $r->reseller_id, $r->kind, $r->amount_minor, $r->currency, $r->reference, $r->note, $r->created_at])); }
            fclose($out);
        }, 'platform-ledger-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------------------------ Commissions
    public function commissions(Request $request)
    {
        $this->guard($request);
        $rows = DB::table('platform_commissions')->orderByDesc('id')->limit(300)->get();
        $names = DB::table('resellers')->pluck('name', 'id');
        return response()->json(['rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'reseller_id' => (int)$r->reseller_id, 'reseller' => $names[$r->reseller_id] ?? ('#'.$r->reseller_id), 'platform_invoice_id' => $r->platform_invoice_id, 'rate_bps' => (int)$r->rate_bps, 'amount_minor' => (int)$r->amount_minor, 'status' => $r->status, 'note' => $r->note, 'paid_at' => $r->paid_at, 'created_at' => $r->created_at])->all(),
            'totals' => ['pending_minor' => (int)DB::table('platform_commissions')->whereIn('status', ['pending', 'approved'])->sum('amount_minor'), 'paid_minor' => (int)DB::table('platform_commissions')->where('status', 'paid')->sum('amount_minor')],
            'resellers' => DB::table('resellers')->whereNotNull('commission_rate_bps')->get(['id', 'name', 'commission_rate_bps'])->map(static fn($r) => ['id' => (int)$r->id, 'name' => $r->name, 'rate_bps' => (float)$r->commission_rate_bps])->all()]);
    }

    public function commissionStore(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['reseller_id' => 'required|integer', 'platform_invoice_id' => 'nullable|integer', 'rate_bps' => 'nullable|numeric|min:0|max:100000', 'amount_minor' => 'nullable|integer|min:0', 'note' => 'nullable|string|max:500']);
        $reseller = DB::table('resellers')->where('id', $d['reseller_id'])->first(); abort_unless($reseller, 404);
        $rate = (int)round((float)($d['rate_bps'] ?? $reseller->commission_rate_bps ?? 0));
        $amount = (int)($d['amount_minor'] ?? 0);
        if (! $amount && $rate && ! empty($d['platform_invoice_id'])) { $amount = intdiv((int)DB::table('platform_invoices')->where('id', $d['platform_invoice_id'])->value('amount_minor') * $rate, 10000); }
        abort_if($amount < 0, 422, 'Commission cannot be negative.');
        $id = DB::table('platform_commissions')->insertGetId(['reseller_id' => $d['reseller_id'], 'platform_invoice_id' => $d['platform_invoice_id'] ?? null, 'rate_bps' => $rate, 'amount_minor' => $amount, 'status' => 'pending', 'note' => $d['note'] ?? null, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'platform.commission_created', 'platform_commission', $id, $d);
        return response()->json(['id' => $id], 201);
    }

    public function commissionStatus(Request $request, int $id)
    {
        $this->guard($request);
        $d = $request->validate(['status' => 'required|in:approved,paid,void']);
        $row = DB::table('platform_commissions')->where('id', $id)->first(); abort_unless($row, 404);
        DB::table('platform_commissions')->where('id', $id)->update(['status' => $d['status'], 'paid_at' => $d['status'] === 'paid' ? now() : $row->paid_at, 'updated_at' => now()]);
        if ($d['status'] === 'paid') { FeatureService::ledgerEntry((int)$row->reseller_id, 'commission', -(int)$row->amount_minor, 'Commission paid (record #'.$id.')', 'COM-'.$id, (int)$request->user()->id); }
        $this->audit($request, 'platform.commission_'.$d['status'], 'platform_commission', $id, []);
        return response()->json(['id' => $id, 'status' => $d['status']]);
    }

    // ------------------------------------------------------------------------------ SMS credit pool
    public function smsCredits(Request $request)
    {
        $this->guard($request);
        $resellerId = (int)$request->query('reseller_id', 0);
        $names = DB::table('resellers')->pluck('name', 'id');
        $balances = DB::table('sms_credit_ledger')->selectRaw('reseller_id, SUM(delta_minor) as balance')->groupBy('reseller_id')->pluck('balance', 'reseller_id');
        $ledger = DB::table('sms_credit_ledger')->when($resellerId, static fn($q) => $q->where('reseller_id', $resellerId))->orderByDesc('id')->limit(200)->get();
        return response()->json(['resellers' => $names->map(static fn($n, $id) => ['id' => (int)$id, 'name' => $n, 'balance' => (int)($balances[$id] ?? 0)])->values()->all(),
            'ledger' => $ledger->map(static fn($r) => ['id' => (int)$r->id, 'reseller_id' => (int)$r->reseller_id, 'reseller' => $names[$r->reseller_id] ?? ('#'.$r->reseller_id), 'delta_minor' => (int)$r->delta_minor, 'reason' => $r->reason, 'reference' => $r->reference, 'created_at' => $r->created_at])->all(),
            'total_pool' => (int)DB::table('sms_credit_ledger')->sum('delta_minor')]);
    }

    public function smsCreditAdjust(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['reseller_id' => 'required|integer', 'delta' => 'required|integer|min:-1000000|max:1000000', 'reason' => 'nullable|string|max:120', 'reference' => 'nullable|string|max:120']);
        abort_unless(DB::table('resellers')->where('id', $d['reseller_id'])->exists(), 404);
        $balance = FeatureService::smsCredit((int)$d['reseller_id'], (int)$d['delta'], $d['reason'] ?? ($d['delta'] >= 0 ? 'top_up' : 'adjustment'), (int)$request->user()->id, $d['reference'] ?? null);
        return response()->json(['balance' => $balance]);
    }

    // ------------------------------------------------------------------------------ Leaderboard, reports, alerts, onboarding
    public function leaderboard(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['metric' => 'nullable|in:revenue,clients,sessions,payments', 'days' => 'nullable|integer|min:1|max:365']);
        return response()->json(['metric' => $d['metric'] ?? 'revenue', 'days' => (int)($d['days'] ?? 30), 'rows' => FeatureService::leaderboard($d['metric'] ?? 'revenue', (int)($d['days'] ?? 30))]);
    }

    public function reportRun(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['report' => 'required|in:revenue,payments,sessions,clients,routers,platform_invoices', 'days' => 'nullable|integer|min:1|max:365', 'format' => 'nullable|in:json,csv', 'reseller_id' => 'nullable|integer', 'save' => 'nullable|boolean']);
        $result = FeatureService::report((int)($d['reseller_id'] ?? 0), $d['report'], ['days' => (int)($d['days'] ?? 30)]);
        if (($d['save'] ?? true) || ! empty($d['reseller_id'])) { FeatureService::saveReportRun(! empty($d['reseller_id']) ? (int)$d['reseller_id'] : null, $d['report'], $d['format'] ?? 'json', $result); }
        if (($d['format'] ?? 'json') === 'csv') {
            return response()->streamDownload(static function () use ($result) { $out = fopen('php://output', 'w'); fputcsv($out, $result['columns']); foreach ($result['rows'] as $r) { fputcsv($out, CsvSanitizer::row(array_map(static fn($c) => $r[$c] ?? '', $result['columns']))); } fclose($out); }, $d['report'].'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
        }
        return response()->json($result + ['runs' => DB::table('report_runs')->orderByDesc('id')->limit(10)->get()->map(static fn($r) => ['id' => (int)$r->id, 'report' => $r->report, 'rows' => (int)$r->rows, 'created_at' => $r->created_at, 'summary' => json_decode((string)$r->summary, true) ?: []])->all()]);
    }

    public function alertsEvaluate(Request $request)
    {
        $this->guard($request);
        return response()->json(['fired' => FeatureService::evaluateAlerts(), 'rules' => DB::table('alert_rules')->get()->map(static fn($r) => ['id' => (int)$r->id, 'metric' => $r->metric, 'operator' => $r->operator, 'threshold' => (float)$r->threshold, 'reseller_id' => $r->reseller_id, 'current' => FeatureService::alertValue($r->metric, $r->reseller_id ? (int)$r->reseller_id : null), 'last_fired_at' => $r->last_fired_at])->all()]);
    }

    public function onboarding(Request $request, int $resellerId)
    {
        $this->guard($request);
        abort_unless(DB::table('resellers')->where('id', $resellerId)->exists(), 404);
        return response()->json(FeatureService::onboarding($resellerId));
    }

    public function onboardingAll(Request $request)
    {
        $this->guard($request);
        return response()->json(['rows' => DB::table('resellers')->orderBy('name')->get(['id', 'name', 'status'])->map(static fn($r) => ['id' => (int)$r->id, 'name' => $r->name, 'status' => $r->status] + FeatureService::onboarding((int)$r->id))->all()]);
    }

    // ------------------------------------------------------------------------------ Audit hash chain
    public function auditChain(Request $request)
    {
        $this->guard($request);
        return response()->json(AuditHashChain::verify() + ['enabled' => (bool)PlatformSettings::value('security', 'audit_hash_chain', false)]);
    }

    public function auditChainRebuild(Request $request)
    {
        $this->guard($request);
        $n = AuditHashChain::rebuild();
        $this->audit($request, 'platform.audit_chain_rebuilt', 'audit_events', 'all', ['rows' => $n]);
        return response()->json(['rows' => $n] + AuditHashChain::verify());
    }

    // ------------------------------------------------------------------------------ Bulk operations
    public function bulk(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['action' => 'required|in:suspend,activate,extend_subscription,assign_plan,notify,require_2fa,send_email', 'ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'days' => 'nullable|integer|min:1|max:365', 'plan_id' => 'nullable|integer', 'title' => 'nullable|string|max:160', 'message' => 'nullable|string|max:5000', 'subject' => 'nullable|string|max:190']);
        $ok = 0; $failed = 0; $errors = [];
        foreach (array_unique(array_map('intval', $d['ids'])) as $id) {
            try {
                $r = DB::table('resellers')->where('id', $id)->first(); if (! $r) { throw new \RuntimeException('unknown reseller'); }
                switch ($d['action']) {
                    case 'suspend': DB::table('resellers')->where('id', $id)->update(['status' => 'suspended', 'updated_at' => now()]); break;
                    case 'activate': DB::table('resellers')->where('id', $id)->update(['status' => 'active', 'updated_at' => now()]); break;
                    case 'extend_subscription': $base = $r->subscription_ends_at && strtotime((string)$r->subscription_ends_at) > time() ? \Illuminate\Support\Carbon::parse($r->subscription_ends_at) : now(); DB::table('resellers')->where('id', $id)->update(['subscription_ends_at' => $base->addDays((int)($d['days'] ?? 30)), 'updated_at' => now()]); break;
                    case 'assign_plan': abort_unless($d['plan_id'], 422, 'plan_id required'); app(PlatformAdminController::class)->assignPlan($request->merge(['plan_id' => (int)$d['plan_id'], 'trial_days' => 0]), $id); break;
                    case 'notify': FeatureService::notifyReseller($id, 'info', $d['title'] ?? 'Notice from the platform team', $d['message'] ?? null, '/reseller/account'); break;
                    case 'require_2fa': FeatureService::updateResellerSecurity($id, ['require_2fa' => true], (int)$request->user()->id); break;
                    case 'send_email': $owner = DB::table('users')->where('email', '!=', '')->whereIn('id', DB::table('reseller_members')->where('reseller_id', $id)->where('role', 'owner')->pluck('user_id'))->first(); if ($owner) { Mail::raw($d['message'] ?? '', static fn($m) => $m->to($owner->email)->subject($d['subject'] ?? 'Message from the platform team')); } break;
                }
                $ok++;
            } catch (\Throwable $e) { $failed++; $errors[$id] = $e->getMessage(); }
        }
        $id = DB::table('bulk_operations')->insertGetId(['actor_id' => $request->user()->id, 'action' => $d['action'], 'target_type' => 'reseller', 'target_count' => count($d['ids']), 'succeeded' => $ok, 'failed' => $failed, 'summary' => json_encode(['errors' => $errors]), 'created_at' => now()]);
        $this->audit($request, 'platform.bulk_'.$d['action'], 'bulk_operation', $id, ['count' => count($d['ids']), 'ok' => $ok, 'failed' => $failed]);
        return response()->json(['id' => $id, 'succeeded' => $ok, 'failed' => $failed, 'errors' => $errors]);
    }

    public function bulkLog(Request $request)
    {
        $this->guard($request);
        return response()->json(['rows' => DB::table('bulk_operations')->orderByDesc('id')->limit(100)->get()->map(static fn($r) => ['id' => (int)$r->id, 'action' => $r->action, 'target_type' => $r->target_type, 'target_count' => (int)$r->target_count, 'succeeded' => (int)$r->succeeded, 'failed' => (int)$r->failed, 'summary' => json_decode((string)$r->summary, true) ?: [], 'created_at' => $r->created_at])->all()]);
    }

    // ------------------------------------------------------------------------------ Security overview: lockouts, sessions, API keys, allow-list, sandbox
    public function security(Request $request)
    {
        $this->guard($request);
        return response()->json([
            'settings' => PlatformSettings::get('security'),
            'lockouts' => DB::table('login_lockouts')->whereNotNull('locked_until')->where('locked_until', '>', now())->orderByDesc('locked_until')->limit(50)->get()->map(static fn($r) => ['id' => (int)$r->id, 'identifier' => $r->identifier, 'ip_address' => $r->ip_address, 'attempts' => (int)$r->attempts, 'locked_until' => $r->locked_until])->all(),
            'failed_logins_24h' => DB::table('login_events')->where('event', 'failed_login')->where('created_at', '>=', now()->subDay())->count(),
            'ip_bans' => DB::table('ip_bans')->count(),
            'flagged_callbacks_24h' => DB::table('webhook_events')->where('created_at', '>=', now()->subDay())->where('signature_valid', false)->count(),
            'api_keys' => DB::table('api_keys')->whereNull('revoked_at')->count(),
            'sessions' => DB::table('user_sessions')->whereNull('revoked_at')->count(),
            'chain' => AuditHashChain::verify(),
            'sandbox' => ['platform' => FeatureService::sandboxMode(), 'resellers' => DB::table('resellers')->where('sandbox_mode', true)->count(['id']), 'transactions' => DB::table('sandbox_transactions')->count()],
        ]);
    }

    public function loginEvents(Request $request)
    {
        $this->guard($request);
        $rows = DB::table('login_events')->when($request->query('user_id'), static fn($q) => $q->where('user_id', (int)$request->query('user_id')))->when($request->query('event'), static fn($q) => $q->where('event', (string)$request->query('event')))->orderByDesc('id')->limit(200)->get();
        $emails = DB::table('users')->pluck('email', 'id');
        return response()->json(['rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'user_id' => $r->user_id, 'user' => $emails[$r->user_id] ?? ($r->identifier ?? '—'), 'event' => $r->event, 'ip_address' => $r->ip_address, 'user_agent' => $r->user_agent, 'alert_sent' => (bool)$r->alert_sent, 'created_at' => $r->created_at])->all()]);
    }

    public function sessions(Request $request)
    {
        $this->guard($request);
        $emails = DB::table('users')->pluck('email', 'id');
        return response()->json(['rows' => DB::table('user_sessions')->whereNull('revoked_at')->orderByDesc('last_active_at')->limit(200)->get()->map(static fn($r) => ['id' => (int)$r->id, 'user_id' => (int)$r->user_id, 'user' => $emails[$r->user_id] ?? ('#'.$r->user_id), 'kind' => $r->kind, 'ip_address' => $r->ip_address, 'user_agent' => $r->user_agent, 'last_active_at' => $r->last_active_at, 'created_at' => $r->created_at])->all()]);
    }

    public function revokeSession(Request $request, int $id)
    {
        $this->guard($request);
        $row = DB::table('user_sessions')->where('id', $id)->first(); abort_unless($row, 404);
        DB::table('user_sessions')->where('id', $id)->update(['revoked_at' => now()]);
        if ($row->token_id) { DB::table('personal_access_tokens')->where('id', $row->token_id)->delete(); }
        $this->audit($request, 'auth.session_revoked', 'user_session', $id, ['user_id' => (int)$row->user_id]);
        return response()->json(['revoked' => $id]);
    }

    public function unlock(Request $request, int $id)
    {
        $this->guard($request);
        DB::table('login_lockouts')->where('id', $id)->update(['locked_until' => null, 'attempts' => 0]);
        $this->audit($request, 'auth.lockout_cleared', 'login_lockouts', $id, []);
        return response()->json(['unlocked' => $id]);
    }

    public function apiKeys(Request $request)
    {
        $this->guard($request);
        $names = DB::table('resellers')->pluck('name', 'id');
        return response()->json(['rows' => DB::table('api_keys')->orderByDesc('id')->limit(300)->get()->map(static fn($r) => ['id' => (int)$r->id, 'reseller_id' => (int)$r->reseller_id, 'reseller' => $names[$r->reseller_id] ?? ('#'.$r->reseller_id), 'name' => $r->name, 'prefix' => $r->prefix, 'abilities' => json_decode((string)($r->abilities ?? 'null'), true) ?: [], 'rate_limit' => (int)$r->rate_limit, 'last_used_at' => $r->last_used_at, 'expires_at' => $r->expires_at, 'revoked_at' => $r->revoked_at, 'created_at' => $r->created_at])->all()]);
    }

    public function revokeApiKey(Request $request, int $id)
    {
        $this->guard($request);
        $row = DB::table('api_keys')->where('id', $id)->first(); abort_unless($row, 404);
        DB::table('api_keys')->where('id', $id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 'api_key.revoked', 'api_key', $id, ['reseller_id' => (int)$row->reseller_id]);
        return response()->json(['revoked' => $id]);
    }

    // ------------------------------------------------------------------------------ Refunds (all resellers), themes, currency, status page, e-mail previews, retention
    public function refunds(Request $request)
    {
        $this->guard($request);
        $names = DB::table('resellers')->pluck('name', 'id');
        $rows = DB::table('refunds')->orderByDesc('id')->limit(300)->get();
        return response()->json(['rows' => $rows->map(static fn($r) => ['id' => (int)$r->id, 'reseller_id' => (int)$r->reseller_id, 'reseller' => $names[$r->reseller_id] ?? ('#'.$r->reseller_id), 'billing_payment_id' => (int)$r->billing_payment_id, 'amount_minor' => (int)$r->amount_minor, 'reason' => $r->reason, 'status' => $r->status, 'processed_at' => $r->processed_at, 'created_at' => $r->created_at])->all()]);
    }

    public function refundProcess(Request $request, int $id)
    {
        $this->guard($request);
        $d = $request->validate(['decision' => 'required|in:approve,reject']);
        $row = DB::table('refunds')->where('id', $id)->first(); abort_unless($row, 404);
        $result = FeatureService::processRefund((int)$row->reseller_id, $id, (int)$request->user()->id, $d['decision']);
        return response()->json($result);
    }

    public function themes(Request $request)
    {
        $this->guard($request);
        $published = DB::table('theme_publications')->get()->keyBy('template');
        $all = array_map(static function ($t) use ($published) {
            $p = $published[$t['id']] ?? null;
            return ['id' => $t['id'], 'layout' => $t['layout'], 'skin' => $t['skin'], 'name' => $t['name'], 'description' => $t['description'] ?? '', 'preview' => '/hotspot/preview/'.$t['id'],
                'marketplace_name' => $p?->name ?? $t['name'], 'available' => $p ? (bool)$p->enabled : true, 'featured' => (bool)($p?->featured ?? false), 'notes' => $p?->notes, 'published_at' => $p?->published_at];
        }, HotspotTemplates::all());
        return response()->json(['templates' => $all, 'publications' => array_values($published->map(static fn($p) => (array)$p)->all())]);
    }

    public function convert(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['amount_minor' => 'required|integer', 'from' => 'required|string|size:3', 'to' => 'required|string|size:3']);
        $out = FeatureService::convert((int)$d['amount_minor'], strtoupper($d['from']), strtoupper($d['to']));
        return response()->json(['from' => strtoupper($d['from']), 'to' => strtoupper($d['to']), 'amount_minor' => (int)$d['amount_minor'], 'converted_minor' => $out, 'rate' => $out === null ? null : $out / max(1, (int)$d['amount_minor'])]);
    }

    public function statusPage(Request $request)
    {
        $this->guard($request);
        return response()->json((new PortalExtensionsController())->statusData(true));
    }

    public function emailSend(Request $request, int $id)
    {
        $this->guard($request);
        $row = DB::table('email_previews')->where('id', $id)->first(); abort_unless($row, 404);
        abort_unless((bool)filter_var((string)$row->recipient, FILTER_VALIDATE_EMAIL), 422, 'Recipient must be a valid e-mail address.');
        try { Mail::raw((string)$row->body, static fn($m) => $m->to($row->recipient)->subject((string)$row->subject)); $status = 'sent'; }
        catch (\Throwable $e) { $status = 'failed'; }
        DB::table('email_previews')->where('id', $id)->update(['status' => $status, 'sent_at' => now()]);
        $this->audit($request, 'platform.email_preview_'.$status, 'email_preview', $id, []);
        return response()->json(['id' => $id, 'status' => $status]);
    }

    public function retentionPurge(Request $request, RetentionService $retention)
    {
        $this->guard($request);
        $result = $retention->purge();
        $this->audit($request, 'platform.retention_purged', 'retention', 'now', $result);
        return response()->json(['policy' => $retention->policy(), 'purged' => $result]);
    }

    public function sandboxTransactions(Request $request)
    {
        $this->guard($request);
        return response()->json(['rows' => DB::table('sandbox_transactions')->orderByDesc('id')->limit(200)->get()->map(static fn($r) => ['id' => (int)$r->id, 'reseller_id' => (int)$r->reseller_id, 'provider' => $r->provider, 'reference' => $r->reference, 'amount_minor' => (int)$r->amount_minor, 'status' => $r->status, 'created_at' => $r->created_at])->all()]);
    }
}
