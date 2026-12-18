<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('isp_main_sso_tickets', function (Blueprint $table): void {
            $table->id();
            $table->char('ticket_hash', 64)->unique();
            $table->unsignedBigInteger('main_user_id')->index();
            $table->string('purpose', 24)->default('admin_console');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('isp_main_user_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('main_user_id')->unique();
            $table->unsignedBigInteger('isp_user_id')->unique();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('isp_main_user_links');
        Schema::dropIfExists('isp_main_sso_tickets');
    }
};
