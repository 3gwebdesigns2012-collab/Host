<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $fillable = [
        'code', 'name', 'slug', 'region_bloc', 'flag_emoji', 'flag_colors_json', 'capital',
        'suggested_domain', 'currency_code', 'currency_name', 'currency_symbol', 'exchange_rate_to_usd',
        'default_language', 'languages_json', 'is_rtl', 'phone_code', 'phone_regex',
        'timezone', 'date_format', 'number_format', 'vat_percent', 'wht_percent',
        'tax_authority_name', 'data_protection_law', 'region_label',
        'kyc_docs_json', 'payment_gateways_json', 'banks_json',
        'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'flag_colors_json' => 'array',
            'languages_json' => 'array',
            'kyc_docs_json' => 'array',
            'payment_gateways_json' => 'array',
            'banks_json' => 'array',
            'is_rtl' => 'boolean',
            'is_active' => 'boolean',
            'exchange_rate_to_usd' => 'decimal:4',
            'vat_percent' => 'decimal:2',
            'wht_percent' => 'decimal:2',
        ];
    }

    public function flagGradientCss(): string
    {
        $colors = array_values(array_filter((array) ($this->flag_colors_json ?? [])));
        if (count($colors) < 2) {
            return 'linear-gradient(90deg, #000000 0%, #bb0000 50%, #006600 100%)';
        }
        $step = 100 / count($colors);
        $stops = [];
        foreach ($colors as $i => $hex) {
            $start = round($i * $step, 1);
            $end = round(($i + 1) * $step, 1);
            $stops[] = "{$hex} {$start}%";
            $stops[] = "{$hex} {$end}%";
        }

        return 'linear-gradient(90deg, '.implode(', ', $stops).')';
    }
}
