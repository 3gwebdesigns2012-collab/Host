<?php
namespace App\Services\Billing;

use App\Services\Sms\ResellerSmsSender;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Tax invoices per reseller with KRA-style sequential numbering and 16% VAT lines, plus dunning reminders.
 *
 * Invoices are issued automatically for succeeded payments (every provider, including voucher redemptions and
 * statement-confirmed Paybill payments) or raised manually for monthly/postpaid customers. VAT is split from the
 * amount the customer actually pays (tax-inclusive pricing is the Kenyan norm); VAT-registered resellers get a
 * PIN printed on the invoice and a per-month VAT summary for their return. Reminders are logged per invoice and
 * stage so the same reminder is never sent twice; SMS delivery is opt-in and uses the reseller's SMS provider.
 */
final class InvoiceService
{
    public const DEFAULTS = [
        'business_name' => null, 'address' => null, 'postal_code' => null, 'town' => null, 'support_phone' => null,
        'vat_registered' => false, 'vat_number' => null, 'vat_rate_bp' => 1600, 'tax_inclusive' => true,
        'invoice_prefix' => 'INV', 'auto_invoice' => true, 'due_days' => 0,
        // Bank transfer instructions printed on invoices (7.08); the paybill number comes from BankCatalog when bank_name matches
        'bank_name' => null, 'bank_paybill' => null, 'bank_account' => null, 'bank_instructions' => null,
        'dunning' => ['enabled' => true, 'sms' => false, 'remind_before_days' => [3, 1], 'remind_after_days' => [1, 7]],
        'etims' => [], // KRA eTIMS profile, see EtimsService::DEFAULTS
        // Referral programme (5.30): minutes credited to the referrer (and optionally the new customer) on a first purchase made with a code
        'referral' => ['enabled' => false, 'referrer_minutes' => 60, 'referee_minutes' => 0],
    ];

    public function __construct(private readonly ResellerSmsSender $sms) {}

    /** Read-only billing settings without the SMS dependency (portals, print views). @return array<string,mixed> */
    public static function settingsFor(int $resellerId): array
    {
        $stored = DB::table('resellers')->where('id', $resellerId)->value('billing_settings');
        $settings = array_merge(self::DEFAULTS, array_intersect_key($stored ? (json_decode((string)$stored, true) ?: []) : [], self::DEFAULTS));
        unset($settings['dunning'], $settings['etims']);
        $settings['referral'] = array_merge(self::DEFAULTS['referral'], array_intersect_key((array)($settings['referral'] ?? []), self::DEFAULTS['referral']));
        return $settings;
    }

    /** @return array<string,mixed> */
    public function settings(int $resellerId): array
    {
        $reseller = DB::table('resellers')->where('id', $resellerId)->first(['id', 'name', 'billing_settings']);
        $stored = $reseller?->billing_settings ? (json_decode((string)$reseller->billing_settings, true) ?: []) : [];
        $settings = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        $settings['dunning'] = array_merge(self::DEFAULTS['dunning'], array_intersect_key((array)($stored['dunning'] ?? []), self::DEFAULTS['dunning']));
        $settings['dunning']['remind_before_days'] = array_values(array_map('intval', (array)($settings['dunning']['remind_before_days'] ?? [])));
        $settings['dunning']['remind_after_days'] = array_values(array_map('intval', (array)($settings['dunning']['remind_after_days'] ?? [])));
        $settings['business_name'] = $settings['business_name'] ?: ($reseller?->name ?? null);
        $settings['etims'] = (array)($stored['etims'] ?? []);
        $settings['referral'] = array_merge(self::DEFAULTS['referral'], array_intersect_key((array)($stored['referral'] ?? []), self::DEFAULTS['referral']));
        $settings['referral']['enabled'] = (bool)$settings['referral']['enabled'];
        $settings['referral']['referrer_minutes'] = max(0, (int)$settings['referral']['referrer_minutes']);
        $settings['referral']['referee_minutes'] = max(0, (int)$settings['referral']['referee_minutes']);
        return $settings;
    }

