<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhookLog extends Model
{
    protected $fillable = [
        'gateway',
        'reference',
        'signature_valid',
        'status',
        'ip_address',
        'headers_json',
        'payload_raw',
        'error_message',
    ];

    protected $casts = [
        'signature_valid' => 'boolean',
        'headers_json' => 'array',
    ];
}
