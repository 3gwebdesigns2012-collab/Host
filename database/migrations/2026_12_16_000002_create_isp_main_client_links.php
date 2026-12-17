<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('isp_main_client_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('main_user_id')->unique();
            $table->unsignedBigInteger('isp_client_id')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isp_main_client_links');
    }
};
