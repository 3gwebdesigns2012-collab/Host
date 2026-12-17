<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TriggerDispatchLog extends Model
{
    protected $fillable = [
        'trigger_id', 'event_key', 'user_id', 'recipient_email', 'recipient_phone',
        'channel', 'status', 'rendered_message', 'whatsapp_url',
    ];
}
