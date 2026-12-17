<?php
namespace Tests\Feature;

use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Numeric `throttle:N,1` middlewares share one bucket per user unless a prefix is given — routes must carry one so page-load GETs cannot block a POST. */
final class ThrottleIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_limit_routes_keep_their_own_bucket_and_still_enforce_it(): void
    {
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        app(InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd']);
        $token = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);

        // A page-load style burst on 60/min list routes …
        for ($i = 0; $i < 12; $i++) { $this->getJson('/api/reseller/notifications/templates')->assertStatus(200); }
        $this->getJson('/api/reseller/whatsapp/settings')->assertStatus(200);
        // … must not consume the bucket of a 5/min write route.
        $this->putJson('/api/reseller/whatsapp/settings', [])->assertStatus(422);
        $this->postJson('/api/reseller/notifications/preview', ['event' => 'bogus'])->assertStatus(422);

        // The write route still enforces its own limit.
        for ($i = 0; $i < 4; $i++) { $this->putJson('/api/reseller/whatsapp/settings', [])->assertStatus(422); }
        $this->putJson('/api/reseller/whatsapp/settings', [])->assertStatus(429);
        // … and the list routes keep working afterwards.
        $this->getJson('/api/reseller/notifications/templates')->assertStatus(200);

        // Every numeric throttle in the API route file carries a prefix.
        $routes = file_get_contents(base_path('routes/api.php'));
        $this->assertSame(0, preg_match_all('/throttle:\d+,\d+[\'"]/', $routes));
        $this->assertGreaterThan(100, preg_match_all('/throttle:\d+,\d+,[a-z0-9_]+[\'"]/', $routes));
    }
}
