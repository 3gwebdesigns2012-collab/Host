<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Remitova\BillingCycle;
use App\Services\Remitova\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaRecurringBillingCyclesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cron_generates_idempotent_renewal_invoices_for_every_standard_cycle(): void
    {
        $user = User::query()->create([
            'name' => 'Cycle Client', 'email' => 'cycles@example.test',
            'password' => bcrypt('secret'), 'role' => 'user', 'county' => 'Nairobi',
        ]);
        $startsAt = now()->subDay()->startOfDay();
        $instanceIds = [];

        foreach (BillingCycle::RECURRING as $cycle) {
            $instanceIds[$cycle] = DB::table('remitova_service_instances')->insertGetId([
                'user_id' => $user->id, 'name' => 'Test '.$cycle.' service', 'status' => 'active',
                'billing_cycle' => $cycle, 'amount' => 120, 'currency' => 'USD',
                'next_due_at' => $startsAt, 'configuration' => json_encode(['renewal_amount' => 120]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $billing = app(BillingService::class);
        $this->assertSame(count(BillingCycle::RECURRING), $billing->generateRecurringInvoices());
        $this->assertSame(0, $billing->generateRecurringInvoices(), 'A second cron run must not duplicate renewal invoices.');

        foreach ($instanceIds as $cycle => $instanceId) {
            $invoice = DB::table('remitova_invoices')->where('service_instance_id', $instanceId)->first();
            $expectedEnd = BillingCycle::periodEnd($startsAt, $cycle);

            $this->assertNotNull($invoice, $cycle);
            $this->assertSame($startsAt->toDateString(), $invoice->billing_period_start, $cycle);
            $this->assertSame($expectedEnd->toDateString(), $invoice->billing_period_end, $cycle);
            $this->assertSame('due', $invoice->status, $cycle);
        }
    }
}
