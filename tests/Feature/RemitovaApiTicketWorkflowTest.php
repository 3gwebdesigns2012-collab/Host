<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RemitovaApiTicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function credential(User $user, array $scopes, string $identifier): array
    {
        $secret = 'ticket-api-secret-'.$identifier;
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $user->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode($scopes), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $secret];
    }

    private function ticket(string $number, User $owner, int $tenantId, string $status = 'open'): int
    {
        return DB::table('remitova_tickets')->insertGetId([
            'number' => $number, 'user_id' => $owner->id, 'tenant_id' => $tenantId,
            'email' => $owner->email, 'department' => 'support', 'subject' => 'API ticket '.$number,
            'priority' => 'normal', 'status' => $status,
            'messages' => json_encode([['author' => $owner->name, 'role' => 'customer', 'body' => 'Initial report.']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_client_can_read_and_idempotently_reply_only_to_owned_ticket(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create(['tenant_id' => $tenantId, 'name' => 'API Ticket Client', 'email' => 'ticket-api-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $other = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Other Ticket Client', 'email' => 'other-ticket-api@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $admin = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Ticket Admin', 'email' => 'ticket-admin-api@example.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $ticketId = $this->ticket('TKT-API-OWN', $client, $tenantId, 'in_progress');
        $otherTicketId = $this->ticket('TKT-API-OTHER', $other, $tenantId);
        $headers = $this->credential($client, ['tickets:read', 'tickets:write'], 'api-ticket-client');

        $this->withHeaders($headers)->getJson('/api/v1/remitova/tickets')->assertOk()
            ->assertJsonFragment(['number' => 'TKT-API-OWN'])->assertJsonMissing(['number' => 'TKT-API-OTHER']);
        $this->withHeaders($headers)->getJson('/api/v1/remitova/tickets/'.$ticketId)
            ->assertOk()->assertJsonPath('data.number', 'TKT-API-OWN');
        $this->withHeaders($headers)->getJson('/api/v1/remitova/tickets/'.$otherTicketId)->assertNotFound();

        $reply = ['message' => 'The service is still unavailable.', 'idempotency_key' => 'df804cdb-827e-4f85-9edc-539521b37b37'];
        $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets/'.$ticketId.'/reply', $reply)
            ->assertOk()->assertJsonPath('status', 'reply_added');
        $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets/'.$ticketId.'/reply', $reply)
            ->assertOk()->assertJsonPath('status', 'already_recorded');

        $saved = DB::table('remitova_tickets')->where('id', $ticketId)->first();
        $messages = json_decode((string) $saved->messages, true);
        $this->assertCount(2, $messages);
        $this->assertSame('customer_reply', $saved->status);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'api.ticket.customer_replied', 'subject_id' => $ticketId]);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $admin->id, 'title' => 'Customer replied to a ticket']);
    }

    public function test_tenant_staff_can_read_and_reply_inside_tenant_but_not_another_tenant(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $otherTenant = Tenant::query()->create([
            'name' => 'API Ticket Other Tenant', 'slug' => 'api-ticket-other-tenant', 'country_code' => 'KE',
            'country_name' => 'Kenya', 'primary_domain' => 'api-ticket-other.example.test', 'status' => 'active',
        ]);
        $admin = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Scoped Ticket Admin', 'email' => 'scoped-ticket-admin@example.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $client = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Local Ticket Client', 'email' => 'local-ticket-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $otherClient = User::query()->create(['tenant_id' => $otherTenant->id, 'name' => 'Remote Ticket Client', 'email' => 'remote-ticket-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $localTicketId = $this->ticket('TKT-API-LOCAL', $client, $tenantId);
        $remoteTicketId = $this->ticket('TKT-API-REMOTE', $otherClient, (int) $otherTenant->id);
        $headers = $this->credential($admin, ['tickets:read', 'tickets:write'], 'api-ticket-tenant-admin');

        $this->withHeaders($headers)->getJson('/api/v1/remitova/tickets')->assertOk()
            ->assertJsonFragment(['number' => 'TKT-API-LOCAL'])->assertJsonMissing(['number' => 'TKT-API-REMOTE']);
        $this->withHeaders($headers)->getJson('/api/v1/remitova/tickets/'.$remoteTicketId)->assertNotFound();
        $reply = ['message' => 'We are investigating this issue.', 'idempotency_key' => 'a4ce3b60-36c4-4a6c-a63d-1c5de6a7300c'];
        $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets/'.$localTicketId.'/reply', $reply)
            ->assertOk()->assertJsonPath('status', 'reply_added');
        $this->assertDatabaseHas('remitova_tickets', ['id' => $localTicketId, 'status' => 'in_progress']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $client->id, 'title' => 'Support replied to your ticket']);
        $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets/'.$remoteTicketId.'/reply', [
            'message' => 'Cross tenant write.', 'idempotency_key' => 'c2b85ba9-aea4-46be-93af-bd70d52a2eb8',
        ])->assertNotFound();
    }

    public function test_internal_ticket_notes_are_visible_to_staff_but_redacted_from_client_api(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Note API Client', 'email' => 'note-api-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $admin = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Note API Admin', 'email' => 'note-api-admin@example.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $ticketId = $this->ticket('TKT-API-INTERNAL', $client, $tenantId);
        DB::table('remitova_tickets')->where('id', $ticketId)->update([
            'messages' => json_encode([
                ['author' => $client->name, 'role' => 'customer', 'body' => 'Visible message.'],
                ['author' => $admin->name, 'role' => 'internal', 'body' => 'Confidential triage note.'],
            ]),
        ]);
        $clientHeaders = $this->credential($client, ['tickets:read'], 'api-ticket-note-client');
        $adminHeaders = $this->credential($admin, ['tickets:read'], 'api-ticket-note-admin');

        $this->withHeaders($clientHeaders)->getJson('/api/v1/remitova/tickets/'.$ticketId)
            ->assertOk()->assertJsonFragment(['body' => 'Visible message.'])
            ->assertJsonMissing(['body' => 'Confidential triage note.']);
        $this->withHeaders($adminHeaders)->getJson('/api/v1/remitova/tickets/'.$ticketId)
            ->assertOk()->assertJsonFragment(['body' => 'Confidential triage note.']);
    }

    public function test_ticket_read_requires_its_explicit_scope(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Limited API Client', 'email' => 'limited-api-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $headers = $this->credential($client, ['tickets:write'], 'api-ticket-no-read');

        $this->withHeaders($headers)->getJson('/api/v1/remitova/tickets')->assertForbidden();
    }
}
