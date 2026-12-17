<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Main admin: edit, suspend, delete reseller accounts and log in as a reseller (impersonation). */
final class AdminResellerManagementTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private int $adminId = 0;
    /** @var array<string,int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->adminId = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'two_factor_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->adminToken = \App\Models\User::find($this->adminId)->createToken('admin')->plainTextToken;
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'subscription_ends_at' => $now->copy()->addDays(3), 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        // A second reseller shares the agent, so deleting the first must keep that user.
        $other = DB::table('resellers')->insertGetId(['name' => 'Other ISP', 'slug' => 'other-isp', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $other, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254712345678', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $payment = DB::table('billing_payments')->insertGetId(['reseller_id' => $reseller, 'isp_client_id' => $client, 'provider' => 'manual', 'reference' => 'MP-DEL1', 'amount_minor' => 1000, 'currency' => 'KES', 'status' => 'succeeded', 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'owner' => $owner, 'agent' => $agent, 'other' => $other, 'client' => $client, 'payment' => $payment];
    }

    private function admin(): static { $this->app['auth']->forgetGuards(); return $this->withHeader('Authorization', 'Bearer '.$this->adminToken); }

    public function test_admin_can_edit_a_reseller_and_its_owner_contact(): void
    {
        $id = $this->ids['reseller'];
        $this->admin()->putJson('/api/admin/resellers/'.$id, ['name' => 'Kahawa WiFi Ltd', 'slug' => 'kahawa', 'subscription_ends_at' => '2027-01-15 10:00:00', 'owner_phone' => '+254733000111', 'owner_name' => 'Jane Owner'])
            ->assertStatus(200)->assertJsonPath('reseller.slug', 'kahawa')->assertJsonPath('reseller.owner.phone', '+254733000111');
        $this->assertDatabaseHas('resellers', ['id' => $id, 'name' => 'Kahawa WiFi Ltd', 'slug' => 'kahawa']);
        $this->assertSame('2027-01-15 10:00:00', (string)DB::table('resellers')->where('id', $id)->value('subscription_ends_at'));
        $this->assertDatabaseHas('users', ['id' => $this->ids['owner'], 'name' => 'Jane Owner', 'phone' => '+254733000111']);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.reseller_updated', 'subject_id' => (string)$id, 'actor_id' => $this->adminId]);

        $this->admin()->putJson('/api/admin/resellers/'.$id, ['slug' => 'other-isp'])->assertStatus(422);
        $this->admin()->putJson('/api/admin/resellers/'.$id, ['slug' => 'Bad Slug!'])->assertStatus(422);
        $this->admin()->putJson('/api/admin/resellers/'.$id, ['owner_email' => 'admin@netbill.test'])->assertStatus(422);
        // Clearing the end date = unlimited.
        $this->admin()->putJson('/api/admin/resellers/'.$id, ['clear_subscription_end' => true])->assertStatus(200);
        $this->assertNull(DB::table('resellers')->where('id', $id)->value('subscription_ends_at'));
        // A reseller cannot touch the admin API.
        $this->app['auth']->forgetGuards();
        $ownerToken = \App\Models\User::find($this->ids['owner'])->createToken('o')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)->putJson('/api/admin/resellers/'.$id, ['name' => 'x'])->assertStatus(403);
        $this->withHeader('Authorization', 'Bearer '.$ownerToken)->postJson('/api/admin/resellers/'.$id.'/impersonate', [])->assertStatus(403);
    }

    public function test_admin_can_impersonate_the_owner_for_an_hour_and_end_the_session(): void
    {
        $id = $this->ids['reseller'];
        $r = $this->admin()->postJson('/api/admin/resellers/'.$id.'/impersonate', [])->assertStatus(200);
        self::assertSame('owner@kahawa.test', $r->json('member.email'));
        self::assertSame('Kahawa WiFi', $r->json('reseller.name'));
        self::assertSame('/dashboard#impersonate', $r->json('redirect'));
        $token = (string)$r->json('token');
        self::assertNotSame('', $token);
        $row = DB::table('personal_access_tokens')->where('id', $r->json('token_id'))->first();
        self::assertSame('impersonation', $row->name);
        self::assertSame($this->ids['owner'], (int)$row->tokenable_id);
        self::assertStringContainsString('impersonate', (string)$row->abilities);
        $secondsLeft = strtotime((string)$row->expires_at) - time();
        self::assertGreaterThan(3500, $secondsLeft); self::assertLessThanOrEqual(3600, $secondsLeft);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.impersonation_started', 'actor_id' => $this->adminId, 'subject_id' => (string)$this->ids['owner']]);

        // The impersonation token works on the reseller API and is scoped to that reseller.
        $this->app['auth']->forgetGuards();
        $summary = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/reseller/summary')->assertStatus(200);
        self::assertSame(1, (int)$summary->json('clients'));
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/summary')->assertStatus(403);

        // Admin can pick a specific manager member; unknown or agent-only members are refused.
        $this->admin()->postJson('/api/admin/resellers/'.$id.'/impersonate', ['user_id' => $this->ids['agent']])->assertStatus(422);
        $this->admin()->postJson('/api/admin/resellers/'.$id.'/impersonate', ['user_id' => 999999])->assertStatus(422);

        // End it early: the token stops working immediately.
        $this->admin()->deleteJson('/api/admin/impersonations/'.$r->json('token_id'))->assertStatus(200);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/reseller/summary')->assertStatus(401);
        $this->assertDatabaseHas('audit_events', ['event' => 'platform.impersonation_ended']);
        $this->admin()->deleteJson('/api/admin/impersonations/'.$r->json('token_id'))->assertStatus(404);
    }

    public function test_admin_can_delete_a_reseller_only_by_confirming_the_slug(): void
    {
        $id = $this->ids['reseller'];
        $this->admin()->deleteJson('/api/admin/resellers/'.$id, ['confirm' => 'nope'])->assertStatus(422);
        $this->admin()->deleteJson('/api/admin/resellers/'.$id)->assertStatus(422);
        $this->assertDatabaseHas('resellers', ['id' => $id]);

        $r = $this->admin()->deleteJson('/api/admin/resellers/'.$id, ['confirm' => 'kahawa-wifi'])->assertStatus(200);
        self::assertSame(1, (int)$r->json('removed.clients'));
        self::assertSame(1, (int)$r->json('removed.payments'));
        self::assertSame(1, (int)$r->json('removed.users_removed'));
        $this->assertDatabaseMissing('resellers', ['id' => $id]);
        $this->assertDatabaseMissing('isp_clients', ['id' => $this->ids['client']]);
        $this->assertDatabaseMissing('billing_payments', ['id' => $this->ids['payment']]);
        $this->assertDatabaseMissing('reseller_members', ['reseller_id' => $id]);
        $this->assertDatabaseMissing('users', ['id' => $this->ids['owner']]);
        $this->assertDatabaseHas('users', ['id' => $this->ids['agent']]);
        $this->assertDatabaseHas('users', ['id' => $this->adminId]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $this->ids['owner']]);
        $audit = DB::table('audit_events')->where('event', 'platform.reseller_deleted')->first();
        self::assertSame('kahawa-wifi', json_decode((string)$audit->metadata, true)['slug']);
    }
}
