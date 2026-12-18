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
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'id_type')) {
                    $table->string('id_type', 24)->default('national_id'); // national_id|passport
                }
                if (! Schema::hasColumn('users', 'id_number')) {
                    $table->string('id_number', 64)->nullable()->index();
                }
                if (! Schema::hasColumn('users', 'ecitizen_verified_at')) {
                    $table->timestamp('ecitizen_verified_at')->nullable();
                }
                if (! Schema::hasColumn('users', 'account_category')) {
                    $table->string('account_category', 64)->nullable()->index();
                }
            });
        }

        if (! Schema::hasTable('email_tracking_logs')) {
            Schema::create('email_tracking_logs', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->string('recipient_email', 191)->index();
                $table->string('subject', 255)->nullable();
                $table->string('template_key', 80)->nullable();
                $table->boolean('exclude_admin_opens')->default(true);
                $table->timestamp('sent_at')->useCurrent();
                $table->unsignedInteger('open_count')->default(0);
                $table->timestamp('first_opened_at')->nullable();
                $table->timestamp('last_opened_at')->nullable();
                $table->unsignedInteger('minutes_to_first_open')->nullable();
                $table->string('last_open_ip', 64)->nullable();
                $table->string('last_open_location', 180)->nullable();
                $table->string('last_open_device', 180)->nullable();
                $table->string('last_user_agent', 400)->nullable();
                $table->boolean('admin_notified')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notification_triggers')) {
            Schema::create('notification_triggers', function (Blueprint $table) {
                $table->id();
                $table->string('event_key', 80)->unique();
                $table->string('name', 140);
                $table->string('description', 300)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('send_email')->default(true);
                $table->boolean('send_sms')->default(true);
                $table->boolean('send_whatsapp')->default(true);
                $table->boolean('send_push')->default(false);
                $table->string('email_subject', 255);
                $table->text('email_body');
                $table->text('sms_body');
                $table->text('whatsapp_body');
                $table->string('available_placeholders', 400)->nullable();
                $table->unsignedInteger('dispatched_count')->default(0);
                $table->timestamp('last_dispatched_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('trigger_dispatch_logs')) {
            Schema::create('trigger_dispatch_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trigger_id')->nullable()->constrained('notification_triggers')->nullOnDelete();
                $table->string('event_key', 80)->index();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('recipient_email', 191)->nullable();
                $table->string('recipient_phone', 40)->nullable();
                $table->string('channel', 24); // email|sms|whatsapp|push
                $table->string('status', 30)->default('sent'); // sent|queued|skipped|failed
                $table->text('rendered_message')->nullable();
                $table->string('whatsapp_url', 500)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bulk_campaigns')) {
            Schema::create('bulk_campaigns', function (Blueprint $table) {
                $table->id();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('channel', 24); // email|sms|both
                $table->string('audience_type', 60); // all|buyers|dealers|verified_dealers|professionals|pro_category|county|custom_users
                $table->string('audience_filter', 120)->nullable();
                $table->string('subject', 255)->nullable();
                $table->longText('email_body')->nullable();
                $table->text('sms_body')->nullable();
                $table->unsignedInteger('total_recipients')->default(0);
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->string('status', 30)->default('completed');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('endpoint_hash', 64)->unique();
                $table->text('endpoint');
                $table->string('public_key', 255)->nullable();
                $table->string('auth_token', 255)->nullable();
                $table->string('browser', 80)->nullable();
                $table->string('device_type', 40)->default('web');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('form_drafts')) {
            Schema::create('form_drafts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->string('session_token', 80)->nullable()->index();
                $table->string('form_key', 120)->index();
                $table->string('page_url', 255)->nullable();
                $table->longText('payload_json');
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['user_id', 'form_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('form_drafts');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('bulk_campaigns');
        Schema::dropIfExists('trigger_dispatch_logs');
        Schema::dropIfExists('notification_triggers');
        Schema::dropIfExists('email_tracking_logs');
    }
};
