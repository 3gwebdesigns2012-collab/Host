<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Social sign-in (Google, Facebook, Apple) for the reseller console.
 *
 *  social_providers   the keys the platform administrator enters, one row per provider. Secrets are stored
 *                     encrypted (Crypt::encryptString of a JSON map); `options` holds the non-secret extras.
 *  social_identities  a provider account that has been connected to a user: (provider, provider_user_id) is unique,
 *                     so an identity is looked up by the provider's own id and never by an e-mail address.
 *  social_auth_states single-use, short-lived hand-offs: the `state` sent to the provider (CSRF), the login ticket
 *                     the callback hands to the browser, and the intent to connect a provider while signed in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_providers', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 24)->unique();
            $t->boolean('enabled')->default(false);
            $t->boolean('allow_registration')->default(true);
            $t->string('client_id', 255)->nullable();
            $t->text('secrets')->nullable();
            $t->json('options')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('social_identities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('provider', 24);
            $t->string('provider_user_id', 191);
            $t->string('email', 190)->nullable();
            $t->boolean('email_verified')->default(false);
            $t->string('display_name', 190)->nullable();
            $t->string('avatar_url', 500)->nullable();
            $t->json('profile')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'provider_user_id']);   // social_identities_provider_provider_user_id_unique
            $t->index(['user_id', 'provider']);              // social_identities_user_id_provider_index
        });

        Schema::create('social_auth_states', function (Blueprint $t) {
            $t->id();
            $t->string('token_hash', 64)->unique();
            $t->string('kind', 16);
            $t->string('provider', 24)->nullable();
            $t->string('nonce', 191)->nullable();
            $t->string('return_to', 500)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->json('payload')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_auth_states');
        Schema::dropIfExists('social_identities');
        Schema::dropIfExists('social_providers');
    }
};
