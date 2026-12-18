<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('phone', 32);
            $t->string('email', 190);
            $t->string('topic', 80);
            $t->string('area', 80)->nullable();
            $t->text('message');
            $t->string('status')->default('new');
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
