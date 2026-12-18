<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('internet_vouchers', function (Blueprint $t) {
            $t->id(); $t->foreignId('reseller_id')->constrained()->cascadeOnDelete(); $t->foreignId('internet_package_id')->constrained('internet_packages')->cascadeOnDelete();
            $t->string('code_hash',64)->unique(); $t->string('code_suffix',4); $t->string('status')->default('issued');
            $t->foreignId('client_id')->nullable()->constrained('isp_clients')->nullOnDelete(); $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at')->nullable(); $t->timestamp('redeemed_at')->nullable(); $t->timestamps(); $t->index(['reseller_id','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('internet_vouchers'); }
};
