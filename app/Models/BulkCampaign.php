<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BulkCampaign extends Model
{
    protected $fillable = [
        'created_by', 'channel', 'audience_type', 'audience_filter',
        'subject', 'email_body', 'sms_body', 'total_recipients',
        'sent_count', 'failed_count', 'status',
    ];

    protected $casts = [
        'total_recipients' => 'integer',
        'sent_count' => 'integer',
        'failed_count' => 'integer',
    ];
}
