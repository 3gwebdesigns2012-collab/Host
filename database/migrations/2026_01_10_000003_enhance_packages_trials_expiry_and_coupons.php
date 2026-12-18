<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subscription_packages') && ! Schema::hasColumn('subscription_packages', 'compare_at_price_kes')) {
            Schema::table('subscription_packages', function (Blueprint $table) {
                $table->decimal('compare_at_price_kes', 12, 2)->nullable()->after('price_kes');
            });
        }

        if (Schema::hasTable('professional_packages')) {
            Schema::table('professional_packages', function (Blueprint $table) {
                if (! Schema::hasColumn('professional_packages', 'compare_at_price_kes')) {
                    $table->decimal('compare_at_price_kes', 12, 2)->nullable()->after('price_kes');
                }
                if (! Schema::hasColumn('professional_packages', 'is_trial_package')) {
                    $table->boolean('is_trial_package')->default(false)->after('duration_days');
                }
                if (! Schema::hasColumn('professional_packages', 'trial_days')) {
                    $table->unsignedSmallInteger('trial_days')->default(0)->after('is_trial_package');
                }
                if (! Schema::hasColumn('professional_packages', 'billing_label')) {
                    $table->string('billing_label', 40)->nullable()->after('trial_days');
                }
            });
        }

        if (Schema::hasTable('dealer_subscriptions')) {
            Schema::table('dealer_subscriptions', function (Blueprint $table) {
                if (! Schema::hasColumn('dealer_subscriptions', 'reminder_7d_sent_at')) {
                    $table->timestamp('reminder_7d_sent_at')->nullable()->after('cancelled_at');
                }
                if (! Schema::hasColumn('dealer_subscriptions', 'reminder_3d_sent_at')) {
                    $table->timestamp('reminder_3d_sent_at')->nullable()->after('reminder_7d_sent_at');
                }
                if (! Schema::hasColumn('dealer_subscriptions', 'reminder_1d_sent_at')) {
                    $table->timestamp('reminder_1d_sent_at')->nullable()->after('reminder_3d_sent_at');
                }
                if (! Schema::hasColumn('dealer_subscriptions', 'expired_notified_at')) {
                    $table->timestamp('expired_notified_at')->nullable()->after('reminder_1d_sent_at');
                }
            });
        }

        if (Schema::hasTable('professional_subscriptions')) {
            Schema::table('professional_subscriptions', function (Blueprint $table) {
                if (! Schema::hasColumn('professional_subscriptions', 'is_trial')) {
                    $table->boolean('is_trial')->default(false)->after('status');
                }
                if (! Schema::hasColumn('professional_subscriptions', 'reminder_7d_sent_at')) {
                    $table->timestamp('reminder_7d_sent_at')->nullable()->after('auto_renew');
                }
                if (! Schema::hasColumn('professional_subscriptions', 'reminder_3d_sent_at')) {
                    $table->timestamp('reminder_3d_sent_at')->nullable()->after('reminder_7d_sent_at');
                }
                if (! Schema::hasColumn('professional_subscriptions', 'reminder_1d_sent_at')) {
                    $table->timestamp('reminder_1d_sent_at')->nullable()->after('reminder_3d_sent_at');
                }
                if (! Schema::hasColumn('professional_subscriptions', 'expired_notified_at')) {
                    $table->timestamp('expired_notified_at')->nullable()->after('reminder_1d_sent_at');
                }
            });
        }

        if (Schema::hasTable('professional_profiles') && ! Schema::hasColumn('professional_profiles', 'trial_used_at')) {
            Schema::table('professional_profiles', function (Blueprint $table) {
                $table->timestamp('trial_used_at')->nullable()->after('package_status');
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'pro_trial_used_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('pro_trial_used_at')->nullable()->after('remember_token');
            });
        }

        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                if (! Schema::hasColumn('listings', 'expires_at')) {
                    $table->timestamp('expires_at')->nullable()->index()->after('status');
                }
                if (! Schema::hasColumn('listings', 'expiry_reminded_at')) {
                    $table->timestamp('expiry_reminded_at')->nullable()->after('expires_at');
                }
                if (! Schema::hasColumn('listings', 'auto_unpublished_at')) {
                    $table->timestamp('auto_unpublished_at')->nullable()->after('expiry_reminded_at');
                }
            });
        }

        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                if (! Schema::hasColumn('coupons', 'description')) {
                    $table->string('description', 191)->nullable()->after('code');
                }
                if (! Schema::hasColumn('coupons', 'applicable_to')) {
                    $table->string('applicable_to', 32)->default('all')->after('discount_value');
                }
                if (! Schema::hasColumn('coupons', 'min_amount_kes')) {
                    $table->decimal('min_amount_kes', 12, 2)->nullable()->after('applicable_to');
                }
                if (! Schema::hasColumn('coupons', 'max_discount_kes')) {
                    $table->decimal('max_discount_kes', 12, 2)->nullable()->after('min_amount_kes');
                }
                if (! Schema::hasColumn('coupons', 'per_user_limit')) {
                    $table->unsignedSmallInteger('per_user_limit')->nullable()->after('max_uses');
                }
            });
        }

        if (! Schema::hasTable('coupon_redemptions')) {
            Schema::create('coupon_redemptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('transaction_id')->nullable()->index();
                $table->string('transaction_reference', 100)->nullable();
                $table->string('package_type', 40)->default('subscription');
                $table->string('package_slug', 120)->nullable();
                $table->decimal('original_amount_kes', 12, 2)->default(0);
                $table->decimal('discount_amount_kes', 12, 2)->default(0);
                $table->decimal('final_amount_kes', 12, 2)->default(0);
                $table->timestamps();

                $table->index(['coupon_id', 'user_id']);
                $table->unique(['coupon_id', 'transaction_reference']);
            });
        }

        // One-time safe upgrade of untouched legacy default dealer packages on existing live installs
        if (Schema::hasTable('subscription_packages')) {
            DB::table('subscription_packages')
                ->where('slug', 'trial')
                ->where('duration_days', 14)
                ->update([
                    'name' => 'Free Trial (3 Days)',
                    'compare_at_price_kes' => 1000,
                    'duration_days' => 3,
                    'trial_days' => 3,
                    'max_listings' => 3,
                    'description' => 'One-time 3-day free trial for new sellers and Kenyan dealers to test verified buyer leads.',
                    'updated_at' => now(),
                ]);

            DB::table('subscription_packages')
                ->where('slug', 'starter')
                ->where('price_kes', 500)
                ->where('duration_days', 30)
                ->where('max_listings', 3)
                ->update([
                    'name' => 'Starter 45-Day Package',
                    'price_kes' => 1000,
                    'compare_at_price_kes' => 2500,
                    'duration_days' => 45,
                    'max_listings' => 10,
                    'description' => 'Affordable entry plan built for Kenya: post up to 10 vehicles for 45 full days at just KES 1,000.',
                    'updated_at' => now(),
                ]);

            DB::table('subscription_packages')
                ->where('slug', 'bronze')
                ->where('price_kes', 2500)
                ->where('duration_days', 30)
                ->update([
                    'price_kes' => 2000,
                    'compare_at_price_kes' => 4500,
                    'duration_days' => 45,
                    'max_listings' => 25,
                    'updated_at' => now(),
                ]);

            DB::table('subscription_packages')
                ->where('slug', 'silver')
                ->where('price_kes', 6000)
                ->update([
                    'price_kes' => 4500,
                    'compare_at_price_kes' => 10000,
                    'max_listings' => 45,
                    'updated_at' => now(),
                ]);

            $compareDefaults = [
                'gold' => 28000,
                'platinum' => 55000,
                'bronze-addon-domain' => 11500,
                'silver-addon-domain' => 30000,
                'gold-addon-domain' => 62000,
                'platinum-addon-domain' => 125000,
                'addon-domain-monthly' => 7500,
                'addon-domain-yearly' => 72000,
                'boost-featured' => 1800,
                'boost-bump' => 500,
                'boost-highlight' => 400,
                'boost-spotlight' => 8000,
                'boost-category-featured' => 3500,
            ];
            foreach ($compareDefaults as $slug => $comparePrice) {
                DB::table('subscription_packages')
                    ->where('slug', $slug)
                    ->whereNull('compare_at_price_kes')
                    ->update(['compare_at_price_kes' => $comparePrice, 'updated_at' => now()]);
            }
        }

        // One-time safe upgrade of untouched legacy professional starter/growth/enterprise rows on live installs
        if (Schema::hasTable('professional_packages')) {
            DB::table('professional_packages')
                ->where('tier_code', 'starter')
                ->where('duration_days', 30)
                ->whereNull('compare_at_price_kes')
                ->update([
                    'compare_at_price_kes' => 2500,
                    'price_kes' => 1000,
                    'billing_label' => '30 Days (1 Month)',
                    'updated_at' => now(),
                ]);

            DB::table('professional_packages')
                ->where('tier_code', 'growth')
                ->where('duration_days', 90)
                ->whereNull('compare_at_price_kes')
                ->update([
                    'compare_at_price_kes' => 6500,
                    'price_kes' => 2700,
                    'billing_label' => '3 Months (90 Days)',
                    'updated_at' => now(),
                ]);

            DB::table('professional_packages')
                ->where('tier_code', 'enterprise')
                ->where('duration_days', 365)
                ->whereNull('compare_at_price_kes')
                ->update([
                    'compare_at_price_kes' => 24000,
                    'price_kes' => 9500,
                    'billing_label' => '12 Months (1 Year)',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');

        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                foreach (['per_user_limit', 'max_discount_kes', 'min_amount_kes', 'applicable_to', 'description'] as $col) {
                    if (Schema::hasColumn('coupons', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                foreach (['auto_unpublished_at', 'expiry_reminded_at', 'expires_at'] as $col) {
                    if (Schema::hasColumn('listings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'pro_trial_used_at')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('pro_trial_used_at'));
        }

        if (Schema::hasTable('professional_profiles') && Schema::hasColumn('professional_profiles', 'trial_used_at')) {
            Schema::table('professional_profiles', fn (Blueprint $t) => $t->dropColumn('trial_used_at'));
        }

        if (Schema::hasTable('professional_subscriptions')) {
            Schema::table('professional_subscriptions', function (Blueprint $table) {
                foreach (['expired_notified_at', 'reminder_1d_sent_at', 'reminder_3d_sent_at', 'reminder_7d_sent_at', 'is_trial'] as $col) {
                    if (Schema::hasColumn('professional_subscriptions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('dealer_subscriptions')) {
            Schema::table('dealer_subscriptions', function (Blueprint $table) {
                foreach (['expired_notified_at', 'reminder_1d_sent_at', 'reminder_3d_sent_at', 'reminder_7d_sent_at'] as $col) {
                    if (Schema::hasColumn('dealer_subscriptions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('professional_packages')) {
            Schema::table('professional_packages', function (Blueprint $table) {
                foreach (['billing_label', 'trial_days', 'is_trial_package', 'compare_at_price_kes'] as $col) {
                    if (Schema::hasColumn('professional_packages', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('subscription_packages') && Schema::hasColumn('subscription_packages', 'compare_at_price_kes')) {
            Schema::table('subscription_packages', fn (Blueprint $t) => $t->dropColumn('compare_at_price_kes'));
        }
    }
};
