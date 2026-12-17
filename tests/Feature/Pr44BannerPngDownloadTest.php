<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentProfile;
use App\Models\User;
use Database\Seeders\BannerTemplatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr44BannerPngDownloadTest extends TestCase
{
    use RefreshDatabase;

    /** Valid 16x16 RGB PNG (277 bytes). */
    private const SAMPLE_PNG_B64 = 'iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAABGdBTUEAALGPC/xhBQAAACBjSFJNAAB6JgAAgIQAAPoAAACA6AAAdTAAAOpgAAA6mAAAF3CculE8AAAABmJLR0QA/wD/AP+gvaeTAAAAB3RJTUUH6gwGFTkQkk7c3AAAABlJREFUKM9jvKOmxkAKYCJJ9aiGUQ1DSgMAvSMBSJbrbCcAAAAldEVYdGRhdGU6Y3JlYXRlADIwMjYtMTItMDZUMjE6NTc6MTYrMDA6MDA8JveWAAAAJXRFWHRkYXRlOm1vZGlmeQAyMDI2LTEyLTA2VDIxOjU3OjE2KzAwOjAwTXtPKgAAAABJRU5ErkJggg==';

    /** Valid 16x16 JPEG (287 bytes). */
    private const SAMPLE_JPG_B64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAUDBAQEAwUEBAQFBQUGBwwIBwcHBw8LCwkMEQ8SEhEPERETFhwXExQaFRERGCEYGh0dHx8fExciJCIeJBweHx7/2wBDAQUFBQcGBw4ICA4eFBEUHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh7/wAARCAAQABADASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAj/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAABAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCUQFAd/9k=';

    private function makeVerifiedAgent(string $suffix = 'BNR1'): array
    {
        $user = User::query()->create([
            'name' => 'Agent '.$suffix,
            'email' => 'agent-'.strtolower($suffix).'-'.Str::random(5).'@example.test',
            'phone' => '+25471255'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
            'county' => 'Nairobi',
            'role' => 'sales_agent',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $profile = SalesAgentProfile::query()->create([
            'user_id' => $user->id,
            'agent_code' => 'SA-'.strtoupper($suffix),
            'referral_code' => 'KAD'.strtoupper($suffix),
            'mpesa_number' => '0712345100',
            'status' => 'active',
            'kyc_status' => 'approved',
            'verification_gate_status' => 'verified',
        ]);

        return [$user, $profile];
    }

    public function test_banners_page_uses_relative_same_origin_urls_and_mobile_safe_png_exporter(): void
    {
        $this->seed(BannerTemplatesSeeder::class);
        [$user, $agent] = $this->makeVerifiedAgent('LEON12');
        $tpl = SalesAgentBannerTemplate::query()->where('slug', 'ig-portrait-growth')->firstOrFail();

        $html = $this->actingAs($user)
            ->get(route('sales-agent.banners'))
            ->assertOk()
            ->getContent();

        $expectedSvgRel = '/portal/sales-agent/banners/'.$tpl->id.'/svg';
        $expectedPngRel = '/portal/sales-agent/banners/'.$tpl->id.'/png';

        // Relative URLs prevent Mixed Content fetch() blocks behind reverse proxies / host variations.
        $this->assertStringContainsString('data-base-url="'.$expectedSvgRel.'"', $html);
        $this->assertStringContainsString('data-png-url="'.$expectedPngRel.'"', $html);
        $this->assertDoesNotMatchRegularExpression('/data-base-url="https?:\/\//i', $html);
        $this->assertDoesNotMatchRegularExpression('/data-png-url="https?:\/\//i', $html);

        // Banner images opt out of duplicate floating watermark overlay & allow mobile Save Image.
        $this->assertStringContainsString('data-no-watermark="1"', $html);
        $this->assertStringContainsString('data-allow-download="1"', $html);

        // Multi-tier exporter + server attachment form + visible toast + mobile Save/Share modal.
        $this->assertStringContainsString('id="kad-banner-dl-form"', $html);
        $this->assertStringContainsString('id="kad-banner-toast"', $html);
        $this->assertStringContainsString('id="kad-banner-modal"', $html);
        $this->assertStringContainsString('BLOB_REVOKE_MS = 120000', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('kadExportBannerPngFromBtn', $html);
        $this->assertStringContainsString('ig-portrait-growth-'.strtolower($agent->referral_code).'.png', $html);

        // Media guard script explicitly allows elements tagged with data-allow-download="1".
        $guardJs = file_get_contents(public_path('js/kad-media-guard.js'));
        $this->assertIsString($guardJs);
        $this->assertStringContainsString('allowDownload', $guardJs);
    }

    public function test_post_banner_png_streams_genuine_png_attachment_and_increments_counter(): void
    {
        $this->seed(BannerTemplatesSeeder::class);
        [$user, $agent] = $this->makeVerifiedAgent('PNG1');
        $tpl = SalesAgentBannerTemplate::query()->where('slug', 'ig-portrait-growth')->firstOrFail();
        $before = (int) $tpl->downloads_count;

        $pngBytes = base64_decode(self::SAMPLE_PNG_B64, true);
        $this->assertIsString($pngBytes);

        $upload = UploadedFile::fake()->createWithContent('banner.png', $pngBytes);

        $resp = $this->actingAs($user)->post(
            route('sales-agent.banners.png.download', $tpl),
            ['image' => $upload]
        );

        $resp->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $disposition = (string) $resp->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment;', $disposition);
        $this->assertStringContainsString('ig-portrait-growth-'.strtolower($agent->referral_code).'.png', $disposition);
        $this->assertSame($pngBytes, $resp->getContent());
        $this->assertSame($before + 1, (int) $tpl->fresh()->downloads_count);
    }

    public function test_post_banner_png_accepts_base64_jpeg_and_track_only_beacon(): void
    {
        $this->seed(BannerTemplatesSeeder::class);
        [$user, $agent] = $this->makeVerifiedAgent('JPG2');
        $tpl = SalesAgentBannerTemplate::query()->where('slug', 'wa-status-remitova')->firstOrFail();
        $before = (int) $tpl->downloads_count;

        $jpgBytes = base64_decode(self::SAMPLE_JPG_B64, true);
        $this->assertIsString($jpgBytes);

        $resp = $this->actingAs($user)->post(
            route('sales-agent.banners.png.download', $tpl),
            ['image_base64' => 'data:image/jpeg;base64,'.self::SAMPLE_JPG_B64]
        );

        $resp->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString(
            'wa-status-remitova-'.strtolower($agent->referral_code).'.jpg',
            (string) $resp->headers->get('Content-Disposition')
        );
        $this->assertSame($jpgBytes, $resp->getContent());
        $this->assertSame($before + 1, (int) $tpl->fresh()->downloads_count);

        // Lightweight analytics-only increment for client-side blob downloads
        $this->actingAs($user)
            ->post(route('sales-agent.banners.png.download', $tpl), ['track_only' => '1'])
            ->assertNoContent();

        $this->assertSame($before + 2, (int) $tpl->fresh()->downloads_count);
    }

    public function test_post_banner_png_rejects_invalid_or_xss_payloads(): void
    {
        $this->seed(BannerTemplatesSeeder::class);
        [$user] = $this->makeVerifiedAgent('SEC3');
        $tpl = SalesAgentBannerTemplate::query()->where('slug', 'fb-square-technology')->firstOrFail();
        $before = (int) $tpl->downloads_count;

        // SVG/HTML payload disguised as PNG file must be rejected with 422
        $evil = UploadedFile::fake()->createWithContent(
            'evil.png',
            str_repeat('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>', 4)
        );
        $this->actingAs($user)
            ->postJson(route('sales-agent.banners.png.download', $tpl), ['image' => $evil])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Fake PNG magic header with corrupt body must be rejected with 422
        $fakePng = UploadedFile::fake()->createWithContent(
            'fake.png',
            "\x89PNG\r\n\x1a\n".str_repeat('not-a-real-png-chunk', 10)
        );
        $this->actingAs($user)
            ->postJson(route('sales-agent.banners.png.download', $tpl), ['image' => $fakePng])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        // Empty request must be rejected with 422
        $this->actingAs($user)
            ->postJson(route('sales-agent.banners.png.download', $tpl), [])
            ->assertStatus(422);

        $this->assertSame($before, (int) $tpl->fresh()->downloads_count);
    }

    public function test_get_banner_png_fallback_streams_download_and_enforces_agent_access(): void
    {
        $this->seed(BannerTemplatesSeeder::class);
        [$agentUser] = $this->makeVerifiedAgent('GET4');
        $buyer = User::query()->create([
            'name' => 'Regular Buyer',
            'email' => 'buyer-'.Str::random(5).'@example.test',
            'phone' => '+254711998877',
            'county' => 'Nairobi',
            'role' => 'user',
            'password' => Hash::make('SecretPass123!'),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $tpl = SalesAgentBannerTemplate::query()->where('slug', 'fb-square-technology')->firstOrFail();

        // Guest redirected to login
        $this->get(route('sales-agent.banners.png', $tpl))->assertRedirect();

        // Non-agent gets 403 on both GET and POST
        $this->actingAs($buyer)->get(route('sales-agent.banners.png', $tpl))->assertStatus(403);
        $this->actingAs($buyer)->post(route('sales-agent.banners.png.download', $tpl), ['track_only' => '1'])->assertStatus(403);

        // Approved agent gets a valid downloadable PNG (if host has Imagick/rsvg/convert) or graceful SVG attachment
        $before = (int) $tpl->downloads_count;
        $resp = $this->actingAs($agentUser)->get(route('sales-agent.banners.png', $tpl));
        $resp->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $ct = (string) $resp->headers->get('Content-Type');
        $disp = (string) $resp->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment;', $disp);

        if ($ct === 'image/png') {
            $this->assertTrue(str_starts_with($resp->getContent(), "\x89PNG\r\n\x1a\n"));
        } else {
            $this->assertSame('image/svg+xml; charset=UTF-8', $ct);
            $this->assertStringContainsString('<svg', $resp->getContent());
        }

        $this->assertSame($before + 1, (int) $tpl->fresh()->downloads_count);
    }
}
