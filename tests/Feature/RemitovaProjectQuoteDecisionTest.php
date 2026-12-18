<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaProjectQuoteDecisionTest extends TestCase
{
    use RefreshDatabase;

    private function tenantId(): int
    {
        return (int) DB::table('tenants')->where('is_primary', true)->value('id');
    }

    private function makeUser(int $tenantId, string $role = 'user'): User
    {
        return User::query()->create([
            'tenant_id' => $tenantId,
            'name' => ucfirst($role).' Quote Test',
            'email' => $role.'-'.Str::uuid().'@example.test',
            'password' => bcrypt('StrongPass#2026'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);
    }

    private function makeQuote(int $tenantId, int $userId, array $overrides = []): int
    {
        return DB::table('remitova_project_briefs')->insertGetId(array_merge([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'project_type' => 'Website development',
            'title' => 'Customer portal',
            'brief' => json_encode(['scope' => 'Member portal']),
            'status' => 'quoted',
            'estimated_budget' => '125000.00',
            'currency' => 'KES',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_admin_publishes_server_totalled_proposal_and_customer_decision_snapshots_its_scope(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $admin = $this->makeUser($tenantId, 'admin');
        $briefId = $this->makeQuote($tenantId, $customer->id, ['status' => 'submitted', 'estimated_budget' => null]);
        $validUntil = now()->addDays(14)->toDateString();

        $publishKey = (string) Str::uuid();
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-briefs.proposals.publish', $briefId), [
            'idempotency_key' => $publishKey,
            'summary' => 'Build the agreed customer portal scope.',
            'line_items' => [
                ['description' => 'Portal development', 'quantity' => '2.5', 'unit_price' => '1000.22'],
                ['description' => 'Deployment and handover', 'quantity' => '1', 'unit_price' => '349.45'],
                ['description' => '', 'quantity' => '', 'unit_price' => ''],
            ],
            'assumptions' => "Client provides brand assets\nOne review cycle included",
            'exclusions' => 'Third-party subscription fees',
            'currency' => 'KES', 'valid_until' => $validUntil,
        ])->assertSessionHas('success');

        $proposal = DB::table('remitova_project_proposals')->where('project_brief_id', $briefId)->first();
        $this->assertNotNull($proposal);
        $this->assertSame(1, (int) $proposal->version);
        $this->assertSame('2850.00', number_format((float) $proposal->total, 2, '.', ''));
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-briefs.proposals.publish', $briefId), [
            'idempotency_key' => $publishKey,
            'summary' => 'Build the agreed customer portal scope.',
            'line_items' => [
                ['description' => 'Portal development', 'quantity' => '2.5', 'unit_price' => '1000.22'],
                ['description' => 'Deployment and handover', 'quantity' => '1', 'unit_price' => '349.45'],
                ['description' => '', 'quantity' => '', 'unit_price' => ''],
            ],
            'assumptions' => "Client provides brand assets\nOne review cycle included",
            'exclusions' => 'Third-party subscription fees',
            'currency' => 'KES', 'valid_until' => $validUntil,
        ])->assertSessionHas('info');
        $this->assertSame(1, DB::table('remitova_project_proposals')->where('project_brief_id', $briefId)->count());
        $this->assertDatabaseHas('remitova_project_briefs', [
            'id' => $briefId, 'status' => 'quoted', 'estimated_budget' => '2850.00', 'currency' => 'KES',
        ]);

        $this->actingAs($customer)->get('/portal/quotes')->assertOk()
            ->assertSee('Build the agreed customer portal scope.')
            ->assertSee('Portal development')->assertSee('Third-party subscription fees');
        $decisionKey = (string) Str::uuid();
        $this->post(route('remitova.project-quote.decision', $briefId), [
            'decision' => 'accepted', 'idempotency_key' => $decisionKey,
        ])->assertSessionHas('success');

        $decision = DB::table('remitova_project_quote_decisions')->where('project_brief_id', $briefId)->first();
        $snapshot = json_decode((string) $decision->proposal_snapshot, true);
        $this->assertSame((int) $proposal->id, (int) $decision->proposal_id);
        $this->assertSame(1, (int) $decision->proposal_version);
        $this->assertSame('Portal development', $snapshot['line_items'][0]['description']);
        $this->assertSame(2850.0, (float) $snapshot['total']);
        $this->assertSame($validUntil, $snapshot['valid_until']);
        $this->actingAs($customer)->get('/portal/quotes')->assertOk()->assertSee('Recorded proposal version 1');
        $this->assertDatabaseMissing('remitova_invoices', ['user_id' => $customer->id]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-briefs.proposals.publish', $briefId), [
            'idempotency_key' => (string) Str::uuid(),
            'summary' => 'Attempt to replace an accepted proposal.',
            'line_items' => [['description' => 'New work', 'quantity' => '1', 'unit_price' => '500']],
            'currency' => 'KES', 'valid_until' => $validUntil,
        ])->assertSessionHasErrors('summary');
        $this->assertSame(1, DB::table('remitova_project_proposals')->where('project_brief_id', $briefId)->count());
    }

    public function test_publishing_rejects_zero_totals_and_unstructured_manual_quoted_status(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $admin = $this->makeUser($tenantId, 'admin');
        $briefId = $this->makeQuote($tenantId, $customer->id, ['status' => 'submitted', 'estimated_budget' => null]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-briefs.proposals.publish', $briefId), [
            'idempotency_key' => (string) Str::uuid(),
            'summary' => 'A structurally valid but free estimate.',
            'line_items' => [['description' => 'Complimentary work', 'quantity' => '1', 'unit_price' => '0']],
            'currency' => 'KES', 'valid_until' => now()->addDays(5)->toDateString(),
        ])->assertSessionHasErrors('line_items');
        $this->assertDatabaseCount('remitova_project_proposals', 0);

        $this->patch(route('admin.remitova.operations.project-briefs.update', $briefId), [
            'status' => 'quoted', 'expected_status' => 'submitted', 'estimated_budget' => '1000', 'currency' => 'KES',
        ])->assertSessionHasErrors('status');
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $briefId, 'status' => 'submitted']);
    }

    public function test_customer_decision_is_tenant_scoped_snapshotted_audited_and_idempotent(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $admin = $this->makeUser($tenantId, 'admin');
        $briefId = $this->makeQuote($tenantId, $customer->id);
        $key = (string) Str::uuid();

        $this->actingAs($customer)->post(route('remitova.project-quote.decision', $briefId), [
            'decision' => 'accepted', 'idempotency_key' => $key, 'customer_note' => 'Please confirm delivery schedule.',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('remitova_project_quote_decisions', [
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'user_id' => $customer->id,
            'decision' => 'accepted', 'quoted_amount' => '125000.00', 'currency' => 'KES',
            'project_title' => 'Customer portal', 'idempotency_key' => $key,
        ]);
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $briefId, 'status' => 'accepted']);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'tenant_id' => $tenantId, 'action' => 'project_quote.customer_responded',
            'subject_type' => 'project_brief', 'subject_id' => $briefId,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $admin->id, 'category' => 'projects', 'title' => 'Project proposal accepted',
        ]);
        $this->assertDatabaseMissing('remitova_invoices', ['user_id' => $customer->id]);

        // A transport/client retry with the exact same idempotency key returns success without side effects.
        $this->post(route('remitova.project-quote.decision', $briefId), [
            'decision' => 'accepted', 'idempotency_key' => $key,
        ])->assertSessionHas('info');
        $this->assertSame(1, DB::table('remitova_project_quote_decisions')->where('project_brief_id', $briefId)->count());
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'project_quote.customer_responded')->where('subject_id', $briefId)->count());
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $admin->id)->where('title', 'Project proposal accepted')->count());
    }

    public function test_customer_cannot_respond_to_another_users_or_tenants_quote(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $otherCustomer = $this->makeUser($tenantId);
        $briefId = $this->makeQuote($tenantId, $otherCustomer->id);

        $this->actingAs($customer)->post(route('remitova.project-quote.decision', $briefId), [
            'decision' => 'accepted', 'idempotency_key' => (string) Str::uuid(),
        ])->assertNotFound();

        $this->assertDatabaseMissing('remitova_project_quote_decisions', ['project_brief_id' => $briefId]);
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $briefId, 'status' => 'quoted']);
    }

    public function test_customer_can_decline_a_quote_without_creating_an_invoice(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $briefId = $this->makeQuote($tenantId, $customer->id);

        $this->actingAs($customer)->post(route('remitova.project-quote.decision', $briefId), [
            'decision' => 'rejected', 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('remitova_project_quote_decisions', [
            'project_brief_id' => $briefId, 'decision' => 'rejected', 'quoted_amount' => '125000.00',
        ]);
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $briefId, 'status' => 'rejected']);
        $this->assertDatabaseMissing('remitova_invoices', ['user_id' => $customer->id]);
    }

    public function test_unquoted_or_unpriced_briefs_are_not_decisionable(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $briefId = $this->makeQuote($tenantId, $customer->id, ['status' => 'submitted', 'estimated_budget' => null]);

        $this->actingAs($customer)->post(route('remitova.project-quote.decision', $briefId), [
            'decision' => 'rejected', 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('decision');

        $this->assertDatabaseMissing('remitova_project_quote_decisions', ['project_brief_id' => $briefId]);
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $briefId, 'status' => 'submitted']);
    }

    public function test_quote_page_offers_explicit_accept_and_decline_actions_with_scope_caveat(): void
    {
        $tenantId = $this->tenantId();
        $customer = $this->makeUser($tenantId);
        $this->makeQuote($tenantId, $customer->id);

        $this->actingAs($customer)->get('/portal/quotes')
            ->assertOk()
            ->assertSee('Accept')
            ->assertSee('Decline')
            ->assertSee('not an invoice or signed contract');
    }
}
