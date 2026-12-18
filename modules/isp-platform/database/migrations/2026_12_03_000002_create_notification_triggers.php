<?php

use App\Services\Notifications\NotificationTriggers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-maintained notification triggers (platform level): which situations produce a message, to whom,
 * over which channels, how long before the event, and the wording. Seeded with the built-in catalogue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_triggers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();          // also stored as notification_log.event
            $t->string('kind', 40);                    // engine handler that detects the situation
            $t->string('audience', 20);                // reseller_owner | customer
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->json('channels');                      // ["email","sms","whatsapp"]
            $t->integer('offset_minutes')->nullable(); // minutes before the event (timing triggers)
            $t->string('subject', 160)->nullable();    // e-mail subject
            $t->text('body');                          // message with {{placeholders}}
            $t->json('variables');                     // placeholders available to the body
            $t->boolean('enabled')->default(true);
            $t->boolean('built_in')->default(false);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->index(['enabled', 'kind']);
        });
        NotificationTriggers::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_triggers');
    }
};
