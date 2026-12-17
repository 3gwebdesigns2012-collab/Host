<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class TrialVoucherTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private int $reseller = 0;
    private int $trial = 0;
    private int $regular = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->trial = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Free 30 min trial', 'speed_mbps' => 5, 'price_minor' => 0, 'currency' => 'KES', 'validity_minutes' => 30, 'is_trial' => true, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->regular = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 1000, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function as(): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->ownerToken, 'Accept' => 'application/json']);
    }

    /** @return string[] */
    private function issue(int $package, int $quantity): array
    {
        $r = $this->as()->postJson('/api/reseller/vouchers', ['package_id' => $package, 'quantity' => $quantity]);
        $this->assertSame(201, $r->status(), $r->content());
        return array_column($r->json('vouchers'), 'code');
    }

    private function redeem(string $code, string $phone, ?string $mac = null)
    {
        $body = array_filter(['code' => $code, 'phone' => $phone, 'mac_address' => $mac], static fn($v) => $v !== null);
        return $this->withHeader('Accept', 'application/json')->postJson('/api/portal/kahawa-wifi/redeem-voucher', $body);
    }

    public function test_a_trial_package_can_be_redeemed_once_per_number_and_once_per_device(): void
    {
        [$one, $two] = $this->issue($this->trial, 2);
        $this->assertCount(2, [$one, $two]);

        $r = $this->redeem($one, '254700000011', 'AA:BB:CC:DD:EE:01');
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame('Free 30 min trial', $r->json('package'));

        $r = $this->redeem($two, '254700000011', 'AA:BB:CC:DD:EE:02');
        $this->assertSame(409, $r->status(), 'same number, other device');
        $this->assertStringContainsString('already used a free trial', $r->json('message'));

        $r = $this->redeem($two, '254700000012', 'aa:bb:cc:dd:ee:01');
        $this->assertSame(409, $r->status(), 'other number, same device (MAC compared case-insensitively)');

        $this->assertSame(1, DB::table('client_sessions')->count(), 'rejected redemptions created nothing');
        $this->assertSame(1, DB::table('internet_vouchers')->where('status', 'redeemed')->count(), 'the rejected voucher is still issued');

        $r = $this->redeem($two, '254700000012', 'AA:BB:CC:DD:EE:02');
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertSame(2, DB::table('client_sessions')->count());
    }

    public function test_a_number_without_a_device_can_still_be_trialed_once_and_regular_vouchers_never_count(): void
    {
        [$one, $two, $three] = $this->issue($this->trial, 3);
        $this->redeem($one, '254700000021')->assertStatus(201);
        $this->redeem($two, '254700000021')->assertStatus(409);
        $this->redeem($three, '254700000022')->assertStatus(201);

        [$paid] = $this->issue($this->regular, 1);
        $this->redeem($paid, '254700000023', 'AA:BB:CC:DD:EE:09')->assertStatus(201);
        [$paidTwo] = $this->issue($this->regular, 1);
        $this->redeem($paidTwo, '254700000023', 'AA:BB:CC:DD:EE:09')->assertStatus(201);
        $this->assertSame(4, DB::table('client_sessions')->count());
    }

    public function test_the_trial_flag_is_editable_on_packages(): void
    {
        $r = $this->as()->postJson('/api/reseller/packages', ['name' => 'Trial 10', 'speed_mbps' => 10, 'price_minor' => 0, 'validity_minutes' => 10, 'is_trial' => true]);
        $this->assertSame(201, $r->status(), $r->content());
        $this->assertTrue((bool)$r->json('is_trial'));
        $id = (int)$r->json('id');
        $this->as()->postJson('/api/reseller/packages', ['name' => 'Bad', 'speed_mbps' => 10, 'price_minor' => 0, 'validity_minutes' => 10, 'is_trial' => 'maybe'])->assertStatus(422);
        $r = $this->as()->putJson('/api/reseller/packages/'.$this->regular, ['is_trial' => true]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertTrue((bool)$r->json('is_trial'));
        $r = $this->as()->putJson('/api/reseller/packages/'.$id, ['is_trial' => false]);
        $this->assertSame(422, $r->status(), 'a bundle that costs nothing cannot stop being a trial: that would sell free internet');
        $r = $this->as()->putJson('/api/reseller/packages/'.$id, ['is_trial' => false, 'price_minor' => 50000]);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertFalse((bool)$r->json('is_trial'));
        $this->assertSame(2, DB::table('internet_packages')->where('is_trial', true)->count(), 'the seeded trial package and Daily 10M');

        $portal = $this->getJson('/api/portal/kahawa-wifi/packages');
        $this->assertSame(200, $portal->status());
        $this->assertTrue((bool)collect($portal->json('packages'))->firstWhere('name', 'Daily 10M')['is_trial'], 'the portal lists the trial flag');
    }
}
