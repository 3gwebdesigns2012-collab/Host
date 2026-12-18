<?php

namespace App\Services\Shop;

/** Static, source-attributed suggestions for Kenyan delivery coverage. */
final class ShopLocationCatalog
{
    /** @return array<int,array{county:string,sub_counties:array<int,array{label:string,value:string}>,towns:array<int,array{label:string,value:string}>}> */
    public function groups(): array
    {
        $counties = (array) config('shop_delivery_locations.counties', []);
        $groups = [];

        foreach ($counties as $county => $areas) {
            $subCounties = array_values(array_map(
                static fn (string $name): array => [
                    'label' => $name,
                    'value' => $county.' | Sub-county | '.$name,
                ],
                array_map('strval', (array) ($areas['sub_counties'] ?? [])),
            ));
            $towns = array_values(array_map(
                static fn (string $name): array => [
                    'label' => $name,
                    'value' => $county.' | Town / postal area | '.$name,
                ],
                array_map('strval', (array) ($areas['towns'] ?? [])),
            ));

            $groups[] = [
                'county' => (string) $county,
                'sub_counties' => $subCounties,
                'towns' => $towns,
            ];
        }

        return $groups;
    }

    /** @return array<int,string> */
    public function suggestedValues(): array
    {
        $values = [];
        foreach ($this->groups() as $group) {
            foreach (['sub_counties', 'towns'] as $kind) {
                foreach ($group[$kind] as $area) {
                    $values[] = $area['value'];
                }
            }
        }

        return $values;
    }
}
