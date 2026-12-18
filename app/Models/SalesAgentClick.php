<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesAgentClick extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'agent_id', 'referral_code', 'ip_address', 'user_agent',
        'device_type', 'country', 'utm_source', 'utm_medium',
        'utm_campaign', 'landing_page', 'clicked_at',
    ];

    protected $casts = [
        'clicked_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }
}
