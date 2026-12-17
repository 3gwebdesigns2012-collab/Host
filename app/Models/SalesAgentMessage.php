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

class SalesAgentMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'agent_id', 'sender_id', 'is_from_admin', 'is_broadcast',
        'subject', 'body', 'attachment_path', 'read_at',
    ];

    protected $casts = [
        'is_from_admin' => 'boolean',
        'is_broadcast' => 'boolean',
        'read_at' => 'datetime',
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(SalesAgentProfile::class, 'agent_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
