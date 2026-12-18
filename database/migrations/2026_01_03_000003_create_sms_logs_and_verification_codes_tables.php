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
        // Legal & safety audit log for ALL outbound SMS messages (OTP, single, bulk, alerts)
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_phone', 32)->index();
            $table->text('message');
            $table->string('type', 32)->default('single')->index(); // otp, single, bulk, lead_alert, reminder, system
            $table->string('campaign', 120)->nullable()->index();
            $table->string('provider', 32)->default('vertext')->index(); // vertext, africastalking, twilio
            $table->string('endpoint', 191)->nullable(); // e.g. https://api.vertext.co.ke/v1/sms/send
            $table->string('status', 32)->default('queued')->index(); // sent, failed, queued, simulated
            $table->string('provider_message_id', 128)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->decimal('cost', 10, 4)->nullable();
            $table->string('currency', 8)->default('KES');
            $table->text('error_message')->nullable();
            $table->json('provider_response')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['recipient_phone', 'created_at']);
            $table->index('created_at');
        });

        // Unified 6-digit account verification codes (same code sent to BOTH email and phone)
        Schema::create('account_verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 6)->index();
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->boolean('email_sent')->default(false);
            $table->boolean('sms_sent')->default(false);
            $table->string('sms_provider', 32)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('verified_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'verified_at']);
        });

        // Password reset tokens (standard Laravel table if not present)
        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_verification_codes');
        Schema::dropIfExists('sms_logs');
    }
};
