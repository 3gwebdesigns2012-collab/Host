<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportTemplate extends Model
{
    protected $fillable = ['slug', 'category', 'title', 'subject_line', 'body', 'default_sla_hours', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'default_sla_hours' => 'integer'];
    }
}
