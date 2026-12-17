<?php
namespace App\Services\Billing;

use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * KRA eTIMS submission of tax invoices through the Online Sales Control (OSC) API.
 *
 * Flow: POST /auth/token (client credentials + SHA-256 signature of client id, secret and request time) → bearer
 * token, then POST /sales/declaration with the invoice mapped to the OSC "declaration" object. A successful
 * declaration (resultCd 000) returns the KRA receipt number and QR string that must appear on the printed invoice;
 * both are stored on the invoice. Field names follow the published OSC specification and live in declarationPayload()
 * so they can be adjusted after onboarding without touching the billing flow. Secrets are encrypted at rest and never
 * returned by the API.
 */
final class EtimsService
{
    public const ENDPOINTS = ['sandbox' => 'https://etims-api-sandbox.kra.go.ke', 'production' => 'https://etims-api.kra.go.ke'];
    public const DEFAULTS = ['enabled' => false, 'env' => 'sandbox', 'sdc_id' => '', 'sdc_name' => '', 'item_code' => 'INTERNET-SVC', 'item_name' => 'Internet service', 'auto_submit' => true, 'invoice_category' => 'Tax Invoice', 'customer_pin_default' => 'P000000000Z', 'tax_code' => 'A'];
    private const PAYMENT_TYPES = ['mpesa' => '04', 'mpesa_paybill' => '04', 'airtel' => '04', 'snapcashpay' => '04', 'voucher' => '01', 'manual' => '01', 'cash' => '01'];

    public function __construct(private readonly InvoiceService $invoices) {}

    /** Public (secret-free) eTIMS settings for a reseller. @return array<string,mixed> */
    public function settings(int $resellerId): array
    {
        $billing = $this->invoices->settings($resellerId);
        $stored = (array)($billing['etims'] ?? []);
        $settings = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        $settings['enabled'] = (bool)($settings['enabled'] ?? false);
        $settings['auto_submit'] = (bool)($settings['auto_submit'] ?? true);
        $settings['env'] = in_array($settings['env'], ['sandbox', 'production'], true) ? $settings['env'] : 'sandbox';
        $settings['endpoint'] = self::ENDPOINTS[$settings['env']];
        $credentials = $this->credentials($resellerId);
        $settings['configured'] = $credentials['client_id'] !== '' && $credentials['client_secret'] !== '';
        $settings['client_id_set'] = $credentials['client_id'] !== '';
        return $settings;
    }