    /** @param array<string,mixed> $patch @return array<string,mixed> */
    public function updateSettings(int $resellerId, array $patch): array
    {
        $reseller = DB::table('resellers')->where('id', $resellerId)->first(['id', 'billing_settings']);
        if (! $reseller) { throw new DomainException('Reseller not found.', 404); }
        $stored = $reseller->billing_settings ? (json_decode((string)$reseller->billing_settings, true) ?: []) : [];
        $flat = array_intersect_key($patch, array_diff_key(self::DEFAULTS, ['dunning' => true, 'etims' => true, 'referral' => true]));
        if (isset($patch['referral']) && is_array($patch['referral'])) { $stored['referral'] = array_merge((array)($stored['referral'] ?? []), array_intersect_key($patch['referral'], self::DEFAULTS['referral'])); }
        $stored = array_merge($stored, $flat);
        if (isset($patch['dunning']) && is_array($patch['dunning'])) {
            $stored['dunning'] = array_merge((array)($stored['dunning'] ?? []), array_intersect_key($patch['dunning'], self::DEFAULTS['dunning']));
        }
        if (array_key_exists('etims', $patch)) { $stored['etims'] = is_array($patch['etims']) ? $patch['etims'] : []; }
        if (array_key_exists('vat_registered', $stored)) { $stored['vat_registered'] = (bool)$stored['vat_registered']; }
        if (array_key_exists('vat_number', $stored) && $stored['vat_number'] !== null) { $stored['vat_number'] = strtoupper(trim((string)$stored['vat_number'])); }
        if (array_key_exists('invoice_prefix', $stored)) { $stored['invoice_prefix'] = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)$stored['invoice_prefix'])) ?: 'INV'; }
        if (! empty($stored['vat_registered']) && empty($stored['vat_number'])) { throw new InvalidArgumentException('Enter the KRA PIN before marking the business as VAT registered.'); }
        DB::table('resellers')->where('id', $resellerId)->update(['billing_settings' => json_encode($stored, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        return $this->settings($resellerId);
    }

    /** Splits a gross (tax-inclusive) or net amount into subtotal and VAT. @return array{subtotal_minor:int,vat_minor:int,total_minor:int} */
    public static function splitVat(int $amountMinor, int $rateBp, bool $inclusive): array
    {
        if ($rateBp <= 0) { return ['subtotal_minor' => $amountMinor, 'vat_minor' => 0, 'total_minor' => $amountMinor]; }
        if ($inclusive) {
            $net = (int) round($amountMinor * 10000 / (10000 + $rateBp));
            return ['subtotal_minor' => $net, 'vat_minor' => $amountMinor - $net, 'total_minor' => $amountMinor];
        }
        $vat = (int) round($amountMinor * $rateBp / 10000);
        return ['subtotal_minor' => $amountMinor, 'vat_minor' => $vat, 'total_minor' => $amountMinor + $vat];
    }

    /** Issues (or returns the existing) invoice for a payment row. @param object $payment @return array<string,mixed> */
    public function issueForPayment(object $payment, ?array $settings = null): array
    {
        return DB::transaction(function () use ($payment, $settings) {
            $resellerId = (int)$payment->reseller_id;
            DB::table('resellers')->where('id', $resellerId)->lockForUpdate()->first(['id']);
            $existing = DB::table('billing_invoices')->where('billing_payment_id', $payment->id)->first();
            if ($existing) { return $this->present($existing, false); }
            $settings ??= $this->settings($resellerId);
            $client = DB::table('isp_clients')->where('id', $payment->isp_client_id)->first(['id', 'name', 'phone', 'email']);
            $package = DB::table('internet_packages')->where('id', $payment->internet_package_id)->first(['id', 'name', 'validity_minutes']);
            $meta = $payment->provider_metadata ? (json_decode((string)$payment->provider_metadata, true) ?: []) : [];
            $description = trim(($package?->name ?? 'Internet package').($package && $package->validity_minutes ? ' ('.self::validityLabel((int)$package->validity_minutes).')' : ''));
            $rateBp = ! empty($settings['vat_registered']) ? (int)$settings['vat_rate_bp'] : 0;
            $vat = self::splitVat((int)$payment->amount_minor, $rateBp, (bool)$settings['tax_inclusive']);
            $issuedAt = now();
            $paid = $payment->status === 'succeeded';
            $number = $this->nextNumber($resellerId, $settings, $issuedAt);
            $dueDays = (int)($settings['due_days'] ?? 0);
            $id = DB::table('billing_invoices')->insertGetId([
                'reseller_id' => $resellerId, 'isp_client_id' => $payment->isp_client_id, 'billing_payment_id' => $payment->id,
                'number' => $number, 'status' => $paid ? 'paid' : 'issued', 'currency' => (string)($payment->currency ?: 'KES'),
                'subtotal_minor' => $vat['subtotal_minor'], 'vat_minor' => $vat['vat_minor'], 'total_minor' => $vat['total_minor'],
                'vat_rate_bp' => $rateBp, 'tax_inclusive' => (bool)$settings['tax_inclusive'],
                'lines' => json_encode([['description' => $description, 'quantity' => 1, 'unit_minor' => $vat['subtotal_minor'], 'vat_minor' => $vat['vat_minor'], 'total_minor' => $vat['total_minor'], 'package_id' => $payment->internet_package_id ? (int)$payment->internet_package_id : null]], JSON_THROW_ON_ERROR),
                'buyer' => json_encode(array_filter(['name' => $client?->name, 'phone' => $client?->phone, 'email' => $client?->email, 'account_number' => $meta['phone'] ?? null], static fn($v) => $v !== null && $v !== ''), JSON_THROW_ON_ERROR),
                'seller' => json_encode(array_filter(['name' => $settings['business_name'] ?: null, 'address' => $settings['address'] ?: null, 'postal_code' => $settings['postal_code'] ?: null, 'town' => $settings['town'] ?: null, 'vat_number' => $rateBp > 0 ? ($settings['vat_number'] ?: null) : null], static fn($v) => $v !== null && $v !== ''), JSON_THROW_ON_ERROR),
                'issued_at' => $issuedAt, 'due_at' => $paid ? $issuedAt : ($dueDays > 0 ? $issuedAt->copy()->addDays($dueDays) : null),
                'paid_at' => $paid ? ($payment->updated_at ?? $issuedAt) : null, 'paid_reference' => $paid ? (string)($payment->provider_reference ?: $payment->reference) : null,
                'notes' => 'Issued for payment '.$payment->reference.' ('.$payment->provider.')',
                'created_at' => $issuedAt, 'updated_at' => $issuedAt,
            ]);
            $this->audit($resellerId, 'invoice.issued', $id, ['payment_id' => (int)$payment->id, 'number' => $number, 'total_minor' => $vat['total_minor'], 'vat_minor' => $vat['vat_minor'], 'status' => $paid ? 'paid' : 'issued']);
            return $this->present(DB::table('billing_invoices')->where('id', $id)->first(), false);
        });
    }

    /** Issues invoices for succeeded payments that have none. @return int number issued */
    public function issuePending(int $resellerId, ?array $settings = null): int
    {
        $settings ??= $this->settings($resellerId);
        if (empty($settings['auto_invoice'])) { return 0; }
        $payments = DB::table('billing_payments as p')->where('p.reseller_id', $resellerId)->where('p.status', 'succeeded')
            ->whereNotExists(static fn($q) => $q->selectRaw('1')->from('billing_invoices as i')->whereColumn('i.billing_payment_id', 'p.id'))
            ->orderBy('p.id')->limit(500)->get();
        $issued = 0;
        foreach ($payments as $payment) { $this->issueForPayment($payment, $settings); $issued++; }
        return $issued;
    }

    public function issuePendingForAll(): int
    {
        $issued = 0;
        foreach (DB::table('resellers')->whereIn('status', ['trial', 'active'])->orderBy('id')->pluck('id') as $resellerId) {
            try { $issued += $this->issuePending((int)$resellerId); } catch (Throwable $e) { report($e); }
        }
        return $issued;
    }

    /** Raises a manual invoice addressed to a client (monthly / postpaid). @return array<string,mixed> */
    public function create(int $resellerId, array $input, ?array $settings = null): array
    {
        return DB::transaction(function () use ($resellerId, $input, $settings) {
            DB::table('resellers')->where('id', $resellerId)->lockForUpdate()->first(['id']);
            $settings ??= $this->settings($resellerId);
            $client = DB::table('isp_clients')->where('id', (int)($input['isp_client_id'] ?? 0))->where('reseller_id', $resellerId)->first(['id', 'name', 'phone', 'email']);
            if (! $client) { throw new DomainException('Choose one of your clients for this invoice.', 404); }
            $lines = [];
            $subtotal = 0; $vatTotal = 0; $grand = 0;
            $rateBp = ! empty($settings['vat_registered']) ? (int)$settings['vat_rate_bp'] : 0;
            $inclusive = array_key_exists('tax_inclusive', $input) ? (bool)$input['tax_inclusive'] : (bool)$settings['tax_inclusive'];
            foreach ((array)($input['lines'] ?? []) as $line) {
                $quantity = max(1, (int)($line['quantity'] ?? 1));
                $unit = (int)($line['unit_minor'] ?? 0);
                if ($unit < 0) { throw new InvalidArgumentException('Line amounts cannot be negative.'); }
                $split = self::splitVat($unit * $quantity, $rateBp, $inclusive);
                $subtotal += $split['subtotal_minor']; $vatTotal += $split['vat_minor']; $grand += $split['total_minor'];
                $lines[] = ['description' => mb_substr(trim((string)($line['description'] ?? '')) ?: 'Internet service', 0, 160), 'quantity' => $quantity, 'unit_minor' => $unit, 'vat_minor' => $split['vat_minor'], 'total_minor' => $split['total_minor']];
            }
            if ($lines === []) { throw new InvalidArgumentException('Add at least one invoice line.'); }
            $issuedAt = now();
            $dueDays = array_key_exists('due_days', $input) ? (int)$input['due_days'] : (int)($settings['due_days'] ?? 0);
            $id = DB::table('billing_invoices')->insertGetId([
                'reseller_id' => $resellerId, 'isp_client_id' => $client->id, 'billing_payment_id' => null,
                'number' => $this->nextNumber($resellerId, $settings, $issuedAt), 'status' => 'issued', 'currency' => (string)($input['currency'] ?? 'KES'),
                'subtotal_minor' => $subtotal, 'vat_minor' => $vatTotal, 'total_minor' => $grand,
                'vat_rate_bp' => $rateBp, 'tax_inclusive' => $inclusive,
                'lines' => json_encode($lines, JSON_THROW_ON_ERROR),
                'buyer' => json_encode(array_filter(['name' => $client->name, 'phone' => $client->phone, 'email' => $client->email], static fn($v) => $v !== null && $v !== ''), JSON_THROW_ON_ERROR),
                'seller' => json_encode(array_filter(['name' => $settings['business_name'] ?: null, 'address' => $settings['address'] ?: null, 'postal_code' => $settings['postal_code'] ?: null, 'town' => $settings['town'] ?: null, 'vat_number' => $rateBp > 0 ? ($settings['vat_number'] ?: null) : null], static fn($v) => $v !== null && $v !== ''), JSON_THROW_ON_ERROR),
                'issued_at' => $issuedAt, 'due_at' => $dueDays > 0 ? $issuedAt->copy()->addDays($dueDays) : null,
                'notes' => isset($input['notes']) ? mb_substr((string)$input['notes'], 0, 500) : null,
                'created_at' => $issuedAt, 'updated_at' => $issuedAt,
            ]);
            $this->audit($resellerId, 'invoice.issued', $id, ['number' => DB::table('billing_invoices')->where('id', $id)->value('number'), 'total_minor' => $grand, 'vat_minor' => $vatTotal, 'client_id' => (int)$client->id, 'manual' => true]);
            return $this->present(DB::table('billing_invoices')->where('id', $id)->first());
        });
    }

    /** Records an out-of-band settlement (bank transfer, cash) against an issued invoice and books it as a manual payment. */
    public function markPaid(int $resellerId, int $invoiceId, ?string $reference = null, ?int $receivedMinor = null): array
    {
        return DB::transaction(function () use ($resellerId, $invoiceId, $reference, $receivedMinor) {
            $invoice = DB::table('billing_invoices')->where('id', $invoiceId)->where('reseller_id', $resellerId)->lockForUpdate()->first();
            if (! $invoice) { throw new DomainException('Invoice not found.', 404); }
            if ($invoice->status !== 'issued') { throw new DomainException('Only issued invoices can be marked as paid (this one is '.$invoice->status.').', 409); }
            $received = $receivedMinor ?? (int)$invoice->total_minor;
            if ($received < 0) { throw new InvalidArgumentException('The received amount cannot be negative.'); }
            $paymentId = null;
            if ($received > 0) {
                $now = now();
                $paymentId = DB::table('billing_payments')->insertGetId([
                    'reseller_id' => $resellerId, 'isp_client_id' => $invoice->isp_client_id, 'internet_package_id' => null,
                    'provider' => 'manual', 'reference' => 'MANUAL-'.Str::upper(Str::random(18)), 'idempotency_key' => hash('sha256', 'invoice:'.$invoiceId),
                    'amount_minor' => $received, 'currency' => $invoice->currency, 'status' => 'succeeded',
                    'provider_metadata' => json_encode(['invoice_id' => $invoiceId, 'invoice_number' => $invoice->number, 'method' => 'manual', 'received_reference' => $reference], JSON_THROW_ON_ERROR),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            DB::table('billing_invoices')->where('id', $invoiceId)->update(['status' => 'paid', 'paid_at' => now(), 'paid_reference' => $reference !== null && $reference !== '' ? mb_substr($reference, 0, 60) : ($paymentId ? 'manual' : null), 'billing_payment_id' => $paymentId, 'updated_at' => now()]);
            $this->audit($resellerId, 'invoice.paid', $invoiceId, ['number' => $invoice->number, 'received_minor' => $received, 'total_minor' => (int)$invoice->total_minor, 'payment_id' => $paymentId, 'reference' => $reference]);
            return $this->present(DB::table('billing_invoices')->where('id', $invoiceId)->first());
        });
    }

    public function void(int $resellerId, int $invoiceId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($resellerId, $invoiceId, $reason) {
            $invoice = DB::table('billing_invoices')->where('id', $invoiceId)->where('reseller_id', $resellerId)->lockForUpdate()->first();
            if (! $invoice) { throw new DomainException('Invoice not found.', 404); }
            if ($invoice->status !== 'issued') { throw new DomainException('Only issued invoices can be voided (this one is '.$invoice->status.').', 409); }
            DB::table('billing_invoices')->where('id', $invoiceId)->update(['status' => 'void', 'voided_at' => now(), 'notes' => trim(($invoice->notes ? $invoice->notes."\n" : '').'Voided'.($reason !== null && $reason !== '' ? ': '.$reason : '.')), 'updated_at' => now()]);
            $this->audit($resellerId, 'invoice.voided', $invoiceId, ['number' => $invoice->number, 'reason' => $reason]);
            return $this->present(DB::table('billing_invoices')->where('id', $invoiceId)->first());
        });
    }

    /**
     * Dunning pass: logs one reminder per invoice and stage (T-3d, T-1d before the due date; +1d, +7d after it),
     * sending SMS only when the reseller opted in and has an SMS provider. Safe to run every minute.
     * @return array{reminders:int,sms:int,logged:int,failed:int}
     */
    public function sendReminders(?int $resellerId = null, int $limit = 200): array
    {
        $counts = ['reminders' => 0, 'sms' => 0, 'logged' => 0, 'failed' => 0];
        $resellerIds = $resellerId !== null ? [$resellerId] : DB::table('billing_invoices')->where('status', 'issued')->whereNotNull('due_at')->distinct()->orderBy('reseller_id')->pluck('reseller_id')->map(static fn($v) => (int)$v)->all();
        foreach ($resellerIds as $rid) {
            $settings = $this->settings($rid);
            if (empty($settings['dunning']['enabled'])) { continue; }
            $invoices = DB::table('billing_invoices')->where('reseller_id', $rid)->where('status', 'issued')->whereNotNull('due_at')->orderBy('due_at')->limit($limit)->get();
            foreach ($invoices as $invoice) {
                $stage = self::stageFor($invoice->due_at, (array)$settings['dunning']);
                if ($stage === null || DB::table('billing_invoice_reminders')->where('invoice_id', $invoice->id)->where('stage', $stage)->exists()) { continue; }
                $message = $this->reminderMessage($invoice, $settings, $stage);
                $recipient = $this->recipientFor($invoice);
                $channel = empty($settings['dunning']['sms']) || $recipient === null ? 'log' : 'sms';
                $smsLogId = null;
                if ($channel === 'sms') {
                    try { $result = $this->sms->send($rid, [$recipient], $message, 'invoice-reminders'); $smsLogId = $result['sms_log_id'] ?? null; }
                    catch (Throwable $e) { report($e); $channel = 'failed'; }
                }
                DB::table('billing_invoice_reminders')->insert(['invoice_id' => $invoice->id, 'reseller_id' => $rid, 'stage' => $stage, 'channel' => $channel, 'sms_log_id' => $smsLogId, 'recipient' => $channel === 'sms' || $channel === 'failed' ? $recipient : null, 'message' => $message, 'created_at' => now(), 'updated_at' => now()]);
                $this->audit($rid, 'invoice.reminder.'.$stage, (int)$invoice->id, ['number' => $invoice->number, 'channel' => $channel, 'sms_log_id' => $smsLogId]);
                $counts['reminders']++;
                $counts[$channel === 'failed' ? 'failed' : ($channel === 'sms' ? 'sms' : 'logged')]++;
            }
        }
        return $counts;
    }

    public static function stageFor(?string $dueAt, array $dunning): ?string
    {
        if (! $dueAt) { return null; }
        $diff = Carbon::parse($dueAt)->getTimestamp() - Carbon::now()->getTimestamp();
        $days = (int) ceil(abs($diff) / 86400);
        if ($diff >= 0) { return in_array($days, array_map('intval', (array)($dunning['remind_before_days'] ?? [])), true) ? 'before_'.$days.'d' : null; }
        return in_array($days, array_map('intval', (array)($dunning['remind_after_days'] ?? [])), true) ? 'after_'.$days.'d' : null;
    }

    /** @param array<string,mixed> $filters */
    public function list(int $resellerId, array $filters): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = DB::table('billing_invoices')->where('reseller_id', $resellerId);
        if (! empty($filters['status'])) { $query->where('status', (string)$filters['status']); }
        if (! empty($filters['isp_client_id'])) { $query->where('isp_client_id', (int)$filters['isp_client_id']); }
        if (! empty($filters['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$filters['month'])) {
            $start = Carbon::createFromFormat('!Y-m', (string)$filters['month']);
            $query->where('issued_at', '>=', $start->format('Y-m-d H:i:s'))->where('issued_at', '<', $start->copy()->addMonth()->format('Y-m-d H:i:s'));
        }
        if (! empty($filters['from'])) { $query->where('issued_at', '>=', $filters['from'].' 00:00:00'); }
        if (! empty($filters['to'])) { $query->where('issued_at', '<=', $filters['to'].' 23:59:59'); }
        $perPage = max(1, min(100, (int)($filters['per_page'] ?? 25)));
        return $query->orderByDesc('id')->paginate($perPage)->appends($filters)->through(fn($row) => $this->present($row));
    }

    /** VAT return figures for one month, grouped by rate. @return array<string,mixed> */
    public function vatSummary(int $resellerId, string $month): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) { throw new InvalidArgumentException('Use YYYY-MM for the month.'); }
        $start = Carbon::createFromFormat('!Y-m', $month);
        $end = $start->copy()->addMonth();
        $base = DB::table('billing_invoices')->where('reseller_id', $resellerId)->where('issued_at', '>=', $start->format('Y-m-d H:i:s'))->where('issued_at', '<', $end->format('Y-m-d H:i:s'));
        $rates = (clone $base)->whereIn('status', ['issued', 'paid'])->groupBy('vat_rate_bp')->orderBy('vat_rate_bp')
            ->get(['vat_rate_bp', DB::raw('count(*) as invoices'), DB::raw('sum(subtotal_minor) as subtotal_minor'), DB::raw('sum(vat_minor) as vat_minor'), DB::raw('sum(total_minor) as total_minor')])
            ->map(static fn($r) => ['vat_rate_bp' => (int)$r->vat_rate_bp, 'invoices' => (int)$r->invoices, 'subtotal_minor' => (int)$r->subtotal_minor, 'vat_minor' => (int)$r->vat_minor, 'total_minor' => (int)$r->total_minor])->all();
        return ['month' => $month, 'vat_registered' => (bool)$this->settings($resellerId)['vat_registered'], 'rates' => $rates, 'voided' => (clone $base)->where('status', 'void')->count(), 'subtotal_minor' => array_sum(array_column($rates, 'subtotal_minor')), 'vat_minor' => array_sum(array_column($rates, 'vat_minor')), 'total_minor' => array_sum(array_column($rates, 'total_minor'))];
    }

    /** @param object $row @return array<string,mixed> */
    public function present(object $row, bool $withReminders = true): array
    {
        $invoice = (array)$row;
        foreach (['lines', 'buyer', 'seller'] as $key) { $invoice[$key] = isset($invoice[$key]) ? json_decode((string)$invoice[$key], true) : null; }
        foreach (['id', 'reseller_id', 'subtotal_minor', 'vat_minor', 'total_minor', 'vat_rate_bp'] as $key) { $invoice[$key] = (int)($invoice[$key] ?? 0); }
        $invoice['isp_client_id'] = isset($invoice['isp_client_id']) ? (int)$invoice['isp_client_id'] : null;
        $invoice['billing_payment_id'] = isset($invoice['billing_payment_id']) ? (int)$invoice['billing_payment_id'] : null;
        $invoice['tax_inclusive'] = (bool)($invoice['tax_inclusive'] ?? true);
        $invoice['print_url'] = URL::temporarySignedRoute('invoice.print', now()->addMinutes(30), ['invoice' => (int)$row->id]);
        if ($withReminders) { $invoice['reminders'] = DB::table('billing_invoice_reminders')->where('invoice_id', $row->id)->orderBy('id')->get(['stage', 'channel', 'recipient', 'created_at'])->map(static fn($r) => (array)$r)->all(); }
        return $invoice;
    }

    private function nextNumber(int $resellerId, array $settings, Carbon $issuedAt): string
    {
        $prefix = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', (string)($settings['invoice_prefix'] ?? 'INV'))) ?: 'INV';
        $base = $prefix.'-'.$issuedAt->format('Ym').'-';
        $sequence = (int)DB::table('billing_invoices')->where('reseller_id', $resellerId)->where('number', 'like', $base.'%')->count();
        do {
            $sequence++;
            $number = $base.sprintf('%04d', $sequence);
        } while (DB::table('billing_invoices')->where('reseller_id', $resellerId)->where('number', $number)->exists());
        return $number;
    }

    private function recipientFor(object $invoice): ?string
    {
        $buyer = $invoice->buyer ? (json_decode((string)$invoice->buyer, true) ?: []) : [];
        if (! empty($buyer['phone'])) { return (string)$buyer['phone']; }
        $phone = $invoice->isp_client_id ? DB::table('isp_clients')->where('id', $invoice->isp_client_id)->value('phone') : null;
        return $phone !== null && $phone !== '' ? (string)$phone : null;
    }

    private function reminderMessage(object $invoice, array $settings, string $stage): string
    {
        $total = number_format(((int)$invoice->total_minor) / 100, 2);
        $business = $settings['business_name'] ?: 'Your ISP';
        $overdue = str_starts_with($stage, 'after_');
        $text = ($overdue ? 'OVERDUE: ' : 'Reminder: ').$business.' invoice '.$invoice->number.' of KES '.$total.($invoice->due_at ? ($overdue ? ' was due on ' : ' is due on ').Carbon::parse($invoice->due_at)->format('j M Y') : '').'.';
        $paybill = DB::table('reseller_payment_methods as a')->join('payment_method_catalog as c', 'c.id', '=', 'a.payment_method_catalog_id')->where('a.reseller_id', $invoice->reseller_id)->where('c.code', 'mpesa_paybill')->where('a.enabled', true)->value('a.credentials_encrypted');
        if ($paybill) {
            $credentials = json_decode(Crypt::decryptString((string)$paybill), true) ?: [];
            if (! empty($credentials['paybill'])) { $text .= ' Pay via M-Pesa Paybill '.$credentials['paybill'].'.'; }
            elseif (! empty($credentials['till'])) { $text .= ' Pay via M-Pesa Buy Goods Till '.$credentials['till'].'.'; }
        }
        return $text;
    }

    public static function validityLabel(int $minutes): string
    {
        if ($minutes < 60) { return $minutes.' min'; }
        if ($minutes < 1440) { $hours = $minutes / 60; return ($hours == (int) $hours ? (string)(int) $hours : (string) round($hours, 1)).' hour'.($hours == 1 ? '' : 's'); }
        $days = $minutes / 1440;
        return ($days == (int) $days ? (string)(int) $days : (string) round($days, 1)).' day'.($days == 1 ? '' : 's');
    }

    private function audit(int $resellerId, string $event, int $invoiceId, array $metadata): void
    {
        DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'event' => $event, 'subject_type' => 'billing_invoice', 'subject_id' => (string)$invoiceId, 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
