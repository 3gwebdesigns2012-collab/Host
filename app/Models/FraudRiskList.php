<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FraudRiskList extends Model
{
    protected $fillable = ['list_type', 'entity_type', 'entity_value', 'reason', 'added_by', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
