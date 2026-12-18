<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::create('sms_provider_settings', function (Blueprint $t) { $t->id(); $t->string('scope_key',80); $t->string('provider',32); $t->text('credentials_encrypted'); $t->boolean('enabled')->default(false); $t->boolean('is_active')->default(false); $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps(); $t->unique(['scope_key','provider']); $t->index(['scope_key','is_active']); }); }
    public function down(): void { Schema::dropIfExists('sms_provider_settings'); }
};