    /** @param array<string,mixed> $patch @return array<string,mixed> */
    public function updateSettings(int $resellerId, array $patch): array
    {
        $billing = $this->invoices->settings($resellerId);
        $etims = array_merge((array)($billing['etims'] ?? []), array_intersect_key($patch, self::DEFAULTS));
        if (isset($patch['enabled'])) { $etims['enabled'] = (bool)$patch['enabled']; }
        if (isset($patch['auto_submit'])) { $etims['auto_submit'] = (bool)$patch['auto_submit']; }
        if (isset($patch['env'])) { $etims['env'] = in_array($patch['env'], ['sandbox', 'production'], true) ? $patch['env'] : 'sandbox'; }
        $this->invoices->updateSettings($resellerId, ['etims' => $etims]);
        if (array_key_exists('client_id', $patch) || array_key_exists('client_secret', $patch)) {
            $credentials = $this->credentials($resellerId);
            if (array_key_exists('client_id', $patch)) { $credentials['client_id'] = trim((string)$patch['client_id']); }
            if (array_key_exists('client_secret', $patch)) { $credentials['client_secret'] = trim((string)$patch['client_secret']); }
            DB::table('resellers')->where('id', $resellerId)->update(['etims_credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR)), 'updated_at' => now()]);
            Cache::forget($this->tokenKey($resellerId, (string)($etims['env'] ?? 'sandbox')));
        }
        return $this->settings($resellerId);
    }

    /** @return array<string,string> */
    private function credentials(int $resellerId): array
    {
        $encrypted = DB::table('resellers')->where('id', $resellerId)->value('etims_credentials_encrypted');
        if (! $encrypted) { return ['client_id' => '', 'client_secret' => '']; }
        try { $decoded = json_decode(Crypt::decryptString((string)$encrypted), true) ?: []; }
        catch (Throwable) { return ['client_id' => '', 'client_secret' => '']; }
        return ['client_id' => (string)($decoded['client_id'] ?? ''), 'client_secret' => (string)($decoded['client_secret'] ?? '')];
    }

    private function tokenKey(int $resellerId, string $env): string { return 'etims:token:'.$resellerId.':'.$env; }

    /** OSC client-credentials login; the token is cached for 20 minutes per reseller. */
    public function token(int $resellerId, ?array $settings = null): string
    {
        $settings ??= $this->settings($resellerId);
        $credentials = $this->credentials($resellerId);
        if ($credentials['client_id'] === '' || $credentials['client_secret'] === '') { throw new DomainException('eTIMS client credentials are not configured.', 409); }
        return (string)Cache::remember($this->tokenKey($resellerId, (string)$settings['env']), now()->addMinutes(20), function () use ($resellerId, $credentials, $settings) {
            $reqTime = now()->format('YmdHis');
            $response = Http::asForm()->acceptJson()->timeout(20)->withHeaders(['reqtime' => $reqTime, 'reqip' => request()->ip() ?: '127.0.0.1'])
                ->post($settings['endpoint'].'/auth/token', [
                    'grant_type' => 'client_credentials', 'client_id' => $credentials['client_id'], 'client_secret' => $credentials['client_secret'],
                    'signature' => hash('sha256', $credentials['client_id'].$credentials['client_secret'].$reqTime),
                ]);
            $token = (string)($response->json('token') ?? '');
            if (! $response->successful() || $token === '') {
                Cache::forget($this->tokenKey($resellerId, (string)$settings['env']));
                throw new DomainException('eTIMS login failed (HTTP '.$response->status().($response->json('resultMsg') ? ': '.$response->json('resultMsg') : '').').', 502);
            }
            return $token;
        });
    }

    /** Maps an invoice to the OSC sales declaration object. @return array<string,mixed> */
    public function declarationPayload(object $invoice, array $settings, ?object $payment = null): array
    {
        $buyer = json_decode((string)($invoice->buyer ?? ''), true) ?: [];
        $seller = json_decode((string)($invoice->seller ?? ''), true) ?: [];
        $lines = json_decode((string)($invoice->lines ?? ''), true) ?: [];
        $money = static fn($minor) => number_format(((int)$minor) / 100, 2, '.', '');
        $items = [];
        foreach ($lines as $index => $line) {
            $quantity = max(1, (int)($line['quantity'] ?? 1));
            $items[] = [
                'itemSeq' => (string)($index + 1), 'itemNm' => (string)($line['description'] ?? $settings['item_name']), 'itemCd' => (string)$settings['item_code'], 'itemClsCd' => (string)($settings['item_class_code'] ?? ''),
                'pkgUnitCd' => 'NT', 'qty' => (string)$quantity, 'unitPrc' => $money(((int)($line['total_minor'] ?? 0)) / $quantity),
                'taxCd' => ((int)$invoice->vat_rate_bp) > 0 ? (string)$settings['tax_code'] : 'B', 'taxblAmt' => $money((int)($line['total_minor'] ?? 0) - (int)($line['vat_minor'] ?? 0)), 'taxAmt' => $money($line['vat_minor'] ?? 0), 'totAmt' => $money($line['total_minor'] ?? 0),
                'invcFeeeAmt' => '0.00', 'trnUseYn' => 'N',
            ];
        }
        $pin = trim((string)($buyer['pin'] ?? '')) ?: (string)$settings['customer_pin_default'];
        return ['declaration' => [
            'sdcId' => (string)$settings['sdc_id'], 'sdcName' => (string)$settings['sdc_name'], 'invoiceType' => $invoice->status === 'paid' ? 'Cash Sale' : 'Credit Sale',
            'invoiceCategory' => (string)$settings['invoice_category'], 'trdInvcNo' => (string)$invoice->number, 'trdInvcRcptNo' => '', 'trdInvcSdt' => \Illuminate\Support\Carbon::parse($invoice->issued_at)->format('YmdHis'),
            'trdInvcId' => (string)$invoice->number, 'custTin' => $pin, 'custName' => (string)($buyer['name'] ?? 'Customer'), 'custEmail' => (string)($buyer['email'] ?? ''), 'custMobile' => (string)($buyer['phone'] ?? ''),
            'salesType' => 'N', 'rcptPblicceYn' => 'Y', 'pmtType' => (string)(self::PAYMENT_TYPES[(string)($payment->provider ?? 'manual')] ?? '01'),
            'cmmsVatNm' => (string)($seller['name'] ?? ''), 'totItemCnt' => (string)count($items), 'taxAmt' => $money($invoice->vat_minor ?? 0), 'totTaxblAmt' => $money($invoice->subtotal_minor ?? 0), 'totAmt' => $money($invoice->total_minor ?? 0),
            'totCshrWt' => $money($invoice->total_minor ?? 0), 'prc' => 'RemitOva', 'stockRlsYn' => 'N', 'items' => $items,
        ]];
    }

    /** Submits one invoice to eTIMS and records the outcome on it. @return array<string,mixed> */
    public function submitInvoice(int $resellerId, int $invoiceId): array
    {
        $invoice = DB::table('billing_invoices')->where('id', $invoiceId)->where('reseller_id', $resellerId)->first();
        if (! $invoice) { throw new DomainException('Invoice not found.', 404); }
        if (! in_array($invoice->status, ['issued', 'paid'], true)) { throw new DomainException('Void invoices are not submitted to eTIMS.', 409); }
        if ($invoice->etims_status === 'submitted') { throw new DomainException('Invoice '.$invoice->number.' was already submitted to eTIMS (receipt '.$invoice->etims_receipt_no.').', 409); }
        $settings = $this->settings($resellerId);
        if (! $settings['enabled'] || ! $settings['configured']) { throw new DomainException('eTIMS is not enabled or the OSC client credentials are missing.', 409); }
        if ($settings['sdc_id'] === '') { throw new DomainException('Enter the eTIMS sales device controller (SDC) code before submitting.', 409); }
        $payment = $invoice->billing_payment_id ? DB::table('billing_payments')->where('id', $invoice->billing_payment_id)->first() : null;
        $payload = $this->declarationPayload($invoice, $settings, $payment);
        $outcome = ['invoice_id' => $invoiceId, 'number' => $invoice->number, 'status' => 'failed', 'receipt_no' => null, 'qr' => null, 'message' => null];
        try {
            $token = $this->token($resellerId, $settings);
            $response = Http::acceptJson()->withToken($token)->timeout(30)->withHeaders(['reqtime' => now()->format('YmdHis'), 'reqip' => request()->ip() ?: '127.0.0.1'])
                ->post($settings['endpoint'].'/sales/declaration', $payload);
            $body = $response->json() ?? [];
            $code = (string)($body['resultCd'] ?? '');
            if ($response->successful() && $code === '000') {
                $outcome['status'] = 'submitted'; $outcome['receipt_no'] = (string)($body['rcptNo'] ?? $body['invcNo'] ?? ''); $outcome['qr'] = (string)($body['qrCode'] ?? ''); $outcome['message'] = (string)($body['resultMsg'] ?? 'Succeeded');
            } else {
                $outcome['message'] = 'eTIMS rejected the invoice'.($code !== '' ? ' (resultCd '.$code.')' : '').': '.(string)($body['resultMsg'] ?? 'HTTP '.$response->status());
            }
            $outcome['result'] = $body;
        } catch (DomainException $e) {
            $outcome['message'] = $e->getMessage();
        } catch (Throwable $e) {
            $outcome['message'] = 'Could not reach eTIMS: '.$e->getMessage();
        }
        $this->record($resellerId, $invoice, $outcome);
        return $outcome;
    }

    /** Submits invoices awaiting eTIMS for resellers with auto-submit enabled. @return array{submitted:int,failed:int} */
    public function submitPending(int $resellerId, ?array $settings = null): array
    {
        $settings ??= $this->settings($resellerId);
        $counts = ['submitted' => 0, 'failed' => 0];
        if (! $settings['enabled'] || ! $settings['auto_submit'] || ! $settings['configured'] || $settings['sdc_id'] === '') { return $counts; }
        $invoices = DB::table('billing_invoices')->where('reseller_id', $resellerId)->whereIn('status', ['issued', 'paid'])->where('etims_status', 'pending')->orderBy('id')->limit(50)->get();
        foreach ($invoices as $invoice) {
            $outcome = $this->submitInvoice($resellerId, (int)$invoice->id);
            $counts[$outcome['status'] === 'submitted' ? 'submitted' : 'failed']++;
        }
        return $counts;
    }

    /** @return array{submitted:int,failed:int} */
    public function submitPendingForAll(): array
    {
        $totals = ['submitted' => 0, 'failed' => 0];
        foreach (DB::table('resellers')->whereIn('status', ['trial', 'active'])->orderBy('id')->pluck('id') as $resellerId) {
            try { $result = $this->submitPending((int)$resellerId); }
            catch (Throwable $e) { report($e); continue; }
            $totals['submitted'] += $result['submitted']; $totals['failed'] += $result['failed'];
        }
        return $totals;
    }

    private function record(int $resellerId, object $invoice, array $outcome): void
    {
        $submitted = $outcome['status'] === 'submitted';
        DB::table('billing_invoices')->where('id', $invoice->id)->update([
            'etims_status' => $submitted ? 'submitted' : 'failed',
            'etims_receipt_no' => $submitted ? Str::limit((string)$outcome['receipt_no'], 60, '') : null,
            'etims_qr' => $submitted ? (string)$outcome['qr'] : null,
            'etims_submitted_at' => $submitted ? now() : null,
            'etims_error' => $submitted ? null : Str::limit((string)$outcome['message'], 250, ''),
            'etims_response' => json_encode($outcome['result'] ?? ['message' => $outcome['message']], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
        DB::table('audit_events')->insert(['reseller_id' => $resellerId, 'event' => $submitted ? 'invoice.etims_submitted' : 'invoice.etims_failed', 'subject_type' => 'billing_invoice', 'subject_id' => (string)$invoice->id, 'metadata' => json_encode(['number' => $invoice->number, 'receipt_no' => $outcome['receipt_no'], 'message' => $outcome['message']], JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
