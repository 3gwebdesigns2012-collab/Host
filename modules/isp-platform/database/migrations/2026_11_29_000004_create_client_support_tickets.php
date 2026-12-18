<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('support_tickets', function (Blueprint $t) { $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('isp_client_id')->constrained()->cascadeOnDelete(); $t->string('reference')->unique(); $t->string('category')->default('general'); $t->string('subject'); $t->text('message'); $t->string('status')->default('open'); $t->string('priority')->default('normal'); $t->timestamps(); $t->index(['reseller_id','status','created_at']); });
    }
    public function down(): void { Schema::dropIfExists('support_tickets'); }
};
