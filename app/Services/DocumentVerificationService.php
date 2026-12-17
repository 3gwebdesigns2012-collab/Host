<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\VerifiedDocument;
use App\Support\BarcodeSvgGenerator;
use App\Support\BrandingConfig;
use App\Support\QrSvgGenerator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Registers every company-issued PDF document (contracts, receipts, project proposals,
 * service reports and CVs) in `verified_documents` and provides scannable QR + Code-39
 * Barcode data URIs backed by the public /verify-document/{code} authenticity portal.
 */
class DocumentVerificationService
{
    public function register(array $attributes): VerifiedDocument
    {
        $pdfBrand = BrandingConfig::pdf();
        $type = (string) ($attributes['document_type'] ?? 'document');
        $ref = (string) ($attributes['reference_number'] ?? ('REF-'.strtoupper(Str::random(8))));
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $type) ?: 'DOC', 0, 3));

        // Reuse existing valid verification record for the same document_type + reference_number
        $existing = VerifiedDocument::query()
            ->where('document_type', $type)
            ->where('reference_number', $ref)
            ->where('status', 'valid')
            ->first();

        if ($existing) {
            return $existing;
        }

        $code = $attributes['verification_code']
            ?? ('RMT-'.$prefix.'-'.date('Y').'-'.strtoupper(Str::random(6)));
        $barcode = BarcodeSvgGenerator::sanitize($attributes['barcode_value'] ?? $code);

        $hashPayload = json_encode([
            'code' => $code,
            'type' => $type,
            'ref' => $ref,
            'holder' => $attributes['holder_name'] ?? '',
            'amount' => $attributes['amount_kes'] ?? null,
            'meta' => $attributes['metadata_json'] ?? [],
        ]) ?: $code;

        $sha256 = (string) ($attributes['sha256_hash'] ?? hash('sha256', $hashPayload));

        return VerifiedDocument::query()->create([
            'verification_code' => $code,
            'barcode_value' => $barcode,
            'document_type' => $type,
            'title' => (string) ($attributes['title'] ?? 'Remitova Official Document'),
            'reference_number' => $ref,
            'holder_name' => $attributes['holder_name'] ?? null,
            'holder_email' => $attributes['holder_email'] ?? null,
            'holder_phone' => $attributes['holder_phone'] ?? null,
            'amount_kes' => $attributes['amount_kes'] ?? null,
            'currency' => (string) ($attributes['currency'] ?? 'KES'),
            'sha256_hash' => $sha256,
            'status' => 'valid',
            'signatory_name' => (string) ($attributes['signatory_name'] ?? $pdfBrand['signatory_name']),
            'signatory_title' => (string) ($attributes['signatory_title'] ?? $pdfBrand['signatory_title']),
            'issued_by' => $attributes['issued_by'] ?? auth()->id(),
            'subject_type' => $attributes['subject_type'] ?? null,
            'subject_id' => $attributes['subject_id'] ?? null,
            'metadata_json' => $attributes['metadata_json'] ?? [],
            'issued_at' => $attributes['issued_at'] ?? now(),
            'expires_at' => $attributes['expires_at'] ?? null,
        ]);
    }

    /**
     * Register safely inside views/controllers without failing if migrations haven't run yet.
     *
     * @return array{doc:?VerifiedDocument,code:string,url:string,qr_uri:string,barcode_uri:string,sha256:string}
     */
    public function makeSeal(array $attributes): array
    {
        $doc = null;
        if (Schema::hasTable('verified_documents')) {
            $doc = $this->register($attributes);
        }

        $code = $doc?->verification_code
            ?? (string) ($attributes['verification_code'] ?? $attributes['reference_number'] ?? 'RMT-DOC');
        $barcodeVal = $doc?->barcode_value ?? BarcodeSvgGenerator::sanitize($code);
        $url = url('/verify-document/'.urlencode($code));
        $sha = $doc?->sha256_hash ?? (string) ($attributes['sha256_hash'] ?? hash('sha256', $code));

        return [
            'doc' => $doc,
            'code' => $code,
            'url' => $url,
            'qr_uri' => QrSvgGenerator::dataUri($url, 96),
            'barcode_uri' => BarcodeSvgGenerator::dataUri($barcodeVal, 38, true),
            'sha256' => $sha,
        ];
    }

    public function lookupAndRecordScan(string $query): ?VerifiedDocument
    {
        $clean = strtoupper(trim($query));
        if ($clean === '') {
            return null;
        }

        $doc = VerifiedDocument::query()
            ->where('verification_code', $clean)
            ->orWhere('barcode_value', $clean)
            ->orWhere('reference_number', $clean)
            ->orWhere('sha256_hash', strtolower(trim($query)))
            ->first();

        if ($doc) {
            $doc->increment('scan_count');
            $doc->update(['last_scanned_at' => now()]);
        }

        return $doc;
    }
}
