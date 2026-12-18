<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationTrigger extends Model
{
    protected $fillable = [
        'event_key', 'name', 'description', 'is_active',
        'send_email', 'send_sms', 'send_whatsapp', 'send_push',
        'email_subject', 'email_body', 'sms_body', 'whatsapp_body',
        'available_placeholders', 'dispatched_count', 'last_dispatched_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'send_email' => 'boolean',
        'send_sms' => 'boolean',
        'send_whatsapp' => 'boolean',
        'send_push' => 'boolean',
        'dispatched_count' => 'integer',
        'last_dispatched_at' => 'datetime',
    ];
}
