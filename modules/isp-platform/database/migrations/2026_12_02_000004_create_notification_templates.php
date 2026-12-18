<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-reseller overrides for templated notifications (SMS / WhatsApp). Defaults live in App\Services\Notifications\TemplateCatalog. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->string('event', 40); $t->boolean('enabled')->default(true);
            $t->text('sms_body')->nullable(); $t->text('whatsapp_body')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps(); $t->unique(['reseller_id', 'event']);
        });
    }

    public function down(): void { Schema::dropIfExists('notification_templates'); }
};
