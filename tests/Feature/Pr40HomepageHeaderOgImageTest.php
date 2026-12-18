<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\SeoSetting;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SeoSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Pr40HomepageHeaderOgImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_high_res_homepage_header_og_image_asset_exists_and_is_large_opengraph_ratio(): void
    {
        $path = public_path('images/remitova-og.jpg');
        $this->assertFileExists($path);

        $info = @getimagesize($path);
        $this->assertNotFalse($info, 'OG image must be a valid readable image.');
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame(2400, $info[0], 'Expected 2x Retina 2400px OG image width.');
        $this->assertSame(1260, $info[1], 'Expected 2x Retina 1260px OG image height.');
        $this->assertLessThan(900 * 1024, filesize($path), 'OG image should stay fast/light for WhatsApp & social crawlers.');
    }

    public function test_seo_seeder_seeds_homepage_header_og_image_and_preserves_custom_uploads(): void
    {
        // Legacy fallback value should upgrade automatically
        Setting::setValue('seo.default_og_image', '/images/hero-banner.jpg', 'seo', 'string');
        $this->seed(SeoSettingsSeeder::class);

        $this->assertSame('/images/remitova-og.jpg', Setting::getValue('seo.default_og_image'));
        $homeSeo = SeoSetting::query()->where('key', 'home')->firstOrFail();
        $this->assertSame('/images/remitova-og.jpg', $homeSeo->og_image);

        // Custom admin-uploaded OG image must be preserved across re-seeds
        Setting::setValue('seo.default_og_image', '/uploads/seo/custom-brand.jpg', 'seo', 'string');
        $homeSeo->update(['og_image' => '/uploads/seo/custom-home.jpg']);
        $this->seed(SeoSettingsSeeder::class);

        $this->assertSame('/uploads/seo/custom-brand.jpg', Setting::getValue('seo.default_og_image'));
        $this->assertSame('/uploads/seo/custom-home.jpg', $homeSeo->fresh()->og_image);
    }

    public function test_homepage_and_admin_seo_console_expose_seeded_og_image_and_twitter_large_card(): void
    {
        $this->seed(SeoSettingsSeeder::class);

        $this->get('/')
            ->assertOk()
            ->assertSee('/images/remitova-og.jpg', false)
            ->assertSee('<meta property="og:image:width" content="2400">', false)
            ->assertSee('<meta property="og:image:height" content="1260">', false)
            ->assertSee('<meta property="og:image:type" content="image/jpeg">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="twitter:image" content="', false);

        $admin = User::query()->create([
            'tenant_id' => 1,
            'name' => 'PR40 Admin',
            'email' => 'pr40.admin@example.com',
            'phone' => '+254798000040',
            'role' => 'admin',
            'is_global_super_admin' => true,
            'is_verified' => true,
            'otp_verified_at' => now(),
            'account_verified_at' => now(),
            'email_verified_at' => now(),
            'must_change_password' => false,
            'must_confirm_otp_on_first_login' => false,
            'password' => Hash::make('SecretPass!2026'),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.settings.seo'))
            ->assertOk()
            ->assertSee('/images/remitova-og.jpg');
    }
}
