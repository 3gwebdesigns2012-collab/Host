<?php

namespace App\Services\Shop;

use Illuminate\Support\Facades\DB;

final class ShopSettingsService
{
    /** @return array{delivery_fee_minor:?int,delivery_regions:array<int,string>,cash_on_delivery_enabled:bool,enabled_online_methods:array<int,string>,updated_at:?string} */
    public function get(): array
    {
        $row = DB::table('shop_settings')->where('id', 1)->first();
        if (! $row) {
            return [
                'delivery_fee_minor' => null,
                'delivery_regions' => [],
                'cash_on_delivery_enabled' => true,
                'enabled_online_methods' => [],
                'updated_at' => null,
            ];
        }

        return [
            'delivery_fee_minor' => $row->delivery_fee_minor === null ? null : (int) $row->delivery_fee_minor,
            'delivery_regions' => $this->decodeList($row->delivery_regions ?? null),
            'cash_on_delivery_enabled' => (bool) $row->cash_on_delivery_enabled,
            'enabled_online_methods' => array_values(array_intersect(
                $this->decodeList($row->enabled_online_methods ?? null),
                ['mpesa_daraja', 'paystack', 'paypal', 'snapcashpay'],
            )),
            'updated_at' => $row->updated_at ? (string) $row->updated_at : null,
        ];
    }

    /** @param array<int,string> $regions @param array<int,string> $methods */
    public function save(?int $deliveryFeeMinor, array $regions, bool $cashOnDelivery, array $methods, ?int $actorId = null): array
    {
        $regions = array_values(array_unique(array_filter(array_map(static fn ($region): string => trim((string) $region), $regions), static fn (string $region): bool => $region !== '')));
        $methods = array_values(array_intersect(array_unique($methods), ['mpesa_daraja', 'paystack', 'paypal', 'snapcashpay']));
        $now = now();
        $createdAt = DB::table('shop_settings')->where('id', 1)->value('created_at') ?? $now;

        DB::table('shop_settings')->updateOrInsert(['id' => 1], [
            'delivery_fee_minor' => $deliveryFeeMinor,
            'delivery_regions' => json_encode($regions, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'cash_on_delivery_enabled' => $cashOnDelivery,
            'enabled_online_methods' => json_encode($methods, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'updated_by' => $actorId,
            'created_at' => $createdAt,
            'updated_at' => $now,
        ]);

        return $this->get();
    }

    public function checkoutReady(): bool
    {
        $settings = $this->get();
        return $settings['delivery_fee_minor'] !== null && $settings['delivery_regions'] !== [];
    }

    public function coveredRegion(string $region): ?string
    {
        $needle = mb_strtolower(trim($region));
        foreach ($this->get()['delivery_regions'] as $covered) {
            if (mb_strtolower(trim($covered)) === $needle) {
                return $covered;
            }
        }
        return null;
    }

    /** @return array<int,string> */
    private function decodeList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value), static fn (string $item): bool => trim($item) !== ''));
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded), static fn (string $item): bool => trim($item) !== '')) : [];
    }
}
