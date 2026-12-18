<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTrackingLog extends Model
{
    protected $fillable = [
        'token', 'recipient_email', 'subject', 'template_key', 'exclude_admin_opens',
        'sent_at', 'open_count', 'first_opened_at', 'last_opened_at',
        'minutes_to_first_open', 'last_open_ip', 'last_open_location',
        'last_open_device', 'last_user_agent', 'admin_notified',
    ];

    protected $casts = [
        'exclude_admin_opens' => 'boolean',
        'sent_at' => 'datetime',
        'first_opened_at' => 'datetime',
        'last_opened_at' => 'datetime',
        'open_count' => 'integer',
        'minutes_to_first_open' => 'integer',
        'admin_notified' => 'boolean',
    ];
}
