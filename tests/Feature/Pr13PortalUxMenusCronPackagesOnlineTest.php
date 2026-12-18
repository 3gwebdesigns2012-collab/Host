<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\NavigationMenuItem;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\AddonSettingsSeeder;
use Database\Seeders\NavigationMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Pr13PortalUxMenusCronPackagesOnlineTest extends TestCase
{
    use RefreshDatabase;

    private function makeVerifiedUser(string $role = 'user', array $overrides = []): User
    {
        static $seq = 1;
        $n = $seq++;

        return User::query()->create(array_merge([
            'name' => ucfirst($role)." Tester {$n}",
            'email' => "{$role}.pr13.{$n}@example.test",
            'phone' => '+2547'.str_pad((string) (11000000 + $n), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Password123!'),
            'role' => $role,
            'status' => 'active',
            'county' => 'Nairobi',
            'is_verified' => true,
            'account_verified_at' => now(),
            'email_verified_at' => now(),
        ], $overrides));
    }

    public function test_navigation_menu_seeder_and_admin_menu_editor_reorder_and_save(): void
    {
        $this->seed(NavigationMenuSeeder::class);
        $this->assertGreaterThanOrEqual(5, NavigationMenuItem::query()->where('location', 'header')->count());
        $this->assertGreaterThanOrEqual(8, NavigationMenuItem::query()->where('location', 'drawer')->count());

        $admin = $this->makeVerifiedUser('admin');

        $this->actingAs($admin)
            ->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('Navigation Menu Editor');

        $this->actingAs($admin)
            ->post(route('admin.menus.store'), [
                'location' => 'header',
                'label' => 'Project Desk Test',
                'url' => '/projects',
                'icon' => 'FolderKanban',
                'visibility' => 'organization',
                'badge' => 'HOT',
            ])
            ->assertRedirect();

        $created = NavigationMenuItem::query()->where('label', 'Project Desk Test')->first();
        $this->assertNotNull($created);
        $this->assertSame('header', $created->location);
        $this->assertSame('organization', $created->visibility);

        $this->actingAs($admin)
            ->post(route('admin.menus.save-order'), [
                'items' => [
                    $created->id => [
                        'id' => $created->id,
                        'label' => 'Client Project Desk',
                        'url' => '/projects',
                        'location' => 'header',
                        'sort_order' => 1,
                        'visibility' => 'dealer', // accepted as a legacy request alias, then saved canonically
                        'is_active' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $created->refresh();
        $this->assertSame('Client Project Desk', $created->label);
        $this->assertSame('organization', $created->visibility);
        $this->assertSame('/projects', $created->url);
        $this->assertSame(1, $created->sort_order);

        $this->actingAs($admin)->get(route('admin.menus.index'))
            ->assertOk()
            ->assertSee('Client Project Desk');
    }

    public function test_organization_accounts_see_canonical_and_legacy_organization_menu_scopes(): void
    {
        $organization = $this->makeVerifiedUser('organization');
        foreach (['organization', 'dealer'] as $visibility) {
            NavigationMenuItem::query()->create([
                'location' => 'header',
                'label' => 'Workspace '.ucfirst($visibility),
                'url' => '/portal',
                'route_name' => 'remitova.dashboard',
                'sort_order' => 1,
                'is_active' => true,
                'visibility' => $visibility,
            ]);
        }

        NavigationMenuItem::clearCache();
        $labels = NavigationMenuItem::forLocation('header', $organization)->pluck('label')->all();

        $this->assertContains('Workspace Organization', $labels);
        $this->assertContains('Workspace Dealer', $labels);
    }

    public function test_admin_profile_avatar_upload_logout_and_collapsible_sidebar(): void
    {
        $admin = $this->makeVerifiedUser('admin');

        $res = $this->actingAs($admin)->get(route('admin.profile'));
        $res->assertOk()
            ->assertSee('Admin Detailed Profile')
            ->assertSee('Logout Admin Session')
            ->assertSee('openGroups');

        $fakePng = UploadedFile::fake()->create('admin-photo.png', 12, 'image/png');
        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => 'Chief Platform Admin',
                'email' => $admin->email,
                'phone' => '+254711998877',
                'county' => 'Nairobi',
                'town' => 'Westlands',
                'bio' => 'Lead system administrator.',
                'avatar' => $fakePng,
            ])
            ->assertRedirect();

        $admin->refresh();
        $this->assertSame('Chief Platform Admin', $admin->name);
        $this->assertNotEmpty($admin->avatar);
        $this->assertStringStartsWith('/uploads/avatars/', (string) $admin->avatar);

        $diskPath = public_path(ltrim((string) $admin->avatar, '/'));
        if (is_file($diskPath)) {
            @unlink($diskPath);
        }
    }

    public function test_admin_dashboard_charts_online_users_monitor_and_last_login_tracking(): void
    {
        $admin = $this->makeVerifiedUser('admin');
        $activeBuyer = $this->makeVerifiedUser('user', [
            'name' => 'Online Buyer Alpha',
            'last_login_at' => now()->subMinutes(10),
            'last_login_ip' => '102.68.10.5',
            'last_seen_at' => now()->subMinute(),
            'last_seen_path' => '/services',
        ]);
        $offlineBuyer = $this->makeVerifiedUser('user', [
            'name' => 'Offline Buyer Beta',
            'last_login_at' => now()->subDays(3),
            'last_seen_at' => now()->subDays(3),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect('/admin/remitova');
        $this->actingAs($admin)
            ->get('/admin/remitova')
            ->assertOk()
            ->assertSee('Operations health')
            ->assertSee('Core platform areas');

        $this->actingAs($admin)
            ->get(route('admin.users.online', ['minutes' => 5]))
            ->assertOk()
            ->assertSee($activeBuyer->name)
            ->assertSee('/services');

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['online' => 1]))
            ->assertOk()
            ->assertSee($activeBuyer->name)
            ->assertDontSee($offlineBuyer->name);

        // Verify login listener stamps last_login_at automatically (logout admin first to bypass guest middleware)
        auth()->logout();
        $freshUser = $this->makeVerifiedUser('user', ['last_login_at' => null]);
        $this->post('/login', [
            'email' => $freshUser->email,
            'password' => 'Password123!',
        ]);
        $freshUser->refresh();
        $this->assertNotNull($freshUser->last_login_at);
    }

    public function test_admin_cron_jobs_page_copy_commands_and_tokenized_http_trigger(): void
    {
        $admin = $this->makeVerifiedUser('admin');

        $this->actingAs($admin)
            ->get(route('admin.cron.index'))
            ->assertOk()
            ->assertSee('Complete Copyable Cron Jobs')
            ->assertSee('artisan schedule:run')
            ->assertSee('Hostinger hPanel Command');

        $token = (string) Setting::getValue('cron.http_token', '');
        $this->assertNotEmpty($token);

        $this->get('/cron/run/invalid-wrong-token-123456')
            ->assertStatus(403);

        $this->actingAs($admin)
            ->post(route('admin.cron.run'), ['job_key' => 'drafts_prune'])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('admin.system.optimize-cache'))
            ->assertRedirect();
    }

}
