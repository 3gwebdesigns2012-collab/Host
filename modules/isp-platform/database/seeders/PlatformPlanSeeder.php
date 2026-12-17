<?php
namespace Database\Seeders;

use App\Support\BillingPackageCatalog;
use Illuminate\Database\Seeder;

/** Internet billing packages (platform_plans). Defaults and marketing copy live in BillingPackageCatalog. */
final class PlatformPlanSeeder extends Seeder
{
    public function run(): void
    {
        BillingPackageCatalog::seed(true);
    }
}
