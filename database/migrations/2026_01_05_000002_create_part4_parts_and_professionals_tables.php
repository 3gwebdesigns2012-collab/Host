<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 13 (Spare Parts Importation — Pillars AO & AP) &
 * Part 14 (Mechanic & Professional Services Network — Pillars AQ & AR).
 *
 * Strictly MySQL 8.0+ / MariaDB 10.6+ (InnoDB, utf8mb4_unicode_ci, indexed strings <= 191).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parts_categories')) {
            Schema::create('parts_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('parent_id')->nullable()->constrained('parts_categories')->nullOnDelete();
                $table->string('name', 100);
                $table->string('slug', 110)->unique();
                $table->string('icon', 16)->nullable();
                $table->string('hs_code', 24)->nullable();
                $table->decimal('duty_rate_percent', 5, 2)->default(25.00);
                $table->decimal('default_line_units', 6, 3)->default(0.100);
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['parent_id', 'is_active'], 'idx_pc_parent_active');
            });
        }

        if (! Schema::hasTable('parts_suppliers')) {
            Schema::create('parts_suppliers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('slug', 120)->unique();
                $table->string('country', 60)->index();
                $table->string('city', 80);
                $table->string('origin_type', 20)->default('japan'); // japan|uae|uk|local
                $table->string('contact_name', 120)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('website', 191)->nullable();
                $table->boolean('api_available')->default(false);
                $table->string('api_endpoint', 191)->nullable();
                $table->text('api_key_encrypted')->nullable();
                $table->decimal('commission_rate', 5, 2)->default(8.00);
                $table->unsignedSmallInteger('warranty_days')->default(90);
                $table->decimal('rating', 3, 2)->default(4.60);
                $table->unsignedSmallInteger('lead_time_days')->default(14);
                $table->boolean('is_verified')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('parts_listings')) {
            Schema::create('parts_listings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('category_id')->constrained('parts_categories')->cascadeOnDelete();
                $table->foreignId('supplier_id')->nullable()->constrained('parts_suppliers')->nullOnDelete();
                $table->string('name', 180);
                $table->string('slug', 191)->unique();
                $table->string('sku', 60)->nullable()->index();
                $table->string('oem_part_number', 80)->nullable()->index();
                $table->string('aftermarket_refs', 191)->nullable();
                $table->string('brand', 80)->index();
                $table->string('condition', 24)->default('new_oem')->index(); // new_oem|new_aftermarket|used_japanese|refurbished
                $table->string('grade', 8)->nullable(); // A|B|C for used Japanese parts
                $table->string('origin', 20)->default('japan')->index(); // japan|uae|uk|local
                $table->string('availability', 24)->default('in_stock_nairobi')->index(); // in_stock_nairobi|in_stock_japan|on_order
                $table->decimal('price_kes', 14, 2)->index();
                $table->decimal('source_price_usd', 12, 2)->nullable();
                $table->decimal('weight_kg', 8, 2)->default(2.50);
                $table->string('dimensions_cm', 60)->nullable();
                $table->decimal('line_units', 6, 3)->default(0.100);
                $table->string('hs_code', 24)->nullable();
                $table->decimal('duty_rate_percent', 5, 2)->default(25.00);
                $table->unsignedSmallInteger('warranty_months')->default(3);
                $table->unsignedInteger('stock_qty')->default(5);
                $table->string('material', 80)->nullable();
                $table->text('description')->nullable();
                $table->json('photos')->nullable();
                $table->boolean('is_featured')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('views_count')->default(0);
                $table->timestamps();

                $table->index(['is_active', 'category_id', 'price_kes'], 'idx_pl_active_cat_price');
            });
        }

        if (! Schema::hasTable('part_compatibility')) {
            Schema::create('part_compatibility', function (Blueprint $table) {
                $table->id();
                $table->foreignId('part_id')->constrained('parts_listings')->cascadeOnDelete();
                $table->foreignId('make_id')->nullable()->constrained('makes')->nullOnDelete();
                $table->foreignId('model_id')->nullable()->constrained('models')->nullOnDelete();
                $table->string('make_name', 60)->index();
                $table->string('model_name', 80)->index();
                $table->unsignedSmallInteger('year_from')->default(2012);
                $table->unsignedSmallInteger('year_to')->default(2025);
                $table->string('engine_code', 40)->nullable();
                $table->string('chassis_prefix', 40)->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('part_reviews')) {
            Schema::create('part_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('part_id')->constrained('parts_listings')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reviewer_name', 100);
                $table->unsignedTinyInteger('rating')->default(5);
                $table->text('comment');
                $table->boolean('is_verified_purchase')->default(true);
                $table->boolean('is_approved')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('parts_import_bookings')) {
            Schema::create('parts_import_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_reference', 40)->unique();
                $table->string('tracking_code', 24)->unique();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('part_id')->nullable()->constrained('parts_listings')->nullOnDelete();
                $table->foreignId('supplier_id')->nullable()->constrained('parts_suppliers')->nullOnDelete();
                $table->foreignId('category_id')->nullable()->constrained('parts_categories')->nullOnDelete();
                $table->string('importer_type', 24)->default('individual');
                $table->string('customer_name', 140);
                $table->string('customer_email', 150);
                $table->string('customer_phone', 32);
                $table->string('national_id_or_passport', 64);
                $table->string('kra_pin', 24);
                $table->string('delivery_county', 80)->default('Nairobi');
                $table->string('part_description', 191);
                $table->string('oem_part_number', 80)->nullable();
                $table->string('chassis_number', 80)->nullable();
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('weight_kg', 8, 2)->default(5.00);
                $table->decimal('line_units', 6, 3)->default(0.100);
                $table->string('shipping_method', 12)->default('air'); // lcl|air
                $table->string('source_country', 32)->default('japan');
                $table->decimal('part_cost_usd', 12, 2)->default(0);
                $table->decimal('shipping_cost_kes', 14, 2)->default(0);
                $table->decimal('duty_kes', 14, 2)->default(0);
                $table->decimal('vat_kes', 14, 2)->default(0);
                $table->decimal('clearing_delivery_kes', 14, 2)->default(0);
                $table->decimal('total_estimated_kes', 14, 2)->default(0);
                $table->decimal('commitment_fee_kes', 14, 2)->default(10000);
                $table->boolean('commitment_paid')->default(false);
                $table->string('payment_method', 24)->nullable();
                $table->string('payment_ref', 64)->nullable();
                $table->string('contract_number', 48)->nullable();
                $table->timestamp('contract_signed_at')->nullable();
                $table->string('signer_name', 140)->nullable();
                $table->mediumText('signature_image_data')->nullable();
                $table->string('contract_sha256', 64)->nullable();
                $table->string('verification_token', 64)->nullable()->unique();
                $table->unsignedTinyInteger('current_stage')->default(1)->index();
                $table->string('status', 20)->default('active')->index();
                $table->string('consolidation_batch', 48)->nullable();
                $table->string('clearing_agent', 120)->nullable();
                $table->json('supplier_quotes')->nullable();
                $table->json('tracking_events')->nullable();
                $table->json('photos')->nullable();
                $table->decimal('profit_margin_kes', 14, 2)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mechanics')) {
            Schema::create('mechanics', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 140);
                $table->string('garage_name', 160);
                $table->string('slug', 180)->unique();
                $table->string('county', 80)->index();
                $table->string('town', 100);
                $table->string('address', 191)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('phone', 32);
                $table->string('whatsapp', 32)->nullable();
                $table->string('email', 150)->nullable();
                $table->boolean('show_contact')->default(true);
                $table->string('national_id', 40)->nullable();
                $table->string('kra_pin', 24)->nullable();
                $table->json('certifications')->nullable();
                $table->json('specialties')->nullable();
                $table->json('makes_expertise')->nullable();
                $table->json('services_offered')->nullable();
                $table->json('working_hours')->nullable();
                $table->unsignedSmallInteger('years_experience')->default(3);
                $table->decimal('hourly_rate_kes', 10, 2)->default(2500);
                $table->decimal('starting_price_kes', 10, 2)->default(1500);
                $table->string('subscription_tier', 20)->default('free'); // free|silver|featured
                $table->string('verification_status', 20)->default('pending')->index(); // pending|verified|suspended
                $table->boolean('is_mobile')->default(false);
                $table->boolean('is_emergency')->default(false);
                $table->boolean('is_fleet_approved')->default(false);
                $table->boolean('has_insurance')->default(false);
                $table->unsignedSmallInteger('warranty_days')->default(30);
                $table->json('badges')->nullable();
                $table->decimal('rating', 3, 2)->default(4.50);
                $table->unsignedInteger('reviews_count')->default(0);
                $table->unsignedSmallInteger('response_minutes')->default(30);
                $table->text('bio')->nullable();
                $table->json('photos')->nullable();
                $table->timestamps();

                $table->index(['verification_status', 'county', 'rating'], 'idx_mech_status_county_rating');
            });
        }

        if (! Schema::hasTable('mechanic_bookings')) {
            Schema::create('mechanic_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_reference', 40)->unique();
                $table->foreignId('mechanic_id')->constrained('mechanics')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('customer_name', 140);
                $table->string('customer_email', 150);
                $table->string('customer_phone', 32);
                $table->string('vehicle_make', 60);
                $table->string('vehicle_model', 80);
                $table->unsignedSmallInteger('vehicle_year')->default(2018);
                $table->string('vehicle_plate', 24)->nullable();
                $table->unsignedInteger('mileage_km')->nullable();
                $table->string('service_type', 60);
                $table->date('booking_date');
                $table->string('booking_time', 16)->default('09:00');
                $table->text('symptoms')->nullable();
                $table->decimal('estimated_cost_kes', 12, 2)->default(3500);
                $table->decimal('commission_rate_percent', 5, 2)->default(10.00);
                $table->decimal('platform_commission_kes', 12, 2)->default(350);
                $table->string('payment_status', 20)->default('unpaid'); // unpaid|paid|refunded
                $table->string('payment_ref', 64)->nullable();
                $table->string('status', 20)->default('pending')->index(); // pending|confirmed|in_progress|completed|cancelled
                $table->text('diagnostic_notes')->nullable();
                $table->date('next_service_date')->nullable();
                $table->unsignedInteger('next_service_km')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mechanic_reviews')) {
            Schema::create('mechanic_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mechanic_id')->constrained('mechanics')->cascadeOnDelete();
                $table->foreignId('mechanic_booking_id')->nullable()->constrained('mechanic_bookings')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reviewer_name', 100);
                $table->unsignedTinyInteger('rating')->default(5);
                $table->text('comment');
                $table->text('mechanic_reply')->nullable();
                $table->boolean('is_verified_booking')->default(true);
                $table->boolean('is_approved')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('inspection_providers')) {
            Schema::create('inspection_providers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('slug', 120)->unique();
                $table->json('coverage_areas')->nullable();
                $table->json('locations')->nullable();
                $table->json('inspection_types')->nullable();
                $table->json('price_list')->nullable();
                $table->decimal('default_fee_kes', 10, 2)->default(12000);
                $table->boolean('api_available')->default(false);
                $table->string('api_endpoint', 191)->nullable();
                $table->string('phone', 32)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('website', 191)->nullable();
                $table->string('accreditation', 100)->nullable();
                $table->decimal('rating', 3, 2)->default(4.80);
                $table->unsignedSmallInteger('turnaround_hours')->default(24);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('professional_partners')) {
            Schema::create('professional_partners', function (Blueprint $table) {
                $table->id();
                $table->string('category', 32)->index(); // insurance|financing|legal|valuation|towing|roadside|detailing|tracking|accessories
                $table->string('name', 150);
                $table->string('slug', 120)->unique();
                $table->string('county', 80)->default('Nairobi');
                $table->string('coverage', 140)->nullable();
                $table->string('contact_name', 120)->nullable();
                $table->string('phone', 32)->nullable();
                $table->string('whatsapp', 32)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('website', 191)->nullable();
                $table->string('license_no', 80)->nullable();
                $table->decimal('commission_rate', 5, 2)->default(5.00);
                $table->decimal('starting_fee_kes', 12, 2)->default(0);
                $table->unsignedSmallInteger('lead_routing_priority')->default(10);
                $table->boolean('api_available')->default(false);
                $table->string('api_endpoint', 191)->nullable();
                $table->text('services_summary')->nullable();
                $table->decimal('rating', 3, 2)->default(4.60);
                $table->boolean('is_featured')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['category', 'is_active', 'lead_routing_priority'], 'idx_pp_cat_active_prio');
            });
        }

        if (! Schema::hasTable('professional_bookings')) {
            Schema::create('professional_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('booking_reference', 40)->unique();
                $table->string('service_category', 40)->index();
                $table->foreignId('inspection_provider_id')->nullable()->constrained('inspection_providers')->nullOnDelete();
                $table->foreignId('professional_partner_id')->nullable()->constrained('professional_partners')->nullOnDelete();
                $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('customer_name', 140);
                $table->string('customer_email', 150);
                $table->string('customer_phone', 32);
                $table->string('vehicle_info', 160);
                $table->string('service_type', 80);
                $table->string('location_county', 80)->default('Nairobi');
                $table->date('preferred_date')->nullable();
                $table->decimal('fee_kes', 12, 2)->default(0);
                $table->decimal('commission_kes', 12, 2)->default(0);
                $table->string('status', 20)->default('pending')->index();
                $table->string('report_path', 191)->nullable();
                $table->string('verification_token', 64)->nullable()->unique();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_bookings');
        Schema::dropIfExists('professional_partners');
        Schema::dropIfExists('inspection_providers');
        Schema::dropIfExists('mechanic_reviews');
        Schema::dropIfExists('mechanic_bookings');
        Schema::dropIfExists('mechanics');
        Schema::dropIfExists('parts_import_bookings');
        Schema::dropIfExists('part_reviews');
        Schema::dropIfExists('part_compatibility');
        Schema::dropIfExists('parts_listings');
        Schema::dropIfExists('parts_suppliers');
        Schema::dropIfExists('parts_categories');
    }
};
