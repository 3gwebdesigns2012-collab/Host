<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\Remitova\BillingCycle;
use App\Services\Remitova\BillingService;
use App\Services\EmailTrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformApiController extends Controller
{
    public function openApiSpec()
    {
        return response()->json([
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Remitova Platform API',
                'version' => '1.0.0',
                'description' => 'Scoped API access for client accounts, service orders, billing transactions, support tickets and approved email delivery. API order creation and ticket opening require UUID idempotency keys.'
            ],
            'servers' => [['url' => url('/api/v1/remitova')]],
            'components' => [
                'securitySchemes' => [
                    'RemitovaIdentifier' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Remitova-Identifier'],
                    'RemitovaSecret' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Remitova-Secret'],
                ],
            ],
            'security' => [['RemitovaIdentifier' => [], 'RemitovaSecret' => []]],
            'paths' => [
                '/health' => ['get' => ['summary' => 'Check service API health', 'responses' => ['200' => ['description' => 'API is available']]]],
                '/clients' => ['get' => [
                    'summary' => 'List clients visible to the credential tenant or owner',
                    'parameters' => [
                        ['name' => 'search', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'maxLength' => 100]],
                        ['name' => 'status', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'maxLength' => 24]],
                        ['name' => 'per_page', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
                    ],
                    'responses' => ['200' => ['description' => 'Paginated client directory']],
                ]],
                '/clients/{id}' => [
                    'get' => ['summary' => 'Read an authorized client account', 'description' => 'Returns contact fields and invoice/ticket counts after ownership and tenant authorization. Client-defined custom fields are not supported by this version.', 'responses' => ['200' => ['description' => 'Client account details'], '403' => ['description' => 'Insufficient access']]],
                    'patch' => [
                        'summary' => 'Update an authorized client contact profile',
                        'description' => 'Requires clients:write and permits only name, phone, and whatsapp_number. Email, password, status, role, tenant, and verification fields are prohibited.',
                        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                            'type' => 'object', 'minProperties' => 1, 'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 120],
                                'phone' => ['type' => 'string', 'nullable' => true, 'maxLength' => 30],
                                'whatsapp_number' => ['type' => 'string', 'nullable' => true, 'maxLength' => 30],
                            ],
                        ]]]],
                        'responses' => ['200' => ['description' => 'Updated client profile'], '403' => ['description' => 'Insufficient access'], '404' => ['description' => 'Client not found in visible scope'], '422' => ['description' => 'Unsupported or invalid profile field']],
                    ],
                ],
                '/transactions' => ['get' => [
                    'summary' => 'List transactions available to the credential',
                    'parameters' => [
                        ['name' => 'client_id', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ['name' => 'invoice_id', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ['name' => 'transaction_id', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                        ['name' => 'transid', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 150]],
                        ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
                    ],
                    'responses' => ['200' => ['description' => 'Paginated transactions filtered within the credential visibility boundary']],
                ]],
                '/invoices' => ['get' => ['summary' => 'List invoices visible to the credential tenant or client', 'responses' => ['200' => ['description' => 'Paginated invoices'], '403' => ['description' => 'Insufficient scope']]]],
                '/invoices/{id}' => ['get' => ['summary' => 'Read an invoice visible to the credential tenant or client', 'responses' => ['200' => ['description' => 'Invoice details'], '404' => ['description' => 'Invoice not found']]]],
                '/orders' => ['post' => [
                    'summary' => 'Create or safely replay an order using an idempotency UUID',
                    'description' => 'Send idempotency_key in JSON or the Idempotency-Key header. Same key and same payload returns the original order; reusing a key with a different payload returns 409.',
                    'parameters' => [['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'description' => 'Use this UUID when the JSON idempotency_key property is omitted.', 'schema' => ['type' => 'string', 'format' => 'uuid']]],
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'properties' => [
                            'service_id' => ['type' => 'integer'], 'package_id' => ['type' => 'integer'],
                            'details' => ['type' => 'object'], 'domain' => ['type' => 'string'],
                            'idempotency_key' => ['type' => 'string', 'format' => 'uuid'],
                        ],
                    ]]]],
                    'responses' => [
                        '201' => ['description' => 'Order and invoice created'],
                        '200' => ['description' => 'Previously created order returned without duplicate side effects'],
                        '409' => ['description' => 'Idempotency key conflicts with a different request'],
                    ],
                ]],
                '/tickets' => [
                    'get' => ['summary' => 'List tickets visible to the credential', 'responses' => ['200' => ['description' => 'Paginated support tickets']]],
                    'post' => [
                        'summary' => 'Open or replay a support ticket for the authenticated client',
                        'description' => 'Requires a UUID idempotency_key in JSON or the Idempotency-Key header. Same key and payload returns the existing ticket; conflicting reuse returns 409.',
                        'parameters' => [['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'uuid']]],
                        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                            'type' => 'object', 'required' => ['subject', 'message'],
                            'properties' => [
                                'subject' => ['type' => 'string'], 'message' => ['type' => 'string'],
                                'department' => ['type' => 'string'], 'priority' => ['type' => 'string'],
                                'idempotency_key' => ['type' => 'string', 'format' => 'uuid'],
                            ],
                        ]]]],
                        'responses' => [
                            '201' => ['description' => 'Ticket created'], '200' => ['description' => 'Existing ticket replayed'],
                            '409' => ['description' => 'Idempotency key conflicts with another request'],
                        ],
                    ],
                ],
                '/tickets/{id}' => ['get' => ['summary' => 'Read a visible support ticket and its conversation', 'responses' => ['200' => ['description' => 'Ticket details'], '404' => ['description' => 'Ticket not found']]]],
                '/tickets/{id}/reply' => ['post' => ['summary' => 'Append an idempotent reply to a visible, non-closed ticket', 'responses' => ['200' => ['description' => 'Reply accepted or already recorded'], '404' => ['description' => 'Ticket not found']]]],
                '/emails' => ['post' => ['summary' => 'Send approved account email', 'responses' => ['202' => ['description' => 'Email queued']]]],
            ],
        ]);
    }

    public function health()
    {
        return response()->json(['status'=>'ok','product'=>'Remitova Platform','version'=>'0.2.0']);
    }

    /** Paginated client directory filtered to the API user's ownership and tenant boundary. */
    public function clients(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|string|max:24',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $user = $request->attributes->get('api_user');
        $query = DB::table('users')->whereNull('deleted_at')
            ->whereIn('role', array_merge(User::CLIENT_ROLE_ALIASES, User::ORGANIZATION_ROLE_ALIASES))
            ->select('id', 'name', 'email', 'role', 'status', 'created_at')->orderBy('id');
        if (! $user->isAdmin()) {
            $query->where('id', $user->id);
        } elseif (! $user->is_global_super_admin) {
            if ($user->tenant_id) {
                $query->where('tenant_id', $user->tenant_id);
            } else {
                $query->where('id', $user->id);
            }
        }
        if (! empty($filters['status'])) $query->where('status', $filters['status']);
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($scope) use ($search) {
                $scope->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%');
            });
        }
        return response()->json(['data' => $query->paginate($request->integer('per_page', 20))]);
    }

    /** API credentials may read their own client record; tenant staff stay inside their assigned tenant. */
    public function client(Request $request, int $id)
    {
        $apiUser = $request->attributes->get('api_user');
        if (! $apiUser || ((int) $apiUser->id !== $id && ! $apiUser->isAdmin())) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        $clientQuery = DB::table('users')->where('id', $id)->whereNull('deleted_at')
            ->whereIn('role', array_merge(User::CLIENT_ROLE_ALIASES, User::ORGANIZATION_ROLE_ALIASES));
        if (! $apiUser->is_global_super_admin) {
            if ($apiUser->tenant_id) {
                $clientQuery->where('tenant_id', $apiUser->tenant_id);
            } else {
                $clientQuery->where('id', $apiUser->id);
            }
        }
        $client = $clientQuery->first();
        abort_unless($client, 404);
        return response()->json([
            'id' => (int) $client->id,
            'name' => (string) $client->name,
            'email' => (string) $client->email,
            'phone' => (string) ($client->phone ?? ''),
            'whatsapp_number' => (string) ($client->whatsapp_number ?? ''),
            'role' => (string) $client->role,
            'status' => (string) ($client->status ?? 'active'),
            'created_at' => $client->created_at,
            'invoice_count' => DB::table('remitova_invoices')->where('user_id', $client->id)->count(),
            'ticket_count' => DB::table('remitova_tickets')->where('user_id', $client->id)->count(),
        ]);
    }

    /** Update only non-security contact fields for an owned or tenant-authorized client. */
    public function updateClient(Request $request, int $id)
    {
        $apiUser = $request->attributes->get('api_user');
        if (! $apiUser || ((int) $apiUser->id !== $id && ! $apiUser->isAdmin())) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        $query = DB::table('users')->where('id', $id)->whereNull('deleted_at')
            ->whereIn('role', array_merge(User::CLIENT_ROLE_ALIASES, User::ORGANIZATION_ROLE_ALIASES));
        if (! $apiUser->is_global_super_admin) {
            if ($apiUser->tenant_id) $query->where('tenant_id', $apiUser->tenant_id);
            else $query->where('id', $apiUser->id);
        }
        abort_unless($query->exists(), 404);

        $protectedFields = [
            'email', 'password', 'role', 'status', 'tenant_id', 'is_global_super_admin', 'is_banned',
            'suspension_reason', 'suspended_at', 'deleted_at', 'kyc_status', 'kyc_documents', 'is_verified',
            'email_verified_at', 'phone_verified_at', 'account_verified_at', 'verification_channel',
            'two_factor_enabled', 'two_factor_secret', 'two_factor_backup_codes',
        ];
        $attemptedProtectedFields = array_intersect(array_keys($request->all()), $protectedFields);
        if ($attemptedProtectedFields) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'client' => 'Email, credentials, roles, status, tenant assignment, and verification data cannot be changed through this endpoint.',
            ]);
        }
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[+0-9().\-\s]{7,30}$/'],
            'whatsapp_number' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[+0-9().\-\s]{7,30}$/'],
        ]);
        if (! $data) {
            throw \Illuminate\Validation\ValidationException::withMessages(['client' => 'Provide at least one supported profile field.']);
        }


        $updatedFields = DB::transaction(function () use ($data, $id, $apiUser, $request) {
            $lockedQuery = DB::table('users')->where('id', $id)->whereNull('deleted_at')
                ->whereIn('role', array_merge(User::CLIENT_ROLE_ALIASES, User::ORGANIZATION_ROLE_ALIASES));
            if (! $apiUser->is_global_super_admin) {
                if ($apiUser->tenant_id) $lockedQuery->where('tenant_id', $apiUser->tenant_id);
                else $lockedQuery->where('id', $apiUser->id);
            }
            $locked = $lockedQuery->lockForUpdate()->first();
            abort_unless($locked, 404);
            $changes = [];
            foreach ($data as $field => $value) {
                if ((string) ($locked->{$field} ?? '') !== (string) ($value ?? '')) $changes[$field] = $value;
            }
            if ($changes) {
                $changes['updated_at'] = now();
                DB::table('users')->where('id', $id)->update($changes);
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => $apiUser->id, 'tenant_id' => $locked->tenant_id,
                    'action' => 'api.client.contact_updated', 'subject_type' => 'client', 'subject_id' => $id,
                    'ip_address' => $request->ip(), 'metadata' => json_encode(['changed_fields' => array_keys(array_diff_key($changes, ['updated_at' => true]))]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return array_keys(array_diff_key($changes, ['updated_at' => true]));
        });

        $clientQuery = DB::table('users')->where('id', $id)->whereNull('deleted_at')
            ->whereIn('role', array_merge(User::CLIENT_ROLE_ALIASES, User::ORGANIZATION_ROLE_ALIASES));
        if (! $apiUser->is_global_super_admin) {
            if ($apiUser->tenant_id) $clientQuery->where('tenant_id', $apiUser->tenant_id);
            else $clientQuery->where('id', $apiUser->id);
        }
        $client = $clientQuery->first(['id', 'name', 'email', 'phone', 'whatsapp_number', 'status']);
        abort_unless($client, 404);
        return response()->json(['data' => $client, 'updated' => $updatedFields]);
    }

    public function transactions(Request $request)
    {
        $filters = $request->validate([
            'client_id' => 'nullable|integer|min:1',
            'invoice_id' => 'nullable|integer|min:1',
            'transaction_id' => 'nullable|integer|min:1',
            'transid' => 'nullable|string|max:150',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
        $user = $request->attributes->get('api_user');
        $query = DB::table('remitova_transactions')
            ->leftJoin('users as api_tx_users', 'api_tx_users.id', '=', 'remitova_transactions.user_id')
            ->leftJoin('remitova_invoices as api_tx_invoices', 'api_tx_invoices.id', '=', 'remitova_transactions.invoice_id')
            ->select('remitova_transactions.id', 'remitova_transactions.invoice_id', 'remitova_transactions.gateway',
                'remitova_transactions.gateway_reference', 'remitova_transactions.status', 'remitova_transactions.amount',
                'remitova_transactions.currency', 'remitova_transactions.created_at')
            ->latest('remitova_transactions.created_at');
        if (! $user->isAdmin()) {
            $query->where('remitova_transactions.user_id', $user->id);
        } elseif (! $user->is_global_super_admin) {
            if ($user->tenant_id) {
                $query->where(function ($scoped) use ($user) {
                    $scoped->where('api_tx_users.tenant_id', $user->tenant_id)
                        ->orWhere('api_tx_invoices.tenant_id', $user->tenant_id);
                });
            } else {
                $query->where('remitova_transactions.user_id', $user->id);
            }
        }
        if (isset($filters['client_id'])) $query->where('remitova_transactions.user_id', (int) $filters['client_id']);
        if (isset($filters['invoice_id'])) $query->where('remitova_transactions.invoice_id', (int) $filters['invoice_id']);
        if (isset($filters['transaction_id'])) $query->where('remitova_transactions.id', (int) $filters['transaction_id']);
        if (isset($filters['transid'])) $query->where('remitova_transactions.gateway_reference', $filters['transid']);
        return response()->json(['data' => $query->paginate((int) ($filters['per_page'] ?? 20))]);
    }

    public function invoices(Request $request)
    {
        $user = $request->attributes->get('api_user');
        $query = $this->accessibleInvoices($user);
        $perPage = max(1, min($request->integer('per_page', 20), 100));
        $paginator = $query->paginate($perPage)->through(function ($invoice) {
            $invoice->lines = json_decode((string) $invoice->lines, true) ?: [];
            $invoice->balance_due = max(0, round((float) $invoice->total - (float) $invoice->amount_paid, 2));
            return $invoice;
        });

        return response()->json(['data' => $paginator]);
    }

    public function invoice(Request $request, int $id)
    {
        $invoice = $this->accessibleInvoices($request->attributes->get('api_user'))
            ->where('remitova_invoices.id', $id)->first();
        abort_unless($invoice, 404);
        $invoice->lines = json_decode((string) $invoice->lines, true) ?: [];
        $invoice->balance_due = max(0, round((float) $invoice->total - (float) $invoice->amount_paid, 2));

        return response()->json(['data' => $invoice]);
    }

    private function accessibleInvoices(User $user)
    {
        $query = DB::table('remitova_invoices')
            ->join('users as api_invoice_users', 'api_invoice_users.id', '=', 'remitova_invoices.user_id')
            ->select('remitova_invoices.id', 'remitova_invoices.number', 'remitova_invoices.status',
                'remitova_invoices.issued_at', 'remitova_invoices.due_at', 'remitova_invoices.subtotal',
                'remitova_invoices.tax_total', 'remitova_invoices.total', 'remitova_invoices.amount_paid',
                'remitova_invoices.currency', 'remitova_invoices.lines', 'remitova_invoices.created_at',
                'api_invoice_users.id as client_id', 'api_invoice_users.name as client_name', 'api_invoice_users.email as client_email');
        if (! $user->isAdmin()) {
            $query->where('remitova_invoices.user_id', $user->id);
        } elseif (! $user->is_global_super_admin) {
            if ($user->tenant_id) {
                $query->where('remitova_invoices.tenant_id', $user->tenant_id)
                    ->where('api_invoice_users.tenant_id', $user->tenant_id);
            } else {
                $query->where('remitova_invoices.user_id', $user->id);
            }
        }
        return $query->latest('remitova_invoices.created_at');
    }

    public function tickets(Request $request)
    {
        $user = $request->attributes->get('api_user');
        $perPage = max(1, min($request->integer('per_page', 20), 100));
        $paginator = $this->accessibleTickets($user)->paginate($perPage)->through(function ($ticket) use ($user) {
            $ticket->messages = $this->ticketMessages($ticket->messages, $user->isAdmin());
            return $ticket;
        });

        return response()->json(['data' => $paginator]);
    }

    public function ticket(Request $request, int $id)
    {
        $user = $request->attributes->get('api_user');
        $ticket = $this->accessibleTickets($user)->where('remitova_tickets.id', $id)->first();
        abort_unless($ticket, 404);
        $ticket->messages = $this->ticketMessages($ticket->messages, $user->isAdmin());

        return response()->json(['data' => $ticket]);
    }

    public function replyToTicket(Request $request, int $id)
    {
        $data = $request->validate([
            'message' => 'required|string|min:1|max:5000',
            'idempotency_key' => 'required|uuid',
        ]);
        $apiUser = $request->attributes->get('api_user');
        $added = DB::transaction(function () use ($id, $data, $apiUser, $request) {
            $ticket = $this->accessibleTickets($apiUser)->where('remitova_tickets.id', $id)->lockForUpdate()->first();
            abort_unless($ticket, 404);
            if ($ticket->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ticket' => 'Closed tickets cannot receive new replies.',
                ]);
            }
            $messages = json_decode((string) $ticket->messages, true);
            if (! is_array($messages)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ticket' => 'The existing conversation cannot be read; contact support to preserve its history.',
                ]);
            }
            foreach ($messages as $existing) {
                if (is_array($existing) && hash_equals((string) ($existing['request_id'] ?? ''), $data['idempotency_key'])) {
                    return false;
                }
            }

            $staffReply = $apiUser->isAdmin();
            $messages[] = [
                'request_id' => $data['idempotency_key'],
                'author' => $apiUser->name,
                'role' => $staffReply ? 'staff' : 'customer',
                'body' => trim($data['message']),
                'created_at' => now()->toIso8601String(),
            ];
            DB::table('remitova_tickets')->where('id', $id)->update([
                'messages' => json_encode($messages, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'status' => $staffReply ? 'in_progress' : 'customer_reply',
                'last_reply_at' => now(), 'updated_at' => now(),
            ]);
            if (DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) {
                DB::table('remitova_audit_logs')->insert([
                    'user_id' => $apiUser->id, 'tenant_id' => $ticket->tenant_id,
                    'action' => $staffReply ? 'api.ticket.staff_replied' : 'api.ticket.customer_replied',
                    'subject_type' => 'ticket', 'subject_id' => $id, 'ip_address' => $request->ip(),
                    'metadata' => json_encode(['ticket_number' => $ticket->number]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($staffReply && $ticket->user_id) {
                \App\Models\UserNotification::sendTo((int) $ticket->user_id, 'support', 'Support replied to your ticket',
                    'Ticket '.$ticket->number.' received a staff response.', route('remitova.portal.support'), '💬', 'info');
            } elseif (! $staffReply && $ticket->tenant_id) {
                foreach (DB::table('users')->where('tenant_id', $ticket->tenant_id)->where('role', 'admin')->pluck('id') as $adminId) {
                    \App\Models\UserNotification::sendTo((int) $adminId, 'support', 'Customer replied to a ticket',
                        'Ticket '.$ticket->number.' received a new customer response.', route('admin.remitova.operations'), '💬', 'info');
                }
            }
            return true;
        });

        return response()->json(['status' => $added ? 'reply_added' : 'already_recorded']);
    }

    private function ticketMessages(?string $rawMessages, bool $includeInternal): array
    {
        $messages = json_decode((string) $rawMessages, true);
        if (! is_array($messages)) return [];
        if ($includeInternal) return array_values($messages);
        return array_values(array_filter($messages, fn ($message) => ! is_array($message) || ($message['role'] ?? null) !== 'internal'));
    }

    private function accessibleTickets(User $user)
    {
        $query = DB::table('remitova_tickets')
            ->select('remitova_tickets.id', 'remitova_tickets.number', 'remitova_tickets.subject',
                'remitova_tickets.department', 'remitova_tickets.priority', 'remitova_tickets.status',
                'remitova_tickets.user_id', 'remitova_tickets.tenant_id',
                'remitova_tickets.messages', 'remitova_tickets.last_reply_at',
                'remitova_tickets.created_at', 'remitova_tickets.updated_at')
            ->orderByDesc('remitova_tickets.updated_at');
        if (! $user->isAdmin()) {
            $query->where('remitova_tickets.user_id', $user->id);
        } elseif (! $user->is_global_super_admin) {
            if ($user->tenant_id) {
                $query->where('remitova_tickets.tenant_id', $user->tenant_id);
            } else {
                $query->where('remitova_tickets.user_id', $user->id);
            }
        }
        return $query;
    }

    private function canonicalizeApiValue(mixed $value): mixed
    {
        if (! is_array($value)) return $value;
        $normalized = [];
        foreach ($value as $key => $item) $normalized[$key] = $this->canonicalizeApiValue($item);
        if (! array_is_list($normalized)) ksort($normalized);
        return $normalized;
    }

    /** Return a safe replay or key-conflict response; a missing key remains null. */
    private function existingApiOrderResponse(User $user, string $key, string $requestHash)
    {
        $order = DB::table('remitova_orders')->where('api_idempotency_key', $key)->first();
        if (! $order) return null;
        if ((int) $order->user_id !== (int) $user->id
            || (int) ($order->tenant_id ?? 0) !== (int) ($user->tenant_id ?? 0)
            || ! hash_equals((string) $order->api_request_hash, $requestHash)) {
            return response()->json(['message' => 'This idempotency key was already used for a different API order request.'], 409);
        }
        $invoice = DB::table('remitova_invoices')->where('order_id', $order->id)->orderByDesc('id')->first();
        $instance = DB::table('remitova_service_instances')->where('order_id', $order->id)->orderByDesc('id')->first();
        abort_unless($invoice && $instance, 500, 'The stored API order is incomplete. Contact support.');
        return response()->json([
            'id' => (int) $order->id, 'number' => $order->number,
            'invoice_id' => (int) $invoice->id, 'service_instance_id' => (int) $instance->id,
            'status' => $order->status, 'replayed' => true,
            'message' => 'This API order request was already recorded; no duplicate order or invoice was created.',
        ], 200);
    }

    /** Create an order, instance and initial invoice exactly once per API idempotency key. */
    public function createOrder(Request $request, BillingService $billing)
    {
        $request->merge(['idempotency_key' => $request->input('idempotency_key') ?: $request->header('Idempotency-Key')]);
        $data=$request->validate([
            'service_id'=>'nullable|required_without:package_id|integer|min:1',
            'package_id'=>'nullable|required_without:service_id|integer|min:1',
            'details'=>'nullable|array','domain'=>'nullable|string|max:253|regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$/i',
            'idempotency_key'=>'required|uuid',
        ]);
        $user=$request->attributes->get('api_user');
        $requestHash = hash('sha256', json_encode($this->canonicalizeApiValue([
            'service_id' => isset($data['service_id']) ? (int) $data['service_id'] : null,
            'package_id' => isset($data['package_id']) ? (int) $data['package_id'] : null,
            'details' => $data['details'] ?? [],
            'domain' => isset($data['domain']) ? strtolower(trim($data['domain'])) : null,
        ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $replay = $this->existingApiOrderResponse($user, $data['idempotency_key'], $requestHash);
        if ($replay) return $replay;

        $service=!empty($data['service_id'])?Service::where('is_published',true)->findOrFail($data['service_id']):null;
        $package=!empty($data['package_id'])?ServicePackage::where('is_active',true)->findOrFail($data['package_id']):null;
        $name=$service?->name??$package->name;
        $tenant=$user->tenant_id?DB::table('tenants')->where('id',$user->tenant_id)->first():null;
        $isKenyaDomain = function_exists('request') && str_ends_with(strtolower((string) request()->getHost()), '.co.ke');
        $geoCountry = function_exists('tenant_geo_country_code') ? tenant_geo_country_code() : null;
        // Kenya storefront pricing and tax are anchored to Kenya; other storefronts follow
        // trusted edge geolocation where available, then the authenticated tenant's region.
        $region = strtoupper((string) ($isKenyaDomain ? 'KE' : ($geoCountry ?: ($tenant->country_code ?? 'US'))));
        $regionalPrices=$service?->regional_prices??$package?->regional_prices??[];
        $regionalPrice=$regionalPrices[$region]??$regionalPrices['GLOBAL']??null;
        $amount=(float)($service?->starting_price??$package->price);
        $currency=strtoupper($service?->currency??$package->currency);
        if(is_array($regionalPrice)&&isset($regionalPrice['price'],$regionalPrice['currency'])){
            $amount=(float)$regionalPrice['price'];
            $currency=strtoupper((string)$regionalPrice['currency']);
        }
        $displayCurrency=function_exists('tenant_currency')?tenant_currency():strtoupper((string)($tenant->default_currency??'USD'));
        $converted=Currency::convert($amount,$currency,$displayCurrency);
        $amount=(float)$converted['amount'];
        $currency=strtoupper((string)$converted['currency']);
        $cycle=$package?->billing_cycle??($service?->service_type==='recurring'?'monthly':'one_time');
        $tax=$billing->quoteTax($amount,$region);
        $orderNumber=\App\Services\Orders\OrderNumber::next();
        $invoiceNumber='INV-'.strtoupper(Str::random(10));
        $recurring=BillingCycle::isRecurring($cycle);
        $periodStart=now();
        $periodEnd=BillingCycle::periodEnd($periodStart,$cycle);
        try {
            $result=DB::transaction(function()use($data,$service,$package,$user,$name,$amount,$currency,$cycle,$tax,$orderNumber,$invoiceNumber,$recurring,$periodStart,$periodEnd,$requestHash){
                $orderId=DB::table('remitova_orders')->insertGetId([
                    'number'=>$orderNumber,'user_id'=>$user->id,'tenant_id'=>$user->tenant_id??null,
                    'api_idempotency_key'=>$data['idempotency_key'],'api_request_hash'=>$requestHash,
                    'service_id'=>$service?->id,'package_id'=>$package?->id,'status'=>'pending',
                    'subtotal'=>$tax['subtotal'],'tax_total'=>$tax['tax_total'],'total'=>$tax['total'],'currency'=>$currency,
                    'details'=>json_encode(['api_details'=>$data['details']??[],'requested_domain'=>isset($data['domain'])?strtolower($data['domain']):null]),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                $instanceId=DB::table('remitova_service_instances')->insertGetId([
                    'tenant_id'=>$user->tenant_id??null,'user_id'=>$user->id,'order_id'=>$orderId,
                    'service_id'=>$service?->id,'package_id'=>$package?->id,'name'=>$name,
                    'domain'=>isset($data['domain'])?strtolower($data['domain']):null,'status'=>'pending',
                    'billing_cycle'=>$cycle,'amount'=>$amount,'currency'=>$currency,
                    'next_due_at'=>$recurring?$periodEnd:null,'configuration'=>json_encode($data['details']??[]),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                $lines=[['description'=>$name,'quantity'=>1,'unit_price'=>$tax['subtotal'],'amount'=>$tax['subtotal'],'currency'=>$currency]];
                if($tax['tax_total']>0)$lines[]=['description'=>'Tax ('.number_format($tax['rate_percent'],2).'%)','quantity'=>1,'unit_price'=>$tax['tax_total'],'amount'=>$tax['tax_total'],'currency'=>$currency];
                $invoiceId=DB::table('remitova_invoices')->insertGetId([
                    'number'=>$invoiceNumber,'user_id'=>$user->id,'tenant_id'=>$user->tenant_id??null,
                    'order_id'=>$orderId,'service_instance_id'=>$instanceId,'status'=>$tax['total']<=0?'paid':'due',
                    'issued_at'=>now()->toDateString(),'due_at'=>now()->addDays(14)->toDateString(),
                    'subtotal'=>$tax['subtotal'],'tax_total'=>$tax['tax_total'],'total'=>$tax['total'],'amount_paid'=>0,
                    'currency'=>$currency,'lines'=>json_encode($lines),'immutable_hash'=>hash('sha256',json_encode($lines)),
                    'billing_period_start'=>$periodStart->toDateString(),'billing_period_end'=>$periodEnd?->toDateString(),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                foreach($lines as $line){
                    DB::table('remitova_order_items')->insert([
                        'order_id'=>$orderId,'service_instance_id'=>$instanceId,
                        'description'=>mb_substr((string)$line['description'],0,191),
                        'product_type'=>str_contains(mb_strtolower((string)$line['description']),'tax')?'tax':'service',
                        'quantity'=>max(1,(int)($line['quantity']??1)),'unit_price'=>(float)($line['unit_price']??0),
                        'amount'=>(float)($line['amount']??0),'currency'=>strtoupper((string)($line['currency']??$currency)),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                }
                \App\Services\Orders\OrderLifecycle::recordCreated($orderId,'pending','customer',(int)$user->id,$user->email,['source'=>'api','invoice'=>$invoiceNumber]);
                DB::table('remitova_audit_logs')->insert([
                    'user_id'=>$user->id,'tenant_id'=>$user->tenant_id??null,'action'=>'api.order_created',
                    'subject_type'=>'order','subject_id'=>$orderId,'ip_address'=>request()->ip(),
                    'metadata'=>json_encode(['invoice_id'=>$invoiceId,'service_instance_id'=>$instanceId]),'created_at'=>now(),'updated_at'=>now(),
                ]);
                return ['order_id'=>$orderId,'invoice_id'=>$invoiceId,'service_instance_id'=>$instanceId];
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            $replay = $this->existingApiOrderResponse($user, $data['idempotency_key'], $requestHash);
            if ($replay) return $replay;
            throw $exception;
        }
        app(\App\Services\NotificationTriggerService::class)->fire('service_order_received', $user, [
            'order_number' => $orderNumber, 'service_name' => $name,
            'amount' => number_format((float) $tax['total'], 2), 'currency' => $currency,
            'invoice_number' => $invoiceNumber, 'url' => url('/invoices'), 'action_label' => 'View invoice',
        ]);
        // Every order instance notifies both the client on the order and platform admins.
        app(\App\Services\Orders\OrderNotificationService::class)->notifyOrderCreated((int) $result['order_id'], [
            'invoice_number' => $invoiceNumber, 'service_name' => $name,
        ]);
        return response()->json(['id'=>$result['order_id'],'number'=>$orderNumber,'invoice_id'=>$result['invoice_id'],'service_instance_id'=>$result['service_instance_id'],'status'=>'pending','message'=>'Order and invoice created; payment and delivery are not confirmed.'],201);
    }

    /** Queue a constrained transactional message; non-admin API keys can only email their own account address. */
    public function sendEmail(Request $request, EmailTrackingService $tracking)
    {
        $data=$request->validate(['to'=>'required|email|max:255','subject'=>'required|string|max:180','message'=>'required|string|max:10000']);
        $user=$request->attributes->get('api_user');
        if(!$user->isAdmin() && !hash_equals(strtolower((string)$user->email),strtolower((string)$data['to']))) return response()->json(['message'=>'Non-admin API credentials may only send email to their own account address.'],403);
        $log=$tracking->registerOutbound($data['to'],$data['subject'],'remitova_api');
        Mail::queue('emails.raw-html-wrapper',[
            'title'=>$data['subject'],'banner'=>'Remitova account message',
            'htmlBody'=>nl2br(e($data['message'])),'trackingPixelUrl'=>$tracking->pixelUrl($log),
            'recipientEmail'=>$data['to'],'user'=>$user,
        ],function($mail)use($data){$mail->to($data['to'])->subject($data['subject']);});
        return response()->json(['status'=>'queued','recipient'=>$data['to']],202);
    }

    private function existingApiTicketResponse(User $user, string $key, string $requestHash)
    {
        $ticket = DB::table('remitova_tickets')->where('api_idempotency_key', $key)->first();
        if (! $ticket) return null;
        if ((int) $ticket->user_id !== (int) $user->id
            || (int) ($ticket->tenant_id ?? 0) !== (int) ($user->tenant_id ?? 0)
            || ! hash_equals((string) $ticket->api_request_hash, $requestHash)) {
            return response()->json(['message' => 'This idempotency key was already used for a different API ticket request.'], 409);
        }
        return response()->json([
            'id' => (int) $ticket->id, 'number' => $ticket->number, 'status' => $ticket->status,
            'replayed' => true, 'message' => 'This API ticket request was already recorded; no duplicate ticket was created.',
        ], 200);
    }

    public function openTicket(Request $request)
    {
        $request->merge(['idempotency_key' => $request->input('idempotency_key') ?: $request->header('Idempotency-Key')]);
        $data=$request->validate([
            'subject'=>'required|string|max:180', 'message'=>'required|string|max:10000',
            'department'=>'nullable|string|max:80', 'priority'=>'nullable|in:low,normal,high,urgent',
            'idempotency_key'=>'required|uuid',
        ]);
        $user=$request->attributes->get('api_user');
        $department=$data['department']??'support';
        $priority=$data['priority']??'normal';
        $requestHash=hash('sha256',json_encode($this->canonicalizeApiValue([
            'subject'=>$data['subject'], 'message'=>$data['message'],
            'department'=>$department, 'priority'=>$priority,
        ]),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
        $replay=$this->existingApiTicketResponse($user,$data['idempotency_key'],$requestHash);
        if($replay) return $replay;

        $number='TKT-'.strtoupper(Str::random(9));
        try {
            $id=DB::transaction(function()use($data,$user,$department,$priority,$number,$requestHash,$request){
                $ticketId=DB::table('remitova_tickets')->insertGetId([
                    'number'=>$number,'user_id'=>$user->id,'tenant_id'=>$user->tenant_id??null,'email'=>$user->email,
                    'department'=>$department,'subject'=>$data['subject'],'priority'=>$priority,
                    'status'=>'open','messages'=>json_encode([['author'=>$user->name,'role'=>'customer','body'=>$data['message'],'created_at'=>now()->toIso8601String()]]),
                    'api_idempotency_key'=>$data['idempotency_key'],'api_request_hash'=>$requestHash,
                    'last_reply_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
                ]);
                DB::table('remitova_audit_logs')->insert([
                    'user_id'=>$user->id,'tenant_id'=>$user->tenant_id??null,'action'=>'api.ticket.created',
                    'subject_type'=>'ticket','subject_id'=>$ticketId,'ip_address'=>$request->ip(),
                    'metadata'=>json_encode(['ticket_number'=>$number]),'created_at'=>now(),'updated_at'=>now(),
                ]);
                return $ticketId;
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            $replay=$this->existingApiTicketResponse($user,$data['idempotency_key'],$requestHash);
            if($replay) return $replay;
            throw $exception;
        }
        app(\App\Services\NotificationTriggerService::class)->fire('support_ticket_received', $user, [
            'ticket_number' => $number, 'category' => $department, 'subject' => $data['subject'],
            'url' => url('/portal/support'), 'action_label' => 'View support request',
        ]);
        return response()->json(['id'=>$id,'number'=>$number,'status'=>'open'],201);
    }
}
