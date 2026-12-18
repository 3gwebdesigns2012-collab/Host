<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\NotificationTriggersSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Role-based portal architecture: RBAC engine (permission keys, role unions,
 * access.denied audit), admin-only drawer, admin on-behalf ordering with
 * client+admin order notifications, storefront package tabs, ISP portal tabs
 * and the multi-portal hub.
 */
class RemitovaRbacPortalsTest extends TestCase
{
    use RefreshDatabase;

    private function makeClient(string $email = 'rbac-client@example.test'): User
    {
        return User::query()->create([
            'tenant_id' => 1, 'name' => 'RBAC Client', 'email' => $email,
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
    }

    private function makeAdmin(string $email = 'rbac-admin@example.test'): User
    {
        return User::query()->create([
            'tenant_id' => 1, 'name' => 'RBAC Admin', 'email' => $email,
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
    }

    private function makePackage(string $slug, string $name, ?int $categoryId = null): int
    {
        return DB::table('service_packages')->insertGetId([
            'name' => $name, 'slug' => $slug, 'package_type' => 'website',
            'category_id' => $categoryId,
            'description' => 'Portal architecture test package', 'price' => 10,
            'currency' => 'USD', 'billing_cycle' => 'one_time',
            'features' => json_encode(['Test inclusion']),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_rbac_seeder_creates_spec_roles_permissions_and_backfills_assignments(): void
    {
        $this->seed(RbacSeeder::class);

        $this->assertGreaterThanOrEqual(17, Role::query()->count());
        $this->assertDatabaseHas('permissions', ['slug' => 'admin.orders.view']);
        $this->assertDatabaseHas('permissions', ['slug' => 'client.invoices.pay']);
        $this->assertDatabaseHas('permissions', ['slug' => 'isp.subscriptions.suspend']);

        $admin = $this->makeAdmin();
        $client = $this->makeClient();
        $this->seed(RbacSeeder::class); // backfill pass for the freshly created users.

        $this->assertTrue($admin->roles()->pluck('slug')->contains('super_admin'));
        $this->assertTrue($client->roles()->pluck('slug')->contains('client_primary'));
    }

    public function test_permission_evaluation_uses_role_union_and_legacy_fallback(): void
    {
        $this->seed(RbacSeeder::class);

        $admin = $this->makeAdmin();
        $client = $this->makeClient();
        $support = User::query()->create([
            'tenant_id' => 1, 'name' => 'Support Agent', 'email' => 'rbac-support@example.test',
            'password' => bcrypt('secret'), 'role' => 'support',
        ]);

        // Legacy admin shortcut (global super admin) holds every permission.
        $this->assertTrue($admin->hasPermission('admin.staff.create'));
        $this->assertTrue($admin->hasPermission('admin.system.settings.edit'));

        // Client role: client.* only.
        $this->assertTrue($client->hasPermission('client.orders.view'));
        $this->assertTrue($client->hasPermission('client.invoices.pay'));
        $this->assertFalse($client->hasPermission('admin.orders.view'));
        $this->assertFalse($client->hasPermission('technician.services.suspend'));

        // Support staff: tickets yes, client deletion no.
        $this->assertTrue($support->hasPermission('admin.tickets.reply'));
        $this->assertFalse($support->hasPermission('admin.clients.delete'));

        // Role union: a user with BOTH client_primary and technician roles.
        $client->roles()->attach(Role::query()->where('slug', 'client_primary')->value('id'));
        $client->roles()->attach(Role::query()->where('slug', 'technician')->value('id'));
        $fresh = User::query()->find($client->id);
        $this->assertTrue($fresh->hasPermission('client.orders.view'));
        $this->assertTrue($fresh->hasPermission('technician.tickets.reply'));
        $this->assertFalse($fresh->hasPermission('admin.orders.refund'));
    }

    public function test_denied_portal_access_returns_403_and_is_audited(): void
    {
        $this->seed(RbacSeeder::class);
        $client = $this->makeClient();

        $this->actingAs($client)->get('/portals/technician')->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'access.denied',
        ]);
        $denied = DB::table('audit_logs')->where('action', 'access.denied')->latest('id')->first();
        $this->assertStringContainsString('technician.dashboard.view', (string) ($denied->description ?? '').json_encode($denied->new_values ?? null));
    }

    public function test_admin_drawer_shows_only_admin_portal_tabs_and_no_external_pages(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/packages')->assertOk()
            ->assertSee('data-admin-tab="remitova.admin"', false)
            ->assertSee('Order flow & fulfillment')
            ->assertSee('Operations overview')
            ->assertDontSee('data-portal-tab', false)
            ->assertDontSee('data-public-fallback', false);

        // The admin workspace page uses the same drawer contract.
        $this->actingAs($admin)->get('/admin/remitova')->assertOk()
            ->assertSee('data-admin-tab="admin.remitova.orders"', false);
    }

    public function test_signed_in_client_drawer_shows_portal_tabs_not_admin_tabs(): void
    {
        $client = $this->makeClient();

        $this->actingAs($client)->get('/packages')->assertOk()
            ->assertSee('data-portal-tab="remitova.dashboard"', false)
            ->assertSee('My orders')
            ->assertDontSee('data-admin-tab', false);
    }

    public function test_admin_cannot_order_for_self_and_must_order_on_behalf_of_a_client(): void
    {
        $admin = $this->makeAdmin();
        $client = $this->makeClient();
        $packageId = $this->makePackage('rbac-behalf-pack', 'RBAC Behalf Package');

        // 1) No client selected → validation error (admins cannot self-order).
        $this->actingAs($admin)->post('/orders', ['package_id' => $packageId])
            ->assertSessionHasErrors(['client_id']);
        $this->assertSame(0, DB::table('remitova_orders')->count());

        // 2) Another admin account is not a valid order holder.
        $otherAdmin = $this->makeAdmin('rbac-admin2@example.test');
        $this->actingAs($admin)->post('/orders', ['package_id' => $packageId, 'client_id' => $otherAdmin->id])
            ->assertStatus(422);
        $this->assertSame(0, DB::table('remitova_orders')->count());

        // 3) On behalf of the client → order + invoice belong to the client account.
        $this->actingAs($admin)->post('/orders', ['package_id' => $packageId, 'client_id' => $client->id])
            ->assertRedirect('/admin/remitova/orders')
            ->assertSessionHas('success');

        $order = DB::table('remitova_orders')->latest('id')->first();
        $invoice = DB::table('remitova_invoices')->latest('id')->first();
        $instance = DB::table('remitova_service_instances')->latest('id')->first();
        $this->assertSame((int) $client->id, (int) $order->user_id);
        $this->assertSame((int) $client->id, (int) $invoice->user_id);
        $this->assertSame((int) $client->id, (int) $instance->user_id);

        // The lifecycle history records the admin actor with the on-behalf flag.
        $history = DB::table('remitova_order_status_history')->where('order_id', $order->id)->latest('id')->first();
        $this->assertNotNull($history);
        $this->assertStringContainsString('on_behalf_of_client', (string) json_encode($history->metadata ?? null));
    }

    public function test_client_orders_remain_owned_by_the_ordering_client(): void
    {
        $client = $this->makeClient();
        $packageId = $this->makePackage('rbac-client-pack', 'RBAC Client Package');

        $this->actingAs($client)->post('/orders', ['package_id' => $packageId])
            ->assertRedirect('/invoices');

        $order = DB::table('remitova_orders')->latest('id')->first();
        $this->assertSame((int) $client->id, (int) $order->user_id);
    }

    public function test_every_order_instance_notifies_both_the_client_and_platform_admins(): void
    {
        Mail::fake();
        $this->seed(NotificationTriggersSeeder::class);
        $admin = $this->makeAdmin();
        $client = $this->makeClient();
        $packageId = $this->makePackage('rbac-notify-pack', 'RBAC Notification Package');

        $this->actingAs($client)->post('/orders', ['package_id' => $packageId])->assertRedirect('/invoices');

        $orderId = (int) DB::table('remitova_orders')->value('id');
        $this->assertNotSame(0, $orderId);

        // Client notification.
        $this->assertDatabaseHas('trigger_dispatch_logs', [
            'event_key' => 'order_created',
            'recipient_email' => $client->email,
        ]);
        // Admin notification.
        $adminLog = DB::table('trigger_dispatch_logs')
            ->where('event_key', 'order_created_admin')->latest('id')->first();
        $this->assertNotNull($adminLog);
        $this->assertSame($admin->email, (string) $adminLog->recipient_email);

        // The trigger templates themselves are seeded and active.
        $this->assertDatabaseHas('notification_triggers', ['event_key' => 'order_created', 'is_active' => true]);
        $this->assertDatabaseHas('notification_triggers', ['event_key' => 'order_created_admin', 'is_active' => true]);
    }

    public function test_storefront_packages_render_in_their_respective_category_tabs(): void
    {
        $catA = ServiceCategory::create(['name' => 'Web Projects', 'slug' => 'web-projects', 'is_active' => true]);
        $catB = ServiceCategory::create(['name' => 'Care Plans', 'slug' => 'care-plans', 'is_active' => true]);
        $this->makePackage('rbac-tab-web', 'RBAC Website Builder', (int) $catA->id);
        $this->makePackage('rbac-tab-care', 'RBAC Care Plan Plus', (int) $catB->id);

        $this->get('/packages')->assertOk()
            ->assertSee('data-testid="package-tabs"', false)
            ->assertSee('Web Projects')
            ->assertSee('Care Plans')
            ->assertSee('RBAC Website Builder')
            ->assertSee('RBAC Care Plan Plus');

        $this->get('/packages?tab=web-projects')->assertOk()
            ->assertSee('RBAC Website Builder')
            ->assertDontSee('RBAC Care Plan Plus');

        $this->get('/packages?tab=care-plans')->assertOk()
            ->assertSee('RBAC Care Plan Plus')
            ->assertDontSee('RBAC Website Builder');
    }

    public function test_isp_portal_exposes_right_tab_menu_and_billing_tab(): void
    {
        $client = $this->makeClient();

        $this->actingAs($client)->get('/portal/isp')->assertOk()
            ->assertSee('data-testid="isp-tabs"', false)
            ->assertSee('Operator subscriptions')
            ->assertSee('Internet packages')
            ->assertSee('My access')
            ->assertSee('Billing & invoices');

        // Wholesale billing tab: Remitova charges the ISP; ISP charges its own subscribers.
        $this->actingAs($client)->get('/portal/isp?tab=billing')->assertOk()
            ->assertSee('Remitova charges')
            ->assertSee('reseller workspace');

        $this->actingAs($client)->get('/portal/isp?tab=plans')->assertOk()
            ->assertSee('Choose your operator subscription');
    }

    public function test_portal_hub_grants_access_by_role_and_renders_real_stats(): void
    {
        $this->seed(RbacSeeder::class);
        $client = $this->makeClient();
        $admin = $this->makeAdmin();

        // Selector lists every portal with honest access badges.
        $this->actingAs($client)->get('/portals')->assertOk()
            ->assertSee('data-testid="portal-selector"', false)
            ->assertSee('Technician Portal')
            ->assertSee('Vendor Portal')
            ->assertSee('No access');

        // Technician portal: denied for clients (audited), granted for technicians.
        $technicianRole = Role::query()->where('slug', 'technician')->firstOrFail();
        $tech = User::query()->create([
            'tenant_id' => 1, 'name' => 'Field Technician', 'email' => 'rbac-tech@example.test',
            'password' => bcrypt('secret'), 'role' => 'technical_specialist',
        ]);
        $tech->roles()->attach($technicianRole->id);

        $this->actingAs($tech)->get('/portals/technician')->assertOk()
            ->assertSee('data-testid="portal-tabs"', false)
            ->assertSee('Fulfillment queue')
            ->assertSee('Open Tickets');

        // Super admins can enter every portal.
        $this->actingAs($admin)->get('/portals/technician')->assertOk();

        // Dedicated portals redirect to their own homes.
        $this->actingAs($admin)->get('/portals/admin')->assertRedirect(route('admin.dashboard'));
        $this->actingAs($client)->get('/portals/client')->assertRedirect(route('remitova.dashboard'));
    }
}
