<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\AiProvider;
use App\Models\BulkCampaign;
use App\Models\EmailTrackingLog;
use App\Models\FormDraft;
use App\Models\NotificationTrigger;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentTranslationService;
use App\Services\EmailTrackingService;
use App\Support\BrandingConfig;
use Database\Seeders\AIProvidersSeeder;
use Database\Seeders\NotificationTriggersSeeder;
use Database\Seeders\ProfessionalPortalTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class Part6BrandingTrackingTriggersPwaTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'admin-'.Str::lower(Str::random(5)).'@kad.test',
            'phone' => '+254701'.random_int(100000, 999999),
            'password' => Hash::make('AdminPass123!'),
            'role' => 'admin',
            'account_verified_at' => now(),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
    }

    private function makeBuyer(): User
    {
        return User::query()->create([
            'name' => 'Wanjiku Buyer',
            'email' => 'buyer-'.Str::lower(Str::random(5)).'@kad.test',
            'phone' => '+254722'.random_int(100000, 999999),
            'password' => Hash::make('BuyerPass123!'),
            'role' => 'user',
            'county' => 'Nairobi',
            'account_verified_at' => now(),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);
    }

    public function test_brand_settings_drive_footer_contacts_socials_with_zero_hardcoded_phone(): void
    {
        $this->seed(NotificationTriggersSeeder::class);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.settings.brand'))->assertOk();
        $this->actingAs($admin)->post(route('admin.settings.brand.save'), [
            'brand__trade_name' => 'Custom Digital Systems KE',
            'brand__company_legal_name' => 'Custom Digital Systems Kenya Ltd',
            'brand__registration_number' => 'PVT-998877KE',
            'brand__kra_pin' => 'P051122334Z',
            'brand__phone_primary' => '+254 799 555 444',
            'brand__email_primary' => 'hello@customdigitalsystems.test',
            'brand__admin_alert_email' => 'alerts@customdigitalsystems.test',
            'social__facebook' => 'https://facebook.com/customdigitalsystems',
            'social__tiktok' => 'https://tiktok.com/@customdigitalsystems',
            'footer__row2_text' => 'Second row custom service announcement block.',
            'service_safety__show_notice' => '1',
            'service_safety__notice_text' => 'Use approved access methods and never share account credentials or verification codes.',
            'pwa__prompt_enabled' => '1',
            'pwa__prompt_interval_hours' => '24',
            'push__enabled' => '1',
        ])->assertRedirect();

        $site = BrandingConfig::site();
        $this->assertSame('+254 799 555 444', $site['phone_primary']);
        $this->assertSame('PVT-998877KE', $site['registration_number']);
        $this->assertArrayHasKey('facebook', $site['socials']);

        $this->get('/data-security-compliance')
            ->assertOk()
            ->assertSee('PVT-998877KE')
            ->assertSee('+254 799 555 444')
            ->assertSee('Second row custom service announcement block.')
            ->assertSee('https://facebook.com/customdigitalsystems')
            ->assertDontSee('+254 700 123 456');
    }

    public function test_email_open_tracking_records_metadata_and_skips_admin_opens(): void
    {
        $this->seed(NotificationTriggersSeeder::class);
        $admin = $this->makeAdmin();
        Setting::setValue('brand.admin_alert_email', 'alerts@kad.test', 'brand');

        $tracker = app(EmailTrackingService::class);

        // Admin recipients are NEVER tracked
        $this->assertNull($tracker->registerOutbound($admin->email, 'Admin notice'));

        // Customer email IS tracked
        $log = $tracker->registerOutbound('customer@example.test', 'Your Wishlist Car');
        $this->assertNotNull($log);
        $log->forceFill(['sent_at' => now()->subMinutes(14)])->save();

        // When logged-in Admin opens the pixel -> IGNORED (open_count stays 0!)
        $this->actingAs($admin)->get('/t/email-open/'.$log->token.'.gif')->assertOk();
        $this->assertSame(0, (int) $log->fresh()->open_count);

        // When unauthenticated recipient opens -> TRACKED with IP, geo header, device & minutes elapsed!
        auth()->logout();
        $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Mobile) AppleWebKit/537.36 Chrome/126.0',
            'CF-IPCity' => 'Nairobi',
            'CF-IPCountry' => 'KE',
        ])->get('/t/email-open/'.$log->token.'.gif')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif');

        $fresh = $log->fresh();
        $this->assertSame(1, (int) $fresh->open_count);
        $this->assertGreaterThanOrEqual(14, (int) $fresh->minutes_to_first_open);
        $this->assertSame('Nairobi, KE', $fresh->last_open_location);
        $this->assertStringContainsString('Android', (string) $fresh->last_open_device);

        $this->actingAs($admin)->get(route('admin.communications.email-tracking'))->assertOk();
    }

    public function test_legacy_marketplace_triggers_are_disabled_and_replaced_with_remitova_copy(): void
    {
        $this->seed(NotificationTriggersSeeder::class);

        $legacy = NotificationTrigger::query()->where('event_key', 'wishlist_added')->firstOrFail();
        $this->assertFalse((bool) $legacy->is_active);
        $this->assertStringNotContainsString('vehicle', strtolower((string) $legacy->email_body));

        $service = NotificationTrigger::query()->where('event_key', 'project_brief_received')->firstOrFail();
        $this->assertTrue((bool) $service->is_active);
        $this->assertStringContainsString('project brief', strtolower((string) $service->email_body));
    }

    public function test_bulk_email_sms_drafts_push_bilingual_labels_and_ai_models(): void
    {
        $this->seed(AIProvidersSeeder::class);
        $this->seed(ProfessionalPortalTypesSeeder::class);
        $this->assertGreaterThanOrEqual(20, AiProvider::query()->count());

        $admin = $this->makeAdmin();
        $buyer = $this->makeBuyer();

        // Bulk email campaign
        $this->actingAs($admin)->get(route('admin.communications.bulk'))->assertOk();
        $this->actingAs($admin)->post(route('admin.communications.bulk.send'), [
            'channel' => 'email',
            'audience_type' => 'buyers',
            'subject' => 'Hi {name}, new cars arrived!',
            'email_body' => 'Check out fresh stock in {county}.',
        ])->assertRedirect();
        $this->assertSame(1, BulkCampaign::query()->count());
        $this->assertSame(1, (int) BulkCampaign::query()->first()->sent_count);

        // Persistent form drafts (strip passwords!)
        $this->actingAs($buyer)->postJson(route('api.drafts.save'), [
            'form_key' => 'sell_wizard_1',
            'page_url' => '/sell',
            'payload' => ['title' => 'Mazda CX-5 2020', 'password' => 'MUST_BE_STRIPPED'],
        ])->assertOk();
        $loaded = $this->actingAs($buyer)->getJson(route('api.drafts.load', ['form_key' => 'sell_wizard_1']))
            ->assertOk()->assertJsonPath('found', true)->assertJsonPath('payload.title', 'Mazda CX-5 2020');
        $this->assertArrayNotHasKey('password', $loaded->json('payload'));
        $this->assertSame(1, FormDraft::query()->count());

        // Web Push subscription
        $this->actingAs($buyer)->postJson(route('api.push.subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/demo-token-123',
            'device_type' => 'mobile',
        ])->assertOk()->assertJsonPath('ok', true);

        // Bilingual EN / SW PDF labels
        $this->assertSame('OFFICIAL PAYMENT RECEIPT', DocumentTranslationService::labels('en')['official_receipt']);
        $this->assertSame('RISITI RASMI YA MALIPO', DocumentTranslationService::labels('sw')['official_receipt']);
    }
}
