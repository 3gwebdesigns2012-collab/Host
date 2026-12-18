<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Tests\Feature;

use App\Models\AdminUserCreation;
use App\Models\Coupon;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\SalesAgentBannerTemplate;
use App\Models\SalesAgentCommissionMatrix;
use App\Models\SalesAgentEarning;
use App\Models\SalesAgentPayout;
use App\Models\SalesAgentProfile;
use App\Models\Transaction;
use App\Models\User;
use App\Services\SalesAgentService;
use Database\Seeders\AdminUserCreationSettingsSeeder;
use Database\Seeders\BannerTemplatesSeeder;
use Database\Seeders\CareersPageSeeder;
use Database\Seeders\CommissionMatrixSeeder;
use Database\Seeders\JobPostingsSeeder;
use Database\Seeders\NotificationTriggersSeeder;
use Database\Seeders\SalesAgentSettingsSeeder;
use Database\Seeders\UserTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Pr28SoldVaultProPrivacyUserCreationSalesAgentsCareersTest extends TestCase
{
    use RefreshDatabase;

    private int $userSeq = 1;

    private function makeUser(array $overrides = []): User
    {
        $n = $this->userSeq++;

        return User::create(array_merge([
            'name' => "Test User {$n}",
            'email' => "pr28.user.{$n}@example.co.ke",
            'phone' => '2547'.str_pad((string) (30000000 + $n), 8, '0', STR_PAD_LEFT),
            'password' => \Illuminate\Support\Facades\Hash::make('SecretPass#2026'),
            'role' => 'user',
            'status' => 'active',
            'email_verified_at' => now(),
            'account_verified_at' => now(),
            'is_verified' => true,
        ], $overrides));
    }

    private function makeAdmin(): User
    {
        return $this->makeUser(['name' => 'PR28 Admin', 'role' => 'admin']);
    }

    public function test_admin_user_creation_single_bulk_pixel_and_forced_password_change(): void
    {
        Mail::fake();
        $this->seed([
            UserTypesSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            SalesAgentSettingsSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $admin = $this->makeAdmin();

        // Single creation of a Sales Agent (auto provisions SalesAgentProfile + 10% coupon + OTP verified)
        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.single'), [
                'email' => 'new.agent@example.co.ke',
                'user_type' => 'sales_agent',
                'full_name' => 'Mary Wambui',
                'phone' => '254712999111',
                'county' => 'Nairobi',
                'otp_bypass' => '1',
                'force_password_change' => '1',
                'send_welcome_email' => '1',
            ])
            ->assertRedirect(route('admin.users.create-hub'))
            ->assertSessionHas('last_created_credentials');

        $newAgent = User::where('email', 'new.agent@example.co.ke')->firstOrFail();
        $this->assertSame('sales_agent', $newAgent->role);
        $this->assertNotNull($newAgent->otp_verified_at);
        $this->assertNotNull($newAgent->email_verified_at);
        $this->assertNotNull($newAgent->phone_verified_at);
        $this->assertTrue($newAgent->must_change_password);
        $this->assertNotNull($newAgent->salesAgentProfile);
        $this->assertNotNull($newAgent->salesAgentProfile->coupon);
        $this->assertEquals(10.0, (float) $newAgent->salesAgentProfile->coupon->discount_value);

        // Welcome email open-tracking 1x1 GIF pixel records opened_at
        $creation = AdminUserCreation::where('user_id', $newAgent->id)->firstOrFail();
        $this->get(route('welcome.pixel', $creation->tracking_token))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif');
        $this->assertNotNull($creation->fresh()->welcome_email_opened_at);

        // First login redirects to forced password change until user updates password
        $this->actingAs($newAgent)
            ->get(route('sales-agent.dashboard'))
            ->assertRedirect(route('account.force-password'));

        $this->actingAs($newAgent)
            ->post(route('account.force-password.update'), [
                'password' => 'MyStrongNewPass#2026',
                'password_confirmation' => 'MyStrongNewPass#2026',
            ])
            ->assertRedirect(route('sales-agent.dashboard'));
        $this->assertFalse($newAgent->fresh()->must_change_password);

        // Bulk CSV / paste creation skips existing email and creates valid rows
        $raw = "email,user_type,full_name,phone,county\n"
            ."new.agent@example.co.ke,dealer,Duplicate,254700000001,Nairobi\n"
            ."bulk.dealer1@example.co.ke,dealer,Bulk Yard One,254700000002,Kiambu\n"
            ."bulk.mech1@example.co.ke,mechanic,Bulk Mech One,254700000003,Kisumu\n";

        $this->actingAs($admin)
            ->post(route('admin.users.create-hub.bulk'), [
                'default_user_type' => 'buyer',
                'raw_emails' => $raw,
                'otp_bypass' => '1',
                'force_password_change' => '1',
                'send_welcome_email' => '1',
            ])
            ->assertRedirect(route('admin.users.create-hub'));

        $this->assertDatabaseHas('users', ['email' => 'bulk.dealer1@example.co.ke', 'role' => 'organization']);
        $this->assertDatabaseHas('users', ['email' => 'bulk.mech1@example.co.ke', 'role' => 'technical_specialist']);
    }

    public function test_sales_agent_referral_commission_wht_banner_svg_and_mass_mpesa_payout(): void
    {
        Mail::fake();
        $this->seed([
            SalesAgentSettingsSeeder::class,
            CommissionMatrixSeeder::class,
            BannerTemplatesSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $admin = $this->makeAdmin();
        $agentUser = $this->makeUser([
            'name' => 'Samuel Kiprono',
            'role' => 'sales_agent',
            'phone' => '254711222333',
        ]);

        $service = app(SalesAgentService::class);
        $agent = $service->provisionAgentProfile($agentUser);

        // Non-sales-agent buyer gets 403 on private Sales Agent portal
        $randomBuyer = $this->makeUser(['role' => 'user']);
        $this->actingAs($randomBuyer)->get(route('sales-agent.dashboard'))->assertStatus(403);

        // Agent accesses private portal & downloads personalized SVG banner with embedded coupon
        $this->actingAs($agentUser)->get(route('sales-agent.dashboard'))->assertOk()->assertSee($agent->agent_code);
        $tpl = SalesAgentBannerTemplate::firstOrFail();
        $svgResp = $this->actingAs($agentUser)->get(route('sales-agent.banners.svg', [$tpl, 'download' => 1]));
        $svgResp->assertOk()->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $this->assertStringContainsString($agent->referral_code, $svgResp->getContent());

        // ?ref= click tracking increments clicks
        $this->get('/?ref='.$agent->referral_code.'&utm_source=whatsapp');
        $this->assertSame(1, $agent->fresh()->total_clicks);

        // Attribute new organization signup & paid Remitova service invoice -> referral commission
        $referredDealer = $this->makeUser([
            'role' => 'dealer',
            'phone' => '254799888777',
        ]);
        $ref = $service->attributeSignup($referredDealer, $agent->referral_code);
        $this->assertNotNull($ref);

        $tx = Transaction::create([
            'user_id' => $referredDealer->id,
            'reference' => 'RMV-REF-TX-001',
            'gateway' => 'intasend',
            'purpose' => 'remitova_invoice',
            'amount' => 100,
            'currency' => 'USD',
            'status' => 'success',
            'metadata_json' => [],
        ]);
        $earning = $service->creditPurchaseCommission($tx);
        $this->assertNotNull($earning);
        // Service invoice commissions are computed from the configured KES payout basis.
        $expectedBasis = (float) \App\Models\Currency::convert(100, 'USD', 'KES')['amount'];
        $this->assertEquals(round($expectedBasis * 0.15, 2), (float) $earning->commission_amount);
        $this->assertEquals(round($earning->commission_amount * 0.05, 2), (float) $earning->wht_amount);
        $this->assertEquals(round($earning->commission_amount - $earning->wht_amount, 2), (float) $earning->net_amount);

        // Approve all pending earnings & execute mass M-Pesa payout batch
        foreach (SalesAgentEarning::where('agent_id', $agent->id)->where('status', 'pending')->get() as $e) {
            $service->approveEarning($e, $admin->id);
        }

        $this->actingAs($admin)
            ->post(route('admin.sales-agents.payouts.execute'), [
                'gateway' => 'intasend',
                'agent_ids' => [$agent->id],
                'notes' => 'Test Friday batch',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $payout = SalesAgentPayout::where('agent_id', $agent->id)->firstOrFail();
        $this->assertSame('success', $payout->status);
        $this->assertEquals(0.0, (float) $agent->fresh()->commission_balance);
        $this->assertGreaterThan(1400, (float) $payout->amount);

        // Agent can view printable WHT receipt
        $this->actingAs($agentUser)
            ->get(route('sales-agent.payouts.receipt', $payout))
            ->assertOk()
            ->assertSee($payout->reference);

        // IT-service referral events are seeded and each partner receives a scoped referral coupon.
        $this->assertGreaterThanOrEqual(14, SalesAgentCommissionMatrix::count());
        $this->assertNotNull($agent->fresh()->coupon);
    }

    public function test_public_careers_json_ld_upload_only_resume_and_instant_sales_agent_account(): void
    {
        Mail::fake();
        $this->seed([
            UserTypesSeeder::class,
            AdminUserCreationSettingsSeeder::class,
            SalesAgentSettingsSeeder::class,
            JobPostingsSeeder::class,
            CareersPageSeeder::class,
            NotificationTriggersSeeder::class,
        ]);

        $job = JobPosting::where('slug', 'independent-sales-agent-kenya')->firstOrFail();

        // Public listing, RSS feed & JobPosting Schema.org JSON-LD
        $this->get(route('careers'))->assertOk()->assertSee('Digital Services Sales Associate');
        $this->get(route('careers.feed'))->assertOk()->assertSee('<rss', false);
        $this->get(route('careers.show', $job->slug))
            ->assertOk()
            ->assertSee('application/ld+json')
            ->assertSee('"@type":"JobPosting"', false);

        // External resume_url is explicitly rejected (direct upload button ONLY!)
        $this->post(route('careers.apply', $job->slug), [
            'applicant_name' => 'Test Applicant',
            'applicant_email' => 'url.reject@example.co.ke',
            'applicant_phone' => '254712000123',
            'resume_url' => 'https://example.com/cv.pdf',
        ])->assertSessionHasErrors('resume');

        // Direct PDF upload creates application AND auto-provisions pre-verified Sales Agent account + 10% coupon
        $pdf = UploadedFile::fake()->create('jane-cv.pdf', 120, 'application/pdf');
        $resp = $this->post(route('careers.apply', $job->slug), [
            'applicant_name' => 'Jane Nyambura',
            'applicant_email' => 'jane.nyambura@example.co.ke',
            'applicant_phone' => '254712777888',
            'applicant_county' => 'Kiambu',
            'resume' => $pdf,
            'cover_letter' => 'Experienced technology services marketer in Kiambu.',
        ]);
        $resp->assertRedirect();

        $app = JobApplication::where('applicant_email', 'jane.nyambura@example.co.ke')->firstOrFail();
        $this->assertNotNull($app->resume_path);
        $this->assertFileExists(storage_path('app/'.$app->resume_path));

        // Auto-created pre-verified sales_agent account
        $user = User::where('email', 'jane.nyambura@example.co.ke')->firstOrFail();
        $this->assertSame('sales_agent', $user->role);
        $this->assertNotNull($user->otp_verified_at);
        $this->assertTrue($user->must_change_password);
        $this->assertNotNull($user->salesAgentProfile);

        // Application status tracker works
        $this->get(route('careers.track', ['code' => $app->application_code, 'email' => $app->applicant_email]))
            ->assertOk()
            ->assertSee($app->application_code)
            ->assertSee('Jane Nyambura');

        // Clean up test uploaded PDF
        @File::delete(storage_path('app/'.$app->resume_path));
    }
}
