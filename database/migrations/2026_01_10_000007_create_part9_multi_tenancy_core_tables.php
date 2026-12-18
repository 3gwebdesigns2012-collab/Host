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
use Illuminate\Support\Str;

/**
 * Part 51–60: Multi-Tenancy & Multi-Country White-Label Foundation Tables.
 * Single-database architecture partitioned cleanly by tenant_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('countries')) {
            Schema::create('countries', function (Blueprint $table) {
                $table->id();
                $table->string('code', 4)->unique(); // KE, UG, TZ, ZA, NG...
                $table->string('name', 100);
                $table->string('slug', 100)->unique();
                $table->string('region_bloc', 20)->default('EAC'); // EAC, SADC, OTHER
                $table->string('flag_emoji', 16)->default('🌍');
                $table->json('flag_colors_json')->nullable();
                $table->string('capital', 80)->nullable();
                $table->string('suggested_domain', 160)->nullable();
                $table->string('currency_code', 8)->default('KES');
                $table->string('currency_name', 60)->default('Kenyan Shilling');
                $table->string('currency_symbol', 16)->default('KES');
                $table->decimal('exchange_rate_to_usd', 16, 4)->default(129.0000);
                $table->string('default_language', 10)->default('en');
                $table->json('languages_json')->nullable();
                $table->boolean('is_rtl')->default(false);
                $table->string('phone_code', 12)->default('+254');
                $table->string('phone_regex', 120)->nullable();
                $table->string('plate_regex', 120)->nullable();
                $table->string('timezone', 60)->default('Africa/Nairobi');
                $table->string('date_format', 30)->default('d M Y');
                $table->string('number_format', 20)->default('1,000.00');
                $table->string('drive_side', 8)->default('RHD'); // RHD or LHD
                $table->unsignedSmallInteger('max_vehicle_age_years')->default(8);
                $table->string('emission_standard', 30)->default('Euro 4');
                $table->decimal('vat_percent', 5, 2)->default(16.00);
                $table->decimal('wht_percent', 5, 2)->default(5.00);
                $table->string('tax_authority_name', 100)->nullable();
                $table->string('transport_authority_name', 100)->nullable();
                $table->string('data_protection_law', 120)->nullable();
                $table->string('main_port', 80)->nullable();
                $table->string('region_label', 40)->default('County'); // County, District, Region, Province, State
                $table->json('kyc_docs_json')->nullable();
                $table->json('payment_gateways_json')->nullable();
                $table->json('banks_json')->nullable();
                $table->json('insurers_json')->nullable();
                $table->json('import_duty_formula_json')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(10);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('tenants')) {
            Schema::create('tenants', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('name', 150);
                $table->string('slug', 80)->unique();
                $table->string('country_code', 4)->index();
                $table->string('country_name', 100);
                $table->string('primary_domain', 190)->unique();
                $table->json('additional_domains_json')->nullable();
                $table->boolean('is_primary')->default(false)->index();
                $table->string('status', 24)->default('inactive')->index(); // active, inactive, suspended, maintenance, coming_soon
                $table->string('subscription_plan', 40)->default('default'); // default, enterprise
                $table->timestamp('subscription_expires_at')->nullable();
                $table->string('timezone', 60)->default('Africa/Nairobi');
                $table->string('default_locale', 10)->default('en');
                $table->string('default_currency', 8)->default('KES');
                $table->unsignedBigInteger('cloned_from_tenant_id')->nullable();
                $table->boolean('is_pinned')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->json('metadata_json')->nullable();
                $table->softDeletes(); // 30-day recovery window
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('tenant_settings')) {
            Schema::create('tenant_settings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('group', 40)->default('general');
                $table->string('key', 100);
                $table->longText('value')->nullable();
                $table->string('type', 20)->default('string'); // string, int, bool, json, encrypted
                $table->boolean('inherit_from_primary')->default(false);
                $table->boolean('is_locked')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'group', 'key']);
                $table->index(['tenant_id', 'group']);
            });
        }

        if (! Schema::hasTable('tenant_branding')) {
            Schema::create('tenant_branding', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
                $table->string('brand_name', 150);
                $table->string('tagline', 190)->default('Drive Your Dreams');
                $table->string('logo_path', 255)->nullable();
                $table->string('logo_dark_path', 255)->nullable();
                $table->string('favicon_path', 255)->nullable();
                $table->string('og_image_path', 255)->nullable();
                $table->string('primary_color', 20)->default('#0b1325');
                $table->string('secondary_color', 20)->default('#15803d');
                $table->string('accent_color', 20)->default('#dc2626');
                $table->string('flag_gradient_css', 350)->nullable();
                $table->string('font_family', 80)->default('Plus Jakarta Sans');
                $table->string('theme_key', 40)->default('default');
                $table->string('header_style', 30)->default('classic');
                $table->string('footer_style', 30)->default('four-column');
                $table->string('hero_style', 30)->default('carousel');
                $table->string('hero_headline', 220)->nullable();
                $table->text('hero_subtitle')->nullable();
                $table->string('brand_voice', 190)->nullable();
                $table->longText('email_header_html')->nullable();
                $table->longText('email_footer_html')->nullable();
                $table->string('email_sender_name', 120)->nullable();
                $table->string('email_sender_address', 160)->nullable();
                $table->text('email_signature_html')->nullable();
                $table->string('sms_sender_id', 24)->nullable();
                $table->string('whatsapp_number', 40)->nullable();
                $table->string('support_phone', 40)->nullable();
                $table->string('support_email', 160)->nullable();
                $table->string('physical_address', 255)->nullable();
                $table->string('postal_address', 190)->nullable();
                $table->string('legal_entity_name', 180)->nullable();
                $table->string('registration_number', 80)->nullable();
                $table->string('tax_pin', 80)->nullable();
                $table->json('social_links_json')->nullable();
                $table->longText('logo_svg_custom')->nullable();
                $table->json('version_history_json')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('tenant_domains')) {
            Schema::create('tenant_domains', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('domain', 190)->unique();
                $table->boolean('is_primary')->default(false);
                $table->string('ssl_status', 20)->default('pending'); // pending, issued, failed
                $table->timestamp('ssl_expires_at')->nullable();
                $table->boolean('dns_verified')->default(false);
                $table->timestamp('dns_verified_at')->nullable();
                $table->string('verification_token', 80)->nullable();
                $table->string('dns_target', 160)->nullable();
                $table->string('status', 20)->default('pending')->index(); // pending, active, suspended
                $table->timestamps();
                $table->index(['tenant_id', 'status']);
            });
        }

        if (! Schema::hasTable('tenant_currencies')) {
            Schema::create('tenant_currencies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('currency_code', 8);
                $table->string('currency_name', 60);
                $table->string('symbol', 16);
                $table->decimal('exchange_rate_to_usd', 16, 4)->default(1.0000);
                $table->string('exchange_rate_source', 40)->default('manual'); // manual, openexchangerates, exchangerate-api
                $table->boolean('is_rate_overridden')->default(false);
                $table->unsignedTinyInteger('decimal_places')->default(0);
                $table->string('symbol_position', 10)->default('prefix'); // prefix, suffix
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_synced_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'currency_code']);
            });
        }

        if (! Schema::hasTable('tenant_payment_gateways')) {
            Schema::create('tenant_payment_gateways', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('gateway_slug', 60);
                $table->string('display_name', 100);
                $table->string('provider', 80);
                $table->longText('credentials_json')->nullable(); // encrypted JSON
                $table->boolean('is_active')->default(false);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_test_mode')->default(true);
                $table->unsignedSmallInteger('priority')->default(10);
                $table->decimal('fee_percent', 5, 2)->default(0);
                $table->decimal('fee_fixed', 12, 2)->default(0);
                $table->json('supported_currencies_json')->nullable();
                $table->decimal('min_amount', 14, 2)->default(10);
                $table->decimal('max_amount', 16, 2)->default(50000000);
                $table->string('webhook_secret', 120)->nullable();
                $table->string('health_status', 20)->default('unconfigured'); // healthy, degraded, unconfigured
                $table->timestamp('last_checked_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'gateway_slug']);
            });
        }

        if (! Schema::hasTable('tenant_languages')) {
            Schema::create('tenant_languages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('language_code', 12);
                $table->string('language_name', 60);
                $table->string('native_name', 60)->nullable();
                $table->boolean('is_rtl')->default(false);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedTinyInteger('translation_completion_percent')->default(100);
                $table->longText('translations_json')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'language_code']);
            });
        }

        if (! Schema::hasTable('tenant_regions')) {
            Schema::create('tenant_regions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('country_code', 4)->index();
                $table->string('name', 120);
                $table->string('slug', 130);
                $table->string('region_type', 30)->default('region'); // county, district, region, province, state
                $table->string('capital', 100)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['tenant_id', 'slug']);
                $table->index(['tenant_id', 'country_code']);
            });
        }

        if (! Schema::hasTable('tenant_towns')) {
            Schema::create('tenant_towns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('country_code', 4)->index();
                $table->foreignId('region_id')->nullable()->constrained('tenant_regions')->nullOnDelete();
                $table->string('name', 120);
                $table->string('slug', 140);
                $table->boolean('is_major')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['tenant_id', 'country_code']);
                $table->index(['tenant_id', 'region_id']);
            });
        }

        if (! Schema::hasTable('tenant_feature_flags')) {
            Schema::create('tenant_feature_flags', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('flag_key', 80);
                $table->string('label', 140);
                $table->string('group', 40)->default('marketplace');
                $table->boolean('is_enabled')->default(true);
                $table->boolean('is_locked')->default(false);
                $table->json('config_json')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'flag_key']);
            });
        }

        if (! Schema::hasTable('tenant_legal_pages')) {
            Schema::create('tenant_legal_pages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('slug', 60); // terms, privacy, cookies, disclaimer, refund, aml
                $table->string('title', 160);
                $table->longText('content_html')->nullable();
                $table->string('law_reference', 160)->nullable();
                $table->string('version', 20)->default('1.0');
                $table->boolean('is_published')->default(true);
                $table->timestamp('published_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'slug']);
            });
        }

        if (! Schema::hasTable('tenant_ai_brand_suggestions')) {
            Schema::create('tenant_ai_brand_suggestions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('country_code', 4)->index();
                $table->string('suggestion_type', 40); // brand_name, tagline, palette, logo_svg, hero_copy, blog_topics, seo_keywords, launch_kit
                $table->string('title', 180);
                $table->longText('payload_json')->nullable();
                $table->longText('svg_preview')->nullable();
                $table->boolean('is_selected')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['tenant_id', 'suggestion_type']);
            });
        }

        if (! Schema::hasTable('tenant_audit_logs')) {
            Schema::create('tenant_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('action', 100)->index();
                $table->string('group', 40)->default('tenant');
                $table->string('target_type', 80)->nullable();
                $table->string('target_id', 60)->nullable();
                $table->json('old_value_json')->nullable();
                $table->json('new_value_json')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['tenant_id', 'created_at']);
            });
        }

        // Always bootstrap primary tenant #1 (Kenya) inside the migration so foreign keys
        // and fresh-DB tests immediately have a valid active default tenant.
        if (! DB::table('tenants')->where('id', 1)->exists() && ! DB::table('tenants')->where('slug', 'kenya')->exists()) {
            $now = now();
            DB::table('tenants')->insert([
                'id' => 1,
                'uuid' => (string) Str::uuid(),
                'name' => 'Kenya Auto Deals',
                'slug' => 'kenya',
                'country_code' => 'KE',
                'country_name' => 'Kenya',
                'primary_domain' => 'kenyaautodeals.co.ke',
                'additional_domains_json' => json_encode(['www.kenyaautodeals.co.ke', 'localhost', '127.0.0.1']),
                'is_primary' => true,
                'status' => 'active',
                'subscription_plan' => 'enterprise',
                'timezone' => 'Africa/Nairobi',
                'default_locale' => 'en',
                'default_currency' => 'KES',
                'is_pinned' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('tenant_domains')->insertOrIgnore([
                [
                    'tenant_id' => 1,
                    'domain' => 'kenyaautodeals.co.ke',
                    'is_primary' => true,
                    'ssl_status' => 'issued',
                    'dns_verified' => true,
                    'dns_verified_at' => $now,
                    'verification_token' => 'kad-verify-kenya-primary',
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        foreach ([
            'tenant_audit_logs',
            'tenant_ai_brand_suggestions',
            'tenant_legal_pages',
            'tenant_feature_flags',
            'tenant_towns',
            'tenant_regions',
            'tenant_languages',
            'tenant_payment_gateways',
            'tenant_currencies',
            'tenant_domains',
            'tenant_branding',
            'tenant_settings',
            'tenants',
            'countries',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
