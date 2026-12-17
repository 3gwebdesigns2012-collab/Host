<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityWafLog extends Model
{
    protected $fillable = [
        'rule',
        'severity',
        'ip_address',
        'method',
        'path',
        'user_agent',
        'sample',
    ];
}
