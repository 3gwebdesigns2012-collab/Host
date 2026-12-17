<?php
namespace Tests\Feature;

use App\Support\BrandingAssets;
use App\Support\HotspotTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class HotspotTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_exposes_fifty_five_distinct_templates_across_eleven_layouts(): void
    {
        $all = HotspotTemplates::all();
        self::assertCount(55, $all);
        self::assertCount(55, array_unique(array_column($all, 'id')));
        self::assertCount(11, array_unique(array_column($all, 'layout')));
        self::assertContains('store-blue', array_column($all, 'id'), 'the price-first bundle store layout is part of the library');
        foreach ($all as $template) {
            self::assertFileExists(resource_path('views/hotspot/layouts/' . $template['layout'] . '.blade.php'), 'Missing layout view for ' . $template['id']);
            self::assertTrue(view()->exists('hotspot.layouts.' . $template['layout']));
        }
    }

    public function test_branding_is_sanitised_and_unknown_keys_dropped(): void
    {
        $clean = HotspotTemplates::sanitiseBranding([
            'template' => 'night-violet', 'business_name' => '<b>Kahawa</b> WiFi', 'phone' => '+254700123456', 'email' => 'nope',
            'primary' => 'javascript:alert(1)', 'accent' => '#FFD315', 'logo_url' => 'data:text/html,x', 'rogue' => 'x',
        ]);
        self::assertSame('night-violet', $clean['template']);
        self::assertSame('Kahawa WiFi', $clean['business_name']);
        self::assertSame('+254700123456', $clean['phone']);
        self::assertArrayNotHasKey('primary', $clean, 'Non-hex colours must be dropped');
        self::assertSame('#FFD315', $clean['accent']);
        self::assertArrayNotHasKey('logo_url', $clean, 'data: URLs must be rejected');
        self::assertArrayNotHasKey('rogue', $clean);
    }

    public function test_every_template_has_a_poster_the_reseller_gallery_can_show(): void
    {
        $all = HotspotTemplates::all();
        foreach ($all as $template) {
            self::assertArrayHasKey('image', $template, $template['id'].' has no gallery image');
            self::assertSame('/assets/hotspot-themes/'.$template['id'].'.svg', $template['image']);
            self::assertFileExists(public_path($template['image']), 'Missing poster for '.$template['id'].' — run scripts/generate_hotspot_theme_previews.py');
            $svg = (string)file_get_contents(public_path($template['image']));
            self::assertStringStartsWith('<svg', $svg, $template['id']);
            self::assertStringContainsString('viewBox="0 0 400 500"', $svg, $template['id']);
        }
        self::assertCount(55, glob(public_path('assets/hotspot-themes/*.svg')), 'one poster per template, no strays');
    }

    public function test_the_reseller_template_gallery_payload_carries_each_poster(): void
    {
        [$token] = $this->resellerWithSalesPoint();
        $templates = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/reseller/hotspot-templates')->assertOk()->json('templates');
        self::assertCount(55, $templates);
        self::assertSame(['classic-blue'], array_column(array_slice($templates, 0, 1), 'id'));
        foreach ($templates as $template) {
            self::assertFileExists(public_path((string)$template['image']), $template['id']);
            self::assertContains($template['layout'], array_keys(HotspotTemplates::LAYOUTS), true, $template['id']);
            self::assertArrayHasKey($template['skin'], HotspotTemplates::SKINS, $template['id']);
            self::assertSame($template['layout'].'-'.$template['skin'], $template['id']);
        }
    }

    public function test_a_portal_preview_may_be_framed_by_the_console_but_no_other_page_may(): void
    {
        // The reseller console shows a theme live in an iframe; DENY + frame-ancestors 'none' used to break it.
        $preview = $this->get('/hotspot/preview/classic-blue')->assertOk();
        self::assertSame('SAMEORIGIN', $preview->headers->get('X-Frame-Options'));
        self::assertStringContainsString("frame-ancestors 'self'", (string)$preview->headers->get('Content-Security-Policy'));

        foreach (['/', '/dashboard', '/admin', '/client/dashboard'] as $path) {
            $page = $this->get($path)->assertOk();
            self::assertSame('DENY', $page->headers->get('X-Frame-Options'), $path);
            self::assertStringContainsString("frame-ancestors 'none'", (string)$page->headers->get('Content-Security-Policy'), $path);
        }
    }

    public function test_the_portal_carries_its_skin_palette_and_the_how_it_works_strip(): void
    {
        foreach (['classic-blue' => 'skin-blue', 'night-violet' => 'skin-violet', 'hotel-sunset' => 'skin-sunset'] as $id => $skinClass) {
            $html = (string)$this->get('/hotspot/preview/'.$id)->assertOk()->getContent();
            self::assertStringContainsString($skinClass, $html, $id);
            self::assertStringContainsString('class="hs-trust"', $html, $id);
            self::assertStringContainsString('Pay on <span class="hs-nowrap">M-Pesa</span>', $html, $id);
            self::assertStringContainsString('class="hs-logo"', $html, $id);
            self::assertStringContainsString('--hs-primary:', $html, $id);
        }
    }

    public function test_preview_renders_every_template_with_sample_brand(): void
    {
        foreach (HotspotTemplates::all() as $template) {
            $response = $this->get('/hotspot/preview/' . $template['id'] . '?business_name=Kahawa%20WiFi&phone=%2B254700123456&primary=%230754e8&accent=%23ffd315');
            $response->assertOk();
            self::assertStringContainsString('tpl-' . $template['layout'], $response->getContent());
            self::assertStringContainsString('Kahawa WiFi', $response->getContent());
            self::assertStringContainsString('/assets/portal/hotspot.js', $response->getContent());
            self::assertStringNotContainsString('onclick=', $response->getContent());
        }
        $this->get('/hotspot/preview/does-not-exist')->assertNotFound();
    }
    private function resellerWithSalesPoint(): array
    {
        $userId = DB::table('users')->insertGetId(['name' => 'Reseller', 'email' => 'res@netbill.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $resellerId = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseller_members')->insert(['reseller_id' => $resellerId, 'user_id' => $userId, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => now(), 'updated_at' => now()]);
        $pointId = DB::table('sales_points')->insertGetId(['reseller_id' => $resellerId, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        return [\App\Models\User::find($userId)->createToken('test')->plainTextToken, $pointId];
    }

    public function test_reseller_can_brand_and_upload_a_logo_for_a_sales_point_and_the_portal_renders_it(): void
    {
        Storage::fake(BrandingAssets::DISK);
        [$token, $pointId] = $this->resellerWithSalesPoint();
        $this->withHeader('Authorization', 'Bearer ' . $token);

        $this->putJson("/api/reseller/sales-points/{$pointId}/branding", ['branding' => ['template' => 'night-violet', 'business_name' => 'Kahawa WiFi', 'phone' => '+254700123456', 'email' => 'hi@kahawa.co.ke', 'primary' => '#123456', 'rogue' => 'x']])
            ->assertStatus(200)->assertJsonPath('branding.template', 'night-violet')->assertJsonPath('portal_url', '/connect/kahawa-stage');
        $stored = json_decode((string)DB::table('sales_points')->where('id', $pointId)->value('branding'), true);
        self::assertArrayNotHasKey('rogue', $stored);
        self::assertSame('Kahawa WiFi', $stored['business_name']);

        $upload = $this->post("/api/reseller/sales-points/{$pointId}/logo", ['logo' => UploadedFile::fake()->image('logo.png', 240, 80)]);
        $upload->assertStatus(201);
        $logoUrl = $upload->json('logo_url');
        self::assertMatchesRegularExpression('#^/branding/sp\d+-[a-z0-9]{12}\.png$#', $logoUrl);

        // Non-images and oversize files are rejected (JSON validation errors when the client asks for JSON).
        $this->withHeader('Accept', 'application/json')->post("/api/reseller/sales-points/{$pointId}/logo", ['logo' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml')])->assertStatus(422);
        $this->withHeader('Accept', 'application/json')->post("/api/reseller/sales-points/{$pointId}/logo", ['logo' => UploadedFile::fake()->image('big.png', 10, 10)->size(600)])->assertStatus(422);
        $this->withHeader('Accept', 'application/json')->post("/api/reseller/sales-points/{$pointId}/logo", [])->assertStatus(422);

        // The public logo route streams the stored file and rejects path tricks.
        $file = basename($logoUrl);
        Storage::disk(BrandingAssets::DISK)->put(BrandingAssets::DIR . '/' . $file, 'png-bytes');
        $this->get('/branding/' . $file)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/branding/../../.env')->assertNotFound();
        $this->get('/branding/sp1-notavalidname.php')->assertNotFound();

        // The portal for that sales point renders the chosen template with the brand.
        $portal = $this->get('/connect/kahawa-stage')->assertOk();
        $portal->assertSee('tpl-night', false)->assertSee('Kahawa WiFi')->assertSee($logoUrl, false);
        $this->get('/connect/unknown-place')->assertNotFound();
    }

    public function test_reseller_can_upload_a_header_banner_and_the_portal_renders_it_behind_the_brand(): void
    {
        Storage::fake(BrandingAssets::DISK);
        [$token, $pointId] = $this->resellerWithSalesPoint();
        $this->withHeader('Authorization', 'Bearer ' . $token);

        $upload = $this->post("/api/reseller/sales-points/{$pointId}/banner", ['banner' => UploadedFile::fake()->image('banner.jpg', 1600, 600)]);
        $upload->assertStatus(201);
        $bannerUrl = $upload->json('banner_url');
        self::assertMatchesRegularExpression('#^/branding/bn\d+-[a-z0-9]{12}\.jpg$#', $bannerUrl);
        $stored = json_decode((string)DB::table('sales_points')->where('id', $pointId)->value('branding'), true);
        self::assertSame($bannerUrl, $stored['banner_url']);

        // Non-images, oversize files and a missing file are rejected.
        $this->withHeader('Accept', 'application/json')->post("/api/reseller/sales-points/{$pointId}/banner", ['banner' => UploadedFile::fake()->create('evil.svg', 10, 'image/svg+xml')])->assertStatus(422);
        $this->withHeader('Accept', 'application/json')->post("/api/reseller/sales-points/{$pointId}/banner", ['banner' => UploadedFile::fake()->image('big.jpg', 10, 10)->size(2000)])->assertStatus(422);
        $this->withHeader('Accept', 'application/json')->post("/api/reseller/sales-points/{$pointId}/banner", [])->assertStatus(422);

        // The portal and the console's live preview both show the banner; the logo stays separate.
        $this->get('/connect/kahawa-stage')->assertOk()->assertSee('class="hs-banner"', false)->assertSee($bannerUrl, false)->assertSee('class="hs-logo"', false);
        $this->get('/hotspot/preview/classic-blue?banner_url='.urlencode($bannerUrl))->assertOk()->assertSee('class="hs-banner"', false);
        $this->get('/hotspot/preview/classic-blue')->assertOk()->assertDontSee('class="hs-banner"', false);
    }
}
