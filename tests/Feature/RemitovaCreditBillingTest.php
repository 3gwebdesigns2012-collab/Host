<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Remitova\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaCreditBillingTest extends TestCase
{
    use RefreshDatabase;

    private function client(): User
    {
        return User::query()->create([
            'name' => 'Credit Client', 'email' => 'credit-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
    }

    private function invoiceFor(User $user, float $amount = 100): int
    {
        $orderId = DB::table('remitova_orders')->insertGetId([
            'number' => 'ORD-CREDIT-'.strtoupper(bin2hex(random_bytes(4))), 'user_id' => $user->id,
            'status' => 'pending', 'subtotal' => $amount, 'tax_total' => 0, 'total' => $amount,
            'currency' => 'KES', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-CREDIT-'.strtoupper(bin2hex(random_bytes(4))), 'user_id' => $user->id,
            'order_id' => $orderId, 'status' => 'due', 'subtotal' => $amount, 'tax_total' => 0,
            'total' => $amount, 'amount_paid' => 0, 'currency' => 'KES', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_client_credit_is_currency_scoped_ledgered_and_applied_to_invoice(): void
    {
        $user = $this->client();
        $invoiceId = $this->invoiceFor($user, 100);
        $billing = app(BillingService::class);

        $billing->adjustAccountCredit((int) $user->id, 'KES', 80, 'credit', 'Approved customer refund', (int) $user->id);
        $invoice = $billing->applyAccountCredit((int) $user->id, $invoiceId);

        $this->assertSame('partial', $invoice->status);
        $this->assertSame(80.0, (float) $invoice->amount_paid);
        $this->assertDatabaseHas('remitova_credit_accounts', ['user_id' => $user->id, 'currency' => 'KES', 'balance' => 0]);
        $this->assertDatabaseHas('remitova_credit_ledger', ['user_id' => $user->id, 'invoice_id' => $invoiceId, 'direction' => 'debit', 'amount' => 80]);
        $this->assertDatabaseHas('remitova_transactions', ['user_id' => $user->id, 'invoice_id' => $invoiceId, 'gateway' => 'account_credit', 'amount' => 80]);
    }

    public function test_admin_debit_cannot_exceed_the_available_credit_balance(): void
    {
        $user = $this->client();
        $billing = app(BillingService::class);
        $billing->adjustAccountCredit((int) $user->id, 'KES', 10, 'credit', 'Approved refund', (int) $user->id);

        try {
            $billing->adjustAccountCredit((int) $user->id, 'KES', 11, 'debit', 'Correction', (int) $user->id);
            $this->fail('Expected an overdrawn credit debit to be rejected.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseHas('remitova_credit_accounts', ['user_id' => $user->id, 'currency' => 'KES', 'balance' => 10]);
        }
    }

    public function test_credit_cannot_be_applied_to_another_clients_invoice(): void
    {
        $owner = $this->client();
        $other = User::query()->create([
            'name' => 'Other Client', 'email' => 'other-credit-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $invoiceId = $this->invoiceFor($owner, 25);
        $billing = app(BillingService::class);

        $billing->adjustAccountCredit((int) $owner->id, 'KES', 10, 'credit', 'Approved', (int) $owner->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $billing->applyAccountCredit((int) $other->id, $invoiceId);
    }
}
