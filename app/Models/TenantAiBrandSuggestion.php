<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantAiBrandSuggestion extends Model
{
    protected $fillable = [
        'tenant_id', 'country_code', 'suggestion_type', 'title',
        'payload_json', 'svg_preview', 'is_selected', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'is_selected' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
