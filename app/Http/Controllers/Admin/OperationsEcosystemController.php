<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ComplianceDocument;
use App\Models\DsarRequest;
use App\Models\FraudRiskList;
use App\Models\FraudRule;
use App\Models\ReferralPayout;
use App\Models\ReferralTier;
use App\Models\SupportTemplate;
use App\Models\SupportTicket;
use App\Services\ScamScannerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin Consoles for Part 6 Parts 37, 38 & 39 */
class OperationsEcosystemController extends Controller
{
    public function supportOps(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));
        $q = trim((string) $request->query('q', ''));
        $assigned = trim((string) $request->query('assigned', ''));

        $tickets = SupportTicket::query()
            ->with('user')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($priority !== '', fn ($query) => $query->where('priority', $priority))
            ->when($assigned === 'mine', fn ($query) => $query->where('assigned_admin_id', $request->user()?->id))
            ->when($assigned === 'unassigned', fn ($query) => $query->whereNull('assigned_admin_id'))
            ->when($q !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->where('ticket_no', 'like', "%{$q}%")
                ->orWhere('subject', 'like', "%{$q}%")
                ->orWhere('message', 'like', "%{$q}%")))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $ticketCounts = [
            'open' => SupportTicket::query()->where('status', 'open')->count(),
            'in_progress' => SupportTicket::query()->where('status', 'in_progress')->count(),
            'waiting_user' => SupportTicket::query()->where('status', 'waiting_user')->count(),
            'resolved' => SupportTicket::query()->whereIn('status', ['resolved', 'closed'])->count(),
            'mine' => SupportTicket::query()->where('assigned_admin_id', $request->user()?->id)->whereIn('status', ['open', 'in_progress', 'waiting_user'])->count(),
        ];

        $templates = SupportTemplate::query()->orderBy('category')->orderBy('title')->get();

        return view('admin.ops.support', compact('tickets', 'templates', 'ticketCounts', 'status', 'priority', 'q', 'assigned'));
    }

    public function assignTicket(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $ticket->update([
            'assigned_admin_id' => $request->user()->id,
            'status' => $ticket->status === 'open' ? 'in_progress' : $ticket->status,
        ]);

        return back()->with('success', "Ticket {$ticket->ticket_no} assigned to {$request->user()->name}.");
    }

    public function resolveTicket(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['reply_body' => 'nullable|string|max:3000', 'status' => 'required|in:open,in_progress,waiting_user,resolved,closed']);
        $replies = (array) ($ticket->replies_json ?? []);
        if (! empty($data['reply_body'])) {
            $replies[] = [
                'author' => $request->user()->name,
                'is_admin' => true,
                'body' => trim($data['reply_body']),
                'at' => now()->toIso8601String(),
            ];
        }
        $ticket->update([
            'status' => $data['status'],
            'assigned_admin_id' => $request->user()->id,
            'replies_json' => $replies,
            'first_responded_at' => $ticket->first_responded_at ?? now(),
            'resolved_at' => in_array($data['status'], ['resolved', 'closed'], true) ? now() : null,
        ]);

        return back()->with('success', "Ticket {$ticket->ticket_no} updated to {$data['status']}.");
    }

    public function fraudOps(Request $request, ScamScannerService $scanner): View
    {
        $rules = FraudRule::query()->orderByDesc('risk_weight')->get();
        $riskList = FraudRiskList::query()->where('is_active', true)->latest()->paginate(15);
        $scanResult = null;
        if ($request->filled('scan_text') || $request->filled('scan_phone') || $request->filled('scan_email') || $request->filled('scan_ip') || $request->filled('scan_domain')) {
            $scanResult = $scanner->scan(
                (string) $request->query('scan_text', ''),
                (string) $request->query('scan_target', 'all'),
                [
                    'phone' => $request->query('scan_phone'),
                    'email' => $request->query('scan_email'),
                    'ip' => $request->query('scan_ip'),
                    'domain' => $request->query('scan_domain'),
                ]
            );
        }

        return view('admin.ops.fraud', compact('rules', 'riskList', 'scanResult'));
    }

    public function storeRiskList(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'list_type' => 'required|in:blacklist,watchlist,whitelist',
            'entity_type' => 'required|in:phone,email,ip,domain,url,id_number',
            'entity_value' => 'required|string|max:160',
            'reason' => 'nullable|string|max:255',
        ]);
        FraudRiskList::query()->create(array_merge($data, ['added_by' => $request->user()->id, 'is_active' => true]));

        return back()->with('success', "Added {$data['entity_value']} to {$data['list_type']}.");
    }

    public function toggleFraudRule(FraudRule $rule): RedirectResponse
    {
        $rule->update(['is_active' => ! $rule->is_active]);

        return back()->with('success', "Fraud rule {$rule->code} updated.");
    }

    public function complianceDsar(): View
    {
        $docs = ComplianceDocument::query()->orderBy('id')->get();
        $dsar = DsarRequest::query()->with('user')->latest()->paginate(15);

        return view('admin.ops.compliance', compact('docs', 'dsar'));
    }

    public function updateDsar(Request $request, DsarRequest $dsar): RedirectResponse
    {
        $data = $request->validate([
            'status' => 'required|in:pending,in_review,completed,rejected',
            'admin_notes' => 'nullable|string|max:1000',
        ]);
        $dsar->update([
            'status' => $data['status'],
            'admin_notes' => $data['admin_notes'] ?? $dsar->admin_notes,
            'processed_by' => $request->user()->id,
            'completed_at' => $data['status'] === 'completed' ? now() : null,
        ]);

        return back()->with('success', "DSAR {$dsar->reference} marked {$data['status']}.");
    }

    public function affiliates(): View
    {
        $tiers = ReferralTier::query()->orderBy('sort_order')->get();
        $payouts = ReferralPayout::query()->with('user')->latest()->paginate(15);

        return view('admin.ops.affiliates', compact('tiers', 'payouts'));
    }

    public function approvePayout(Request $request, ReferralPayout $payout): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:approved,paid,rejected', 'external_ref' => 'nullable|string|max:80']);
        $payout->update([
            'status' => $data['status'],
            'external_ref' => $data['external_ref'] ?? $payout->external_ref,
            'approved_by' => $request->user()->id,
            'paid_at' => $data['status'] === 'paid' ? now() : null,
        ]);

        return back()->with('success', "Payout {$payout->reference} marked {$data['status']}.");
    }

}
