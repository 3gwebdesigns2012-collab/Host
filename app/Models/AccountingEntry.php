<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingEntry extends Model
{
    protected $fillable = [
        'user_id', 'scope', 'entry_type', 'category', 'reference',
        'description', 'amount_kes', 'vat_kes', 'wht_kes',
        'tax_treatment', 'entry_date', 'is_reconciled',
    ];

    protected function casts(): array
    {
        return [
            'amount_kes' => 'float',
            'vat_kes' => 'float',
            'wht_kes' => 'float',
            'entry_date' => 'date',
            'is_reconciled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
