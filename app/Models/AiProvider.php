<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class AiProvider extends Model
{
    protected $fillable = [
        'slug', 'name', 'driver', 'base_url', 'default_model', 'api_key_encrypted',
        'extra_config_json', 'input_cost_per_1k_usd', 'output_cost_per_1k_usd',
        'monthly_budget_usd', 'month_spend_usd', 'priority', 'is_active',
        'is_default', 'supports_vision', 'supports_streaming', 'timeout_seconds',
        'consecutive_failures', 'last_used_at', 'last_error_at', 'last_error_message',
    ];

    protected $hidden = ['api_key_encrypted'];

    protected $casts = [
        'extra_config_json' => 'array',
        'input_cost_per_1k_usd' => 'decimal:6',
        'output_cost_per_1k_usd' => 'decimal:6',
        'monthly_budget_usd' => 'decimal:2',
        'month_spend_usd' => 'decimal:4',
        'priority' => 'integer',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'supports_vision' => 'boolean',
        'supports_streaming' => 'boolean',
        'timeout_seconds' => 'integer',
        'consecutive_failures' => 'integer',
        'last_used_at' => 'datetime',
        'last_error_at' => 'datetime',
    ];

    public function setPlainApiKey(?string $plain): void
    {
        $clean = trim((string) $plain);
        if ($clean === '') {
            return;
        }
        $this->api_key_encrypted = Crypt::encryptString($clean);
    }

    public function plainApiKey(): string
    {
        if (empty($this->api_key_encrypted)) {
            return '';
        }
        try {
            return Crypt::decryptString((string) $this->api_key_encrypted);
        } catch (Throwable) {
            return '';
        }
    }

    public function maskedApiKey(): string
    {
        $k = $this->plainApiKey();
        if ($k === '') {
            return '';
        }

        return strlen($k) <= 6 ? '••••••' : substr($k, 0, 3).'••••••'.substr($k, -2);
    }

    public function isOverBudget(): bool
    {
        return (float) $this->monthly_budget_usd > 0 && (float) $this->month_spend_usd >= (float) $this->monthly_budget_usd;
    }

    public function budgetUtilizationPercent(): int
    {
        $budget = (float) $this->monthly_budget_usd;
        if ($budget <= 0) {
            return 0;
        }

        return (int) min(100, round(((float) $this->month_spend_usd / $budget) * 100));
    }
}
