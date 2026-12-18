<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Router configuration snapshots (8.07): `/export` text captured manually or by the nightly sweep, hashed for change detection. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('router_config_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained()->cascadeOnDelete();
            $t->foreignId('isp_router_id')->constrained()->cascadeOnDelete();
            $t->string('trigger', 20)->default('manual'); // manual | schedule | pre_change
            $t->char('content_hash', 64);
            $t->unsignedInteger('size_bytes')->default(0);
            $t->unsignedSmallInteger('lines')->default(0);
            $t->json('summary')->nullable();
            $t->boolean('changed')->default(true); // false when the hash equals the previous snapshot (nothing new)
            $t->mediumText('content');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['isp_router_id', 'created_at']);
            $t->index(['reseller_id', 'created_at']);
        });
    }

    public function down(): void { Schema::dropIfExists('router_config_snapshots'); }
};
