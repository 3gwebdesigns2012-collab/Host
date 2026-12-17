<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\EtimsConfig;
use App\Models\EtimsInvoice;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Strictly Optional Kenya Revenue Authority (KRA) eTIMS OSCU / VSCU integration.
 * Platform administrators and organization accounts can configure their own KRA PIN,
 * Branch ID, Device Serial & CMC Key and optionally transmit tax invoices.
 */
class KraEtimsService
{
    public function getPlatformConfig(): EtimsConfig
    {
        return EtimsConfig::query()->firstOrCreate(
            ['owner_type' => 'platform', 'user_id' => null],
            ['is_enabled' => false, 'environment' => 'sandbox', 'branch_id' => '00', 'default_tax_code' => 'B']
        );
    }

    public function getOrganizationConfig(User $organization): EtimsConfig
    {
        $existing = EtimsConfig::query()->where('owner_type', 'organization')->where('user_id', $organization->id)->first();
        if ($existing) {
            return $existing;
        }

        // Upgrade an existing account's legacy config in place rather than creating a duplicate.
        $legacy = EtimsConfig::query()->where('owner_type', 'dealer')->where('user_id', $organization->id)->first();
        if ($legacy) {
            $legacy->forceFill(['owner_type' => 'organization'])->save();

            return $legacy;
        }

        return EtimsConfig::query()->firstOrCreate(
            ['owner_type' => 'organization', 'user_id' => $organization->id],
            [
                'is_enabled' => false,
                'environment' => 'sandbox',
                'kra_pin' => $organization->kra_pin,
                'taxpayer_name' => $organization->organization_name ?: $organization->name,
                'branch_id' => '00',
                'default_tax_code' => 'B',
            ]
        );
    }

    public function saveConfig(EtimsConfig $config, array $data): EtimsConfig
    {
        $update = [
            'is_enabled' => ! empty($data['is_enabled']),
            'environment' => in_array($data['environment'] ?? 'sandbox', ['sandbox', 'production'], true) ? $data['environment'] : 'sandbox',
            'kra_pin' => ! empty($data['kra_pin']) ? strtoupper(trim((string) $data['kra_pin'])) : null,
            'taxpayer_name' => ! empty($data['taxpayer_name']) ? trim((string) $data['taxpayer_name']) : null,
            'branch_id' => trim((string) ($data['branch_id'] ?? '00')) ?: '00',
            'device_serial' => ! empty($data['device_serial']) ? trim((string) $data['device_serial']) : null,
            'api_base_url' => ! empty($data['api_base_url']) ? rtrim(trim((string) $data['api_base_url']), '/') : null,
            'vat_registered' => ! empty($data['vat_registered']),
            'default_tax_code' => in_array($data['default_tax_code'] ?? 'B', ['A', 'B', 'C', 'D', 'E'], true) ? $data['default_tax_code'] : 'B',
        ];

        if (! empty($data['cmc_key'])) {
            $update['cmc_key_encrypted'] = Crypt::encryptString(trim((string) $data['cmc_key']));
        }

        $config->update($update);

        return $config->fresh();
    }

    public function createAndOptionallySubmitInvoice(EtimsConfig $config, ?User $actor, array $input, bool $submitNow = false): EtimsInvoice
    {
        $taxCode = $input['tax_code'] ?? $config->default_tax_code ?? 'B';
        $rate = match ($taxCode) {
            'B' => $config->vat_registered ? 0.16 : 0.0,
            'E' => $config->vat_registered ? 0.08 : 0.0,
            default => 0.0,
        };

        $items = $input['items'] ?? [[
            'name' => $input['item_description'] ?? 'IT Services and Digital Solutions',
            'qty' => (float) ($input['qty'] ?? 1),
            'unit_price_kes' => (float) ($input['amount_kes'] ?? 0),
        ]];

        $subtotal = 0.0;
        foreach ($items as $it) {
            $subtotal += ((float) ($it['qty'] ?? 1)) * ((float) ($it['unit_price_kes'] ?? 0));
        }
        $vat = round($subtotal * $rate, 2);
        $total = round($subtotal + $vat, 2);

        $invoice = EtimsInvoice::query()->create([
            'invoice_no' => 'ETIMS-'.date('Ymd').'-'.strtoupper(Str::random(6)),
            'etims_config_id' => $config->id,
            'user_id' => $actor?->id,
            'transaction_id' => $input['transaction_id'] ?? null,
            'customer_name' => trim((string) $input['customer_name']),
            'customer_pin' => ! empty($input['customer_pin']) ? strtoupper(trim((string) $input['customer_pin'])) : null,
            'customer_email' => ! empty($input['customer_email']) ? trim((string) $input['customer_email']) : null,
            'currency' => 'KES',
            'subtotal_kes' => round($subtotal, 2),
            'vat_kes' => $vat,
            'total_kes' => $total,
            'tax_code' => $taxCode,
            'items_json' => $items,
            'status' => 'draft',
        ]);

        if ($submitNow && $config->is_enabled) {
            return $this->submitInvoice($invoice, $config);
        }

        return $invoice;
    }

