<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaApiTicketCreationIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private function credential(User $user, string $identifier): array
    {
        $secret = 'ticket-create-secret-'.$identifier;
        DB::table('remitova_api_credentials')->insert([
            'user_id' => $user->id, 'identifier' => $identifier, 'secret_hash' => Hash::make($secret),
            'allowed_ips' => json_encode([]), 'scopes' => json_encode(['tickets:write']), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['X-Remitova-Identifier' => $identifier, 'X-Remitova-Secret' => $secret];
    }

    public function test_ticket_open_retries_are_idempotent_and_key_conflicts_do_not_leak(): void
    {
        Mail::fake();
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Ticket Create Client', 'email' => 'ticket-create@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => 'user', 'status' => 'active',
        ]);
        $otherClient = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Other Ticket Create Client', 'email' => 'other-ticket-create@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => 'user', 'status' => 'active',
        ]);
        $headers = $this->credential($client, 'api-ticket-create-'.Str::lower(Str::random(8)));
        $otherHeaders = $this->credential($otherClient, 'api-ticket-other-create-'.Str::lower(Str::random(8)));
        $key = (string) Str::uuid();
        $payload = [
            'subject' => 'Portal sign-in issue', 'message' => 'I cannot access the client portal.',
            'department' => 'support', 'priority' => 'normal', 'idempotency_key' => $key,
        ];

        $first = $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets', $payload)
            ->assertCreated()->assertJsonPath('status', 'open');
        $ticketId = $first->json('id');

        $this->withHeaders(array_merge($headers, ['Idempotency-Key' => $key]))->postJson('/api/v1/remitova/tickets', [
            'subject' => 'Portal sign-in issue', 'message' => 'I cannot access the client portal.',
        ])->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('id', $ticketId)
            ->assertJsonPath('number', $first->json('number'));

        $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets', [
            'subject' => 'Portal sign-in issue', 'message' => 'Different report with the old key.', 'idempotency_key' => $key,
        ])->assertStatus(409);
        $this->withHeaders($otherHeaders)->postJson('/api/v1/remitova/tickets', $payload)
            ->assertStatus(409)->assertJsonMissing(['id' => $ticketId]);

        $this->assertSame(1, DB::table('remitova_tickets')->where('api_idempotency_key', $key)->count());
        $this->assertSame(1, DB::table('remitova_tickets')->where('user_id', $client->id)->count());
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'api.ticket.created')->where('subject_id', $ticketId)->count());
    }

    public function test_ticket_open_requires_an_idempotency_uuid(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $client = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Ticket Missing Key Client', 'email' => 'ticket-missing-key@example.test',
            'password' => bcrypt('StrongPass#2026'), 'role' => 'user', 'status' => 'active',
        ]);
        $headers = $this->credential($client, 'api-ticket-missing-key-'.Str::lower(Str::random(8)));

        $this->withHeaders($headers)->postJson('/api/v1/remitova/tickets', [
            'subject' => 'Need help', 'message' => 'Please assist.',
        ])->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseMissing('remitova_tickets', ['user_id' => $client->id]);
    }
}
