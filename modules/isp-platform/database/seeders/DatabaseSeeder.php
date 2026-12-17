<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([PaymentMethodCatalogSeeder::class, PlatformPlanSeeder::class, PlatformAdminSeeder::class, PlatformResellerSeeder::class, PublicContentSeeder::class, ShopCatalogSeeder::class]);
    }
}
