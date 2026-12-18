<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class FraudDashboardTest extends TestCase
{
    use RefreshDatabase;

    private string $adminToken = '';
    private string $ownerToken = '';
    private int $reseller = 0;
    private int $other = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->other = $other = DB::table('resellers')->insertGetId(['name' => 'Thika Nets', 'slug' => 'thika-nets', 'status' => 'trial', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $admin = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@netbill.test', 'phone' => '+254700000009', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'two_factor_enabled' => true, 'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->adminToken = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;

        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $ann = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ann', 'phone' => '254700000011', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $ben = DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller, 'name' => 'Ben', 'phone' => '254700000012', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $cyd = DB::table('isp_clients')->insertGetId(['reseller_id' => $other, 'name' => 'Cyd', 'phone' => '254700000013', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);

        $seq = 0;
        // $providerReference is the provider's own reference (what the fraud report groups on); the platform reference must stay unique per row
        $pay = static function (int $resellerId, int $client, string $status, int $amount, string $providerReference, ?int $minutesAgo = null) use ($package, $now, &$seq): int {
            $at = $minutesAgo === null ? $now : $now->copy()->subMinutes($minutesAgo);
            return DB::table('billing_payments')->insertGetId(['reseller_id' => $resellerId, 'isp_client_id' => $client, 'internet_package_id' => $package, 'provider' => 'mpesa_stk', 'reference' => 'NB-'.(++$seq).'-'.$providerReference, 'provider_reference' => $providerReference, 'idempotency_key' => 'idem-'.uniqid('', true), 'amount_minor' => $amount, 'currency' => 'KES', 'status' => $status, 'created_at' => $at, 'updated_at' => $at]);
        };
        // Ann pays the same amount three times over ten hours → repeat-amount signal, but never two within two minutes
        foreach (['A1' => 600, 'A2' => 360, 'A3' => 120] as $ref => $minutesAgo) { $pay($reseller, $ann, 'succeeded', 1000, $ref, $minutesAgo); }
        // Ben: the same amount paid twice within seconds under different provider references (rapid double), plus five failures and one more success (failure velocity)
        $pay($reseller, $ben, 'succeeded', 500, 'MP2401.1.H1');
        $pay($reseller, $ben, 'succeeded', 500, 'MP2401.1.H2');
        foreach (['B1', 'B2', 'B3', 'B4', 'B5'] as $ref) { $pay($reseller, $ben, 'failed', 500, $ref); }
        $pay($reseller, $ben, 'succeeded', 700, 'B6');
        // The same amount ~three days ago is outside the default window and never within two minutes of the others;
        // kept an hour inside the 72 h edge so the adjustable-window test cannot flake on second-precision timestamps
        $pay($reseller, $ben, 'succeeded', 500, 'MP2401.1.H9', 60 * 24 * 3 - 60);
        // Another reseller, clean
        $pay($other, $cyd, 'succeeded', 1000, 'C1');

        foreach (['k1', 'k2'] as $key) { DB::table('webhook_inbox')->insert(['provider' => 'mpesa', 'event_key' => $key, 'scope' => 'reseller:'.$reseller, 'raw_body' => '{}', 'signature_valid' => false, 'processing_status' => 'rejected', 'created_at' => $now, 'updated_at' => $now]); }
        DB::table('webhook_inbox')->insert(['provider' => 'snapcashpay', 'event_key' => 'k3', 'scope' => 'platform', 'raw_body' => '{}', 'signature_valid' => true, 'processing_status' => 'processed', 'processed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_admin_sees_every_signal_and_a_risk_level_per_reseller(): void
    {
        $r = $this->as($this->adminToken)->getJson('/api/admin/fraud');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(24, $r->json('window_hours'));

        $this->assertSame(['payments' => 12, 'succeeded' => 7, 'failed' => 5, 'reversed' => 0, 'rapid_double_payments' => 1, 'repeat_amount_customers' => 1, 'high_failure_phones' => 1, 'invalid_webhooks' => 1, 'reversal_ratio' => 0], $r->json('summary'), 'a whole float is encoded as 0');

        $double = $r->json('rapid_double_payments.0');
        $this->assertSame('Kahawa WiFi', $double['reseller']);
        $this->assertSame('Ben', $double['client']);
        $this->assertSame(500, $double['amount_minor']);
        $this->assertSame(2, $double['payment_count']);

        $repeat = $r->json('repeat_amount_customers.0');
        $this->assertSame('Ann', $repeat['client']);
        $this->assertSame('254700000011', $repeat['phone']);
        $this->assertSame(1000, $repeat['amount_minor']);
        $this->assertSame(3, $repeat['payment_count']);

        $velocity = $r->json('failure_velocity.0');
        $this->assertSame('Ben', $velocity['client']);
        $this->assertSame(8, $velocity['attempts']);
        $this->assertSame(5, $velocity['failed']);
        $this->assertSame(0.63, $velocity['failure_ratio']);

        $webhooks = $r->json('invalid_webhooks.0');
        $this->assertSame('mpesa', $webhooks['provider']);
        $this->assertSame('reseller:'.$this->reseller, $webhooks['scope']);
        $this->assertSame(2, $webhooks['event_count']);

        $risk = collect($r->json('reseller_risk'))->keyBy('reseller_id');
        $this->assertSame('high', $risk[$this->reseller]['level']);
        $this->assertSame(4, $risk[$this->reseller]['signals'], 'rapid double + repeat amount + failure velocity + invalid webhook');
        $this->assertSame(11, $risk[$this->reseller]['payments']);
        $this->assertSame('low', $risk[$this->other]['level']);
        $this->assertSame(0, $risk[$this->other]['signals']);
        $this->assertSame(1, $risk[$this->other]['payments']);
        $this->assertSame('Kahawa WiFi', $r->json('reseller_risk.0.reseller'), 'highest risk first');
        $this->assertStringContainsString('Signals only', $r->json('note'));
    }

    public function test_window_is_adjustable_and_validated(): void
    {
        $r = $this->as($this->adminToken)->getJson('/api/admin/fraud?hours=72');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame(72, $r->json('window_hours'));
        $this->assertSame(2, $r->json('rapid_double_payments.0.payment_count'), 'the three-day-old payment is in the window but not within two minutes of the double');
        $this->assertSame(13, $r->json('summary.payments'));
        $this->assertSame(1, $r->json('summary.rapid_double_payments'));

        $this->as($this->adminToken)->getJson('/api/admin/fraud?hours=0')->assertStatus(422);
        $this->as($this->adminToken)->getJson('/api/admin/fraud?hours=abc')->assertStatus(422);
    }

    public function test_only_two_factor_admins_may_read_it(): void
    {
        $this->as($this->ownerToken)->getJson('/api/admin/fraud')->assertStatus(403);
        $this->withHeaders(['Accept' => 'application/json'])->getJson('/api/admin/fraud')->assertStatus(403, 'guests are rejected before the handler runs');
        // Without enrolled two-factor an admin is refused only while "Require administrator two-factor" is on.
        DB::table('users')->where('role', 'main_admin')->update(['two_factor_enabled' => false]);
        $this->app['auth']->forgetGuards();
        $this->as($this->adminToken)->getJson('/api/admin/fraud')->assertStatus(200);
        \App\Services\Platform\PlatformSettings::put('auth', ['admin_2fa_required' => true]);
        $this->app['auth']->forgetGuards();
        $this->as($this->adminToken)->getJson('/api/admin/fraud')->assertStatus(403);
    }
}
