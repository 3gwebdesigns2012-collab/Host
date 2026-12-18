<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('professional_profiles') && ! Schema::hasColumn('professional_profiles', 'hourly_rate_usd')) {
            Schema::table('professional_profiles', function (Blueprint $table) {
                $table->decimal('hourly_rate_usd', 10, 2)->nullable()->after('hourly_rate_kes');
            });
        }

        if (Schema::hasTable('professional_profiles')
            && Schema::hasColumn('professional_profiles', 'hourly_rate_kes')
            && Schema::hasColumn('professional_profiles', 'hourly_rate_usd')) {
            $kesPerUsd = (float) (Schema::hasTable('countries')
                ? DB::table('countries')->where('code', 'KE')->value('exchange_rate_to_usd')
                : 0);
            $kesPerUsd = $kesPerUsd > 0 ? $kesPerUsd : 129.0;
            DB::table('professional_profiles')
                ->whereNull('hourly_rate_usd')
                ->whereNotNull('hourly_rate_kes')
                ->update(['hourly_rate_usd' => DB::raw('ROUND(hourly_rate_kes / '.number_format($kesPerUsd, 6, '.', '').', 2)')]);
        }

        if (Schema::hasTable('social_autopost_settings') && Schema::hasColumn('social_autopost_settings', 'default_hashtags')) {
            DB::table('social_autopost_settings')
                ->where(function ($query) {
                    $query->where('default_hashtags', 'like', '%KenyaCars%')
                        ->orWhere('default_hashtags', 'like', '%CarReviews%')
                        ->orWhere('default_hashtags', 'like', '%AutoImport%')
                        ->orWhere('default_hashtags', 'like', '%BuyCarsKenya%')
                        ->orWhere('default_hashtags', 'like', '%UsedCars%')
                        ->orWhere('default_hashtags', 'like', '%CarsForSale%')
                        ->orWhere('default_hashtags', 'like', '%VehicleMarket%')
                        ->orWhere('default_hashtags', 'like', '%KRAImport%')
                        ->orWhere('default_hashtags', 'like', '%NTSA%')
                        ->orWhere('default_hashtags', 'like', '%Voitures%')
                        ->orWhere('default_hashtags', 'like', '%KenyaAutoDeals%');
                })
                ->update(['default_hashtags' => '#ITServices #Software #Cloud #Cybersecurity #Remitova']);
        }

        if (Schema::hasTable('social_autopost_settings') && Schema::hasColumn('social_autopost_settings', 'default_caption_template')) {
            DB::table('social_autopost_settings')->where(function ($query) {
                foreach (['%automotive%', '%cars for sale%', '%vehicle import%', '%dealership%', '%NTSA%', '%KRA import%', '%voitures%', '%Kenya Auto Deals%', '%Votara%'] as $legacyCopy) {
                    $query->orWhere('default_caption_template', 'like', $legacyCopy);
                }
            })->update(['default_caption_template' => "{title}\n\n{excerpt}\n\nRead full guide: {url}\n\n{hashtags}"]);
        }

        if (Schema::hasTable('social_autopost_accounts') && Schema::hasColumn('social_autopost_accounts', 'extra_hashtags')) {
            $updates = ['extra_hashtags' => '#ITServices #Software #Cloud #Cybersecurity #Remitova'];
            if (Schema::hasColumn('social_autopost_accounts', 'updated_at')) {
                $updates['updated_at'] = now();
            }
            DB::table('social_autopost_accounts')->where(function ($query) {
                foreach (['%KenyaCars%', '%CarReviews%', '%AutoImport%', '%BuyCarsKenya%', '%UsedCars%', '%CarsForSale%', '%VehicleMarket%', '%KRAImport%', '%NTSA%', '%Voitures%', '%KenyaAutoDeals%'] as $legacyTag) {
                    $query->orWhere('extra_hashtags', 'like', $legacyTag);
                }
            })->update($updates);
        }
        if (Schema::hasTable('social_autopost_accounts') && Schema::hasColumn('social_autopost_accounts', 'caption_template')) {
            $updates = ['caption_template' => "{title}\n\n{excerpt}\n\nRead full guide: {url}\n\n{hashtags}"];
            if (Schema::hasColumn('social_autopost_accounts', 'updated_at')) {
                $updates['updated_at'] = now();
            }
            DB::table('social_autopost_accounts')->where(function ($query) {
                foreach (['%automotive%', '%cars for sale%', '%vehicle import%', '%dealership%', '%NTSA%', '%KRA import%', '%voitures%', '%Kenya Auto Deals%', '%Votara%'] as $legacyCopy) {
                    $query->orWhere('caption_template', 'like', $legacyCopy);
                }
            })->update($updates);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('professional_profiles') && Schema::hasColumn('professional_profiles', 'hourly_rate_usd')) {
            Schema::table('professional_profiles', function (Blueprint $table) {
                $table->dropColumn('hourly_rate_usd');
            });
        }
    }
};
