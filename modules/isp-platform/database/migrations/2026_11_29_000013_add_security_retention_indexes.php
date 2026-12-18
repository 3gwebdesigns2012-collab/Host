<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('verification_codes',function(Blueprint $t){$t->index('expires_at','verification_codes_expiry_idx');});
        Schema::table('mfa_challenges',function(Blueprint $t){$t->index('expires_at','mfa_challenges_expiry_idx');$t->index('used_at','mfa_challenges_used_idx');});
        Schema::table('password_reset_tokens',function(Blueprint $t){$t->index('created_at','password_reset_tokens_created_idx');});
        Schema::table('personal_access_tokens',function(Blueprint $t){$t->index('created_at','personal_access_tokens_created_idx');});
    }
    public function down(): void
    {
        Schema::table('personal_access_tokens',function(Blueprint $t){$t->dropIndex('personal_access_tokens_created_idx');});
        Schema::table('password_reset_tokens',function(Blueprint $t){$t->dropIndex('password_reset_tokens_created_idx');});
        Schema::table('mfa_challenges',function(Blueprint $t){$t->dropIndex('mfa_challenges_expiry_idx');$t->dropIndex('mfa_challenges_used_idx');});
        Schema::table('verification_codes',function(Blueprint $t){$t->dropIndex('verification_codes_expiry_idx');});
    }
};
