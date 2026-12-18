<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use Database\Seeders\AdminCredentialsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Proves the primary administrator credentials seeder is idempotent and
 * scoped: it seeds qualityessayswriters@gmail.com with the operator password
 * and never touches any other user row.
 */
class AdminCredentialsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_the_primary_admin_account_with_the_operator_password(): void
    {
        (new AdminCredentialsSeeder())->run();

        $admin = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [strtolower(AdminCredentialsSeeder::ADMIN_EMAIL)])
            ->first();

        $this->assertNotNull($admin, 'The primary administrator account must exist after seeding.');
        $this->assertSame('admin', $admin->role);
        $this->assertTrue(
            Hash::check(AdminCredentialsSeeder::ADMIN_PASSWORD, $admin->password),
            'The seeded password must verify against the operator-supplied credential.',
        );
        $this->assertNotNull($admin->email_verified_at);
    }

    public function test_is_idempotent_and_never_modifies_other_users(): void
    {
        $otherId = DB::table('users')->insertGetId([
            'name' => 'Untouched Operator',
            'email' => 'untouched@example.test',
            'password' => Hash::make('KeepMe!2026'),
            'role' => 'admin',
            'phone' => '+254700000001',
            'county' => 'Nairobi',
            'is_verified' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherHashBefore = DB::table('users')->where('id', $otherId)->value('password');

        (new AdminCredentialsSeeder())->run();
        (new AdminCredentialsSeeder())->run();

        $adminCount = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [strtolower(AdminCredentialsSeeder::ADMIN_EMAIL)])
            ->count();
        $this->assertSame(1, $adminCount, 'Repeated seeding must never duplicate the admin account.');

        $otherHashAfter = DB::table('users')->where('id', $otherId)->value('password');
        $this->assertSame($otherHashBefore, $otherHashAfter, 'Other user rows must remain untouched.');
    }
}
