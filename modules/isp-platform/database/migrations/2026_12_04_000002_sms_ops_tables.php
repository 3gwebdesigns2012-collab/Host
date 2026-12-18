<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master feature set — SMS operations (reseller): sender IDs, opt-out registry, delivery retries,
 * provider fallback chain and the low-balance alert threshold. All tables are tenant-scoped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_sender_ids', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('sender_id', 20); $t->string('provider', 32)->default('africas_talking');
            $t->string('status', 20)->default('pending'); $t->boolean('is_default')->default(false);
            $t->string('note', 190)->nullable(); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->unique(['reseller_id', 'sender_id']);
        });
        Schema::create('sms_opt_outs', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('phone', 32); $t->string('channel', 10)->default('sms'); $t->string('reason', 120)->nullable();
            $t->timestamp('created_at')->useCurrent(); $t->unique(['reseller_id', 'phone']);
        });
        Schema::create('sms_delivery_retries', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('sms_log_id')->nullable(); $t->string('phone', 32); $t->string('provider', 32);
            $t->unsignedTinyInteger('attempt')->default(1); $t->string('status', 20)->default('pending');
            $t->timestamp('next_attempt_at')->nullable(); $t->string('last_error', 190)->nullable();
            $t->timestamp('created_at')->useCurrent(); $t->index(['reseller_id', 'status']);
        });
        Schema::create('sms_fallback_chain', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(1); $t->string('provider', 32); $t->boolean('enabled')->default(true);
            $t->timestamps(); $t->unique(['reseller_id', 'position']);
        });
        Schema::create('sms_alert_settings', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('low_balance_threshold')->default(50); $t->string('notify_email', 120)->nullable();
            $t->string('notify_phone', 32)->nullable(); $t->boolean('enabled')->default(true);
            $t->timestamps(); $t->unique('reseller_id');
        });
    }

    public function down(): void
    {
        foreach (['sms_alert_settings', 'sms_fallback_chain', 'sms_delivery_retries', 'sms_opt_outs', 'sms_sender_ids'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
