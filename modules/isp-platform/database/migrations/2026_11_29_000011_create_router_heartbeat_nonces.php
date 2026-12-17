<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('router_heartbeat_nonces', function(Blueprint $t) {
            $t->id(); $t->foreignId('isp_router_id')->constrained('isp_routers')->cascadeOnDelete();
            $t->string('request_hash',64); $t->unsignedBigInteger('request_timestamp'); $t->timestamp('created_at')->useCurrent();
            $t->unique(['isp_router_id','request_hash']); $t->index('created_at');
        });
    }
    public function down(): void { Schema::dropIfExists('router_heartbeat_nonces'); }
};
