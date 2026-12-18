<?php
namespace App\Services\Payments;

use App\Services\Routeros\RouterProvisioner;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Matches M-Pesa Paybill / Till statement lines to the reseller's unresolved payments and activates the ones
 * that are proven paid. Matching is by account reference first (exact, case-insensitive), then by phone + amount
 * within a time window. Receipts already recorded on any payment are reported as duplicates so re-importing a
 * statement never activates anything twice. Nothing is activated in dry-run mode.
 */
final class StatementReconciliationService
{
    public const AWAITING_PROVIDERS = ['mpesa_paybill'];
    public const AWAITING_DAYS = 7;
    private const MAX_LISTED = 200;

    public function __construct(private readonly MpesaStatementParser $parser, private readonly RouterProvisioner $provisioner) {}

    /** @return array<string,mixed> */
    public function reconcile(int $resellerId, string $csv, ?string $filename = null, bool $dryRun = false, ?int $actorId = null, ?string $ip = null): array
    {
        $parsed = $this->parser->parse($csv);
        $candidates = DB::table('billing_payments')->where('reseller_id', $resellerId)->whereIn('status', ['pending', 'processing', 'expired'])->orderBy('created_at')->orderBy('id')->get();
        $byReference = []; $byPhoneAmount = [];
        foreach ($candidates as $payment) {
            $meta = json_decode((string)$payment->provider_metadata, true) ?: [];
            $phone = preg_replace('/\D+/', '', (string)($meta['phone'] ?? '')) ?: null;
            $byReference[strtoupper((string)$payment->reference)] = $payment;
            if ($phone !== null && $phone !== '') { $byPhoneAmount[substr($phone, -9) . '|' . (int)$payment->amount_minor][] = $payment; }
        }
        $knownReceipts = [];
        foreach (DB::table('billing_payments')->where('reseller_id', $resellerId)->whereIn('provider', ['mpesa', 'mpesa_paybill'])->whereNotNull('provider_reference')->pluck('provider_reference') as $receipt) { $knownReceipts[strtoupper((string)$receipt)] = true; }

        $result = ['dry_run' => $dryRun, 'filename' => $filename, 'rows' => count($parsed['lines']), 'matched' => 0, 'duplicates' => 0, 'failed_lines' => 0, 'unmatched' => 0, 'matched_payments' => [], 'unmatched_lines' => [], 'amount_mismatches' => [], 'warnings' => []];
        $matchedInThisRun = [];
        foreach ($parsed['lines'] as $line) {
            if ($line['receipt'] !== null && isset($knownReceipts[$line['receipt']])) { $result['duplicates']++; continue; }
            if ($this->parser->lineFailed($line)) { $result['failed_lines']++; continue; }
            $candidate = null; $how = null;
            if ($line['reference'] !== null && isset($byReference[$line['reference']])) {
                $candidate = $byReference[$line['reference']]; $how = 'reference';
                if ((int)$candidate->amount_minor !== $line['amount_minor']) {
                    $result['amount_mismatches'][] = array_merge($this->lineSummary($line), ['reference' => $candidate->reference, 'expected_minor' => (int)$candidate->amount_minor]);
                    $candidate = null; $how = null;
                }
            }
            if ($candidate === null && $line['phone'] !== null) {
                $key = substr($line['phone'], -9) . '|' . $line['amount_minor'];
                foreach ($byPhoneAmount[$key] ?? [] as $option) {
                    if (isset($matchedInThisRun[$option->id])) { continue; }
                    if (! $this->withinWindow($option, $line)) { continue; }
                    $candidate = $option; $how = 'phone_amount'; break;
                }
            }
            if ($candidate === null) {
                $result['unmatched']++;
                if (count($result['unmatched_lines']) < self::MAX_LISTED) { $result['unmatched_lines'][] = $this->lineSummary($line); }
                continue;
            }
            unset($byReference[strtoupper((string)$candidate->reference)], $byPhoneAmount[$this->phoneKey($candidate)]);
            $matchedInThisRun[$candidate->id] = true;
            $result['matched']++;
            $summary = array_merge($this->lineSummary($line), ['line_reference' => $line['reference'], 'payment_id' => (int)$candidate->id, 'reference' => $candidate->reference, 'matched_by' => $how]);
            if (! $dryRun) {
                $activation = $this->activate($candidate, $line, $how);
                $summary['paid_until'] = $activation['paid_until']; $summary['router'] = $activation['router_outcomes'];
                if ($activation['minutes'] < 1) { $result['warnings'][] = 'Payment ' . $candidate->reference . ' matched but its package has no validity; the session was not activated.'; }
            }
            $result['matched_payments'][] = $summary;
        }
        if (! $dryRun) {
            $importId = DB::table('payment_statement_imports')->insertGetId(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'provider' => 'mpesa', 'filename' => $filename, 'rows_total' => $result['rows'], 'matched_count' => $result['matched'], 'duplicate_count' => $result['duplicates'], 'unmatched_count' => $result['unmatched'], 'summary' => json_encode(['failed_lines' => $result['failed_lines'], 'amount_mismatches' => count($result['amount_mismatches']), 'warnings' => $result['warnings']], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
            $result['import_id'] = $importId;
            DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'payments.statement_imported', 'subject_type' => 'payment_statement_import', 'subject_id' => (string)$importId, 'metadata' => json_encode(['rows' => $result['rows'], 'matched' => $result['matched'], 'duplicates' => $result['duplicates'], 'unmatched' => $result['unmatched']], JSON_THROW_ON_ERROR), 'ip_address' => $ip, 'created_at' => now()]);
        }
        return $result;
    }

