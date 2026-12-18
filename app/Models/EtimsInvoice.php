<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EtimsInvoice extends Model
{
    protected $fillable = [
        'invoice_no', 'etims_config_id', 'user_id', 'transaction_id',
        'customer_name', 'customer_pin', 'customer_email', 'currency',
        'subtotal_kes', 'vat_kes', 'total_kes', 'tax_code', 'items_json',
        'status', 'cu_invoice_no', 'scu_receipt_no', 'internal_data_sig',
        'qr_payload', 'response_json', 'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_kes' => 'float',
            'vat_kes' => 'float',
            'total_kes' => 'float',
            'items_json' => 'array',
            'response_json' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function config(): BelongsTo
    {
        return $this->belongsTo(EtimsConfig::class, 'etims_config_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
