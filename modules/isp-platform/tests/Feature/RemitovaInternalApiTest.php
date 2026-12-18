<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RemitovaInternalApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.remitova.shared_secret', 'module-test-shared-secret-for-remitova-hmac');
    }

    public function test_internal_api_rejects_missing_or_invalid_signature(): void
    {
        $this->getJson('/api/internal/remitova/v1/health')->assertUnauthorized();

        $this->withHeaders([
            'X-Remitova-Timestamp' => (string) now()->timestamp,
            'X-Remitova-Signature' => str_repeat('a', 64),
        ])->getJson('/api/internal/remitova/v1/health')->assertUnauthorized();
    }

    public function test_signed_admin_sso_request_creates_a_single_use_remote_ticket(): void
    {
        $uri = '/api/internal/remitova/v1/sso-tickets';
        $payload = [
            'main_user_id' => 501,
            'name' => 'Remitova Operator',
            'email' => 'operator@example.test',
            'phone' => null,
            'role' => 'main_admin',
            'email_verified_at' => null,
            'purpose' => 'admin_console',
        ];
        $response = $this->signedPost($uri, $payload, 'remitova-sso-admin-test-501');
        $response->assertOk()->assertJsonPath('ok', true)->assertJsonPath('data.expires_in', 90);
        $ticket = (string) $response->json('data.ticket');
        $this->assertSame(64, strlen($ticket));
        $this->assertDatabaseHas('main_sso_tickets', [
            'ticket_hash' => hash('sha256', $ticket),
            'main_user_id' => 501,
            'main_email' => 'operator@example.test',
            'purpose' => 'admin_console',
            'consumed_at' => null,
        ]);
        $retry = $this->signedPost($uri, $payload, 'remitova-sso-admin-test-501');
        $retry->assertOk()->assertJsonPath('data.ticket', $ticket);
        $this->assertDatabaseCount('main_sso_tickets', 1);

        $this->post('/sso/consume', ['ticket' => $ticket])->assertOk()
            ->assertSee('Continue to the ISP control centre')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post('/sso/consume', ['ticket' => $ticket])->assertForbidden();
    }

    private function signedPost(string $uri, array $payload, string $idempotencyKey)
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $canonical = $timestamp."\nPOST\n".$uri."\n".$idempotencyKey."\n".$body;
        $signature = hash_hmac('sha256', $canonical, (string) config('services.remitova.shared_secret'));

        return $this->call('POST', $uri, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
            'HTTP_X_REMITOVA_TIMESTAMP' => $timestamp,
            'HTTP_X_REMITOVA_SIGNATURE' => $signature,
        ], $body);
    }
}
