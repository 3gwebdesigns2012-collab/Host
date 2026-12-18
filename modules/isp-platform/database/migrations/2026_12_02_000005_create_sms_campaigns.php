<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Scheduled / bulk campaigns and a once-per-subject log that makes notification sweeps idempotent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_campaigns', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120); $t->text('message');
            $t->string('audience', 20); $t->string('channels', 10)->default('sms');
            $t->timestamp('scheduled_at')->nullable();
            $t->string('status', 20)->default('scheduled');
            $t->unsignedInteger('recipients_count')->default(0); $t->unsignedInteger('sent_count')->default(0); $t->unsignedInteger('failed_count')->default(0);
            $t->text('summary')->nullable(); $t->timestamp('started_at')->nullable(); $t->timestamp('finished_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->index(['reseller_id', 'status']); $t->index(['status', 'scheduled_at']);
        });
        Schema::create('notification_log', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('event', 40); $t->string('subject', 80); $t->string('recipient', 32);
            $t->string('status', 20); $t->json('detail')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['reseller_id', 'event', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_log');
        Schema::dropIfExists('sms_campaigns');
    }
};
