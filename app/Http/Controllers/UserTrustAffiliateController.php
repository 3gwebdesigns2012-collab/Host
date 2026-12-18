<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\ComplianceDocument;
use App\Models\DsarRequest;
use App\Models\FormDraft;
use App\Models\SupportTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Authenticated user workflows for support tickets and privacy requests. */
class UserTrustAffiliateController extends Controller
{
    public function tickets(Request $request): View
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(12);

        return view('account.support-tickets', compact('tickets'));
    }

    public function storeTicket(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => 'required|in:billing,service_orders,projects,hosting_domains,security,privacy,technical,general',
            'priority' => 'required|in:low,normal,high,urgent',
            'subject' => 'required|string|max:190',
            'message' => 'required|string|min:10|max:4000',
        ]);

        $slaHours = match ($data['priority']) {
            'urgent' => 2,
            'high' => 6,
            'normal' => 24,
            default => 48,
        };

        $no = 'TKT-'.date('Ymd').'-'.strtoupper(Str::random(5));
        SupportTicket::query()->create([
            'ticket_no' => $no,
            'user_id' => $request->user()->id,
            'category' => $data['category'],
            'priority' => $data['priority'],
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
            'status' => 'open',
            'sla_hours' => $slaHours,
            'sla_due_at' => now()->addHours($slaHours),
            'replies_json' => [],
        ]);

        app(\App\Services\NotificationTriggerService::class)->fire('support_ticket_received', $request->user(), [
            'ticket_number' => $no,
            'category' => str_replace('_', ' ', $data['category']),
            'subject' => trim($data['subject']),
            'url' => url('/support-tickets'),
            'action_label' => 'View support request',
        ]);

        return back()->with('success', "Support request {$no} opened (response target: {$slaHours} hrs).");
    }

    public function replyTicket(Request $request, SupportTicket $ticket): RedirectResponse
    {
        if ((int) $ticket->user_id !== (int) $request->user()->id && ! $request->user()->isAdmin()) {
            abort(403);
        }
        $data = $request->validate(['body' => 'required|string|min:2|max:3000']);
        $replies = (array) ($ticket->replies_json ?? []);
        $replies[] = [
            'author' => $request->user()->name,
            'is_admin' => $request->user()->isAdmin(),
            'body' => trim($data['body']),
            'at' => now()->toIso8601String(),
        ];
        $ticket->update([
            'replies_json' => $replies,
            'status' => $request->user()->isAdmin() ? 'waiting_user' : 'open',
            'first_responded_at' => $request->user()->isAdmin() ? ($ticket->first_responded_at ?? now()) : $ticket->first_responded_at,
        ]);

        return back()->with('success', 'Reply added to ticket '.$ticket->ticket_no.'.');
    }

    public function privacyDsar(Request $request): View
    {
        $requests = DsarRequest::query()->where('user_id', $request->user()->id)->latest()->get();
        $docs = ComplianceDocument::query()->where('is_published', true)->orderBy('id')->get();

        return view('account.privacy-dsar', compact('requests', 'docs'));
    }

    public function downloadPersonalDataJson(Request $request): Response
    {
        $u = $request->user();
        $payload = [
            'exported_at' => now()->toIso8601String(),
            'legal_basis' => 'Kenya Data Protection Act 2019 (Section 26 Right of Access) & GDPR Art. 15/20',
            'profile' => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => $u->role,
                'account_category' => $u->account_category,
                'county' => $u->county,
                'created_at' => $u->created_at?->toIso8601String(),
            ],
            'orders' => DB::table('remitova_orders')->where('user_id', $u->id)->get(['number', 'status', 'subtotal', 'tax_total', 'total', 'currency', 'created_at'])->toArray(),
            'invoices' => DB::table('remitova_invoices')->where('user_id', $u->id)->get(['number', 'status', 'total', 'amount_paid', 'currency', 'issued_at', 'due_at'])->toArray(),
            'transactions' => DB::table('remitova_transactions')->where('user_id', $u->id)->get(['gateway_reference', 'gateway', 'amount', 'currency', 'status', 'created_at'])->toArray(),
            'project_briefs' => DB::table('remitova_project_briefs')->where('user_id', $u->id)->get(['project_type', 'title', 'status', 'estimated_budget', 'currency', 'created_at'])->toArray(),
            'support_tickets' => DB::table('remitova_tickets')->where('user_id', $u->id)->get(['number', 'department', 'subject', 'status', 'created_at'])->toArray(),
            'saved_drafts_count' => FormDraft::query()->where('user_id', $u->id)->count(),
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="my-data-export-'.$u->id.'-'.date('Ymd').'.json"',
        ]);
    }

    public function storeDsarRequest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'request_type' => 'required|in:export,deletion,rectification,restriction',
            'reason' => 'nullable|string|max:1000',
        ]);

        $ref = 'DSAR-'.date('Ymd').'-'.strtoupper(Str::random(5));
        DsarRequest::query()->create([
            'reference' => $ref,
            'user_id' => $request->user()->id,
            'request_type' => $data['request_type'],
            'status' => 'pending',
            'reason' => $data['reason'] ?? null,
            'due_at' => now()->addDays(14),
        ]);

        return back()->with('success', "DSAR request {$ref} logged. Our DPO will fulfill within the 14-day KDPA 2019 window.");
    }


}
