<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * WHMCS-style action API (`/api.php`).
 *
 * Server-to-server integration endpoint: `action` + `identifier` + `secret`,
 * mirroring WHMCS localAPI semantics. The identifier/secret pair lives in the
 * `api.action_identifier` / `api.action_secret` settings (group `api`) and is
 * rotated from Admin → Settings. Optional IP allowlist: `api.action_ip_allowlist`.
 *
 * Supported commands (WHMCS parity ledger — docs/WHMCS_PARITY_ROADMAP.md):
 *   GetClients, GetClientsDetails, GetInvoices, GetInvoice, GetTransactions,
 *   GetOrders, GetOrder, GetClientsProducts, GetDomains, GetEntitlements,
 *   AddOrder, OpenTicket, SendEmail.
 *   The six read commands GetOrders/GetOrder/GetInvoice/GetClientsProducts/
 *   GetDomains/GetEntitlements are customer-scoped: `clientid` is required and
 *   only that client's records are ever returned.
 *
 * Responses always use `{"result":"success"|"error", ...}` like localAPI.
 */
class RemitovaActionApiController extends Controller
{
    /**
     * WHMCS parity: localAPI answers with HTTP 200 in every case; the caller
     * inspects `result`. Keep this contract so WHMCS-shaped clients just work.
     */
    public function handle(Request $request): JsonResponse
    {
        $identifier = (string) $request->input('identifier', '');
        $secret = (string) $request->input('secret', '');
        $expectedIdentifier = (string) Setting::getValue('api.action_identifier', '');
        $expectedSecret = (string) Setting::getValue('api.action_secret', '');

        if ($expectedIdentifier === '' || $expectedSecret === ''
            || ! hash_equals($expectedIdentifier, $identifier)
            || ! hash_equals($expectedSecret, $secret)) {
            return $this->error('Authentication Error', 'authentication');
        }

        $allowlist = trim((string) Setting::getValue('api.action_ip_allowlist', ''));
        if ($allowlist !== '') {
            $allowed = array_values(array_filter(array_map('trim', explode(',', $allowlist))));
            if ($allowed !== [] && ! in_array((string) $request->ip(), $allowed, true)) {
                return $this->error('IP Not Allowed', 'forbidden');
            }
        }

        $action = (string) $request->input('action', '');

        return match ($action) {
            'GetClients' => $this->getClients($request),
            'GetClientsDetails' => $this->getClientsDetails($request),
            'GetInvoices' => $this->getInvoices($request),
            'GetInvoice' => $this->getInvoice($request),
            'GetTransactions' => $this->getTransactions($request),
            'GetOrders' => $this->getOrders($request),
            'GetOrder' => $this->getOrder($request),
            'GetClientsProducts' => $this->getClientsProducts($request),
            'GetDomains' => $this->getDomains($request),
            'GetEntitlements' => $this->getEntitlements($request),
            'AddOrder' => $this->addOrder($request),
            'OpenTicket' => $this->openTicket($request),
            'SendEmail' => $this->sendEmail($request),
            default => $this->error('Unknown or missing action: '.Str::limit($action, 40), 'invalidaction'),
        };
    }

    private function error(string $message, string $code = 'error'): JsonResponse
    {
        return response()->json([
            'result' => 'error',
            'errorcode' => $code,
            'message' => $message,
        ]);
    }

    private function success(array $payload): JsonResponse
    {
        return response()->json(array_merge(['result' => 'success'], $payload));
    }

    private function limit(Request $request, int $default = 25, int $max = 200): int
    {
        return max(1, min($max, (int) $request->input('limit', $default)));
    }

    private function getClients(Request $request): JsonResponse
    {
        $query = User::query()->orderBy('id');
        if ($request->filled('search')) {
            $needle = '%'.$request->input('search').'%';
            $query->where(function ($q) use ($needle) {
                $q->where('email', 'like', $needle)->orWhere('name', 'like', $needle);
            });
        }

        $clients = $query->skip(max(0, (int) $request->input('start', 0)))
            ->take($this->limit($request))
            ->get(['id', 'name', 'email', 'phone', 'role', 'status', 'created_at']);

        return $this->success([
            'totalresults' => $clients->count(),
            'clients' => $clients->map(fn (User $u) => $this->clientPayload($u))->values()->all(),
        ]);
    }

