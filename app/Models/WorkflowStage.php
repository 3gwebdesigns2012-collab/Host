<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowStage extends Model
{
    protected $fillable = [
        'workflow_type', 'step_number', 'slug', 'name', 'short_label',
        'description', 'expected_days', 'auto_notify', 'color', 'is_active',
    ];

    protected $casts = [
        'auto_notify' => 'boolean',
        'is_active' => 'boolean',
    ];
}
