<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Remitova\RemitovaIspClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemitovaIspClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_request_signs_the_exact_path_and_body_and_sends_idempotency_key(): void
    {
        $secret = 'test-only-remitova-isp-secret-which-is-not-production';
        Config::set('services.remitova_isp.base_url', 'https://isp.example.test/isp');
        Config::set('services.remitova_isp.shared_secret', $secret);
        Http::fake([
            'https://isp.example.test/isp/api/internal/remitova/v1/reseller-plan-fulfillments' => Http::response([
                'ok' => true, 'data' => ['main_transaction_id' => 91, 'replayed' => false],
            ]),
        ]);

        $payload = ['main_transaction_id' => 91, 'plan_code' => 'starter'];
        $response = app(RemitovaIspClient::class)->fulfillResellerPlan($payload, 'remitova-isp-tx-91');

        $this->assertSame(91, $response['data']['main_transaction_id']);
        Http::assertSent(function (ClientRequest $request) use ($secret, $payload): bool {
            $timestamp = (string) $request->header('X-Remitova-Timestamp')[0];
            $path = '/api/internal/remitova/v1/reseller-plan-fulfillments';
            $idempotencyKey = (string) $request->header('Idempotency-Key')[0];
            $expected = hash_hmac('sha256', $timestamp."\nPOST\n".$path."\n".$idempotencyKey."\n".$request->body(), $secret);
            return $request->url() === 'https://isp.example.test/isp'.$path
                && hash_equals($expected, (string) $request->header('X-Remitova-Signature')[0])
                && $request->header('Idempotency-Key')[0] === 'remitova-isp-tx-91'
                && json_decode($request->body(), true) === $payload;
        });
    }

}
