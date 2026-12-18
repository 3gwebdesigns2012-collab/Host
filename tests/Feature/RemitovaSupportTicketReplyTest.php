<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaSupportTicketReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_reply_is_appended_audited_and_notifies_only_tenant_staff(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $customer = User::query()->create([
            'name' => 'Ticket Customer', 'email' => 'ticket-customer@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $tenantAdmin = User::query()->create([
            'tenant_id' => $tenantId, 'name' => 'Tenant Admin', 'email' => 'tenant-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $otherTenant = Tenant::query()->create([
            'name' => 'Other Test Tenant', 'slug' => 'other-test-tenant', 'country_code' => 'KE',
            'country_name' => 'Kenya', 'primary_domain' => 'other-tenant.example.test', 'status' => 'active',
        ]);
        $otherTenantAdmin = User::query()->create([
            'tenant_id' => $otherTenant->id, 'name' => 'Other Admin', 'email' => 'other-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $ticketId = DB::table('remitova_tickets')->insertGetId([
            'number' => 'TKT-REPLY-001', 'user_id' => $customer->id, 'tenant_id' => $tenantId,
            'email' => $customer->email, 'department' => 'billing', 'subject' => 'Invoice question',
            'status' => 'in_progress', 'messages' => json_encode([
                ['author' => $customer->name, 'role' => 'customer', 'body' => 'I need help with an invoice.', 'created_at' => now()->subMinute()->toIso8601String()],
                ['author' => 'Support Agent', 'role' => 'staff', 'body' => 'Please share the invoice number.', 'created_at' => now()->toIso8601String()],
            ]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $reply = ['message' => 'The invoice is INV-123.', 'idempotency_key' => 'b663bbaa-2f10-4e5b-9f2e-cc0614088a0a'];
        $this->actingAs($customer)->post(route('remitova.support-ticket.reply', $ticketId), $reply)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($customer)->post(route('remitova.support-ticket.reply', $ticketId), $reply)
            ->assertRedirect()->assertSessionHasNoErrors();

        $ticket = DB::table('remitova_tickets')->where('id', $ticketId)->first();
        $messages = json_decode((string) $ticket->messages, true);
        $this->assertCount(3, $messages);
        $this->assertSame('customer', $messages[2]['role']);
        $this->assertSame('The invoice is INV-123.', $messages[2]['body']);
        $this->assertSame('customer_reply', $ticket->status);
        $this->assertNotNull($ticket->last_reply_at);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'ticket.customer_replied', 'subject_id' => $ticketId, 'tenant_id' => $tenantId]);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $tenantAdmin->id, 'category' => 'support', 'title' => 'Customer replied to a ticket']);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $otherTenantAdmin->id, 'category' => 'support']);
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $tenantAdmin->id)->where('title', 'Customer replied to a ticket')->count());
    }

    public function test_staff_internal_note_is_audited_but_hidden_from_customer_portal(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $customer = User::query()->create(['name' => 'Internal Note Client', 'email' => 'internal-note-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $admin = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Internal Note Admin', 'email' => 'internal-note-admin@example.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $ticketId = DB::table('remitova_tickets')->insertGetId([
            'number' => 'TKT-INTERNAL-001', 'user_id' => $customer->id, 'tenant_id' => $tenantId,
            'email' => $customer->email, 'subject' => 'Internal note privacy', 'status' => 'open',
            'messages' => json_encode([['author' => $customer->name, 'role' => 'customer', 'body' => 'Please review this issue.']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->patch(route('admin.remitova.operations.tickets.update', $ticketId), [
            'status' => 'in_progress', 'reply' => 'Do not disclose this internal escalation note.', 'internal_note' => '1',
        ])->assertRedirect();
        $ticket = DB::table('remitova_tickets')->where('id', $ticketId)->first();
        $messages = json_decode((string) $ticket->messages, true);
        $this->assertSame('internal', $messages[1]['role']);
        $this->assertNull($ticket->last_reply_at, 'Internal notes are not customer-facing replies.');
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'ticket.internal_note_added', 'subject_id' => $ticketId]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $customer->id, 'category' => 'support']);

        $this->actingAs($customer)->get(route('remitova.portal.support'))->assertOk()
            ->assertDontSee('Do not disclose this internal escalation note.');
        DB::table('remitova_tickets')->where('id', $ticketId)->update(['department' => 'Hosting & infrastructure']);
        $this->actingAs($customer)->get(route('remitova.portal.hosting', ['tab' => 'support']))->assertOk()
            ->assertDontSee('Do not disclose this internal escalation note.');
        $this->actingAs($admin)->get(route('admin.remitova.operations'))
            ->assertOk()->assertSee('Do not disclose this internal escalation note.')->assertSee('Internal note');
    }

    public function test_reply_cannot_be_sent_to_another_customers_ticket_or_a_closed_ticket(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $owner = User::query()->create(['name' => 'Ticket Owner', 'email' => 'ticket-owner@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $other = User::query()->create(['name' => 'Other Customer', 'email' => 'ticket-other@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);
        $ticketId = DB::table('remitova_tickets')->insertGetId([
            'number' => 'TKT-REPLY-002', 'user_id' => $owner->id, 'tenant_id' => $tenantId,
            'email' => $owner->email, 'subject' => 'Private conversation', 'status' => 'open',
            'messages' => json_encode([['author' => $owner->name, 'role' => 'customer', 'body' => 'Private message.']]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($other)->post(route('remitova.support-ticket.reply', $ticketId), [
            'message' => 'Not mine.', 'idempotency_key' => '70b28cad-920b-4940-a653-9875070e5c38',
        ])->assertNotFound();
        $this->assertDatabaseMissing('remitova_tickets', ['id' => $ticketId, 'status' => 'customer_reply']);

        DB::table('remitova_tickets')->where('id', $ticketId)->update(['status' => 'closed']);
        $this->actingAs($owner)->post(route('remitova.support-ticket.reply', $ticketId), [
            'message' => 'Can this reopen?', 'idempotency_key' => 'b613bf5d-9183-4a5d-a96b-579edc2f5802',
        ])
            ->assertSessionHasErrors('ticket');
        $this->assertCount(1, json_decode((string) DB::table('remitova_tickets')->where('id', $ticketId)->value('messages'), true));
    }
}