    /** Whether a phone+amount match is plausible in time: the payment was created before the money moved (+1 day tolerance) and at most 30 days earlier. */
    private function withinWindow(object $payment, array $line): bool
    {
        if ($line['time'] === null) { return true; }
        $created = strtotime((string)$payment->created_at);
        $paid = strtotime((string)$line['time']);
        if ($created === false || $paid === false) { return true; }
        return $paid >= $created - 86400 && $paid <= $created + 30 * 86400;
    }

    /** @return array{minutes:int,paid_until:?string,router_outcomes:array<string,string>} */
    private function activate(object $payment, array $line, string $how): array
    {
        $outcome = DB::transaction(function () use ($payment, $line, $how) {
            $locked = DB::table('billing_payments')->where('id', $payment->id)->where('reseller_id', $payment->reseller_id)->lockForUpdate()->first();
            if (! $locked || ! in_array($locked->status, ['pending', 'processing', 'expired'], true)) { return ['minutes' => 0, 'paid_until' => null, 'session_ids' => []]; }
            $minutes = (int)DB::table('internet_packages')->where('id', $locked->internet_package_id)->where('reseller_id', $locked->reseller_id)->value('validity_minutes');
            $meta = json_decode((string)$locked->provider_metadata, true) ?: [];
            $meta['mpesa_receipt'] = $line['receipt'];
            $meta['statement_match'] = ['receipt' => $line['receipt'], 'completed_at' => $line['time'], 'phone' => $line['phone'], 'amount_minor' => $line['amount_minor'], 'matched_by' => $how, 'confirmed_at' => now()->toIso8601String()];
            $paidUntil = $minutes > 0 ? now()->addMinutes($minutes) : null;
            DB::table('billing_payments')->where('id', $locked->id)->update(['status' => 'succeeded', 'provider_reference' => $locked->provider_reference ?: $line['receipt'], 'provider_metadata' => json_encode($meta, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            DB::table('isp_clients')->where('id', $locked->isp_client_id)->where('reseller_id', $locked->reseller_id)->update(['status' => 'active', 'updated_at' => now()]);
            $sessionIds = [];
            if ($minutes > 0) {
                DB::table('client_sessions')->where('billing_payment_id', $locked->id)->where('reseller_id', $locked->reseller_id)->update(['status' => 'active', 'paid_until' => $paidUntil, 'updated_at' => now()]);
                $sessionIds = array_map('intval', DB::table('client_sessions')->where('billing_payment_id', $locked->id)->where('reseller_id', $locked->reseller_id)->pluck('id')->all());
            }
            DB::table('audit_events')->insert(['reseller_id' => $locked->reseller_id, 'event' => 'payment.statement_matched', 'subject_type' => 'billing_payment', 'subject_id' => (string)$locked->id, 'metadata' => json_encode(['receipt' => $line['receipt'], 'matched_by' => $how, 'amount_minor' => $line['amount_minor'], 'phone' => $line['phone'], 'paid_until' => $paidUntil?->toIso8601String()], JSON_THROW_ON_ERROR), 'created_at' => now()]);
            return ['minutes' => $minutes, 'paid_until' => $paidUntil?->toIso8601String(), 'session_ids' => $sessionIds];
        });
        $routerOutcomes = [];
        foreach ($outcome['session_ids'] as $id) {
            try { $routerOutcomes[$id] = $this->provisioner->syncSession($id); } catch (Throwable) { $routerOutcomes[$id] = 'error'; }
        }
        return ['minutes' => $outcome['minutes'], 'paid_until' => $outcome['paid_until'], 'router_outcomes' => $routerOutcomes];
    }

    private function phoneKey(object $payment): string
    {
        $meta = json_decode((string)$payment->provider_metadata, true) ?: [];
        $phone = preg_replace('/\D+/', '', (string)($meta['phone'] ?? '')) ?: '';
        return substr($phone, -9) . '|' . (int)$payment->amount_minor;
    }

    /** @return array<string,mixed> */
    private function lineSummary(array $line): array
    {
        return ['receipt' => $line['receipt'], 'time' => $line['time'], 'phone' => $line['phone'], 'amount_minor' => $line['amount_minor'], 'reference' => $line['reference']];
    }
}
