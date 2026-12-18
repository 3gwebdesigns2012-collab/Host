<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormDraft extends Model
{
    protected $fillable = [
        'user_id', 'session_token', 'form_key', 'page_url', 'payload_json', 'expires_at',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'expires_at' => 'datetime',
    ];
}
