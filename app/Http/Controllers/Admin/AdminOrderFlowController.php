<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Orders\FulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

/**
 * Admin order-flow centre: order list/detail with full status history,
 * fulfillment ledger with dead-letter inspection and manual retry.
 */
final class AdminOrderFlowController extends Controller
{
    public function index(Request $request): View
    {
        $query = DB::table('remitova_orders')
            ->leftJoin('users', 'users.id', '=', 'remitova_orders.user_id')
            ->select('remitova_orders.*', 'users.name as client_name', 'users.email as client_email')
            ->orderByDesc('remitova_orders.id');

        if ($request->filled('status')) {
            $query->where('remitova_orders.status', (string) $request->input('status'));
        }
        if ($request->filled('q')) {
            $needle = '%'.trim((string) $request->input('q')).'%';
            $query->where(function ($q) use ($needle) {
                $q->where('remitova_orders.number', 'like', $needle)
                    ->orWhere('users.email', 'like', $needle)
                    ->orWhere('users.name', 'like', $needle);
            });
        }

        $orders = $query->paginate(25)->withQueryString();
        $selected = null;
        $items = collect();
        $history = collect();
        $fulfillments = collect();
        $invoices = collect();

        $selectedId = (int) $request->input('order', 0);
        if ($selectedId > 0) {
            $selected = DB::table('remitova_orders')
                ->leftJoin('users', 'users.id', '=', 'remitova_orders.user_id')
                ->select('remitova_orders.*', 'users.name as client_name', 'users.email as client_email')
                ->where('remitova_orders.id', $selectedId)->first();
            if ($selected) {
                $items = DB::getSchemaBuilder()->hasTable('remitova_order_items')
                    ? DB::table('remitova_order_items')->where('order_id', $selected->id)->orderBy('id')->get()
                    : collect();
                $history = DB::getSchemaBuilder()->hasTable('remitova_order_status_history')
                    ? DB::table('remitova_order_status_history')->where('order_id', $selected->id)->orderBy('id')->get()
                    : collect();
                $fulfillments = DB::getSchemaBuilder()->hasTable('remitova_order_fulfillments')
                    ? DB::table('remitova_order_fulfillments')->where('order_id', $selected->id)->orderBy('id')->get()
                    : collect();
                $invoices = DB::table('remitova_invoices')->where('order_id', $selected->id)->orderBy('id')->get();
            }
        }

        $deadLetters = DB::getSchemaBuilder()->hasTable('remitova_order_fulfillments')
            ? DB::table('remitova_order_fulfillments')->whereIn('status', ['dead_letter', 'failed', 'retrying'])
                ->orderByDesc('updated_at')->limit(15)->get()
            : collect();

        $statusCounts = DB::table('remitova_orders')->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')->orderBy('status')->get();

        return view('admin.remitova.orders', [
            'orders' => $orders,
            'selected' => $selected,
            'items' => $items,
            'history' => $history,
            'fulfillments' => $fulfillments,
            'invoices' => $invoices,
            'deadLetters' => $deadLetters,
            'statusCounts' => $statusCounts,
            'statusFilter' => (string) $request->input('status', ''),
            'search' => (string) $request->input('q', ''),
        ]);
    }

    /** Manual retry of a failed/dead-lettered fulfillment row (doc Part 5 admin recovery). */
    public function retryFulfillment(Request $request, int $fulfillment): RedirectResponse
    {
        $row = FulfillmentService::retryManually($fulfillment, (int) $request->user()?->id);
        if (! $row) {
            return back()->with('error', 'That fulfillment is already completed or does not exist.');
        }

        match ((string) $row->type) {
            'hosting_provision' => \App\Jobs\ProvisionPaidHostingOrder::dispatch((int) $row->order_id),
            'domain_register' => \App\Jobs\ProvisionPaidDomainOrder::dispatch((int) $row->order_id),
            default => null,
        };

        return back()->with('success', 'Fulfillment re-queued for order #'.$row->order_id.'.');
    }
}
