<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Handles the legacy currency-selector form while the Remitova storefront is active. */
class HomeController extends Controller
{
    public function setCurrency(Request $request): RedirectResponse
    {
        $currency = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $request->input('currency', 'USD')) ?? '');
        $activeTenant = function_exists('tenant') ? tenant() : null;
        $tenantDefault = strtoupper((string) ($activeTenant?->default_currency ?: 'USD'));

        $allowed = [$tenantDefault, 'KES', 'USD'];
        if ($activeTenant instanceof Tenant) {
            try {
                $allowed = array_merge($allowed, $activeTenant->cachedCurrencies()
                    ->pluck('currency_code')->map(fn ($code) => strtoupper((string) $code))->all());
            } catch (\Throwable) {
            }
        }
        try {
            $allowed = array_merge($allowed, Currency::query()->where('is_active', true)->pluck('code')
                ->map(fn ($code) => strtoupper((string) $code))->all());
        } catch (\Throwable) {
        }

        if ($currency !== '' && in_array($currency, array_unique($allowed), true)) {
            $request->session()->put('currency', $currency);
            $request->session()->put('remitova_currency', $currency);
            // Preserve old preference keys while existing browsers and integrations migrate.
            $request->session()->put('kad_currency', $currency);

            return back()
                ->withCookie(cookie('remitova_currency', $currency, 60 * 24 * 30))
                ->withCookie(cookie('kad_currency', $currency, 60 * 24 * 30));
        }

        return back();
    }
}
