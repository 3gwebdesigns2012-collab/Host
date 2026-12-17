<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings the platform administrator manages from the console instead of the server's .env file.
 *
 *  mail_settings        one row: the SMTP server the platform sends e-mail through. The password is stored
 *                       encrypted and is never returned to the browser; with `enabled` off the .env values apply.
 *  ai_providers         one row per AI provider (OpenAI, Anthropic, Gemini, Groq, DeepSeek, Mistral, OpenRouter,
 *                       xAI or any OpenAI-compatible endpoint). The key is stored encrypted; a provider is used
 *                       only when it is switched on and has a key.
 *  assistant_settings   one row: the reseller assistant (greeting, the administrator's own extra guide text,
 *                       whether an activated AI provider may answer).
 *  assistant_questions  every question a reseller asked the assistant and how it was answered, for review.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('enabled')->default(false);
            $t->string('mailer', 20)->default('smtp');
            $t->string('host', 190)->nullable();
            $t->unsignedSmallInteger('port')->nullable();
            $t->string('scheme', 10)->nullable();
            $t->string('username', 190)->nullable();
            $t->text('password_encrypted')->nullable();
            $t->string('from_address', 190)->nullable();
            $t->string('from_name', 190)->nullable();
            $t->string('ehlo_domain', 190)->nullable();
            $t->timestamp('last_test_at')->nullable();
            $t->string('last_test_result', 255)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('ai_providers', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 40)->unique();
            $t->text('api_key_encrypted')->nullable();
            $t->string('base_url', 255)->nullable();
            $t->string('model', 80)->nullable();
            $t->boolean('enabled')->default(false);
            $t->unsignedSmallInteger('priority')->default(100);
            $t->timestamp('last_test_at')->nullable();
            $t->string('last_test_result', 255)->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('assistant_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('enabled')->default(true);
            $t->boolean('allow_provider')->default(true);
            $t->string('greeting', 255)->nullable();
            $t->text('extra_guide')->nullable();
            $t->mediumText('guide_override')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('assistant_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reseller_id')->nullable()->constrained('resellers')->nullOnDelete();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('question');
            $t->string('source', 24)->default('guide');
            $t->string('provider', 40)->nullable();
            $t->string('matched', 255)->nullable();
            $t->timestamps();
            $t->index(['reseller_id', 'created_at']);   // assistant_questions_reseller_id_created_at_index
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_questions');
        Schema::dropIfExists('assistant_settings');
        Schema::dropIfExists('ai_providers');
        Schema::dropIfExists('mail_settings');
    }
};
