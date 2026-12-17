<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Remitova\InvoiceReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaInvoiceReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_daily_reminders_are_currency_aware_idempotent_and_exclude_paid_invoices(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = User::query()->create([
            'name' => 'Reminder Client', 'email' => 'reminder@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);

        $invoice = fn (string $number, string $status, string $due, float $total, float $paid = 0.0) => DB::table('remitova_invoices')->insertGetId([
            'number' => $number, 'user_id' => $user->id, 'status' => $status,
            'due_at' => $due, 'total' => $total, 'amount_paid' => $paid, 'currency' => 'KES',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $dueSoon = $invoice('INV-SOON', 'due', '2026-12-18', 1200);
        $dueToday = $invoice('INV-TODAY', 'unpaid', '2026-12-16', 500, 100);
        $paid = $invoice('INV-PAID', 'paid', '2026-12-16', 500, 500);

        $service = app(InvoiceReminderService::class);
        $this->assertSame(2, $service->dispatchDueReminders());
        $this->assertSame(0, $service->dispatchDueReminders(), 'Repeated cron execution must not duplicate a reminder stage.');
        $this->assertDatabaseHas('remitova_invoice_reminders', ['invoice_id' => $dueSoon, 'stage' => 'due_soon', 'user_id' => $user->id, 'delivery_status' => 'sent']);
        $this->assertDatabaseHas('remitova_invoice_reminders', ['invoice_id' => $dueToday, 'stage' => 'due_today']);
        $this->assertDatabaseMissing('remitova_invoice_reminders', ['invoice_id' => $paid]);
        $this->assertSame(2, DB::table('user_notifications')->where('user_id', $user->id)->where('category', 'billing')->count());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $user->id, 'body' => 'Invoice INV-TODAY has an outstanding balance of KES 400.00.']);
    }

    public function test_overdue_reminder_progresses_to_a_separate_seven_day_stage(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = User::query()->create([
            'name' => 'Overdue Client', 'email' => 'overdue@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-OLD', 'user_id' => $user->id, 'status' => 'overdue',
            'due_at' => '2026-12-12', 'total' => 100, 'amount_paid' => 0, 'currency' => 'USD',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $service = app(InvoiceReminderService::class);
        $this->assertSame(1, $service->dispatchDueReminders());
        $this->assertDatabaseHas('remitova_invoice_reminders', ['invoice_id' => $invoiceId, 'stage' => 'overdue_3_days']);

        Carbon::setTestNow(Carbon::parse('2026-12-20 09:00:00'));
        $this->assertSame(1, $service->dispatchDueReminders());
        $this->assertDatabaseHas('remitova_invoice_reminders', ['invoice_id' => $invoiceId, 'stage' => 'overdue_7_days']);
    }

    public function test_disabled_in_app_preference_is_recorded_as_suppressed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00:00'));
        $user = User::query()->create([
            'name' => 'Quiet Client', 'email' => 'quiet@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        DB::table('notification_preferences')->insert([
            'user_id' => $user->id, 'channel_in_app' => false, 'channel_email' => true,
            'channel_sms' => false, 'channel_whatsapp' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $invoiceId = DB::table('remitova_invoices')->insertGetId([
            'number' => 'INV-QUIET', 'user_id' => $user->id, 'status' => 'due',
            'due_at' => '2026-12-18', 'total' => 100, 'amount_paid' => 0, 'currency' => 'KES',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(1, app(InvoiceReminderService::class)->dispatchDueReminders());
        $this->assertDatabaseHas('remitova_invoice_reminders', [
            'invoice_id' => $invoiceId, 'stage' => 'due_soon', 'delivery_status' => 'suppressed', 'sent_at' => null,
        ]);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $user->id, 'category' => 'billing']);
    }
}
