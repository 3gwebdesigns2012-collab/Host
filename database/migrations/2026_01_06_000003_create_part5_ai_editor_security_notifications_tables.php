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
 * Part 5 (PR #8 — Final Enterprise Batch):
 * - Part 20: AI Image Enhancement (image_enhancement_settings, image_enhancement_logs)
 * - Part 25 & 32 Pillar BM: 15-Provider AI Assistant (ai_providers, ai_usage_logs)
 * - Part 30: Self-Hosted TinyMCE Editor (editor_settings)
 * - Part 31: TOTP 2FA backup codes, Password History (last 5), Multi-Method CAPTCHA (password_histories, captcha_settings)
 * - Part 32 Pillar BN–BO: In-App Notification Center & Quiet Hours (user_notifications, notification_preferences)
 */
return new class extends Migration
{
    public function up(): void
    {
        // Users 2FA columns (backup codes, fallback channel, enforcement timestamps)
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'two_factor_backup_codes')) {
                    $table->longText('two_factor_backup_codes')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                    $table->timestamp('two_factor_confirmed_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'two_factor_recovery_channel')) {
                    $table->string('two_factor_recovery_channel', 20)->default('email'); // email|sms
                }
            });
        }

        // Part 20: AI Image Enhancement Settings & Before/After Revert Logs
        if (! Schema::hasTable('image_enhancement_settings')) {
            Schema::create('image_enhancement_settings', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('provider', 40)->default('gd'); // gd|replicate|openai|cloudinary
                $table->text('api_key_encrypted')->nullable();
                $table->string('endpoint_url', 255)->nullable();
                $table->string('cloud_name', 120)->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->boolean('auto_enhance_on_upload')->default(false);
                $table->boolean('auto_orient_strip_exif')->default(true);
                $table->boolean('auto_tone_balance')->default(true);
                $table->boolean('denoise_enabled')->default(false);
                $table->boolean('sharpen_enabled')->default(true);
                $table->boolean('plate_blur_enabled')->default(false);
                $table->boolean('apply_bottom_left_watermark')->default(true);
                $table->boolean('convert_to_webp')->default(true);
                $table->unsignedTinyInteger('webp_quality')->default(84);
                $table->unsignedTinyInteger('watermark_opacity')->default(85);
                $table->unsignedInteger('max_width_px')->default(1600);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('image_enhancement_logs')) {
            Schema::create('image_enhancement_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
                $table->string('provider_used', 40)->default('gd');
                $table->string('original_backup_path', 255);
                $table->string('enhanced_path', 255);
                $table->json('operations_json')->nullable();
                $table->string('status', 30)->default('enhanced'); // enhanced|reverted|failed
                $table->timestamp('reverted_at')->nullable();
                $table->timestamps();
            });
        }

        // Part 25 & 32 Pillar BM: 15-Provider AI Assistant Registry & Token/Cost Usage Logs
        if (! Schema::hasTable('ai_providers')) {
            Schema::create('ai_providers', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('name', 120);
                $table->string('driver', 40)->default('openai_compatible'); // openai_compatible|anthropic|gemini|cohere|replicate|huggingface|ollama
                $table->string('base_url', 255)->nullable();
                $table->string('default_model', 120);
                $table->longText('api_key_encrypted')->nullable();
                $table->json('extra_config_json')->nullable();
                $table->decimal('input_cost_per_1k_usd', 10, 6)->default(0);
                $table->decimal('output_cost_per_1k_usd', 10, 6)->default(0);
                $table->decimal('monthly_budget_usd', 10, 2)->default(50);
                $table->decimal('month_spend_usd', 10, 4)->default(0);
                $table->unsignedInteger('priority')->default(100);
                $table->boolean('is_active')->default(false)->index();
                $table->boolean('is_default')->default(false);
                $table->boolean('supports_vision')->default(false);
                $table->boolean('supports_streaming')->default(true);
                $table->unsignedInteger('timeout_seconds')->default(25);
                $table->unsignedInteger('consecutive_failures')->default(0);
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('last_error_at')->nullable();
                $table->string('last_error_message', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('provider_id')->nullable()->constrained('ai_providers')->nullOnDelete();
                $table->string('provider_slug', 60)->index();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('task', 60)->default('chat'); // chat|description|diagnostic|seo
                $table->string('detected_language', 12)->default('en'); // en|sw
                $table->unsignedInteger('prompt_tokens')->default(0);
                $table->unsignedInteger('completion_tokens')->default(0);
                $table->decimal('estimated_cost_usd', 10, 6)->default(0);
                $table->unsignedInteger('latency_ms')->default(0);
                $table->boolean('used_fallback')->default(false);
                $table->string('status', 30)->default('success'); // success|fallback_db|error
                $table->timestamps();
            });
        }

        // Part 30: Self-Hosted TinyMCE Community Editor Settings
        if (! Schema::hasTable('editor_settings')) {
            Schema::create('editor_settings', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 60)->unique();
                $table->string('mode', 40)->default('self_hosted'); // self_hosted|fallback_simple
                $table->string('script_path', 255)->default('/vendor/tinymce/tinymce.min.js');
                $table->string('skin', 40)->default('oxide');
                $table->unsignedInteger('default_height_px')->default(360);
                $table->string('toolbar_preset', 40)->default('standard'); // minimal|standard|full
                $table->text('custom_toolbar')->nullable();
                $table->string('plugins', 400)->default('lists link image table code wordcount autolink');
                $table->boolean('allow_image_upload')->default(true);
                $table->boolean('allow_file_upload')->default(true);
                $table->boolean('allow_external_urls')->default(false); // strictly upload-only by default
                $table->unsignedInteger('max_upload_kb')->default(5120);
                $table->string('allowed_image_mimes', 120)->default('jpg,jpeg,png,webp,gif');
                $table->string('allowed_file_mimes', 160)->default('pdf,doc,docx,xls,xlsx,csv');
                $table->boolean('watermark_uploaded_images')->default(true);
                $table->timestamps();
            });
        }

        // Part 31: Password History (last 5 hashes) & Multi-Method Per-Form CAPTCHA
        if (! Schema::hasTable('password_histories')) {
            Schema::create('password_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('password_hash', 255);
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('captcha_settings')) {
            Schema::create('captcha_settings', function (Blueprint $table) {
                $table->id();
                $table->string('form_key', 60)->unique(); // login|register|lead|contact|forgot_password|import_quote|review
                $table->string('label', 120);
                $table->string('method', 30)->default('honeypot'); // none|honeypot|time|math|invisible|recaptcha_v2|recaptcha_v3|hcaptcha|turnstile
                $table->unsignedTinyInteger('min_submit_seconds')->default(2);
                $table->decimal('v3_score_threshold', 3, 2)->default(0.50);
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();
            });
        }

        // Part 32 Pillar BN–BO: In-App Notification Center & Per-Channel Quiet Hours
        if (! Schema::hasTable('user_notifications')) {
            Schema::create('user_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('category', 40)->default('system')->index(); // lead|price_drop|import|payment|kyc|security|system
                $table->string('title', 180);
                $table->text('body')->nullable();
                $table->string('action_url', 255)->nullable();
                $table->string('icon', 20)->default('🔔');
                $table->string('level', 20)->default('info'); // info|success|warning|danger
                $table->timestamp('read_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notification_preferences')) {
            Schema::create('notification_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->boolean('channel_in_app')->default(true);
                $table->boolean('channel_email')->default(true);
                $table->boolean('channel_sms')->default(false);
                $table->boolean('channel_whatsapp')->default(false);
                $table->json('events_json')->nullable(); // {lead:true, price_drop:true, import:true, payment:true, kyc:true, security:true}
                $table->boolean('quiet_hours_enabled')->default(false);
                $table->string('quiet_start', 5)->default('22:00');
                $table->string('quiet_end', 5)->default('07:00');
                $table->timestamps();
                $table->unique('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('captcha_settings');
        Schema::dropIfExists('password_histories');
        Schema::dropIfExists('editor_settings');
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_providers');
        Schema::dropIfExists('image_enhancement_logs');
        Schema::dropIfExists('image_enhancement_settings');
    }
};
