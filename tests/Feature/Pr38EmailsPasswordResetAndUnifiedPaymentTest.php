<?php

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\User;
use Database\Seeders\NotificationTriggersSeeder;
use Database\Seeders\PaymentGatewaysSeeder;
use Database\Seeders\ProfessionalPortalTypesSeeder;
use Database\Seeders\SubscriptionPackagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class Pr38EmailsPasswordResetAndUnifiedPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role = 'dealer', ?string $email = null): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => $email ?? 'user-'.Str::lower(Str::random(8)).'@example.com',
            'password' => Hash::make('OldPassword#123'),
            'role' => $role,
            'phone' => '+254712345678',
            'county' => 'Nairobi',
        ]);
    }

    public function test_trigger_generic_email_renders_full_body_uniform_white_header_and_recipient_unsubscribe(): void
    {
        $dealer = $this->createUser('dealer', 'buyer.trial@example.com');

        $html = view('emails.trigger-generic', [
            'title' => 'Hosting package activated — Remitova',
            'banner' => 'Service Package Active',
            'bodyText' => "Hello Test User,\n\nYour Business Hosting package is active.\nYour service details and support options are available in your client workspace.",
            'highlights' => [
                'Package' => 'Business Hosting',
                'Amount' => 'KES 2,450 / month',
                'Status' => 'Active',
            ],
            'actionUrl' => 'https://remitova.co.ke/portal/services',
            'actionLabel' => 'Open Service Workspace →',
            'recipientEmail' => $dealer->email,
            'recipientUser' => $dealer,
            'user' => $dealer,
        ])->render();

        // Body is rendered (regression guard for the @section('content') vs @yield('email_body') bug)
        $this->assertStringContainsString('Hosting package activated — Remitova', $html);
        $this->assertStringContainsString('Service Package Active', $html);
        $this->assertStringContainsString('Business Hosting package is active', $html);
        $this->assertStringContainsString('KES 2,450 / month', $html);
        $this->assertStringContainsString('Open Service Workspace →', $html);
        $this->assertStringContainsString('https://remitova.co.ke/portal/services', $html);

        // Uniform crisp white header background matching logo.png (no dark navy cutout behind white logo)
        $this->assertStringContainsString('background-color:#ffffff; padding:22px 24px 18px;', $html);

        // Real recipient unsubscribe token instead of generic 'preview'
        $this->assertStringContainsString('/emails/unsubscribe/', $html);
        $this->assertStringNotContainsString('/emails/unsubscribe/preview', $html);
    }

    public function test_forgot_password_is_case_insensitive_sends_branded_html_and_shows_status_banner(): void
    {
        config(['mail.default' => 'array']);
        Mail::purge();
        $user = $this->createUser('dealer', 'MixedCase.User@example.com');

        $mailer = Mail::mailer('array');
        $mailer->getSymfonyTransport()->flush();

        $resp = $this->post(route('password.email'), [
            'email' => '  mixedcase.user@EXAMPLE.com  ',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('status');

        $messages = $mailer->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages, 'Expected branded HTML password reset email to be sent.');
        $html = (string) $messages->first()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Reset Password', $html);
        $this->assertStringContainsString('/reset-password/', $html);
        $this->assertStringContainsString('60 minutes', $html);
        $this->assertStringContainsString('background-color:#ffffff; padding:22px 24px 18px;', $html);

        // Status banner renders visibly on forgot-password view
        $this->withSession(['status' => 'Reset link dispatched to your inbox.'])
            ->get(route('password.request'))
            ->assertOk()
            ->assertSee('Reset link dispatched to your inbox.');
    }

    public function test_reset_password_rejects_expired_token_and_sends_confirmation_on_valid_reset(): void
    {
        config(['mail.default' => 'array']);
        Mail::purge();
        $admin = $this->createUser('admin', 'Admin.Reset@example.com');
        $rawToken = Str::random(64);

        // 1. Expired token (>60 minutes old) is rejected and purged
        DB::table('password_reset_tokens')->insert([
            'email' => 'admin.reset@example.com',
            'token' => Hash::make($rawToken),
            'created_at' => now()->subMinutes(65),
        ]);

        $this->post(route('password.update'), [
            'token' => $rawToken,
            'email' => 'ADMIN.RESET@example.com',
            'password' => 'BrandNewPass#2026',
            'password_confirmation' => 'BrandNewPass#2026',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'admin.reset@example.com']);

        // 2. Valid fresh token succeeds, updates password, sends confirmation email, redirects admin to admin.login
        $freshToken = Str::random(64);
        DB::table('password_reset_tokens')->insert([
            'email' => 'admin.reset@example.com',
            'token' => Hash::make($freshToken),
            'created_at' => now()->subMinutes(5),
        ]);

        $mailer = Mail::mailer('array');
        $mailer->getSymfonyTransport()->flush();

        $this->post(route('password.update'), [
            'token' => $freshToken,
            'email' => 'Admin.Reset@EXAMPLE.com',
            'password' => 'BrandNewPass#2026',
            'password_confirmation' => 'BrandNewPass#2026',
        ])->assertRedirect(route('admin.login'))
          ->assertSessionHas('status');

        $admin->refresh();
        $this->assertTrue(Hash::check('BrandNewPass#2026', $admin->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'admin.reset@example.com']);

        $messages = $mailer->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages, 'Expected password reset confirmation email.');
        $confirmHtml = (string) $messages->first()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Password Updated Successfully', $confirmHtml);

        // Regular login page also visibly displays session('status')
        $this->withSession(['status' => 'Password updated successfully!'])
            ->get(route('login'))
            ->assertOk()
            ->assertSee('Password updated successfully!');
    }

}
