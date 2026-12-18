<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplianceDocument extends Model
{
    protected $fillable = ['slug', 'framework', 'title', 'version', 'content', 'is_published', 'effective_date', 'next_review_date'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'effective_date' => 'date', 'next_review_date' => 'date'];
    }
}
