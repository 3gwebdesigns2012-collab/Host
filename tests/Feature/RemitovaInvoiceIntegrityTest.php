<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Remitova\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RemitovaInvoiceIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_issue_seals_invoice_lines_and_tampering_blocks_payment(): void
    {
        $user = User::query()->create([
            'name' => 'Invoice Integrity Client', 'email' => 'integrity@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $lines = [[
            'description' => 'Managed hosting - annual', 'quantity' => 1,
            'unit_price' => 100.00, 'amount' => 100.00, 'currency' => 'KES',
        ]];
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-SEAL-001', 'user_id' => $user->id, 'status' => 'draft',
            'subtotal' => 100, 'tax_total' => 0, 'total' => 100, 'amount_paid' => 0,
            'currency' => 'KES', 'lines' => json_encode($lines),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $billing = app(BillingService::class);
        $issued = $billing->issueInvoice($invoiceId);
        $this->assertSame(hash('sha256', json_encode($lines)), $issued->immutable_hash);
        $this->assertSame('due', $issued->status);

        $altered = $lines;
        $altered[0]['amount'] = 999.00;
        DB::table('remitova_invoices')->where('id', $invoiceId)->update([
            'lines' => json_encode($altered), 'updated_at' => now(),
        ]);

        try {
            $billing->recordPayment($invoiceId, 100, 'test', 'INTEGRITY-PAY-001');
            $this->fail('A modified invoice must not accept payment.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('invoice', $exception->errors());
        }

        $this->assertDatabaseMissing('remitova_transactions', ['gateway_reference' => 'INTEGRITY-PAY-001']);
        $this->assertSame(0.0, (float) DB::table('remitova_invoices')->where('id', $invoiceId)->value('amount_paid'));
    }

    public function test_issued_invoice_cannot_be_reissued_to_reset_its_due_date(): void
    {
        $user = User::query()->create([
            'name' => 'Due Date Client', 'email' => 'duedate@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-DATE-001', 'user_id' => $user->id, 'status' => 'draft',
            'subtotal' => 10, 'tax_total' => 0, 'total' => 10, 'amount_paid' => 0,
            'currency' => 'USD', 'lines' => json_encode([['description' => 'Test', 'amount' => 10]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $billing = app(BillingService::class);
        $first = $billing->issueInvoice($invoiceId, 10);
        $second = $billing->issueInvoice($invoiceId, 45);

        $this->assertSame($first->due_at, $second->due_at);
        $this->assertSame($first->immutable_hash, $second->immutable_hash);
    }
}
