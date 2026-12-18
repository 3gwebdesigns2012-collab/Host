<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;

class JobAlert extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id','email', 'department', 'employment_type', 'is_active', 'token'];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
