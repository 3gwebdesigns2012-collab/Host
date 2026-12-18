<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaHostingWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_hosting_tabs_render_available_plans_and_support_workflow(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1,
            'name' => 'Hosting Workspace Client',
            'email' => 'workspace-client@example.test',
            'password' => bcrypt('secret'),
            'role' => 'user',
        ]);
        DB::table('service_packages')->insert([
            'name' => 'Shared Hosting Starter',
            'slug' => 'workspace-shared-hosting-starter',
            'package_type' => 'hosting',
            'description' => 'Managed shared web hosting',
            'price' => 10,
            'currency' => 'USD',
            'billing_cycle' => 'monthly',
            'features' => json_encode(['Daily backups', 'SSL included']),
            'limits' => json_encode(['disk_gb' => 20]),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($client)
            ->get(route('remitova.portal.hosting', ['tab' => 'plans']))
            ->assertOk()
            ->assertSee('Plans & upgrades')
            ->assertSee('Shared Hosting Starter')
            ->assertSee('Order this plan')
            ->assertSee('Domain to host')
            ->assertSee('Daily backups');

        $this->actingAs($client)
            ->get(route('remitova.portal.hosting', ['tab' => 'services']))
            ->assertOk()
            ->assertSee('My services')
            ->assertSee('Order service');

        $this->actingAs($client)
            ->get(route('remitova.portal.hosting', ['tab' => 'usage']))
            ->assertOk()
            ->assertSee('Usage history')
            ->assertSee('No usage snapshots have been recorded.');

        $this->actingAs($client)
            ->get(route('remitova.portal.hosting', ['tab' => 'billing']))
            ->assertOk()
            ->assertSee('Hosting renewals & billing', false);

        $this->actingAs($client)
            ->get(route('remitova.portal.hosting', ['tab' => 'support']))
            ->assertOk()
            ->assertSee('Hosting support')
            ->assertSee('Submit support request')
            ->assertSee('Recent hosting requests');
    }

    public function test_hosting_workspace_rejects_unknown_tabs_and_uses_overview(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1,
            'name' => 'Hosting Tabs Client',
            'email' => 'hosting-tabs@example.test',
            'password' => bcrypt('secret'),
            'role' => 'user',
        ]);

        $this->actingAs($client)
            ->get(route('remitova.portal.hosting', ['tab' => 'not-a-tab']))
            ->assertOk()
            ->assertSee('Hosting workspace')
            ->assertSee('Upcoming renewals');
    }
}
