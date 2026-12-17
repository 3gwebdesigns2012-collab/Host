<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Archives superseded marketplace plans while Remitova service package pricing remains USD-based. */
class SubscriptionPackagesSeeder extends Seeder
{
    public function run(): void
    {
        $table = 'subscription_packages';
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id') || ! Schema::hasColumn($table, 'is_active')) {
            return;
        }

        $copyColumns = array_values(array_filter(
            ['name', 'slug', 'description', 'features_json'],
            static fn (string $column): bool => Schema::hasColumn($table, $column)
        ));
        if ($copyColumns === []) {
            return;
        }

        $columns = array_values(array_unique(array_merge(['id'], $copyColumns)));
        $legacyPattern = '/\b(automotive|marketplace|vehicles?|cars?|dealers?|dealerships?|showrooms?|auctions?|motorcycles?|salvage|seller|listings?|imports?|spare parts|mechanics?|rentals?)\b/i';
        $updates = ['is_active' => false];
        if (Schema::hasColumn($table, 'name')) {
            $updates['name'] = 'Retired legacy plan';
        }
        if (Schema::hasColumn($table, 'description')) {
            $updates['description'] = 'This legacy marketplace subscription is retired. Remitova services and USD-base pricing are listed in the current service catalogue.';
        }
        if (Schema::hasColumn($table, 'features_json')) {
            $updates['features_json'] = json_encode([]);
        }
        if (Schema::hasColumn($table, 'updated_at')) {
            $updates['updated_at'] = now();
        }

        DB::table($table)->select($columns)->orderBy('id')->chunkById(250, function ($rows) use ($table, $copyColumns, $legacyPattern, $updates): void {
            foreach ($rows as $row) {
                $copy = implode(' ', array_map(static fn (string $column): string => (string) ($row->{$column} ?? ''), $copyColumns));
                if (preg_match($legacyPattern, $copy)) {
                    DB::table($table)->where('id', $row->id)->update($updates);
                }
            }
        }, 'id', 'id');

        $this->command?->info('SubscriptionPackagesSeeder: legacy plans archived; Remitova service packages remain available in USD.');
    }
}
