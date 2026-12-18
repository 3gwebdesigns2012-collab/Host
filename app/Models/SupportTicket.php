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

class SupportTicket extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'ticket_no', 'user_id', 'assigned_admin_id', 'category', 'priority',
        'subject', 'message', 'status', 'sla_hours', 'sla_due_at',
        'first_responded_at', 'resolved_at', 'replies_json',
    ];

    protected function casts(): array
    {
        return [
            'sla_due_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'replies_json' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSlaBreached(): bool
    {
        return ! in_array($this->status, ['resolved', 'closed'], true)
            && $this->sla_due_at !== null
            && $this->sla_due_at->isPast();
    }
}
