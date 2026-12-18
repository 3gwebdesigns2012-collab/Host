<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Round 4 (audit): permanent trial-device claims (one free trial per device, number and browser — never pruned) and
 * the SCIM directory token hash so the /api/scim/v2 endpoints can verify the bearer an identity provider sends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trial_device_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('isp_client_id')->nullable();
            $t->string('phone', 32)->nullable();
            $t->string('mac_address', 17)->nullable();
            $t->string('device_id', 80)->nullable();
            $t->string('source', 20)->default('checkout');
            $t->string('reference', 60)->nullable();
            $t->timestamps();
            $t->unique(['reseller_id', 'mac_address'], 'trial_claims_reseller_mac_uidx');
            $t->unique(['reseller_id', 'device_id'], 'trial_claims_reseller_device_uidx');
            $t->unique(['reseller_id', 'phone'], 'trial_claims_reseller_phone_uidx');
            $t->index(['reseller_id', 'package_id'], 'trial_claims_reseller_package_idx');
        });
        Schema::table('scim_directories', function (Blueprint $t) {
            $t->string('token_hash', 64)->nullable()->after('token_hint');
            $t->timestamp('last_sync_at')->nullable()->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('scim_directories', function (Blueprint $t) {
            $t->dropColumn(['token_hash', 'last_sync_at']);
        });
        Schema::dropIfExists('trial_device_claims');
    }
};
