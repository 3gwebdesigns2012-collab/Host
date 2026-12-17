<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void { Schema::table('support_tickets', function (Blueprint $t) { $t->text('response')->nullable(); $t->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('responded_at')->nullable(); }); }
    public function down(): void { Schema::table('support_tickets', function (Blueprint $t) { $t->dropConstrainedForeignId('responded_by'); $t->dropColumn(['response','responded_at']); }); }
};
