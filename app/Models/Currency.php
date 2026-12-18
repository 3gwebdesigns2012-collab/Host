<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Currency extends Model
{
    protected $fillable = [
        'code', 'name', 'symbol', 'rate_to_kes', 'rate_source',
        'is_base', 'is_active', 'show_to_buyers', 'decimal_places', 'last_synced_at',
    ];

    protected $casts = [
        'rate_to_kes' => 'float',
        'is_base' => 'boolean',
        'is_active' => 'boolean',
        'show_to_buyers' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    public static function rateToKes(string $code, float $fallback = 1.0): float
    {
        $code = strtoupper(trim($code));
        if ($code === 'KES') {
            return 1.0;
        }
        try {
            $map = Cache::remember('kad_currencies_rate_map', 300, static function (): array {
                return self::query()->where('is_active', true)->pluck('rate_to_kes', 'code')->map(fn ($v) => (float) $v)->all();
            });

            return isset($map[$code]) && $map[$code] > 0 ? $map[$code] : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    public static function clearCache(): void
    {
        Cache::forget('kad_currencies_rate_map');
    }

    /**
     * Active display currency code unified across both top-header & sidebar switchers.
     */
    public static function activeCode(): string
    {
        if (function_exists('tenant_currency')) {
            return strtoupper(tenant_currency());
        }
        try {
            if (function_exists('session') && session()->isStarted()) {
                $picked = session('kad_currency') ?: session('currency');
                if (is_string($picked) && trim($picked) !== '') {
                    return strtoupper(trim($picked));
                }
            }
        } catch (Throwable) {
        }

        return 'USD';
    }

    /**
     * Convert an amount from one currency code to the active/target display currency.
     * Uses active TenantCurrency USD rates first, then global `currencies.rate_to_kes`,
     * and finally `general.usd_rate` setting fallback for KES <-> USD.
     *
     * @return array{amount:float,currency:string,source_amount:float,source_currency:string,converted:bool,rate:float}
     */
    public static function convert(float $amount, string $fromCode, ?string $toCode = null): array
    {
        $from = strtoupper(trim($fromCode ?: 'USD'));
        $to = strtoupper(trim($toCode ?: self::activeCode()));

        if ($from === $to || $amount == 0.0) {
            return [
                'amount' => round($amount, 2),
                'currency' => $to,
                'source_amount' => round($amount, 2),
                'source_currency' => $from,
                'converted' => $from !== $to && $amount > 0,
                'rate' => 1.0,
            ];
        }

        // 1. Try active tenant's configured TenantCurrency USD exchange rates
        try {
            $t = function_exists('tenant') ? tenant() : null;
            if ($t instanceof Tenant) {
                $list = $t->cachedCurrencies();
                $srcRow = $list->firstWhere('currency_code', $from);
                $dstRow = $list->firstWhere('currency_code', $to);
                $srcPerUsd = $from === 'USD' ? 1.0 : (float) ($srcRow?->exchange_rate_to_usd ?? 0);
                $dstPerUsd = $to === 'USD' ? 1.0 : (float) ($dstRow?->exchange_rate_to_usd ?? 0);
                if ($srcPerUsd > 0 && $dstPerUsd > 0) {
                    $rate = $dstPerUsd / $srcPerUsd;

                    return [
                        'amount' => round($amount * $rate, 2),
                        'currency' => $to,
                        'source_amount' => round($amount, 2),
                        'source_currency' => $from,
                        'converted' => true,
                        'rate' => $rate,
                    ];
                }
            }
        } catch (Throwable) {
        }

        // 2. Try global `currencies` table (rate_to_kes = KES per 1 unit of code)
        $fallbackUsdToKes = max(1.0, (float) Setting::getValue('general.usd_rate', 130));
        $fromToKes = self::resolveToKes($from, $fallbackUsdToKes);
        $toToKes = self::resolveToKes($to, $fallbackUsdToKes);
        if ($fromToKes > 0 && $toToKes > 0) {
            $rate = $fromToKes / $toToKes;

            return [
                'amount' => round($amount * $rate, 2),
                'currency' => $to,
                'source_amount' => round($amount, 2),
                'source_currency' => $from,
                'converted' => true,
                'rate' => $rate,
            ];
        }

        // 3. Unknown pair — display original amount & currency honestly without guessing
        return [
            'amount' => round($amount, 2),
            'currency' => $from,
            'source_amount' => round($amount, 2),
            'source_currency' => $from,
            'converted' => false,
            'rate' => 1.0,
        ];
    }

    /**
     * Format a database fee/amount converted into the currently switched currency.
     */
    public static function formatConverted(
        float $amount,
        string $fromCode,
        ?string $toCode = null,
        int $decimals = 2,
        bool $showSourceHint = false
    ): string {
        $c = self::convert($amount, $fromCode, $toCode);
        $main = $c['currency'].' '.number_format($c['amount'], $decimals);
        if ($showSourceHint && $c['converted'] && $c['currency'] !== $c['source_currency']) {
            $main .= ' ('.$c['source_currency'].' '.number_format($c['source_amount'], $decimals).')';
        }

        return $main;
    }

    protected static function resolveToKes(string $code, float $usdFallback): float
    {
        if ($code === 'KES') {
            return 1.0;
        }
        $rate = self::rateToKes($code, 0.0);
        if ($rate > 0) {
            return $rate;
        }

        // Country records provide a conversion fallback for geo-detected currencies
        // even when a tenant has not explicitly configured that currency yet.
        try {
            $kesPerUsd = (float) (Country::query()->where('code', 'KE')->value('exchange_rate_to_usd') ?: $usdFallback);
            $currencyUnitsPerUsd = (float) Country::query()->where('currency_code', $code)->value('exchange_rate_to_usd');
            if ($kesPerUsd > 0 && $currencyUnitsPerUsd > 0) {
                return $kesPerUsd / $currencyUnitsPerUsd;
            }
        } catch (Throwable) {
        }

        return $code === 'USD' ? $usdFallback : 0.0;
    }
}
