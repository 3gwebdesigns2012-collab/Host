<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Global Feature Flags & Emergency Kill Switches (Part 7 Global Rule)
        if (! Schema::hasTable('feature_flags')) {
            Schema::create('feature_flags', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->string('pillar', 32)->default('CE')->index(); // CE|CF|CG|CH|CI|CJ|CK|CL|CM|CORE
                $table->string('name', 140);
                $table->string('description', 255)->nullable();
                $table->boolean('is_enabled')->default(false)->index();
                $table->boolean('is_kill_switch')->default(false)->index();
                $table->unsignedTinyInteger('rollout_percent')->default(100);
                $table->json('config_json')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable()->index();
                $table->timestamps();
            });
        }

        // 2. Pillar CE — Listing Versions & Revert Snapshots
        if (! Schema::hasTable('listing_versions')) {
            Schema::create('listing_versions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('listing_id')->index();
                $table->unsignedInteger('version_number')->default(1);
                $table->json('snapshot_json');
                $table->string('diff_summary', 255)->nullable();
                $table->string('reason', 160)->nullable();
                $table->unsignedBigInteger('changed_by')->nullable()->index();
                $table->timestamps();

                $table->unique(['listing_id', 'version_number'], 'uq_listing_ver');
            });
        }

        // 3. Pillar CE — Listing Price History & Drop Tracking (extends existing enterprise table safely)
        if (! Schema::hasTable('listing_price_histories')) {
            Schema::create('listing_price_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('listing_id')->index();
                $table->decimal('old_price', 14, 2)->default(0);
                $table->decimal('new_price', 14, 2)->default(0);
                $table->decimal('change_percent', 7, 2)->default(0);
                $table->string('currency', 8)->default('KES');
                $table->string('reason', 160)->nullable();
                $table->unsignedBigInteger('changed_by')->nullable()->index();
                $table->timestamp('recorded_at')->nullable();
                $table->timestamps();
            });
        } else {
            Schema::table('listing_price_histories', function (Blueprint $table) {
                if (! Schema::hasColumn('listing_price_histories', 'change_percent')) {
                    $table->decimal('change_percent', 7, 2)->default(0);
                }
                if (! Schema::hasColumn('listing_price_histories', 'currency')) {
                    $table->string('currency', 8)->default('KES');
                }
                if (! Schema::hasColumn('listing_price_histories', 'reason')) {
                    $table->string('reason', 160)->nullable();
                }
                if (! Schema::hasColumn('listing_price_histories', 'changed_by')) {
                    $table->unsignedBigInteger('changed_by')->nullable()->index('idx_lph_changed_by');
                }
                if (! Schema::hasColumn('listing_price_histories', 'created_at')) {
                    $table->timestamp('created_at')->nullable();
                }
                if (! Schema::hasColumn('listing_price_histories', 'updated_at')) {
                    $table->timestamp('updated_at')->nullable();
                }
            });
        }

        // 4. Pillar CE — Reusable Listing Templates
        if (! Schema::hasTable('listing_templates')) {
            Schema::create('listing_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('name', 120);
                $table->string('category_slug', 64)->nullable()->index();
                $table->json('defaults_json');
                $table->boolean('is_global')->default(false)->index();
                $table->unsignedInteger('usage_count')->default(0);
                $table->timestamps();
            });
        }

        // 5. Pillar CE — Public Vehicle Listing Q&A
        if (! Schema::hasTable('listing_questions')) {
            Schema::create('listing_questions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('listing_id')->index();
                $table->unsignedBigInteger('asker_id')->nullable()->index();
                $table->string('asker_name', 100);
                $table->text('question');
                $table->text('answer')->nullable();
                $table->unsignedBigInteger('answered_by')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->boolean('is_public')->default(true)->index();
                $table->boolean('is_pinned')->default(false);
                $table->unsignedInteger('upvotes')->default(0);
                $table->timestamps();
            });
        }

        // 6. Pillar CE — Deep Listing Completeness Fields (Seeder 49: 100+ fields)
        if (! Schema::hasTable('listing_field_definitions')) {
            Schema::create('listing_field_definitions', function (Blueprint $table) {
                $table->id();
                $table->string('field_key', 80)->unique();
                $table->string('label', 120);
                $table->string('group_name', 60)->index();
                $table->string('input_type', 32)->default('text'); // text|number|select|boolean|date|textarea
                $table->string('applies_to_categories', 191)->default('all'); // all or csv of slugs
                $table->string('listing_column', 64)->nullable();
                $table->unsignedTinyInteger('weight')->default(1);
                $table->boolean('is_required')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->json('options_json')->nullable();
                $table->timestamps();
            });
        }

        // 7. Pillar CF — EN / Kiswahili / Sheng Search Synonyms (Seeder 50: 100+ synonyms)
        if (! Schema::hasTable('search_synonyms')) {
            Schema::create('search_synonyms', function (Blueprint $table) {
                $table->id();
                $table->string('term', 80)->index();
                $table->string('canonical_term', 80)->index();
                $table->string('language', 16)->default('en')->index(); // en|sw|sheng|alias
                $table->string('category', 48)->default('general'); // body|make|fuel|condition|part|slang|location
                $table->string('expansion_terms', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('hits_count')->default(0);
                $table->timestamps();

                $table->unique(['term', 'canonical_term'], 'uq_synonym_pair');
            });
        }

        // 8. Pillar CF — Search Analytics & Zero-Results Tracker
        if (! Schema::hasTable('search_analytics')) {
            Schema::create('search_analytics', function (Blueprint $table) {
                $table->id();
                $table->string('query_normalized', 160)->index();
                $table->string('search_mode', 24)->default('text')->index(); // text|voice|image|barcode|plate|vin|chassis
                $table->unsignedInteger('results_count')->default(0);
                $table->boolean('is_zero_result')->default(false)->index();
                $table->json('expanded_terms_json')->nullable();
                $table->unsignedInteger('hits_count')->default(1);
                $table->timestamp('last_searched_at')->nullable()->index();
                $table->timestamps();

                $table->unique(['query_normalized', 'search_mode'], 'uq_search_query_mode');
            });
        }

        // 9. Pillar CJ — Mobile App Configuration & Deep Linking (Seeder 45)
        if (! Schema::hasTable('mobile_app_configs')) {
            Schema::create('mobile_app_configs', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 24)->unique(); // ios|android|shared
                $table->string('app_name', 120)->default('Kenya Auto Deals');
                $table->string('bundle_id', 120)->nullable();
                $table->string('latest_version', 24)->default('1.0.0');
                $table->string('min_supported_version', 24)->default('1.0.0');
                $table->boolean('force_update')->default(false);
                $table->string('store_url', 255)->nullable();
                $table->string('deep_link_scheme', 64)->default('kenyaautodeals');
                $table->string('apple_team_id', 32)->nullable();
                $table->string('android_sha256_cert', 191)->nullable();
                $table->string('release_notes', 255)->nullable();
                $table->json('push_topics_json')->nullable();
                $table->json('bottom_nav_json')->nullable();
                $table->json('feature_toggles_json')->nullable();
                $table->unsignedInteger('offline_cache_ttl_minutes')->default(60);
                $table->boolean('is_active')->default(false)->index();
                $table->timestamps();
            });
        }

        // 10. Pillar CJ — Mobile Device Push Tokens
        if (! Schema::hasTable('mobile_device_tokens')) {
            Schema::create('mobile_device_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('platform', 20)->default('android')->index(); // ios|android|pwa
                $table->string('device_id', 120)->unique();
                $table->string('push_token', 255);
                $table->string('app_version', 24)->nullable();
                $table->string('locale', 10)->default('en');
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_active_at')->nullable();
                $table->timestamps();
            });
        }

        // 11. Pillar CK — Optional Hash-Chained Blockchain Vehicle History Logbook
        if (! Schema::hasTable('vehicle_blockchain_records')) {
            Schema::create('vehicle_blockchain_records', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('listing_id')->nullable()->index();
                $table->string('vin_or_plate', 64)->index();
                $table->unsignedInteger('block_index')->default(1);
                $table->string('event_type', 48)->index(); // registration|inspection|service|odometer|ownership_transfer|accident_check|nft_certificate|escrow_milestone
                $table->json('payload_json');
                $table->string('previous_hash', 64);
                $table->string('record_hash', 64)->unique();
                $table->string('network', 32)->default('local_sha256_chain'); // local_sha256_chain|polygon|base|ethereum
                $table->string('tx_hash', 128)->nullable();
                $table->string('nft_token_id', 80)->nullable();
                $table->unsignedBigInteger('recorded_by')->nullable()->index();
                $table->boolean('is_verified')->default(true);
                $table->timestamps();

                $table->unique(['vin_or_plate', 'block_index'], 'uq_chain_vin_block');
            });
        }

        // 12. Pillar CK — Optional Web3 Wallet / NFT Cert / Escrow Registry
        if (! Schema::hasTable('web3_wallet_registries')) {
            Schema::create('web3_wallet_registries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('wallet_address', 128)->unique();
                $table->string('chain', 32)->default('polygon')->index();
                $table->string('label', 80)->nullable();
                $table->boolean('is_verified')->default(false);
                $table->boolean('escrow_enabled')->default(false);
                $table->unsignedInteger('nft_badges_count')->default(0);
                $table->timestamps();
            });
        }

        // 13. Pillar CL — 150+ Advanced External Integrations (Seeder 46, ALL inactive by default)
        if (! Schema::hasTable('integration_clients')) {
            Schema::create('integration_clients', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 80)->unique();
                $table->string('name', 120);
                $table->string('category', 48)->index();
                $table->string('auth_type', 32)->default('api_key'); // api_key|oauth2|webhook|basic|bearer|hmac
                $table->string('region', 32)->default('global'); // kenya|east_africa|africa|global
                $table->string('base_url', 255)->nullable();
                $table->string('docs_url', 255)->nullable();
                $table->string('description', 255)->nullable();
                $table->longText('credentials_encrypted')->nullable();
                $table->json('config_json')->nullable();
                $table->string('webhook_url', 255)->nullable();
                $table->boolean('is_active')->default(false)->index();
                $table->boolean('is_sandbox')->default(true);
                $table->string('health_status', 24)->default('unconfigured'); // unconfigured|healthy|degraded|error
                $table->timestamp('last_synced_at')->nullable();
                $table->unsignedInteger('sort_order')->default(100);
                $table->timestamps();
            });
        }

        // 14. Pillar CL — Granular API Scopes & Permissions (Seeder 48)
        if (! Schema::hasTable('api_scopes')) {
            Schema::create('api_scopes', function (Blueprint $table) {
                $table->id();
                $table->string('scope', 80)->unique();
                $table->string('group_name', 48)->index();
                $table->string('label', 120);
                $table->string('description', 255)->nullable();
                $table->string('risk_level', 20)->default('low'); // low|medium|high|critical
                $table->unsignedInteger('default_rate_limit')->default(60);
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('requires_admin_approval')->default(false);
                $table->timestamps();
            });
        }

        // 15. Additive Pillar CE columns on listings (safe, idempotent)
        if (Schema::hasTable('listings')) {
            Schema::table('listings', function (Blueprint $table) {
                if (! Schema::hasColumn('listings', 'extended_state')) {
                    $table->string('extended_state', 40)->default('standard')->index('idx_listings_ext_state');
                }
                if (! Schema::hasColumn('listings', 'visibility_rule')) {
                    $table->string('visibility_rule', 32)->default('public')->index('idx_listings_visibility');
                }
                if (! Schema::hasColumn('listings', 'scheduled_publish_at')) {
                    $table->timestamp('scheduled_publish_at')->nullable();
                }
                if (! Schema::hasColumn('listings', 'expires_at')) {
                    $table->timestamp('expires_at')->nullable();
                }
                if (! Schema::hasColumn('listings', 'completeness_score')) {
                    $table->unsignedTinyInteger('completeness_score')->default(0);
                }
                if (! Schema::hasColumn('listings', 'readability_score')) {
                    $table->unsignedTinyInteger('readability_score')->default(0);
                }
                if (! Schema::hasColumn('listings', 'keyword_score')) {
                    $table->unsignedTinyInteger('keyword_score')->default(0);
                }
                if (! Schema::hasColumn('listings', 'quality_score')) {
                    $table->unsignedTinyInteger('quality_score')->default(0)->index('idx_listings_quality');
                }
                if (! Schema::hasColumn('listings', 'badges_json')) {
                    $table->json('badges_json')->nullable();
                }
                if (! Schema::hasColumn('listings', 'extra_specs_json')) {
                    $table->json('extra_specs_json')->nullable();
                }
                if (! Schema::hasColumn('listings', 'chassis_number')) {
                    $table->string('chassis_number', 64)->nullable()->index('idx_listings_chassis');
                }
                if (! Schema::hasColumn('listings', 'plate_number')) {
                    $table->string('plate_number', 32)->nullable()->index('idx_listings_plate');
                }
                if (! Schema::hasColumn('listings', 'cloned_from_id')) {
                    $table->unsignedBigInteger('cloned_from_id')->nullable();
                }
                if (! Schema::hasColumn('listings', 'current_version')) {
                    $table->unsignedInteger('current_version')->default(1);
                }
            });
        }

        // 16. Additive Pillar CM metadata columns on ai_providers (100+ models taxonomy)
        if (Schema::hasTable('ai_providers')) {
            Schema::table('ai_providers', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_providers', 'category')) {
                    $table->string('category', 48)->default('llm')->index('idx_ai_providers_cat');
                }
                if (! Schema::hasColumn('ai_providers', 'context_window')) {
                    $table->unsignedInteger('context_window')->nullable();
                }
                if (! Schema::hasColumn('ai_providers', 'capabilities_json')) {
                    $table->json('capabilities_json')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'api_scopes',
            'integration_clients',
            'web3_wallet_registries',
            'vehicle_blockchain_records',
            'mobile_device_tokens',
            'mobile_app_configs',
            'search_analytics',
            'search_synonyms',
            'listing_field_definitions',
            'listing_questions',
            'listing_templates',
            'listing_versions',
            'feature_flags',
        ] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
