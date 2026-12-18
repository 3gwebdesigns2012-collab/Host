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
        // 1. Composite MySQL / MariaDB indexes for sub-200ms filtering & sorting at 2,000+ cars
        $this->addIndexIfMissing('listings', 'idx_listings_status_county_price', ['status', 'county', 'price']);
        $this->addIndexIfMissing('listings', 'idx_listings_status_make_model_year', ['status', 'make_id', 'model_id', 'year']);
        $this->addIndexIfMissing('listings', 'idx_listings_status_body_price', ['status', 'body_type', 'price']);
        $this->addIndexIfMissing('listings', 'idx_listings_status_fuel_trans', ['status', 'fuel_type', 'transmission']);
        $this->addIndexIfMissing('listings', 'idx_listings_status_featured_created', ['status', 'is_featured', 'created_at']);
        $this->addIndexIfMissing('reviews', 'idx_reviews_listing_created', ['listing_id', 'created_at']);
        $this->addIndexIfMissing('leads', 'idx_leads_listing_status', ['listing_id', 'status']);
        $this->addIndexIfMissing('media', 'idx_media_listing_primary', ['listing_id', 'is_primary']);

        // 2. Price Drop & Similar Arrival Alerts (Pillar L)
        if (! Schema::hasTable('price_drop_alerts')) {
            Schema::create('price_drop_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('listing_id')->nullable()->constrained('listings')->cascadeOnDelete();
                $table->string('alert_type', 32)->default('price_drop')->index(); // price_drop, similar_arrival
                $table->string('email', 191)->index();
                $table->string('phone', 32)->nullable();
                $table->decimal('target_price', 15, 2)->nullable();
                $table->decimal('initial_price', 15, 2)->nullable();
                $table->string('make_filter', 80)->nullable();
                $table->string('county_filter', 80)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();
            });
        }

        // 3. Vehicle Offers & Counter-Offer Negotiation Engine (Pillar N)
        if (! Schema::hasTable('vehicle_offers')) {
            Schema::create('vehicle_offers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
                $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('buyer_name', 120);
                $table->string('buyer_email', 191);
                $table->string('buyer_phone', 32);
                $table->decimal('listed_price', 15, 2);
                $table->decimal('offer_amount', 15, 2);
                $table->decimal('counter_amount', 15, 2)->nullable();
                $table->string('payment_method', 40)->default('cash'); // cash, finance, trade_in_cash, escrow
                $table->string('status', 32)->default('pending')->index(); // pending, countered, accepted, declined, expired
                $table->text('message')->nullable();
                $table->text('dealer_note')->nullable();
                $table->string('utm_source', 100)->nullable();
                $table->string('utm_medium', 100)->nullable();
                $table->string('utm_campaign', 120)->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        // 4. Flash Deals & Daily Deals (Pillar N)
        if (! Schema::hasTable('flash_deals')) {
            Schema::create('flash_deals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
                $table->string('title', 160);
                $table->string('deal_type', 32)->default('flash')->index(); // flash, daily, seasonal, bundle, group
                $table->decimal('original_price', 15, 2);
                $table->decimal('deal_price', 15, 2);
                $table->string('badge_text', 60)->default('FLASH DEAL');
                $table->string('bundle_summary', 255)->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable()->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        // 5. Conversion Funnel & UTM Attribution Events (Pillars L, O, X)
        if (! Schema::hasTable('conversion_events')) {
            Schema::create('conversion_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
                $table->string('event_name', 64)->index(); // ViewContent, AddToWishlist, WhatsAppClick, CallClick, ExitPopupClaim, WebVital
                $table->string('page_path', 191)->nullable()->index();
                $table->string('session_key', 100)->nullable();
                $table->string('utm_source', 100)->nullable()->index();
                $table->string('utm_medium', 100)->nullable();
                $table->string('utm_campaign', 120)->nullable();
                $table->string('device_type', 24)->nullable(); // mobile, tablet, desktop
                $table->unsignedInteger('viewport_width')->nullable();
                $table->json('payload')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        // 6. A/B Experiments Framework (Pillar O)
        if (! Schema::hasTable('ab_experiments')) {
            Schema::create('ab_experiments', function (Blueprint $table) {
                $table->id();
                $table->string('key', 80)->unique();
                $table->string('name', 160);
                $table->string('variant_a_label', 120)->default('Control');
                $table->string('variant_b_label', 120)->default('Challenger');
                $table->unsignedTinyInteger('traffic_split_b')->default(50);
                $table->unsignedBigInteger('impressions_a')->default(0);
                $table->unsignedBigInteger('impressions_b')->default(0);
                $table->unsignedBigInteger('conversions_a')->default(0);
                $table->unsignedBigInteger('conversions_b')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        // 7. Buyer Loyalty Tiers & Points Ledger (Pillar P)
        if (! Schema::hasTable('loyalty_points')) {
            Schema::create('loyalty_points', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->integer('points');
                $table->string('reason', 160);
                $table->string('reference_type', 64)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'created_at']);
            });
        }

        // 8. Dealer UTM Campaigns Registry (Pillar O)
        if (! Schema::hasTable('utm_campaigns')) {
            Schema::create('utm_campaigns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 140);
                $table->string('source', 80);
                $table->string('medium', 80);
                $table->string('campaign', 120);
                $table->string('target_url', 500);
                $table->unsignedInteger('clicks')->default(0);
                $table->unsignedInteger('leads_count')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('utm_campaigns');
        Schema::dropIfExists('loyalty_points');
        Schema::dropIfExists('ab_experiments');
        Schema::dropIfExists('conversion_events');
        Schema::dropIfExists('flash_deals');
        Schema::dropIfExists('vehicle_offers');
        Schema::dropIfExists('price_drop_alerts');
    }

    private function addIndexIfMissing(string $table, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $col) {
            if (! Schema::hasColumn($table, $col)) {
                return;
            }
        }

        $exists = DB::table('information_schema.statistics')
            ->whereRaw('table_schema = DATABASE()')
            ->where('table_name', $table)
            ->where('index_name', $indexName)
            ->exists();

        if (! $exists) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName): void {
                $blueprint->index($columns, $indexName);
            });
        }
    }
};
