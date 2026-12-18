<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Services\IspResellerProvisioningService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RemitovaIspWorkspaceLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_remitova_portal_uses_main_login_and_payment_flow_for_isp(): void
    {
        $client = $this->makeUser('isp-client@example.test');

        $this->actingAs($client)->get('/portal/isp')->assertOk()
            ->assertSee('Your Remitova ISP account')
            ->assertSee('Use your Remitova login')
            ->assertSee('Choose an internet package')
            ->assertDontSee('/isp/packages')
            ->assertDontSee('/isp/register')
            ->assertDontSee('/isp/login')
            ->assertDontSee('/isp/dashboard');
    }

    public function test_only_the_main_account_owner_can_retrieve_a_paid_isp_session_token(): void
    {
        $owner = $this->makeUser('isp-owner@example.test');
        $other = $this->makeUser('isp-other@example.test');
        $secret = 'opaque-isp-session-secret-64-character-value-0000000000000000';
        $reference = 'RMV-TX-ISP-ACCESS-TEST';

        Config::set('services.remitova_isp.base_url', 'https://isp.example.test/isp');
        Config::set('services.remitova_isp.shared_secret', 'test-isp-hmac-shared-secret-with-enough-entropy');
        Http::fake([
            'https://isp.example.test/isp/api/internal/remitova/v1/customer-bundle-access' => Http::response([
                'ok' => true, 'data' => ['active' => true],
            ]),
        ]);

        $transaction = Transaction::query()->create([
            'tenant_id' => 1,
            'user_id' => $owner->id,
            'gateway' => 'mpesa',
            'purpose' => 'isp_package',
            'amount' => 250,
            'currency' => 'KES',
            'reference' => $reference,
            'status' => 'success',
            'metadata_json' => [
                'isp_reseller_id' => 10,
                'isp_client_id' => 20,
                'isp_session_token_encrypted' => Crypt::encryptString($secret),
            ],
            'paid_at' => now(),
        ]);
        $this->actingAs($other)->postJson('/portal/isp/access/'.$reference)->assertNotFound();
        $this->actingAs($owner)->postJson('/portal/isp/access/'.$reference)
            ->assertOk()->assertExactJson(['session_token' => $secret]);
    }

    public function test_verified_reseller_starts_a_signed_remote_sso_handoff(): void
    {
        $resellerUser = $this->makeUser('reseller@example.test');
        $resellerUser->forceFill(['email_verified_at' => now()])->save();
        $secret = 'test-isp-hmac-shared-secret-with-enough-entropy';
        Config::set('services.remitova_isp.base_url', 'https://isp.example.test/isp');
        Config::set('services.remitova_isp.public_url', 'https://isp.example.test/isp');
        Config::set('services.remitova_isp.shared_secret', $secret);
        Http::fake([
            'https://isp.example.test/isp/api/internal/remitova/v1/sso-tickets' => Http::response([
                'ok' => true,
                'data' => ['ticket' => str_repeat('A', 64), 'consume_url' => 'https://isp.example.test/isp/sso/consume'],
            ]),
            'https://isp.example.test/isp/api/internal/remitova/v1/portal-summary' => Http::response([
                'ok' => true,
                'data' => [
                    'reseller_workspace' => true,
                    'plans' => [], 'packages' => [], 'active_sessions' => [],
                ],
            ]),
        ]);

        $this->actingAs($resellerUser)->get('/portal/isp')->assertOk()
            ->assertSee('Open my reseller workspace');
        $this->actingAs($resellerUser)->post('/portal/isp/workspace')->assertOk()
            ->assertSee('Continue to ISP workspace')
            ->assertSee('https://isp.example.test/isp/sso/consume', false)
            ->assertHeader('Cache-Control', 'no-store, private');

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) use ($secret, $resellerUser): bool {
            $timestamp = (string) $request->header('X-Remitova-Timestamp')[0];
            $path = '/api/internal/remitova/v1/sso-tickets';
            $idempotencyKey = (string) $request->header('Idempotency-Key')[0];
            $expected = hash_hmac('sha256', $timestamp."\nPOST\n".$path."\n".$idempotencyKey."\n".$request->body(), $secret);
            $payload = $request->data();
            return $request->url() === 'https://isp.example.test/isp'.$path
                && hash_equals($expected, (string) $request->header('X-Remitova-Signature')[0])
                && (int) ($payload['main_user_id'] ?? 0) === (int) $resellerUser->id
                && ($payload['purpose'] ?? null) === 'reseller_console'
                && ($payload['email'] ?? null) === $resellerUser->email;
        });
    }

    public function test_public_isp_root_redirects_to_its_mounted_subpath(): void
    {
        $this->get('/isp')->assertRedirect('/portal/isp');
    }

    public function test_stale_paid_isp_transaction_cannot_provision_after_its_database_status_changes(): void
    {
        $owner = $this->makeUser('isp-stale-payment@example.test');
        $stalePaidTransaction = Transaction::query()->create([
            'tenant_id' => 1,
            'user_id' => $owner->id,
            'gateway' => 'mpesa',
            'purpose' => 'isp_reseller_plan',
            'amount' => 1200,
            'currency' => 'KES',
            'reference' => 'RMV-TX-ISP-STALE-TEST',
            'status' => 'success',
            'metadata_json' => ['isp_reseller_plan_id' => 42],
            'paid_at' => now(),
        ]);

        // Simulate a queued fulfillment holding an old success model after a
        // refund/failure transition was committed by another request.
        DB::table('transactions')->where('id', $stalePaidTransaction->id)->update([
            'status' => 'refunded', 'updated_at' => now(),
        ]);

        try {
            app(IspResellerProvisioningService::class)->fulfill($stalePaidTransaction);
            $this->fail('Stale paid transaction must not fulfill an ISP reseller plan.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertDatabaseMissing('isp_main_reseller_orders', [
            'main_transaction_id' => $stalePaidTransaction->id,
        ]);
    }

    public function test_confirmed_reseller_payment_is_relayed_with_a_stable_idempotency_key(): void
    {
        $owner = $this->makeUser('isp-paid-reseller@example.test');
        $owner->forceFill(['email_verified_at' => now()])->save();
        $transaction = Transaction::query()->create([
            'tenant_id' => 1, 'user_id' => $owner->id, 'gateway' => 'mpesa',
            'purpose' => 'isp_reseller_plan', 'amount' => 1200, 'currency' => 'KES',
            'reference' => 'RMV-TX-ISP-FULFILL-TEST', 'gateway_reference' => 'QWERTY123',
            'status' => 'success', 'metadata_json' => ['isp_reseller_plan_code' => 'starter_monthly'],
            'paid_at' => now(),
        ]);
        Config::set('services.remitova_isp.base_url', 'https://isp.example.test/isp');
        Config::set('services.remitova_isp.shared_secret', 'test-isp-hmac-shared-secret-with-enough-entropy');
        Http::fake([
            'https://isp.example.test/isp/api/internal/remitova/v1/reseller-plan-fulfillments' => Http::response([
                'ok' => true, 'data' => ['main_transaction_id' => $transaction->id, 'replayed' => false],
            ]),
        ]);

        app(IspResellerProvisioningService::class)->fulfill($transaction);

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) use ($transaction): bool {
            $body = $request->data();
            return $request->header('Idempotency-Key')[0] === 'remitova-isp-tx-'.$transaction->id
                && (int) ($body['main_transaction_id'] ?? 0) === (int) $transaction->id
                && ($body['plan_code'] ?? null) === 'starter_monthly'
                && ($body['currency'] ?? null) === 'KES';
        });
    }

    private function makeUser(string $email): User
    {
        return User::query()->create([
            'tenant_id' => 1,
            'name' => 'ISP Customer',
            'email' => $email,
            'password' => bcrypt('secret'),
            'role' => 'user',
        ]);
    }
}