    public function submitInvoice(EtimsInvoice $invoice, ?EtimsConfig $config = null): EtimsInvoice
    {
        $config ??= $invoice->config;
        if (! $config || ! $config->is_enabled) {
            return $invoice;
        }

        $payload = [
            'tin' => $config->kra_pin,
            'bhfId' => $config->branch_id,
            'invcNo' => $invoice->invoice_no,
            'custTin' => $invoice->customer_pin,
            'custNm' => $invoice->customer_name,
            'totTaxblAmt' => $invoice->subtotal_kes,
            'totTaxAmt' => $invoice->vat_kes,
            'totAmt' => $invoice->total_kes,
            'taxTyCd' => $invoice->tax_code,
            'itemList' => $invoice->items_json,
        ];

        // Live HTTP transmission when API base URL & CMC key are provided
        if (! empty($config->api_base_url) && $config->hasCmcKey()) {
            try {
                $cmc = Crypt::decryptString($config->cmc_key_encrypted);
                $resp = Http::timeout(12)
                    ->withHeaders([
                        'tin' => (string) $config->kra_pin,
                        'bhfId' => (string) $config->branch_id,
                        'cmcKey' => $cmc,
                        'Accept' => 'application/json',
                    ])
                    ->post($config->api_base_url.'/saveTrnsSalesOsdc', $payload);

                $json = $resp->json() ?: ['raw' => Str::limit($resp->body(), 400)];
                if ($resp->successful() && (($json['resultCd'] ?? '000') === '000')) {
                    $cuNo = (string) ($json['data']['rcptNo'] ?? 'CU-'.strtoupper(Str::random(8)));
                    $scuNo = (string) ($json['data']['totRcptNo'] ?? 'SCU-'.random_int(100000, 999999));
                    $sig = (string) ($json['data']['rcptSign'] ?? strtoupper(Str::random(16)));
                    $qr = "https://etims.kra.go.ke/common/link/etims/receipt/indexEtimsReceiptData?Data={$config->kra_pin}{$config->branch_id}{$sig}";

                    $invoice->update([
                        'status' => 'accepted',
                        'cu_invoice_no' => $cuNo,
                        'scu_receipt_no' => $scuNo,
                        'internal_data_sig' => $sig,
                        'qr_payload' => $qr,
                        'response_json' => $json,
                        'submitted_at' => now(),
                    ]);

                    return $invoice->fresh();
                }

                $invoice->update([
                    'status' => 'failed',
                    'response_json' => $json,
                    'submitted_at' => now(),
                ]);

                return $invoice->fresh();
            } catch (\Throwable $e) {
                $invoice->update([
                    'status' => 'failed',
                    'response_json' => ['error' => $e->getMessage()],
                    'submitted_at' => now(),
                ]);

                return $invoice->fresh();
            }
        }

        // Sandbox simulation receipt when environment=sandbox and no live OSCU endpoint configured yet
        if ($config->environment === 'sandbox') {
            $sig = 'SBX'.strtoupper(Str::random(13));
            $cuNo = 'SBX-CU-'.date('Ymd').'-'.random_int(1000, 9999);
            $scuNo = 'SBX-SCU-'.random_int(100000, 999999);
            $pin = $config->kra_pin ?: 'P000000000X';
            $invoice->update([
                'status' => 'accepted',
                'cu_invoice_no' => $cuNo,
                'scu_receipt_no' => $scuNo,
                'internal_data_sig' => $sig,
                'qr_payload' => "https://etims-sbx.kra.go.ke/verify?Data={$pin}{$config->branch_id}{$sig}",
                'response_json' => ['mode' => 'sandbox', 'resultCd' => '000', 'resultMsg' => 'Sandbox simulated acceptance (add live OSCU URL & CMC key for production).'],
                'submitted_at' => now(),
            ]);

            return $invoice->fresh();
        }

        $invoice->update([
            'status' => 'failed',
            'response_json' => ['error' => 'Production mode requires both KRA eTIMS API Base URL and CMC Key.'],
            'submitted_at' => now(),
        ]);

        return $invoice->fresh();
    }
}