    private function getClientsDetails(Request $request): JsonResponse
    {
        $query = User::query();
        if ($request->filled('clientid')) {
            $query->where('id', (int) $request->input('clientid'));
        } elseif ($request->filled('email')) {
            $query->whereRaw('LOWER(email) = ?', [strtolower((string) $request->input('email'))]);
        } else {
            return $this->error('Missing Parameters: clientid or email required', 'missingparams');
        }

        $user = $query->first();
        if ($user === null) {
            return $this->error('Client Not Found', 'nonexistingclient');
        }

        return $this->success(['client' => $this->clientPayload($user)]);
    }

    private function clientPayload(User $user): array
    {
        $nameParts = preg_split('/\s+/', trim((string) $user->name), 2) ?: [''];
        $payload = [
            'id' => (int) $user->id,
            'firstname' => $nameParts[0] ?? '',
            'lastname' => $nameParts[1] ?? '',
            'fullname' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'status' => $user->status ?? 'active',
            'role' => $user->role ?? 'user',
            'created_at' => (string) optional($user->created_at)->toDateTimeString(),
        ];
        if (array_key_exists('is_verified', $user->getAttributes())) {
            $payload['is_verified'] = (bool) $user->is_verified;
        }

        return $payload;
    }

    private function getInvoices(Request $request): JsonResponse
    {
        $query = DB::table('remitova_invoices')->orderByDesc('id');
        if ($request->filled('clientid')) {
            $query->where('user_id', (int) $request->input('clientid'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $invoices = $query->skip(max(0, (int) $request->input('start', 0)))
            ->take($this->limit($request))
            ->get();

        return $this->success([
            'totalresults' => $invoices->count(),
            'invoices' => $invoices->map(fn ($inv) => [
                'id' => (int) $inv->id,
                'invoicenum' => $inv->number,
                'clientid' => $inv->user_id !== null ? (int) $inv->user_id : null,
                'date' => $inv->issued_at,
                'duedate' => $inv->due_at,
                'status' => $inv->status,
                'subtotal' => (float) $inv->subtotal,
                'tax' => (float) $inv->tax_total,
                'total' => (float) $inv->total,
                'amountpaid' => (float) $inv->amount_paid,
                'currency' => $inv->currency,
            ])->values()->all(),
        ]);
    }

    /** Customer-scoped order list: only the requested client's orders are returned. */
    private function getOrders(Request $request): JsonResponse
    {
        $clientId = (int) $request->input('clientid', 0);
        if ($clientId <= 0 || User::query()->find($clientId) === null) {
            return $this->error('Missing or invalid Parameters: clientid required', 'missingparams');
        }
        $query = DB::table('remitova_orders')->where('user_id', $clientId)->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        $orders = $query->skip(max(0, (int) $request->input('start', 0)))
            ->take($this->limit($request))
            ->get();

        $histories = DB::getSchemaBuilder()->hasTable('remitova_order_status_history')
            ? DB::table('remitova_order_status_history')->whereIn('order_id', $orders->pluck('id'))->orderBy('id')->get()->groupBy('order_id')
            : collect();

        return $this->success([
            'totalresults' => $orders->count(),
            'orders' => $orders->map(fn ($order) => [
                'orderid' => (int) $order->id,
                'ordernumber' => $order->number,
                'clientid' => (int) $order->user_id,
                'status' => $order->status,
                'source' => $order->source ?? null,
                'subtotal' => (float) $order->subtotal,
                'tax' => (float) $order->tax_total,
                'total' => (float) $order->total,
                'currency' => $order->currency,
                'date' => (string) $order->created_at,
                'paid_at' => $order->paid_at ?? null,
                'activated_at' => $order->activated_at ?? null,
                'cancelled_at' => $order->cancelled_at ?? null,
                'statushistory' => ($histories[$order->id] ?? collect())->map(fn ($hop) => [
                    'from' => $hop->from_status,
                    'to' => $hop->to_status,
                    'actor_type' => $hop->actor_type,
                    'reason' => $hop->reason,
                    'created_at' => (string) $hop->created_at,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    /** Customer-scoped single order with line items and full status history. */
    private function getOrder(Request $request): JsonResponse
    {
        $clientId = (int) $request->input('clientid', 0);
        $orderId = (int) $request->input('orderid', 0);
        if ($clientId <= 0 || $orderId <= 0) {
            return $this->error('Missing Parameters: clientid and orderid required', 'missingparams');
        }
        $order = DB::table('remitova_orders')->where('id', $orderId)->where('user_id', $clientId)->first();
        if (! $order) {
            return $this->error('Order Not Found', 'missingparams');
        }
        $items = DB::getSchemaBuilder()->hasTable('remitova_order_items')
            ? DB::table('remitova_order_items')->where('order_id', $order->id)->orderBy('id')->get()
            : collect();
        $history = DB::getSchemaBuilder()->hasTable('remitova_order_status_history')
            ? DB::table('remitova_order_status_history')->where('order_id', $order->id)->orderBy('id')->get()
            : collect();
        $invoices = DB::table('remitova_invoices')->where('order_id', $order->id)->get(['id', 'number', 'status', 'total', 'amount_paid', 'currency', 'due_at']);
        $fulfillments = DB::getSchemaBuilder()->hasTable('remitova_order_fulfillments')
            ? DB::table('remitova_order_fulfillments')->where('order_id', $order->id)->get(['id', 'type', 'status', 'attempts', 'next_retry_at', 'last_error'])
            : collect();

        return $this->success([
            'orderid' => (int) $order->id,
            'ordernumber' => $order->number,
            'clientid' => (int) $order->user_id,
            'status' => $order->status,
            'source' => $order->source ?? null,
            'subtotal' => (float) $order->subtotal,
            'tax' => (float) $order->tax_total,
            'total' => (float) $order->total,
            'currency' => $order->currency,
            'date' => (string) $order->created_at,
            'paid_at' => $order->paid_at ?? null,
            'activated_at' => $order->activated_at ?? null,
            'items' => $items->map(fn ($item) => [
                'description' => $item->description,
                'product_type' => $item->product_type,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'amount' => (float) $item->amount,
                'currency' => $item->currency,
            ])->values()->all(),
            'invoices' => $invoices->map(fn ($inv) => [
                'invoiceid' => (int) $inv->id,
                'invoicenum' => $inv->number,
                'status' => $inv->status,
                'total' => (float) $inv->total,
                'amountpaid' => (float) $inv->amount_paid,
                'currency' => $inv->currency,
                'duedate' => $inv->due_at,
            ])->values()->all(),
            'fulfillments' => $fulfillments->map(fn ($ful) => [
                'id' => (int) $ful->id,
                'type' => $ful->type,
                'status' => $ful->status,
                'attempts' => (int) $ful->attempts,
                'next_retry_at' => $ful->next_retry_at,
                'last_error' => $ful->last_error,
            ])->values()->all(),
            'statushistory' => $history->map(fn ($hop) => [
                'from' => $hop->from_status,
                'to' => $hop->to_status,
                'actor_type' => $hop->actor_type,
                'actor_label' => $hop->actor_label,
                'reason' => $hop->reason,
                'created_at' => (string) $hop->created_at,
            ])->values()->all(),
        ]);
    }

    /** Customer-scoped single invoice including its immutable lines. */
    private function getInvoice(Request $request): JsonResponse
    {
        $clientId = (int) $request->input('clientid', 0);
        $invoiceId = (int) $request->input('invoiceid', 0);
        if ($clientId <= 0 || $invoiceId <= 0) {
            return $this->error('Missing Parameters: clientid and invoiceid required', 'missingparams');
        }
        $invoice = DB::table('remitova_invoices')->where('id', $invoiceId)->where('user_id', $clientId)->first();
        if (! $invoice) {
            return $this->error('Invoice Not Found', 'missingparams');
        }
        $transactions = DB::table('remitova_transactions')->where('invoice_id', $invoice->id)
            ->where('user_id', $clientId)->get();

        return $this->success([
            'invoiceid' => (int) $invoice->id,
            'invoicenum' => $invoice->number,
            'clientid' => (int) $invoice->user_id,
            'orderid' => $invoice->order_id !== null ? (int) $invoice->order_id : null,
            'status' => $invoice->status,
            'date' => $invoice->issued_at,
            'duedate' => $invoice->due_at,
            'subtotal' => (float) $invoice->subtotal,
            'tax' => (float) $invoice->tax_total,
            'total' => (float) $invoice->total,
            'amountpaid' => (float) $invoice->amount_paid,
            'currency' => $invoice->currency,
            'lines' => json_decode((string) $invoice->lines, true) ?: [],
            'transactions' => $transactions->map(fn ($tx) => [
                'id' => (int) $tx->id,
                'gateway' => $tx->gateway,
                'gateway_reference' => $tx->gateway_reference,
                'amount' => (float) $tx->amount,
                'currency' => $tx->currency,
                'status' => $tx->status,
                'date' => (string) $tx->created_at,
            ])->values()->all(),
        ]);
    }

    /** Customer-scoped service products (WHMCS GetClientsProducts parity). */
    private function getClientsProducts(Request $request): JsonResponse
    {
        $clientId = (int) $request->input('clientid', 0);
        if ($clientId <= 0 || User::query()->find($clientId) === null) {
            return $this->error('Missing or invalid Parameters: clientid required', 'missingparams');
        }
        $query = DB::table('remitova_service_instances')
            ->leftJoin('remitova_servers', 'remitova_servers.id', '=', 'remitova_service_instances.server_id')
            ->where('remitova_service_instances.user_id', $clientId)
            ->select('remitova_service_instances.*', 'remitova_servers.module as server_module', 'remitova_servers.name as server_name')
            ->orderByDesc('remitova_service_instances.id');
        if ($request->filled('status')) {
            $query->where('remitova_service_instances.status', (string) $request->input('status'));
        }
        $products = $query->skip(max(0, (int) $request->input('start', 0)))->take($this->limit($request))->get();

        return $this->success([
            'totalresults' => $products->count(),
            'products' => $products->map(fn ($product) => [
                'serviceid' => (int) $product->id,
                'orderid' => $product->order_id !== null ? (int) $product->order_id : null,
                'clientid' => (int) $product->user_id,
                'name' => $product->name,
                'domain' => $product->domain,
                'status' => $product->status,
                'billing_cycle' => $product->billing_cycle,
                'amount' => (float) $product->amount,
                'currency' => $product->currency,
                'next_due_at' => $product->next_due_at,
                'server_module' => $product->server_module,
                'server_name' => $product->server_name,
            ])->values()->all(),
        ]);
    }

    /** Customer-scoped domain portfolio. */
    private function getDomains(Request $request): JsonResponse
    {
        $clientId = (int) $request->input('clientid', 0);
        if ($clientId <= 0 || User::query()->find($clientId) === null) {
            return $this->error('Missing or invalid Parameters: clientid required', 'missingparams');
        }
        $query = DB::table('remitova_domains')->where('user_id', $clientId)->orderByDesc('id');
        if ($request->filled('domain')) {
            $query->where('domain', strtolower((string) $request->input('domain')));
        }
        $domains = $query->skip(max(0, (int) $request->input('start', 0)))->take($this->limit($request))->get();

        return $this->success([
            'totalresults' => $domains->count(),
            'domains' => $domains->map(fn ($domain) => [
                'domain' => $domain->domain,
                'orderid' => $domain->order_id !== null ? (int) $domain->order_id : null,
                'registrar' => $domain->registrar,
                'status' => $domain->status,
                'registered_at' => $domain->registered_at,
                'expires_at' => $domain->expires_at,
                'auto_renew' => (bool) $domain->auto_renew,
                'locked' => (bool) $domain->locked,
            ])->values()->all(),
        ]);
    }

    /** Customer-scoped digital entitlements (downloads, licenses, credits). */
    private function getEntitlements(Request $request): JsonResponse
    {
        $clientId = (int) $request->input('clientid', 0);
        if ($clientId <= 0 || User::query()->find($clientId) === null) {
            return $this->error('Missing or invalid Parameters: clientid required', 'missingparams');
        }
        if (! DB::getSchemaBuilder()->hasTable('remitova_entitlements')) {
            return $this->success(['totalresults' => 0, 'entitlements' => []]);
        }
        $query = DB::table('remitova_entitlements')->where('user_id', $clientId)->orderByDesc('id');
        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }
        $entitlements = $query->skip(max(0, (int) $request->input('start', 0)))->take($this->limit($request))->get();

        return $this->success([
            'totalresults' => $entitlements->count(),
            'entitlements' => $entitlements->map(fn ($ent) => [
                'id' => (int) $ent->id,
                'type' => $ent->type,
                'name' => $ent->name,
                'licensekey' => $ent->license_key,
                'orderid' => $ent->order_id !== null ? (int) $ent->order_id : null,
                'quantity' => (float) $ent->quantity,
                'used' => (float) $ent->used_quantity,
                'unlimited' => (bool) $ent->unlimited,
                'expires_at' => $ent->expires_at,
                'revoked' => $ent->revoked_at !== null,
                'granted_at' => $ent->granted_at,
            ])->values()->all(),
        ]);
    }

    private function getTransactions(Request $request): JsonResponse
    {
        $query = DB::table('remitova_transactions')->orderByDesc('id');
        if ($request->filled('clientid')) {
            $query->where('user_id', (int) $request->input('clientid'));
        }
        if ($request->filled('invoiceid')) {
            $query->where('invoice_id', (int) $request->input('invoiceid'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        $transactions = $query->skip(max(0, (int) $request->input('start', 0)))
            ->take($this->limit($request))
            ->get();

        return $this->success([
            'totalresults' => $transactions->count(),
            'transactions' => $transactions->map(fn ($tx) => [
                'id' => (int) $tx->id,
                'clientid' => $tx->user_id !== null ? (int) $tx->user_id : null,
                'invoiceid' => $tx->invoice_id !== null ? (int) $tx->invoice_id : null,
                'gateway' => $tx->gateway,
                'gateway_reference' => $tx->gateway_reference,
                'amount' => (float) $tx->amount,
                'currency' => $tx->currency,
                'status' => $tx->status,
                'date' => (string) $tx->created_at,
            ])->values()->all(),
        ]);
    }

    private function addOrder(Request $request): JsonResponse
    {
        $userId = (int) $request->input('clientid', 0);
        $user = $userId > 0 ? User::query()->find($userId) : null;
        if ($user === null) {
            return $this->error('Client Not Found', 'missingparams');
        }

        $packageId = $request->filled('packageid') ? (int) $request->input('packageid') : null;
        $serviceId = $request->filled('serviceid') ? (int) $request->input('serviceid') : null;
        if ($packageId === null && $serviceId === null) {
            return $this->error('Missing Parameters: packageid or serviceid required', 'missingparams');
        }

        $idempotencyKey = $request->input('idempotencykey');
        if (is_string($idempotencyKey) && trim($idempotencyKey) !== '') {
            $existing = DB::table('remitova_orders')
                ->where('api_idempotency_key', Str::limit(trim($idempotencyKey), 36, ''))
                ->first(['id', 'number', 'status']);
            if ($existing !== null) {
                return $this->success([
                    'orderid' => (int) $existing->id,
                    'ordernumber' => $existing->number,
                    'status' => $existing->status,
                    'duplicate' => true,
                ]);
            }
        }

        $price = 0;
        $currency = 'USD';
        if ($packageId !== null) {
            $package = DB::table('service_packages')->where('id', $packageId)->first(['price', 'currency']);
            if ($package === null) {
                return $this->error('Package Not Found', 'missingparams');
            }
            $price = (float) $package->price;
            $currency = $package->currency ?: 'USD';
        }

        $requestHash = sha1(json_encode([
            'clientid' => $userId,
            'packageid' => $packageId,
            'serviceid' => $serviceId,
        ]));

        $number = \App\Services\Orders\OrderNumber::next();
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => $number,
            'user_id' => $userId,
            'tenant_id' => $user->tenant_id ?? null,
            'service_id' => $serviceId,
            'package_id' => $packageId,
            'status' => 'pending',
            'subtotal' => $price,
            'tax_total' => 0,
            'total' => $price,
            'currency' => $currency,
            'details' => json_encode(['source' => 'action_api', 'ip' => request()->ip()]),
            'api_idempotency_key' => is_string($idempotencyKey) && trim($idempotencyKey) !== ''
                ? Str::limit(trim($idempotencyKey), 36, '') : null,
            'api_request_hash' => $requestHash,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('remitova_order_items')->insert([
            'order_id' => $orderId,
            'description' => $packageId !== null
                ? (string) DB::table('service_packages')->where('id', $packageId)->value('name')
                : ((string) DB::table('services')->where('id', $serviceId)->value('name') ?: 'Service order'),
            'product_type' => 'service',
            'quantity' => 1,
            'unit_price' => $price,
            'amount' => $price,
            'currency' => $currency,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \App\Services\Orders\OrderLifecycle::recordCreated($orderId, 'pending', 'customer', $userId, $user->email, ['source' => 'action_api']);

        // Every order instance notifies both the client on the order and platform admins.
        app(\App\Services\Orders\OrderNotificationService::class)->notifyOrderCreated((int) $orderId, [
            'service_name' => (string) ($packageId !== null
                ? DB::table('service_packages')->where('id', $packageId)->value('name')
                : DB::table('services')->where('id', $serviceId)->value('name')),
        ]);

        return $this->success([
            'orderid' => (int) $orderId,
            'ordernumber' => $number,
            'status' => 'pending',
        ]);
    }

    private function openTicket(Request $request): JsonResponse
    {
        $userId = (int) $request->input('userid', $request->input('clientid', 0));
        $user = $userId > 0 ? User::query()->find($userId) : null;
        if ($user === null) {
            return $this->error('Client Not Found', 'missingparams');
        }

        $subject = trim((string) $request->input('subject', ''));
        $message = trim((string) $request->input('message', ''));
        if ($subject === '' || $message === '') {
            return $this->error('Missing Parameters: subject and message required', 'missingparams');
        }

        $idempotencyKey = $request->input('idempotencykey');
        if (is_string($idempotencyKey) && trim($idempotencyKey) !== '') {
            $existing = DB::table('remitova_tickets')
                ->where('api_idempotency_key', Str::limit(trim($idempotencyKey), 36, ''))
                ->first(['id', 'number', 'status']);
            if ($existing !== null) {
                return $this->success([
                    'ticketid' => (int) $existing->id,
                    'ticketnumber' => $existing->number,
                    'status' => $existing->status,
                    'duplicate' => true,
                ]);
            }
        }

        $department = Str::limit((string) $request->input('department', 'support'), 80, '');
        $priority = in_array($request->input('priority'), ['low', 'normal', 'high', 'urgent'], true)
            ? $request->input('priority') : 'normal';
        $number = 'TCK'.Str::upper(Str::random(8));

        $ticketId = DB::table('remitova_tickets')->insertGetId([
            'number' => $number,
            'user_id' => $userId,
            'tenant_id' => $user->tenant_id ?? null,
            'email' => $user->email,
            'department' => $department,
            'subject' => Str::limit($subject, 180, ''),
            'priority' => $priority,
            'status' => 'open',
            'messages' => json_encode([
                [
                    'author' => 'action_api',
                    'author_name' => 'Action API',
                    'body' => $message,
                    'created_at' => now()->toDateTimeString(),
                ],
            ]),
            'last_reply_at' => now(),
            'api_idempotency_key' => is_string($idempotencyKey) && trim($idempotencyKey) !== ''
                ? Str::limit(trim($idempotencyKey), 36, '') : null,
            'api_request_hash' => sha1($userId.'|'.$subject.'|'.$message),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->success([
            'ticketid' => (int) $ticketId,
            'ticketnumber' => $number,
            'status' => 'open',
        ]);
    }

    private function sendEmail(Request $request): JsonResponse
    {
        $userId = (int) $request->input('clientid', $request->input('userid', 0));
        $user = $userId > 0 ? User::query()->find($userId) : null;
        if ($user === null) {
            return $this->error('Client Not Found', 'missingparams');
        }

        $subject = trim((string) $request->input('subject', ''));
        $message = trim((string) $request->input('message', ''));
        if ($subject === '' || $message === '') {
            return $this->error('Missing Parameters: subject and message required', 'missingparams');
        }

        $to = $request->filled('email') ? (string) $request->input('email') : (string) $user->email;

        // Platform mail contract: every outbound message renders inside the
        // master layout via emails.raw-html-wrapper (no Mail::raw/html calls).
        Mail::send('emails.raw-html-wrapper', [
            'title' => $subject,
            'banner' => 'RemitOva Notice',
            'htmlBody' => nl2br(e($message)),
            'recipientEmail' => $to,
        ], function ($mail) use ($to, $subject) {
            $mail->to($to)->subject(Str::limit($subject, 190, ''));
        });

        return $this->success([
            'clientid' => (int) $user->id,
            'email' => $to,
            'message' => 'Email Sent',
        ]);
    }
}
