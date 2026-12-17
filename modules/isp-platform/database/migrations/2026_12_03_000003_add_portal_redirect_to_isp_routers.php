<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Outcome of the last captive-portal redirect sync per router (url, status, checked_at) — shown in the reseller console. */
return new class extends Migration {
    public function up(): void { Schema::table('isp_routers', function (Blueprint $t) { $t->json('portal_redirect')->nullable(); }); }
    public function down(): void { Schema::table('isp_routers', function (Blueprint $t) { $t->dropColumn('portal_redirect'); }); }
};
