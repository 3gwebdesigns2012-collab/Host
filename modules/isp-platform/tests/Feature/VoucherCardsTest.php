<?php
namespace Tests\Feature;

use App\Services\Billing\InvoiceService;
use App\Services\Vouchers\VoucherCardSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class VoucherCardsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string,int> */
    private array $ids = [];
    private string $ownerToken = '';
    private string $agentToken = '';

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode([]), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
        $package = DB::table('internet_packages')->insertGetId(['reseller_id' => $reseller, 'name' => 'Daily 10M', 'speed_mbps' => 10, 'price_minor' => 11600, 'currency' => 'KES', 'validity_minutes' => 1440, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->ids = ['reseller' => $reseller, 'package' => $package];
        app(InvoiceService::class)->updateSettings($reseller, ['business_name' => 'Kahawa WiFi Ltd', 'support_phone' => '0700 123 456']);
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_json_generation_still_returns_codes_once_with_price_and_validity(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 3]);
        $this->assertSame(201, $r->status(), $r->content());
        $body = $r->json();
        $this->assertCount(3, $body['vouchers']);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{14}$/', $body['vouchers'][0]['code']);
        $this->assertSame(11600, $body['vouchers'][0]['price_minor']);
        $this->assertSame(1440, $body['vouchers'][0]['validity_minutes']);
        $this->assertSame('issued', DB::table('internet_vouchers')->where('reseller_id', $this->ids['reseller'])->value('status'));
        $this->assertSame(3, DB::table('internet_vouchers')->where('reseller_id', $this->ids['reseller'])->count());
    }

    public function test_pdf_generation_streams_a_scratch_card_sheet_with_the_codes(): void
    {
        $r = $this->as($this->ownerToken)->post('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 14, 'format' => 'pdf'], ['Accept' => 'application/pdf']);
        $this->assertSame(201, $r->status(), substr($r->content(), 0, 300));
        $this->assertStringStartsWith('application/pdf', (string)$r->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment; filename="voucher-cards.pdf"', (string)$r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string)$r->headers->get('Cache-Control'));
        $pdf = $r->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        // 14 cards → 2 pages
        $this->assertSame(2, preg_match_all('#/Type /Page[^s]#', $pdf));
        $this->assertSame(1, preg_match_all('#/Type /Pages /Kids \[.*?\] /Count 2#', $pdf));
        // Every printed code (4-4-4-2 groups) hashes to exactly one stored voucher hash, and vice versa
        preg_match_all('#\(([A-Z2-9]{4} [A-Z2-9]{4} [A-Z2-9]{4} [A-Z2-9]{2})\) Tj#', $pdf, $m);
        $printed = array_map(static fn($c) => hash_hmac('sha256', str_replace(' ', '', $c), (string)config('app.key')), $m[1]);
        $stored = DB::table('internet_vouchers')->where('reseller_id', $this->ids['reseller'])->orderBy('code_hash')->pluck('code_hash')->all();
        sort($printed);
        $this->assertCount(14, $printed);
        $this->assertEqualsCanonicalizing($stored, $printed, 'printed codes must match stored hashes one-to-one');
        $this->assertSame(14, DB::table('internet_vouchers')->where('reseller_id', $this->ids['reseller'])->count());
        $this->assertStringContainsString('KAHAWA WIFI LTD', $pdf);
        $this->assertStringContainsString('0700 123 456', $pdf);
        $this->assertStringContainsString('Daily 10M', $pdf);
        $this->assertStringContainsString('1 day', $pdf);
        $this->assertStringContainsString('KES 116.00', $pdf);
    }

    public function test_agent_can_issue_but_viewer_cannot_and_guests_are_rejected(): void
    {
        // Agents sell vouchers in the field, so issuance (JSON and PDF) is an operator-level action
        $r = $this->as($this->agentToken)->post('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'format' => 'pdf'], ['Accept' => 'application/pdf']);
        $this->assertSame(201, $r->status(), substr($r->content(), 0, 200));
        $this->assertStringStartsWith('%PDF-1.4', $r->getContent());
        $this->assertSame(1, DB::table('internet_vouchers')->count());

        $viewer = DB::table('users')->insertGetId(['name' => 'Viewer', 'email' => 'viewer@kahawa.test', 'phone' => '+254700000003', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseller_members')->insert(['reseller_id' => $this->ids['reseller'], 'user_id' => $viewer, 'role' => 'viewer', 'permissions' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
        $viewerToken = \App\Models\User::find($viewer)->createToken('viewer')->plainTextToken;
        $r = $this->as($viewerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'format' => 'pdf']);
        $this->assertSame(403, $r->status(), $r->content());

        $r = $this->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1]);
        $this->assertContains($r->status(), [401, 403], $r->content()); // unauthenticated: rejected by the reseller-role middleware
        $this->assertSame(1, DB::table('internet_vouchers')->count());
    }

    public function test_invalid_format_and_bad_quantity_are_rejected(): void
    {
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 1, 'format' => 'png']);
        $this->assertSame(422, $r->status(), $r->content());
        $r = $this->as($this->ownerToken)->postJson('/api/reseller/vouchers', ['package_id' => $this->ids['package'], 'quantity' => 101]);
        $this->assertSame(422, $r->status(), $r->content());
        $this->assertSame(0, DB::table('internet_vouchers')->count());
    }

    public function test_sheet_paginator_and_text_wrapping_are_deterministic(): void
    {
        $sheet = new VoucherCardSheet();
        $cards = [];
        for ($i = 0; $i < 13; $i++) { $cards[] = ['code' => str_repeat('A', 14), 'package' => 'Hourly'.str_repeat('x', 60), 'expires_at' => '2027-01-31 23:59:59', 'price_minor' => 50, 'validity_minutes' => 60]; }
        $pdf = $sheet->render($cards, 'Brand', '0700 000 000');
        $this->assertSame(2, preg_match_all('#/Type /Page[^s]#', $pdf));
        $this->assertSame(13, substr_count($pdf, 'Use before 31 Jan 2027'));
        $this->assertStringContainsString('1 hour', $pdf);
        $this->assertStringContainsString('KES 0.50', $pdf);
        $this->assertStringContainsString('Hourlyxxx', $pdf);
        $this->assertSame(13, substr_count($pdf, '...')); // long package name clipped
        $this->assertSame(13, substr_count($pdf, 'SCRATCH HERE'));
        $single = $sheet->render([['code' => 'ABCDEFGHJKLMNP', 'package' => 'Daily', 'expires_at' => null, 'price_minor' => 100, 'validity_minutes' => 1440]], 'Brand', '');
        $this->assertSame(1, preg_match_all('#/Type /Page[^s]#', $single));
    }
}
