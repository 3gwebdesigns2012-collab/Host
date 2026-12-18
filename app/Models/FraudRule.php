<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FraudRule extends Model
{
    protected $fillable = ['code', 'name', 'target_type', 'pattern', 'risk_weight', 'action', 'description', 'is_active', 'hits_count'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'risk_weight' => 'integer', 'hits_count' => 'integer'];
    }
}
