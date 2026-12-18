<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class CareerCommTemplate extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'channel', 'template_key', 'language_code',
        'name', 'category', 'subject', 'body', 'is_active',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Render a tenant-scoped template replacing {var} placeholders with safe values.
     *
     * @param  array<string, scalar|null>  $vars
     * @return array{subject:string,body:string}|null
     */
    public static function render(string $channel, string $templateKey, array $vars = [], ?string $lang = null): ?array
    {
        if (! Schema::hasTable('career_comm_templates')) {
            return null;
        }
        $tid = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        $locale = strtolower($lang ?: app()->getLocale() ?: 'en');

        $tpl = static::withoutGlobalScopes()
            ->where('tenant_id', $tid)
            ->where('channel', $channel)
            ->where('template_key', $templateKey)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN language_code = ? THEN 0 WHEN language_code = ? THEN 1 ELSE 2 END', [$locale, 'en'])
            ->first();

        if (! $tpl) {
            return null;
        }

        $brand = \App\Support\BrandingConfig::site();
        $defaults = [
            'company' => $brand['trade_name'],
            'company_legal' => $brand['company_legal_name'],
            'support_email' => $brand['email_support'],
            'support_phone' => $brand['phone_support'],
            'whatsapp' => $brand['whatsapp_number'],
            'currency' => $brand['currency_code'] ?? 'KES',
            'country' => $brand['country_name'] ?? 'Kenya',
            'site_url' => function_exists('tenant_url') ? tenant_url('/') : url('/'),
        ];

        $merged = array_merge($defaults, $vars);
        $replace = [];
        foreach ($merged as $k => $v) {
            $replace['{'.$k.'}'] = (string) ($v ?? '');
        }

        return [
            'subject' => strtr((string) ($tpl->subject ?? $tpl->name), $replace),
            'body' => strtr((string) $tpl->body, $replace),
        ];
    }
}
