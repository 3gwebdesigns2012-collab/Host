<?php

namespace Tests\Feature;

use App\Mail\AccountVerificationOtpMail;
use App\Models\CmsPage;
use App\Models\RedirectRule;
use App\Models\Setting;
use App\Models\SmsLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UltimateEditionFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): User
    {
        return User::query()->create([
            'name' => 'Super Admin',
            'email' => 'admin-test@kenyaautodeals.co.ke',
            'phone' => '+254700111222',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
            'account_verified_at' => now(),
            'verification_channel' => 'admin',
            'county' => 'Nairobi',
        ]);
    }

    public function test_registration_sends_identical_6_digit_otp_to_email_and_single_vertext_sms_and_verifies_whole_account(): void
    {
        Mail::fake();
        Setting::setValue('sms.active_provider', 'vertext', 'sms');
        Setting::setValue('sms.vertext_base_url', 'https://api.vertext.co.ke', 'sms');
        Setting::setValue('sms.vertext_api_key', 'test-vertext-key', 'sms', 'secret', true);
        Setting::setValue('sms.balance_override_mode', 'force_available', 'sms');
        Setting::setValue('security.otp_also_email_when_sms_sent', '1', 'security', 'boolean');

        Http::fake([
            'https://api.vertext.co.ke/v1/sms/send' => Http::response(['status' => 'sent', 'message_id' => 'vt-101'], 200),
            'https://api.vertext.co.ke/v1/sms/bulk' => Http::response(['error' => 'bulk must never be used for OTP'], 500),
        ]);

        $response = $this->post('/register', [
            'name' => 'Amina Hassan',
            'email' => 'amina@example.co.ke',
            'phone' => '0712345678',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => 'user',
            'county' => 'Mombasa',
        ]);

        $response->assertRedirect(route('verification.notice'));

        $user = User::query()->where('email', 'amina@example.co.ke')->firstOrFail();
        $this->assertFalse($user->isAccountVerified());

        // Capture emailed 6-digit OTP
        $emailedCode = null;
        Mail::assertSent(AccountVerificationOtpMail::class, function (AccountVerificationOtpMail $mail) use (&$emailedCode): bool {
            $emailedCode = $mail->code;

            return strlen($mail->code) === 6 && ctype_digit($mail->code);
        });
        $this->assertNotNull($emailedCode);

        // Verify SMS hit SINGLE endpoint (/v1/sms/send) with X-API-Key and SAME 6-digit code
        Http::assertSent(static function ($request) use ($emailedCode): bool {
            return $request->url() === 'https://api.vertext.co.ke/v1/sms/send'
                && $request->hasHeader('X-API-Key', 'test-vertext-key')
                && str_contains((string) ($request['message'] ?? ''), (string) $emailedCode);
        });
        Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), '/v1/sms/bulk'));

        // Inline JSON verify unlocks full account (both email & phone) and returns dashboard redirect URL
        $verifyRes = $this->actingAs($user)->postJson('/verify-account', ['code' => $emailedCode]);
        $verifyRes->assertOk()->assertJson(['success' => true]);

        $user->refresh();
        $this->assertTrue($user->isAccountVerified());
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->phone_verified_at);
    }

    public function test_admin_sms_center_paginates_strictly_3_per_page_searches_by_phone_and_exports_csv(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 1; $i <= 8; $i++) {
            SmsLog::query()->create([
                'recipient_phone' => $i <= 2 ? '+254799000111' : '+25471200000'.$i,
                'message' => "Test compliance message #{$i}",
                'type' => 'single',
                'provider' => 'vertext',
                'endpoint' => '/v1/sms/send',
                'status' => 'sent',
                'sent_by' => $admin->id,
            ]);
        }

        // Strict 3 per page assertion
        $res = $this->actingAs($admin)->get('/admin/sms');
        $res->assertOk();
        $res->assertViewHas('smsLogs', static fn ($paginator): bool => $paginator->perPage() === 3 && $paginator->total() === 8 && $paginator->lastPage() === 3);

        // Phone search filter
        $searchRes = $this->actingAs($admin)->get('/admin/sms?phone=0799000111');
        $searchRes->assertOk();
        $searchRes->assertViewHas('smsLogs', static fn ($paginator): bool => $paginator->total() === 2);

        // CSV Export (all)
        $csvRes = $this->actingAs($admin)->get('/admin/sms/export?scope=all');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
    }

    public function test_admin_can_toggle_active_sms_provider_and_check_vertext_balance(): void
    {
        $admin = $this->makeAdmin();
        Setting::setValue('sms.vertext_api_key', 'vt-secret-key', 'sms', 'secret', true);
        Http::fake([
            'https://api.vertext.co.ke/v1/sms/balance' => Http::response(['balance' => '4520.50', 'currency' => 'KES'], 200),
        ]);

        $this->actingAs($admin)->post('/admin/sms/provider', [
            'active_provider' => 'africastalking',
            'at_username' => 'kenyaauto',
        ])->assertRedirect();
        $this->assertSame('africastalking', Setting::getValue('sms.active_provider'));

        $this->actingAs($admin)->post('/admin/sms/provider', [
            'active_provider' => 'vertext',
        ])->assertRedirect();
        $this->assertSame('vertext', Setting::getValue('sms.active_provider'));

        $bal = $this->actingAs($admin)->getJson('/admin/sms/balance?provider=vertext');
        $bal->assertOk()->assertJsonPath('success', true);
    }

    public function test_admin_can_edit_suspend_ban_and_activate_user_profiles(): void
    {
        $admin = $this->makeAdmin();
        $buyer = User::query()->create([
            'name' => 'John Mwangi',
            'email' => 'john@example.co.ke',
            'phone' => '0722111333',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'status' => 'active',
            'county' => 'Kiambu',
        ]);

        $this->actingAs($admin)->patch("/admin/users/{$buyer->id}/suspend", ['reason' => 'Pending check'])->assertRedirect();
        $this->assertSame('suspended', $buyer->fresh()->status);

        $this->actingAs($admin)->patch("/admin/users/{$buyer->id}/ban-account", ['reason' => 'Fraud'])->assertRedirect();
        $this->assertTrue((bool) $buyer->fresh()->is_banned);

        $this->actingAs($admin)->patch("/admin/users/{$buyer->id}/activate")->assertRedirect();
        $this->assertSame('active', $buyer->fresh()->status);
        $this->assertFalse((bool) $buyer->fresh()->is_banned);
    }

    public function test_retired_automotive_admin_updates_are_rejected(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->put('/admin/listings/1', [
            'title' => 'Legacy listing update',
            'slug' => 'legacy-listing-update',
        ])->assertStatus(410);
    }

    public function test_admin_can_create_and_sanitize_cms_pages_with_seo_meta(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/admin/pages', [
            'title' => 'Cloud Migration Planning Guide',
            'slug' => 'cloud-migration-planning-guide',
            'content' => '<h2>Plan a secure cloud migration</h2><script>alert(1)</script><p>Document access, recovery and ownership before cutover.</p>',
            'meta_title' => 'Cloud Migration Planning | Remitova',
            'meta_description' => 'A practical guide to planning secure cloud migration and service continuity.',
            'is_published' => 1,
        ])->assertRedirect();

        $page = CmsPage::query()->where('slug', 'cloud-migration-planning-guide')->firstOrFail();
        $this->assertStringNotContainsString('<script>', (string) $page->content);
        $this->assertSame('Cloud Migration Planning | Remitova', $page->meta_title);
    }


}
