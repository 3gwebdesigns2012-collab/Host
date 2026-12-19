<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Whmcs\SsoService;
use App\Services\Whmcs\WhmcsCatalog;
use App\Services\Whmcs\WhmcsClientSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WhmcsIntegrationUnitTest extends TestCase
{
    use RefreshDatabase;

    public function test_sso_token_roundtrip_and_tamper_detection(): void
    {
        config(['whmcs.sso_secret' => 'test-secret-for-unit']);
        $service = app(SsoService::class);

        $user = $this->makeUser(['email' => 'sso@example.test']);

        $token = $service->issue($user, 'admin', 60);
        self::assertStringContainsString('.', $token);

        $payload = $service->validate($token);
        self::assertIsArray($payload);
        self::assertSame((int) $user->id, $payload['uid']);
        self::assertSame('sso@example.test', $payload['email']);
        self::assertSame('admin', $payload['role']);

        // Tampered signature => rejected.
        [$p] = explode('.', $token);
        self::assertNull($service->validate($p.'.'.str_repeat('A', 43)));

        // Wrong secret => rejected.
        config(['whmcs.sso_secret' => 'other-secret']);
        self::assertNull($service->validate($token));
    }

    public function test_sso_token_expiry(): void
    {
        config(['whmcs.sso_secret' => 'test-secret-for-unit']);
        $service = app(SsoService::class);
        $user = $this->makeUser();

        $token = $service->issue($user, 'user', -5); // already expired
        self::assertNull($service->validate($token));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeUser(array $overrides = []): User
    {
        static $seq = 0;
        $seq++;

        return User::create(array_merge([
            'tenant_id' => 1,
            'name' => 'SSO Test User '.$seq,
            'email' => "sso_test_{$seq}@example.test",
            'password' => Hash::make('Password#2026'),
            'role' => 'user',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_verified' => true,
        ], $overrides));
    }

    public function test_catalog_fails_soft_when_disabled_or_tables_absent(): void
    {
        config(['whmcs.enabled' => false]);
        $catalog = app(WhmcsCatalog::class);
        self::assertSame([], $catalog->groups());
        self::assertSame([], $catalog->products());

        // Enabled but WHMCS tables not migrated yet (pre-install) => empty.
        config(['whmcs.enabled' => true]);
        self::assertSame([], $catalog->groups());
        self::assertSame([], $catalog->products());
    }

    public function test_cart_url_is_never_a_whmcs_folder_path(): void
    {
        config(['whmcs.system_url' => 'https://remitova.co.ke']);
        $catalog = app(WhmcsCatalog::class);

        self::assertSame('https://remitova.co.ke/cart.php', $catalog->cartUrl(null));
        self::assertSame('https://remitova.co.ke/cart.php?gid=3', $catalog->cartUrl(3));

        // Root-based => no /whmcs segment anywhere.
        self::assertStringNotContainsString('/whmcs/', $catalog->cartUrl(3));
    }

    public function test_client_sync_fails_soft_without_whmcs_tables(): void
    {
        config(['whmcs.enabled' => true]); // tables absent in test DB
        $user = $this->makeUser();

        self::assertNull(app(WhmcsClientSync::class)->sync($user));
    }

    public function test_client_sync_creates_row_once_and_refreshes_identity(): void
    {
        config(['whmcs.enabled' => true]);

        Schema::create('tblclients', static function ($table): void {
            $table->increments('id');
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email')->unique();
            $table->string('password');
            $table->integer('currency')->default(1);
            $table->dateTime('datecreated')->nullable();
        });

        try {
            $user = $this->makeUser(['email' => 'mirror_me@example.test', 'name' => 'Ada Lovelace']);
            $sync = app(WhmcsClientSync::class);

            $firstId = $sync->sync($user);
            self::assertIsInt($firstId);
            self::assertSame('Ada', DB::table('tblclients')->where('id', $firstId)->value('firstname'));
            self::assertSame('Lovelace', DB::table('tblclients')->where('id', $firstId)->value('lastname'));

            // Identity refresh (renamed user) keeps the same client id.
            $user->update(['name' => 'Ada Byron']);
            $secondId = $sync->sync($user);
            self::assertSame($firstId, $secondId);
            self::assertSame('Byron', DB::table('tblclients')->where('id', $firstId)->value('lastname'));
            self::assertSame(1, DB::table('tblclients')->count());
        } finally {
            Schema::drop('tblclients');
        }
    }
}
