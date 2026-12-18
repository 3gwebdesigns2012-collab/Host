<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerifiedDocument extends Model
{
    protected $fillable = [
        'verification_code',
        'barcode_value',
        'document_type',
        'title',
        'reference_number',
        'holder_name',
        'holder_email',
        'holder_phone',
        'amount_kes',
        'currency',
        'sha256_hash',
        'status',
        'signatory_name',
        'signatory_title',
        'issued_by',
        'subject_type',
        'subject_id',
        'metadata_json',
        'scan_count',
        'last_scanned_at',
        'issued_at',
        'expires_at',
    ];

    protected $casts = [
        'amount_kes' => 'decimal:2',
        'metadata_json' => 'array',
        'scan_count' => 'integer',
        'last_scanned_at' => 'datetime',
        'issued_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function isValid(): bool
    {
        if ($this->status !== 'valid') {
            return false;
        }
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function verificationUrl(): string
    {
        return route('documents.verify.show', ['code' => $this->verification_code]);
    }
}
