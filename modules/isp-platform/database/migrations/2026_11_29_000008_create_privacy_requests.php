<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::create('privacy_requests', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_client_id')->constrained()->cascadeOnDelete(); $t->string('type'); $t->string('status')->default('completed'); $t->timestamp('completed_at')->nullable(); $t->timestamps(); $t->index(['reseller_id','isp_client_id','type']); }); }
    public function down(): void { Schema::dropIfExists('privacy_requests'); }
};
