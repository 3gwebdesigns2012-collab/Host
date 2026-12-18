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

class MessagingDispatchLog extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'provider_id', 'channel', 'provider_slug', 'recipient_phone',
        'detected_country', 'detected_telco', 'message_type', 'message_body', 'status',
        'provider_message_id', 'http_status', 'cost_charged', 'currency',
        'routing_reason', 'failover_chain_json', 'error_message', 'sent_by',
    ];

    protected $casts = [
        'failover_chain_json' => 'array',
        'cost_charged' => 'decimal:4',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(MessagingProvider::class, 'provider_id');
    }
}
